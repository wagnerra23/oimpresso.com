<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Robo;

use App\Contracts\Ia\LimiteDeIa;
use App\Contracts\Motor\AtendenteDoCliente;
use App\Services\Pessoa\CelularDoContato;
use App\Support\Privacy\PiiRedactor;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Modules\ComunicacaoVisual\Ai\AtendenteDoClienteAgent;
use Modules\ComunicacaoVisual\Services\PedidoPelaInternet;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;

/**
 * O que o assistente virtual responde na comunicação visual (US-COMVIS-080), com a função "robo_whatsapp" ligada.
 *
 *  preço      só material que a empresa liberou, pela mesma conta do pedido pela internet; falta medida, ele pergunta
 *  andamento  só pedido do contato com o telefone de quem fala, e só se um contato tem esse número
 *  o resto    desconto, reclamação, instalação, dúvida e pedido atrasado vão para uma pessoa
 *
 * A IA só classifica e copia; todo número da resposta sai do sistema. "PARAR", "VOLTAR" e "ATENDENTE" valem sem IA.
 * Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class AtendenteDaGrafica implements AtendenteDoCliente
{
    public const RECURSO = 'robo_whatsapp';

    public const MAIOR_LADO_M = 50;

    private const ETAPA = ['arte' => 'na arte', 'producao' => 'na impressão', 'finalizando' => 'no acabamento', 'entrega' => 'pronto para entrega ou retirada', 'instalacao' => 'na instalação'];

    private const COMO_AJUDO = 'Como posso ajudar? Me diga o material e a medida para eu passar o preço, ou pergunte pelo seu pedido.';

    public const DIAS_DEPOIS_DE_ENTREGUE = 30;

    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly LimiteDeIa $limite, private readonly PedidoPelaInternet $precos, private readonly CelularDoContato $contatos) {}

    public function ativo(int $businessId, int $canalId): bool
    {
        return $this->recursos->ligado($businessId, self::RECURSO) && in_array($canalId, array_map('intval', $this->recursos->config($businessId, self::RECURSO)['canais'] ?? []), true);
    }

    public function apresentacao(int $businessId): string
    {
        return 'Olá! Sou o assistente virtual da '.DB::table('business')->where('id', $businessId)->value('name').'. Passo preço de tabela e o andamento do seu pedido. Para falar com uma pessoa, escreva ATENDENTE. Para eu parar, escreva PARAR.';
    }

    /** @return list<array{id: int, nome: string}> liberados pela empresa e com preço */
    public function materiais(int $businessId): array
    {
        $ids = array_map('intval', $this->recursos->config($businessId, self::RECURSO)['materiais'] ?? []);

        return DB::table('comvis_materiais')->where('business_id', $businessId)->whereNull('deleted_at')->where('ativo', true)->where('preco_venda_m2', '>', 0)->whereIn('id', $ids)->orderBy('nome')->get(['id', 'nome'])
            ->map(fn ($m) => ['id' => (int) $m->id, 'nome' => (string) $m->nome])->all();
    }

    public function responder(int $businessId, ?string $telefone, array $conversa): array
    {
        $ultima = '';
        foreach ($conversa as $m) {
            $ultima = $m['de'] === 'cliente' ? $m['texto'] : $ultima;
        }
        if (preg_match('/^\W*(parar|pare|sair|stop|cancelar mensagens)\W*$/iu', $ultima) === 1) {
            return $this->diz('parar', 'Certo, parei por aqui. Se precisar, escreva VOLTAR ou espere que uma pessoa te responde.', 'pediu_para_parar');
        }
        if (preg_match('/\b(atendente|humano|falar com (uma |alguma )?pessoa|falar com alguém)\b/iu', $ultima) === 1) {
            return $this->pessoa('pediu', 'Vou chamar uma pessoa para te atender. Aguarde um instante, por favor.');
        }
        if (preg_match('/^\W*voltar\W*$/iu', $ultima) === 1) {
            return $this->diz('conversa', self::COMO_AJUDO);
        }
        $materiais = $this->materiais($businessId);
        $lido = $this->entender($businessId, $materiais, $conversa);

        return match ($lido['assunto'] ?? 'outro') {
            'preco' => $this->preco($businessId, $materiais, $lido),
            'andamento' => $this->andamento($businessId, $telefone, is_string($lido['numero'] ?? null) ? $lido['numero'] : null),
            'cumprimento' => $this->diz('conversa', self::COMO_AJUDO),
            'parar' => $this->diz('parar', 'Certo, parei por aqui. Se precisar, escreva VOLTAR ou espere que uma pessoa te responde.', 'pediu_para_parar'),
            'desconto' => $this->pessoa('desconto', 'Desconto e forma de pagamento quem combina é a equipe. Vou chamar uma pessoa.'),
            'reclamacao' => $this->pessoa('reclamacao', 'Sinto muito por isso. Vou chamar uma pessoa agora para resolver com você.'),
            'pessoa' => $this->pessoa('pediu', 'Vou chamar uma pessoa para te atender. Aguarde um instante, por favor.'),
            default => $this->pessoa('nao_sei', 'Isso eu não sei responder. Vou chamar uma pessoa para te ajudar.'),
        };
    }

    /** @param list<array{id: int, nome: string}> $materiais @param list<array{de: string, texto: string}> $conversa @return array<string, mixed> */
    private function entender(int $businessId, array $materiais, array $conversa): array
    {
        $limpa = app(PiiRedactor::class); // CPF, telefone e e-mail não vão para a IA
        $falas = implode("\n", array_map(fn (array $m) => ($m['de'] === 'cliente' ? 'CLIENTE: ' : 'ASSISTENTE: ').str_replace("\n", ' ', $limpa->redact($m['texto'])), $conversa));

        $r = $this->limite->usar($businessId, 'comvis.robo', fn () => (new AtendenteDoClienteAgent(array_column($materiais, 'nome', 'id')))->prompt("Conversa:\n".$falas));

        return $r instanceof StructuredAgentResponse ? $r->toArray() : [];
    }

    /** @param list<array{id: int, nome: string}> $materiais @param array<string, mixed> $lido @return array{texto: string, desfecho: string, motivo: string|null, dados: array<string, mixed>} */
    private function preco(int $businessId, array $materiais, array $lido): array
    {
        if ($materiais === []) {
            return $this->pessoa('sem_tabela', 'Vou chamar uma pessoa para passar o preço.');
        }
        $nomes = array_column($materiais, 'nome', 'id');
        $itens = [];
        foreach (array_slice(is_array($lido['pecas'] ?? null) ? $lido['pecas'] : [], 0, PedidoPelaInternet::ITENS) as $p) {
            $num = fn (string $k) => is_numeric($p[$k] ?? null) && (float) $p[$k] > 0 ? (float) $p[$k] : null;
            $itens[] = ['material_id' => isset($nomes[(int) ($p['material_id'] ?? 0)]) ? (int) $p['material_id'] : null, 'largura_m' => $num('largura_m'), 'altura_m' => $num('altura_m'), 'quantidade' => max(1, (int) ($p['quantidade'] ?? 1))];
        }
        if ($itens === [] || array_filter($itens, fn ($i) => $i['material_id'] === null) !== []) {
            return $this->diz('conversa', 'Qual material? Tenho preço de tabela de '.self::lista(array_slice(array_values($nomes), 0, 8)).'. Se for outro, escreva ATENDENTE.', 'falta_material');
        }
        foreach ($itens as $i) {
            if ($i['largura_m'] === null || $i['altura_m'] === null) {
                return $this->diz('conversa', "Qual a largura e a altura da peça em {$nomes[$i['material_id']]}? Pode ser em metro ou centímetro.", 'falta_medida');
            }
            if (max($i['largura_m'], $i['altura_m']) > self::MAIOR_LADO_M || $i['quantidade'] > 1000) {
                return $this->pessoa('fora_da_tabela', 'Esse tamanho ou quantidade pede uma conta à parte. Vou chamar uma pessoa.');
            }
        }
        $conta = $this->precos->preco(['business_id' => $businessId, 'materiais' => $materiais], $itens);
        if ($conta['total'] <= 0) {
            return $this->pessoa('sem_preco', 'Vou chamar uma pessoa para passar o preço.');
        }
        $linhas = array_map(fn (array $i, float $v) => '- '.$i['quantidade'].' × '.$nomes[$i['material_id']].' de '.self::metro($i['largura_m']).' × '.self::metro($i['altura_m']).' m: '.self::reais($v), $itens, $conta['itens']);
        $texto = "Pelo preço de tabela fica:\n".implode("\n", $linhas).(count($itens) > 1 || round(array_sum($conta['itens']), 2) !== round($conta['total'], 2) ? "\nTotal: ".self::reais($conta['total']) : '')
            ."\nÉ só a impressão do material. A equipe confirma antes de fechar.";
        $dados = ['itens' => $itens, 'total' => $conta['total']];
        if (($lido['pede_mais'] ?? false) === true) { // instalação, arte e estrutura não têm preço de tabela para ele dizer
            return $this->pessoa('pede_mais', $texto."\nO resto do que você pediu quem calcula é a equipe. Vou chamar uma pessoa.", $dados);
        }

        return $this->diz('preco', $texto."\nPara fechar, escreva ATENDENTE.", null, $dados);
    }

    /** @return array{texto: string, desfecho: string, motivo: string|null, dados: array<string, mixed>} */
    private function andamento(int $businessId, ?string $telefone, ?string $numero): array
    {
        $donos = $this->contatos->contatosPorCelular($businessId, (string) $telefone);
        if (count($donos) !== 1) {
            return $this->pessoa($donos === [] ? 'telefone_sem_cadastro' : 'telefone_repetido', 'Não consegui confirmar o seu cadastro por este número. Vou chamar uma pessoa para ver o seu pedido.');
        }
        $os = DB::table('comvis_os as o')->join('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->where('o.business_id', $businessId)->where('q.contato_id', $donos[0])->whereNull('o.deleted_at')->where('o.status_etapa', '!=', 'cancelada')
            ->where(fn ($q) => $q->whereNull('o.data_conclusao')->orWhere('o.data_conclusao', '>=', now()->subDays(self::DIAS_DEPOIS_DE_ENTREGUE)))
            ->orderByRaw('o.data_conclusao is not null')->orderByDesc('o.id')->limit(20)->get(['o.numero', 'q.numero as orcamento', 'o.status_etapa', 'o.data_prazo', 'o.data_conclusao', 'o.parada_desde']);
        $digitos = ltrim((string) preg_replace('/\D/', '', (string) $numero), '0');
        if ($digitos !== '') {
            $os = $os->filter(fn ($o) => in_array($digitos, array_map(fn ($n) => ltrim((string) preg_replace('/\D/', '', (string) $n), '0'), [$o->numero, $o->orcamento]), true))->values();
        }
        if ($os->isEmpty()) {
            return $this->pessoa('sem_pedido', 'Não achei pedido aberto neste número. Vou chamar uma pessoa para procurar.');
        }
        $os = $os->take(3);
        $linhas = $os->map(function ($o) {
            $prazo = $o->data_prazo === null ? null : Carbon::parse($o->data_prazo);

            return "- Pedido {$o->numero}: ".match (true) {
                $o->status_etapa === 'concluida' => 'entregue em '.Carbon::parse($o->data_conclusao ?? now())->format('d/m'),
                $o->parada_desde !== null => 'esperando uma resposta sua',
                default => (self::ETAPA[$o->status_etapa] ?? 'em andamento').($prazo !== null && $o->status_etapa !== 'entrega' && $prazo->gte(Carbon::today()) ? ', previsto para '.$prazo->format('d/m') : ''),
            }.'.';
        })->all();
        $dados = ['pedidos' => $os->pluck('numero')->all()];
        $pede = $os->contains(fn ($o) => $o->status_etapa !== 'concluida' && ($o->parada_desde !== null || ($o->data_prazo !== null && Carbon::parse($o->data_prazo)->lt(Carbon::today()))));
        $texto = "Olhei aqui:\n".implode("\n", $linhas);

        return $pede
            ? $this->pessoa('pedido_pede_atencao', $texto."\nVou chamar uma pessoa para falar com você sobre isso.", $dados)
            : $this->diz('andamento', $texto, null, $dados);
    }

    /** @param array<string, mixed> $dados @return array{texto: string, desfecho: string, motivo: string|null, dados: array<string, mixed>} */
    private function diz(string $desfecho, string $texto, ?string $motivo = null, array $dados = []): array
    {
        return ['texto' => $texto, 'desfecho' => $desfecho, 'motivo' => $motivo, 'dados' => $dados];
    }

    /** @param array<string, mixed> $dados @return array{texto: string, desfecho: string, motivo: string|null, dados: array<string, mixed>} */
    private function pessoa(string $motivo, string $texto, array $dados = []): array
    {
        return $this->diz('pessoa', $texto, $motivo, $dados);
    }

    private static function reais(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }

    private static function metro(float $m): string
    {
        return str_contains($t = number_format($m, 3, ',', ''), ',') ? rtrim(rtrim($t, '0'), ',') : $t;
    }

    /** @param list<string> $nomes */
    private static function lista(array $nomes): string
    {
        $fim = array_pop($nomes);

        return $nomes === [] ? (string) $fim : implode(', ', $nomes).' e '.$fim;
    }
}

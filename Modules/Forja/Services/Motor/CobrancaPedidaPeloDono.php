<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Peso;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;
use Modules\Forja\Services\Motor\Coletores\TitulosVencidosColetor;
use Modules\Forja\Services\Motor\Memoria\MemoriaDoDono;

/**
 * "Cobra o João" na conversa vira um CARTÃO para o dono aprovar (ADR 0496 itens 3 e 4).
 *
 * Regras de casa:
 * - Só cria a proposta (status `proposta`, grupo `tratado`, ação `cobrar_cliente`), com a mesma
 *   explicação que a fonte do ciclo produz, para o cartão e o executor de sempre funcionarem.
 *   Nunca aprova e nunca envia: quem decide é o dono, pelos botões do cartão.
 * - O cliente é achado pelo nome entre os contatos da PRÓPRIA empresa, em PHP (o texto do dono
 *   não entra em SQL). Nenhum ou mais de um com esse nome: pergunta qual, sem chutar.
 * - Só cobra quem tem título vencido em aberto (mesma leitura do `TitulosVencidosColetor`).
 * - Idempotente com o ciclo: mesma ação e mesma chave (`cliente:ID`). Se já há proposta viva,
 *   responde que já está nas decisões e não cria outra.
 * - Pedido do dono não entra no aprendizado: `pedido_do_dono = true` na explicação, e o ciclo
 *   grava o resultado com `contou_para_peso = false`. Se a regra punha o caso no grupo de
 *   controle, ele só vira tratado porque o dono pediu (`controle_pela_regra = true`), e a tarefa
 *   de controle viva desse cliente é encerrada, para não sujar a comparação com o controle.
 * - `business_id` vem do chamador e entra em TODA consulta.
 */
class CobrancaPedidaPeloDono
{
    public const ACAO = 'cobrar_cliente';

    /** Palavras que não fazem parte do nome do cliente ("cobra O cliente João, por favor"). */
    private const PALAVRAS_VAZIAS = [
        'o', 'a', 'os', 'as', 'do', 'da', 'dos', 'das', 'de', 'e', 'um', 'uma', 'ao', 'aos', 'pro', 'pra', 'pros', 'pras',
        'para', 'cliente', 'clientes', 'empresa', 'senhor', 'senhora', 'sr', 'sra', 'seu', 'dona', 'por', 'favor',
        'hoje', 'agora', 'ja', 'logo', 'urgente', 'ai', 'la', 'esse', 'essa', 'este', 'esta', 'tambem', 'mais', 'mesmo',
    ];

    public function __construct(
        private readonly TitulosVencidosColetor $titulos,
        private readonly OsAtrasadaBloqueio $bloqueio,
    ) {}

    /**
     * @param  string  $alvo  o nome como o dono escreveu, já normalizado (ConversaComDono::normalizar)
     * @return array{0: string, 1: list<array{tipo: string, id: int|string}>}
     */
    public function pedir(int $businessId, string $alvo, CarbonImmutable $hoje): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório na cobrança pedida pelo dono.');
        }
        $hoje = $hoje->startOfDay();

        $palavras = self::palavrasDoNome($alvo);
        if ($palavras === []) {
            return ['Diga o nome do cliente para eu montar a cobrança (ex.: "cobra o João Silva").', []];
        }

        $achados = $this->contatosComONome($businessId, $palavras);
        if ($achados === []) {
            return ['Não achei nenhum cliente seu com esse nome. Escreva o nome como está no cadastro de clientes.', []];
        }
        if (count($achados) > 1) {
            $nomes = array_map(fn (array $c): string => $c['nome'], array_slice($achados, 0, 3));
            $resto = count($achados) - count($nomes);

            return [
                'Achei mais de um cliente com esse nome: '.implode(', ', $nomes).($resto > 0 ? ' e mais '.$resto : '').'. '
                .'Qual deles? Escreva o nome completo (ex.: "cobra o '.$nomes[0].'").',
                [],
            ];
        }
        $cliente = $achados[0];
        if (RegrasDoDono::naoCobrar($businessId, $cliente['id'])) {
            return [sprintf('Você tem a regra de não cobrar %s. Para cobrar, tire a regra em "Regras do dono", na tela Decisões do dia. Não criei cobrança.', $cliente['nome']), []];
        }

        $grupo = null;
        foreach ($this->titulos->coletar($businessId, $hoje) as $g) {
            if ($g['cliente_id'] === $cliente['id']) {
                $grupo = $g;
                break;
            }
        }
        if ($grupo === null) {
            return [sprintf('%s não tem título vencido em aberto. Não há o que cobrar.', $cliente['nome']), []];
        }

        $viva = $this->tarefaViva($businessId, $grupo['chave'], $hoje);
        if ($viva !== null && $viva->status !== Tarefa::CONTROLE) {
            $frase = match ($viva->status) {
                Tarefa::PROPOSTA  => 'A cobrança de %s já está nas suas decisões (tarefa #%d), esperando a sua aprovação. Não criei outra.',
                Tarefa::APROVADA  => 'A cobrança de %s já foi aprovada por você (tarefa #%d). Não criei outra.',
                default           => 'A cobrança de %s está parqueada (tarefa #%d). Não criei outra.',
            };

            return [sprintf($frase, $grupo['cliente'], $viva->id), [['tipo' => 'tarefa', 'id' => (int) $viva->id]]];
        }

        $tarefa = $this->criar($businessId, $hoje, $grupo, $viva);

        $e = $tarefa->explicacao;
        $linhas = [
            sprintf('Criei a proposta "%s" (tarefa #%d).', $tarefa->titulo, $tarefa->id),
            'Ela está nas suas decisões esperando a sua aprovação. Por aqui eu não aprovo e não envio nada; no cartão você vê a mensagem exata antes de aprovar.',
        ];
        if (($e['os_atrasada'] ?? false) === true) {
            $linhas[] = 'Atenção: este cliente tem OS atrasada. Por conta própria o motor não cobraria; confira antes de aprovar.';
        }
        if (($e['controle_pela_regra'] ?? false) === true) {
            $linhas[] = 'Este cliente estava no grupo de controle (sem ação do motor, para medir o ganho). Como foi pedido seu, ele saiu do controle.';
        }
        $linhas[] = 'Cobrança pedida por você não entra na conta do que o motor aprende.';

        return [implode("\n", $linhas), [['tipo' => 'tarefa', 'id' => (int) $tarefa->id]]];
    }

    /**
     * Cobrança de UM cliente dentro de uma tarefa do gerente ("cobra todos os vencidos"): a mesma
     * proposta e as mesmas travas do pedido pelo nome, sem perguntar nada. Recebe o grupo já lido
     * do `TitulosVencidosColetor` (a tarefa lê os vencidos uma vez para todos os clientes).
     * Cliente com OS atrasada fica de fora (por conta própria o motor não cobraria).
     *
     * @param  array{chave: string, cliente_id: ?int, cliente: string, total: float, quantidade: int, maior_atraso_dias: int, titulos: array<int, float>}  $grupo
     * @param  array<string, mixed>  $extra  campos a mais na explicação (ex.: `trabalho_id`)
     * @return array{status: string, tarefa: ?Tarefa}  status: criada | proposta | aprovada |
     *   parqueada | sem_cadastro | nao_cobrar | os_atrasada | ja_falei
     */
    public function pedirParaGrupo(int $businessId, array $grupo, CarbonImmutable $hoje, array $extra = []): array
    {
        if ($businessId <= 0) {
            throw new \InvalidArgumentException('business_id obrigatório na cobrança pedida pelo dono.');
        }
        $hoje = $hoje->startOfDay();
        if ($grupo['cliente_id'] === null) {
            return ['status' => 'sem_cadastro', 'tarefa' => null];
        }
        if (RegrasDoDono::naoCobrar($businessId, $grupo['cliente_id'])) {
            return ['status' => 'nao_cobrar', 'tarefa' => null];
        }
        // Tarefa ou rotina do gerente que cobra vários clientes: quem está em "já falei com ele"
        // (memória do dono, onda C) fica de fora. O pedido pelo nome, um a um, não passa por aqui.
        if (isset($extra['trabalho_id'])) {
            $memoria = app(MemoriaDoDono::class);
            $silencio = $memoria->emSilencio($businessId, 'cliente', (int) $grupo['cliente_id'], $hoje);
            if ($silencio !== null) {
                $memoria->anotarSegurado($businessId, $silencio['id'], self::ACAO, 'Cobrar '.$grupo['cliente'], $hoje);

                return ['status' => 'ja_falei', 'tarefa' => null];
            }
        }
        $viva = $this->tarefaViva($businessId, $grupo['chave'], $hoje);
        if ($viva !== null && $viva->status !== Tarefa::CONTROLE) {
            return ['status' => (string) $viva->status, 'tarefa' => $viva];
        }
        if (isset($this->bloqueio->clientesBloqueados($businessId, $hoje)[OsAtrasadaBloqueio::normalizar($grupo['cliente'])])) {
            return ['status' => 'os_atrasada', 'tarefa' => null];
        }

        return ['status' => 'criada', 'tarefa' => $this->criar($businessId, $hoje, $grupo, $viva, $extra)];
    }

    /**
     * Palavras do nome, sem artigos e enfeites.
     *
     * @return list<string>
     */
    public static function palavrasDoNome(string $alvo): array
    {
        $saida = [];
        foreach (explode(' ', ConversaComDono::normalizar($alvo)) as $p) {
            if ($p !== '' && ! in_array($p, self::PALAVRAS_VAZIAS, true) && ! in_array($p, $saida, true)) {
                $saida[] = $p;
            }
        }

        return $saida;
    }

    /**
     * Contatos-cliente da empresa cujo nome tem TODAS as palavras pedidas, palavra inteira.
     * Quando um nome bate exato, só os exatos contam ("João Silva" não vira ambíguo com
     * "João Silva Junior").
     *
     * @param  list<string>  $palavras
     * @return list<array{id: int, nome: string}>
     */
    public function contatosComONome(int $businessId, array $palavras): array
    {
        if (! Schema::hasTable('contacts')) {
            return [];
        }

        $colunas = ['id', 'name'];
        $temFantasia = Schema::hasColumn('contacts', 'supplier_business_name');
        if ($temFantasia) {
            $colunas[] = 'supplier_business_name';
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $q = DB::table('contacts')->where('business_id', $businessId);
        if (Schema::hasColumn('contacts', 'type')) {
            $q->whereIn('type', ['customer', 'both']);
        }
        if (Schema::hasColumn('contacts', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        $procurado = implode(' ', $palavras);
        $exatos = [];
        $parecidos = [];
        foreach ($q->orderBy('id')->lazy(500) as $c) {
            $nome = trim((string) $c->name);
            $fantasia = $temFantasia ? trim((string) ($c->supplier_business_name ?? '')) : '';
            $variantes = [ConversaComDono::normalizar($nome)];
            if ($fantasia !== '') {
                $variantes[] = ConversaComDono::normalizar($fantasia);
            }
            foreach ($variantes as $v) {
                if ($v === '') {
                    continue;
                }
                $item = ['id' => (int) $c->id, 'nome' => $nome !== '' ? $nome : $fantasia];
                if ($v === $procurado) {
                    $exatos[$item['id']] = $item;
                    break;
                }
                $doNome = array_flip(explode(' ', $v));
                if (array_diff_key(array_flip($palavras), $doNome) === []) {
                    $parecidos[$item['id']] = $item;
                    break;
                }
            }
        }

        return array_values($exatos !== [] ? $exatos : $parecidos);
    }

    /** Tarefa viva da mesma ação e chave, com a mesma janela que o ciclo usa para não repetir. */
    private function tarefaViva(int $businessId, string $chave, CarbonImmutable $hoje): ?Tarefa
    {
        $janela = (int) config('projectmgmt.motor.janela_resultado_dias', 14);
        $expira = (int) config('projectmgmt.motor.expira_dias', 7);

        return Tarefa::query()
            ->where('business_id', $businessId)
            ->where('acao_tipo', self::ACAO)
            ->where('chave', $chave)
            ->where(function ($q) use ($hoje, $janela, $expira): void {
                $q->where(function ($q) use ($hoje, $janela): void {
                    $q->whereIn('status', [Tarefa::PROPOSTA, Tarefa::APROVADA, Tarefa::CONTROLE])
                        ->whereDate('ciclo_data', '>', $hoje->subDays($janela)->toDateString());
                })->orWhere(function ($q) use ($hoje, $expira): void {
                    $q->where('status', Tarefa::PARQUEADA)
                        ->whereDate('ciclo_data', '>', $hoje->subDays($expira)->toDateString());
                });
            })
            ->orderByRaw('CASE WHEN status = ? THEN 1 ELSE 0 END', [Tarefa::CONTROLE]) // proposta/aprovada/parqueada antes do controle
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Cria a proposta com a mesma conta e a mesma explicação do ciclo (CobrancaVencidosFonte).
     *
     * @param  array{chave: string, cliente_id: ?int, cliente: string, total: float, quantidade: int, maior_atraso_dias: int, titulos: array<int, float>}  $g
     * @param  array<string, mixed>  $extra
     */
    private function criar(int $businessId, CarbonImmutable $hoje, array $g, ?Tarefa $controleVivo, array $extra = []): Tarefa
    {
        $cfg = (array) config('projectmgmt.motor', []);
        $faixa = Regras::faixaAtraso($g['maior_atraso_dias']);
        $acaoChave = self::ACAO.':'.$faixa;
        $urgencia = Regras::urgenciaPorAtraso($g['maior_atraso_dias']);
        $minutos = (int) ($cfg['minutos_cobranca'] ?? 3);
        $risco = (float) ($cfg['risco_cobranca'] ?? 0.1);

        $peso = Peso::query()->where('business_id', $businessId)->where('acao_chave', $acaoChave)->first();
        $s = (int) ($peso?->sucessos ?? 0);
        $t = (int) ($peso?->tentativas ?? 0);
        $global = PesosEntreEmpresas::globais()[$acaoChave] ?? null;
        $kGlobal = (int) ($cfg['pesos_globais_peso'] ?? 4);
        $chance = ChanceComPrior::chance($s, $t, $global['sucessos'] ?? null, $global['tentativas'] ?? null, $kGlobal);
        $pontuacao = Regras::pontuacao($g['total'], $chance, $urgencia, $minutos, $risco);

        $controlePeloSorteio = Regras::grupo($businessId, $g['chave'], (int) ($cfg['controle_percent'] ?? 10)) === Tarefa::GRUPO_CONTROLE;
        $osAtrasada = isset($this->bloqueio->clientesBloqueados($businessId, $hoje)[OsAtrasadaBloqueio::normalizar($g['cliente'])]);
        $plural = $g['quantidade'] === 1 ? 'título vencido' : 'títulos vencidos';

        $explicacao = [
            'cliente'             => $g['cliente'],
            'cliente_id'          => $g['cliente_id'],
            'titulos'             => $g['titulos'],
            'quantidade'          => $g['quantidade'],
            'maior_atraso_dias'   => $g['maior_atraso_dias'],
            'faixa'               => $faixa,
            'historico'           => ['sucessos' => $s, 'tentativas' => $t],
            'fonte_chance'        => ChanceComPrior::fonte($t, $global['sucessos'] ?? null, $global['tentativas'] ?? null, $kGlobal),
            'conta'               => sprintf('R$ %.2f × chance %.2f × urgência %.1f ÷ %d min × (1 − risco %.2f) = %.2f', $g['total'], $chance, $urgencia, $minutos, $risco, $pontuacao),
            'origem'              => 'conversa',
            'pedido_do_dono'      => true,
            'controle_pela_regra' => $controlePeloSorteio || $controleVivo !== null,
            'os_atrasada'         => $osAtrasada,
        ] + $extra;

        return DB::transaction(function () use ($businessId, $hoje, $g, $acaoChave, $explicacao, $chance, $urgencia, $minutos, $risco, $pontuacao, $plural, $controleVivo): Tarefa {
            if ($controleVivo !== null) {
                // O dono agiu sobre um caso do controle: ele deixa de valer como "sem ação do motor".
                Tarefa::query()->where('business_id', $businessId)->whereKey($controleVivo->id)->where('status', Tarefa::CONTROLE)->update([
                    'status'      => Tarefa::EXPIRADA,
                    'decidida_em' => now(),
                    'motivo'      => 'Saiu do grupo de controle: o dono pediu esta cobrança na conversa.',
                ]);
            }

            return Tarefa::query()->create([
                'business_id'  => $businessId,
                'ciclo_data'   => $hoje->toDateString(),
                'objetivo'     => 'caixa',
                'acao_tipo'    => self::ACAO,
                'acao_chave'   => $acaoChave,
                'chave'        => $g['chave'],
                'titulo'       => sprintf('Cobrar %s: R$ %s em %d %s', $g['cliente'], number_format($g['total'], 2, ',', '.'), $g['quantidade'], $plural),
                'explicacao'   => $explicacao,
                'rs_em_jogo'   => $g['total'],
                'chance'       => $chance,
                'urgencia'     => $urgencia,
                'minutos_dono' => $minutos,
                'risco'        => $risco,
                'pontuacao'    => $pontuacao,
                'grupo'        => Tarefa::GRUPO_TRATADO, // tratado só porque o dono pediu (pedido_do_dono)
                'aviso'        => 'lista',
                'status'       => Tarefa::PROPOSTA,
            ]);
        });
    }
}

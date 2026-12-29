<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use App\Scopes\ScopeByBusiness;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Forja\Entities\Motor\Degrau;
use Modules\Forja\Entities\Motor\DegrauMudanca;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\AcaoAPessoa;
use Modules\Forja\Services\Motor\Acoes\AprovarPagamentoAcao;
use Modules\Forja\Services\Motor\Acoes\OrcamentoPelaConversaAcao;
use Modules\Jana\Entities\AcaoAprovacao;

/**
 * Degraus de confiança do dono por tipo de tarefa (onda B, UC-MOTOR-185 a 188).
 *
 * Três degraus, do mais cuidadoso para o mais solto ({@see Degrau::ORDEM}):
 * - "Eu aprovo cada um" (`cada_um`): o padrão, e o que vale para o tipo sem linha na tabela.
 * - "Aprovo em lote" (`lote`): a tela junta os cartões do tipo num bloco com a lista inteira e um
 *   botão só; cada cartão continua conferido pelo texto que o dono viu (ADR 0497 item 3).
 * - "Faz e me avisa" (`avisa`): o motor aprova sozinho (RegraDeEnvioDoDono::aplicar) e o dono
 *   fica sabendo na tela e no resumo da manhã. Só para tipo que tem executor e, se manda mensagem
 *   ao cliente, que está na lista de envio; mensagem ao cliente continua presa à chave de envio da
 *   empresa (ADR 0497) e aos limites de valor e de títulos pagos (ADR 0498).
 *
 * O degrau SÓ muda por ação do dono ({@see mudar}: botão na tela ou frase na conversa). O motor só
 * SUGERE subir ({@see sugestao}) depois de N aprovações seguidas do dono sem editar, sem recusar e
 * sem desfazer; nunca sobe sozinho. Toda mudança fica em `forja_motor_degraus_mudancas`.
 *
 * `business_id` vem do chamador e entra em TODA consulta (Tier 0). Tabela ausente (base antiga,
 * lane sqlite das fases anteriores) = todo tipo em "eu aprovo cada um".
 */
class DegrausDeConfianca
{
    /** Palavras da conversa que apontam o tipo de tarefa (texto já normalizado, sem acento). */
    private const PALAVRAS_DO_TIPO = [
        'lembrar_antes_vencimento' => '/\b(lembretes?|lembrar)\s+(?:de\s+|antes\s+do\s+)?vencimento|\bantes\s+do\s+vencimento\b|\ba\s+vencer\b/',
        'lembrar_titulo_grande'    => '/\btitulos?\s+grandes?\b/',
        // Só no plural (ou "cada cobrança"): "faz a cobrança do João" é pedido de cobrança, não de degrau.
        // "pode cobrar até 500 sem me perguntar" (UC-JUNICA-78) também: só vira degrau com valor e "sozinha".
        'cobrar_cliente'           => '/\bcobrancas\b|\bcada\s+cobranca\b|\bcobrar\s+(?:os\s+)?clientes\b|\bpode\s+cobrar\b/',
        'lembrar_orcamento'        => '/\borcamentos?\b/',
        'avisar_atraso_os'         => '/\b(os|ordens?\s+de\s+servico)\s+atrasad[ao]s?\b|\batraso\s+de\s+os\b|\b(?:da|das|de)\s+os\b/',
        'repor_estoque'            => '/\b(rascunhos?\s+de\s+compras?|compras?|repor\s+estoque|reposicao|estoque)\b/',
        'reativar_cliente'         => '/\breativar\b|\bclientes?\s+parados?\b|\breativacao\b/',
    ];

    public function __construct(
        private readonly ExecutorDeAcoes $executor,
        private readonly ChaveDeEnvio $chave,
        private readonly RegistroDeFontes $fontes,
    ) {}

    public static function tabela(): bool
    {
        return Schema::hasTable('forja_motor_degraus');
    }

    /**
     * Os tipos de tarefa que o motor conhece: as fontes do catálogo e os rótulos do relatório.
     * Tipo novo entra sozinho quando ganha fonte (por chave).
     *
     * @return list<string>
     */
    public function tipos(): array
    {
        $tipos = array_keys(RelatorioMensal::ROTULOS);
        foreach ($this->fontes->todas() as $fonte) {
            $tipos[] = $fonte->acaoTipo();
        }

        return array_values(array_unique($tipos));
    }

    public static function rotulo(string $acao): string
    {
        return RelatorioMensal::ROTULOS[$acao] ?? ucfirst(str_replace('_', ' ', $acao));
    }

    /** O degrau do tipo na empresa ("eu aprovo cada um" sem linha). */
    public function degrau(int $businessId, string $acao): string
    {
        return $this->linha($businessId, $acao)?->degrau ?? Degrau::CADA_UM;
    }

    public function linha(int $businessId, string $acao): ?Degrau
    {
        if ($businessId <= 0 || ! self::tabela()) {
            return null;
        }

        return Degrau::query()->where('business_id', $businessId)->where('acao', $acao)->first();
    }

    /**
     * O motor só faz sozinho o que ele sabe executar: ação com executor que é interna (rascunho de
     * compra) ou que está na lista de envio ao cliente. Ação sem executor (revisar, renovar...) é o
     * dono que faz: no máximo "aprovo em lote". O recado a fornecedor, funcionário ou parceiro
     * (onda B) também não: cada texto é único e só sai com o recibo do que o dono viu. Aprovar
     * pagamento nunca: só com o sim do dono naquele cartão.
     */
    public function podeFazerSozinho(string $acao): bool
    {
        $executavel = $this->executor->acao($acao);
        if ($executavel === null || $executavel instanceof AcaoAPessoa || $executavel instanceof AprovarPagamentoAcao || $executavel instanceof OrcamentoPelaConversaAcao) {
            return false;
        }

        return ! $executavel->chegaAoCliente() || $this->chave->acaoNaLista($acao);
    }

    /** "Faz e me avisa" deste tipo manda mensagem ao cliente: pede os limites da ADR 0498. */
    public function precisaDeLimites(string $acao): bool
    {
        $executavel = $this->executor->acao($acao);

        return $executavel !== null && $executavel->chegaAoCliente();
    }

    /** @return list<string> */
    public function permitidos(string $acao): array
    {
        if ($acao === AprovarPagamentoAcao::ACAO) {
            return [Degrau::CADA_UM]; // pagamento: um cartão por vez, nem lote (DecisaoDoDono::aprovarLote recusa)
        }

        return $this->podeFazerSozinho($acao) ? Degrau::ORDEM : [Degrau::CADA_UM, Degrau::LOTE];
    }

    /**
     * O dono muda o degrau de um tipo. É a ÚNICA forma de o degrau mudar (subir ou descer).
     * "Faz e me avisa" de ação ao cliente precisa dos limites (os de agora ou os já guardados).
     *
     * @throws \InvalidArgumentException tipo, degrau, origem ou limites inválidos
     * @throws \DomainException tabela ausente
     */
    public function mudar(int $businessId, string $acao, string $degrau, int $userId, string $origem, ?float $limiteValor = null, ?int $minTitulosPagos = null): Degrau
    {
        if ($businessId <= 0 || $userId <= 0) {
            throw new \InvalidArgumentException('Empresa e usuário são obrigatórios.');
        }
        if (! self::tabela()) {
            throw new \DomainException('Os degraus de confiança ainda não estão disponíveis nesta instalação.');
        }
        if (! in_array($origem, DegrauMudanca::ORIGENS, true)) {
            throw new \InvalidArgumentException('O degrau só muda pela sua mão: na tela ou na conversa.');
        }
        if (! in_array($acao, $this->tipos(), true)) {
            throw new \InvalidArgumentException('Tipo de tarefa desconhecido.');
        }
        if (! in_array($degrau, Degrau::ORDEM, true)) {
            throw new \InvalidArgumentException('Degrau inválido.');
        }
        if (! in_array($degrau, $this->permitidos($acao), true)) {
            throw new \InvalidArgumentException('O motor não faz este tipo sozinho: escolha "Eu aprovo cada um" ou "Aprovo em lote".');
        }

        $atual = $this->linha($businessId, $acao);
        $limite = $limiteValor ?? $atual?->limite_valor;
        $minimo = $minTitulosPagos ?? $atual?->min_titulos_pagos;
        if ($limiteValor !== null && ($limiteValor <= 0 || $limiteValor > RegraDeEnvioDoDono::LIMITE_MAXIMO)) {
            throw new \InvalidArgumentException('Diga o valor máximo por título (maior que zero).');
        }
        if ($minTitulosPagos !== null && $minTitulosPagos < RegraDeEnvioDoDono::minimoTitulosPagos()) {
            throw new \InvalidArgumentException(sprintf('O cliente precisa ter pelo menos %d títulos pagos.', RegraDeEnvioDoDono::minimoTitulosPagos()));
        }
        if ($degrau === Degrau::AVISA && $this->precisaDeLimites($acao) && ($limite === null || $minimo === null)) {
            throw new \InvalidArgumentException('Para o motor mandar sozinho, diga o valor máximo por título e quantos títulos pagos o cliente precisa ter, em "Mandar sem me perguntar".');
        }

        return DB::transaction(function () use ($businessId, $acao, $degrau, $userId, $origem, $limite, $minimo, $atual): Degrau {
            $de = $atual?->degrau ?? Degrau::CADA_UM;
            $campos = [
                'degrau'            => $degrau,
                'limite_valor'      => $limite !== null ? round((float) $limite, 2) : null,
                'min_titulos_pagos' => $minimo,
                'mudado_por'        => $userId,
            ];
            if ($de !== $degrau) {
                $campos['sugestao_dispensada_em'] = null; // degrau novo, conta nova para a sugestão
            }
            $linha = Degrau::query()->updateOrCreate(['business_id' => $businessId, 'acao' => $acao], $campos);
            if ($de !== $degrau) {
                DegrauMudanca::query()->create(['business_id' => $businessId, 'acao' => $acao, 'de' => $de, 'para' => $degrau, 'origem' => $origem, 'user_id' => $userId]);
            }
            Log::info('forja.motor.degrau.mudou', ['business_id' => $businessId, 'acao' => $acao, 'de' => $de, 'para' => $degrau, 'origem' => $origem, 'user_id' => $userId, 'limite_mudou' => (float) ($atual?->limite_valor ?? 0) !== (float) ($limite ?? 0)]);

            return $linha;
        });
    }

    /** "Agora não" para a sugestão de subir: some até juntar mais N aprovações. */
    public function dispensarSugestao(int $businessId, string $acao, int $userId): void
    {
        if ($businessId <= 0 || $userId <= 0 || ! self::tabela()) {
            throw new \InvalidArgumentException('Empresa e usuário são obrigatórios.');
        }
        if (! in_array($acao, $this->tipos(), true)) {
            throw new \InvalidArgumentException('Tipo de tarefa desconhecido.');
        }
        $atual = $this->linha($businessId, $acao);
        if ($atual === null) {
            Degrau::query()->create(['business_id' => $businessId, 'acao' => $acao, 'degrau' => Degrau::CADA_UM, 'sugestao_dispensada_em' => Carbon::now(), 'mudado_por' => $userId]);

            return;
        }
        Degrau::query()->where('business_id', $businessId)->whereKey($atual->id)->update(['sugestao_dispensada_em' => Carbon::now()]);
    }

    public static function aprovacoesParaSugerir(): int
    {
        return max(3, (int) config('projectmgmt.motor.degrau_sugestao_aprovacoes', 10));
    }

    /**
     * Sugere subir um degrau quando as últimas N decisões do dono neste tipo (depois da última
     * mudança de degrau e do último "agora não") foram todas aprovações dele, sem texto editado e
     * sem desfazer. Aprovação feita pelo próprio motor não conta. Nunca muda nada.
     *
     * @return array{acao: string, de: string, para: string, rotulo: string, aprovacoes: int, texto: string}|null
     */
    public function sugestao(int $businessId, string $acao): ?array
    {
        if ($businessId <= 0 || ! self::tabela()) {
            return null;
        }
        $linha = $this->linha($businessId, $acao);
        $atual = $linha?->degrau ?? Degrau::CADA_UM;
        $para = $this->proximo($acao, $atual);
        if ($para === null) {
            return null;
        }

        $desde = null;
        $mudanca = DegrauMudanca::query()->where('business_id', $businessId)->where('acao', $acao)->max('created_at');
        foreach ([$mudanca, $linha?->sugestao_dispensada_em] as $marco) {
            if ($marco !== null) {
                $c = Carbon::parse($marco);
                $desde = $desde === null || $c->greaterThan($desde) ? $c : $desde;
            }
        }

        $n = self::aprovacoesParaSugerir();
        $q = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('acao_tipo', $acao)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->whereIn('status', [Tarefa::APROVADA, Tarefa::RECUSADA])
            ->whereNotNull('decidida_em');
        if ($desde !== null) {
            $q->where('decidida_em', '>', $desde);
        }
        $decididas = $q->orderByDesc('decidida_em')->orderByDesc('id')->limit($n * 3)->get(['id', 'status', 'explicacao', 'aprovacao_id']);

        $doDono = [];
        foreach ($decididas as $t) {
            $e = (array) $t->explicacao;
            if (isset($e['aprovada_por_degrau']) || isset($e['aprovada_por_regra'])) {
                continue; // o motor aprovou: não diz nada da confiança do dono
            }
            $doDono[] = $t;
            if (count($doDono) === $n) {
                break;
            }
        }
        if (count($doDono) < $n) {
            return null;
        }
        $recibos = [];
        foreach ($doDono as $t) {
            if ($t->status !== Tarefa::APROVADA || (((array) $t->explicacao)['desfeitas'] ?? []) !== []) {
                return null;
            }
            if ($t->aprovacao_id !== null) {
                $recibos[] = (int) $t->aprovacao_id;
            }
        }
        if ($this->algumEditado($businessId, $recibos)) {
            return null;
        }

        return [
            'acao'       => $acao,
            'de'         => $atual,
            'para'       => $para,
            'rotulo'     => Degrau::ROTULOS[$para],
            'aprovacoes' => $n,
            'texto'      => sprintf('Você aprovou as últimas %d de "%s" sem mudar nada. Quer passar para "%s"?', $n, self::rotulo($acao), Degrau::ROTULOS[$para]),
        ];
    }

    /**
     * O que a tela mostra: um item por tipo com degrau guardado ou com cartão nos últimos 30 dias.
     *
     * @return list<array{acao: string, rotulo: string, degrau: string, rotulo_degrau: string, permitidos: list<string>, precisa_limites: bool, limite_valor: float|null, min_titulos_pagos: int|null, propostas: int, sugestao: array<string, mixed>|null}>
     */
    public function paraTela(int $businessId, ?CarbonImmutable $hoje = null): array
    {
        if ($businessId <= 0 || ! self::tabela()) {
            return [];
        }
        $hoje ??= CarbonImmutable::now('America/Sao_Paulo');
        $linhas = Degrau::query()->where('business_id', $businessId)->get()->keyBy('acao');
        $ativos = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->whereDate('ciclo_data', '>=', $hoje->subDays(30)->toDateString())
            ->distinct()
            ->pluck('acao_tipo')
            ->map(fn ($a): string => (string) $a)
            ->all();
        $abertas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->where('status', Tarefa::PROPOSTA)
            ->groupBy('acao_tipo')
            ->selectRaw('acao_tipo, COUNT(*) as total')
            ->pluck('total', 'acao_tipo');

        $saida = [];
        foreach ($this->tipos() as $acao) {
            $linha = $linhas->get($acao);
            if ($linha === null && ! in_array($acao, $ativos, true)) {
                continue;
            }
            $degrau = $linha?->degrau ?? Degrau::CADA_UM;
            $saida[] = [
                'acao'              => $acao,
                'rotulo'            => self::rotulo($acao),
                'degrau'            => $degrau,
                'rotulo_degrau'     => Degrau::ROTULOS[$degrau] ?? $degrau,
                'permitidos'        => $this->permitidos($acao),
                'precisa_limites'   => $this->precisaDeLimites($acao),
                'limite_valor'      => $linha?->limite_valor,
                'min_titulos_pagos' => $linha?->min_titulos_pagos,
                'propostas'         => (int) ($abertas[$acao] ?? 0),
                'sugestao'          => $this->sugestao($businessId, $acao),
            ];
        }

        return $saida;
    }

    /**
     * Os degraus "faz e me avisa" da empresa, para o motor aprovar sozinho.
     *
     * @return list<Degrau>
     */
    public function emFazEMeAvisa(int $businessId): array
    {
        if ($businessId <= 0 || ! self::tabela()) {
            return [];
        }

        return Degrau::query()
            ->where('business_id', $businessId)
            ->where('degrau', Degrau::AVISA)
            ->orderBy('id')
            ->get()
            ->all();
    }

    /**
     * Frase do dono na conversa que pede para mudar o degrau: "aprovo as cobranças em lote",
     * "faz os rascunhos de compra e me avisa", "quero aprovar cada orçamento". Null = não é pedido
     * de degrau. Texto já normalizado (ConversaComDono::normalizar).
     */
    public static function pedidoDeDegrau(string $textoNormalizado): ?string
    {
        if (preg_match('/\bpor\s*que\b|\bporque\b/', $textoNormalizado) === 1) {
            return null;
        }
        if (self::pedeLimite($textoNormalizado)) {
            return Degrau::AVISA;
        }
        if (preg_match('/\b(?:faz|faca|fazer|pode\s+fazer|pode\s+mandar|manda)\b.*\b(?:e|depois)\s+me\s+(?:avisa|avise|avisar|conta|conte)\b/', $textoNormalizado) === 1) {
            return Degrau::AVISA;
        }
        if (preg_match('/\b(?:aprovo|aprovar|aprova|aprove|vou\s+aprovar|quero\s+aprovar)\b.*\bem\s+lote\b|\bem\s+lote\b.*\b(?:aprovo|aprovar)\b/', $textoNormalizado) === 1) {
            return Degrau::LOTE;
        }
        if (preg_match('/\b(?:aprovo|aprovar|quero\s+aprovar|volta\s+a\s+aprovar|volte\s+a\s+me\s+perguntar|me\s+pergunta)\b.*\b(?:cada\s+uma?|uma\s+por\s+uma|um\s+por\s+um|cada\s+[a-z]+)\b/', $textoNormalizado) === 1) {
            return Degrau::CADA_UM;
        }

        return null;
    }

    /**
     * "Pode cobrar até 500 sem me perguntar" (UC-JUNICA-78): "pode" + o verbo, "até" + um valor e
     * "sozinha"/"sem me perguntar". Os três juntos, de propósito: "pode cobrar o João" é pedido de
     * cobrança, e "até 500" sem "sozinha" não diz que o dono abriu mão de aprovar. O valor escrito por
     * extenso ("até quinhentos") também entra aqui, para o motor pedir o número em vez de seguir adiante.
     */
    public static function pedeLimite(string $textoNormalizado): bool
    {
        return preg_match('/\bpode\s+(?:cobrar|mandar|enviar|fazer)\b/', $textoNormalizado) === 1
            && preg_match('/\bate\s+\S/', $textoNormalizado) === 1
            && preg_match('/\bsozinh[ao]s?\b|\bsem\s+(?:me\s+|te\s+)?(?:perguntar|pedir|consultar)\b/', $textoNormalizado) === 1;
    }

    /**
     * O valor máximo por título dito na frase ("até 500", "até R$ 1.500,00", "até 2 mil"), lido do
     * texto ORIGINAL: o normalizado troca ponto e vírgula por espaço. Separador de milhar é sempre
     * ponto seguido de 3 dígitos; vírgula (ou ponto com 1-2 dígitos) é a casa decimal. Qualquer outra
     * forma devolve null, e o motor pede o valor em vez de adivinhar (regra mestre de valor).
     */
    public static function valorDoLimite(string $textoOriginal): ?float
    {
        $t = Str::lower(Str::ascii($textoOriginal));
        if (preg_match('/\bate\s+(?:r\$\s*)?(\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?|\d+(?:[.,]\d{1,2})?)(?![\d.,]*\d)(\s*mil\b)?/', $t, $m) !== 1) {
            return null;
        }
        $numero = preg_match('/^\d{1,3}(?:\.\d{3})+(?:,\d{1,2})?$/', $m[1]) === 1
            ? str_replace(['.', ','], ['', '.'], $m[1])
            : str_replace(',', '.', $m[1]);
        $valor = (float) $numero * (($m[2] ?? '') !== '' ? 1000 : 1);

        return $valor > 0 ? round($valor, 2) : null;
    }

    /** "com 5 títulos pagos" na frase, ou null quando o dono não disse. */
    public static function titulosPagosDaFrase(string $textoNormalizado): ?int
    {
        return preg_match('/\b(\d{1,3})\s+titulos?\s+pag[oa]s?\b/', $textoNormalizado, $m) === 1 ? (int) $m[1] : null;
    }

    /** Frase que volta o tipo para "eu aprovo cada um" (o desfazer dito na conversa). */
    private const FRASE_DE_DESFAZER = [
        'cobrar_cliente'           => 'quero aprovar cada cobrança',
        'lembrar_antes_vencimento' => 'quero aprovar cada lembrete de vencimento',
        'lembrar_orcamento'        => 'quero aprovar cada orçamento',
        'repor_estoque'            => 'quero aprovar cada compra',
    ];

    private static function comoDesfazer(string $acao): string
    {
        $frase = self::FRASE_DE_DESFAZER[$acao] ?? null;

        return $frase === null
            ? 'Para desfazer, use "Quanto o motor faz sozinho" na tela Decisões do dia.'
            : 'Para desfazer, escreva "'.$frase.'" ou use "Quanto o motor faz sozinho" na tela Decisões do dia.';
    }

    /** O tipo de tarefa citado na frase, ou null quando não dá para saber qual. */
    public static function tipoDaFrase(string $textoNormalizado): ?string
    {
        $achados = [];
        foreach (self::PALAVRAS_DO_TIPO as $acao => $re) {
            if (preg_match($re, $textoNormalizado) === 1) {
                $achados[] = $acao;
            }
        }
        // "lembrete de vencimento" fala de cobrança, mas é outro tipo: o mais específico ganha.
        if (in_array('lembrar_antes_vencimento', $achados, true) || in_array('lembrar_titulo_grande', $achados, true)) {
            $achados = array_values(array_diff($achados, ['cobrar_cliente']));
        }

        return count($achados) === 1 ? $achados[0] : null;
    }

    /**
     * O dono pede o degrau pela conversa. Muda na hora quando dá ("aprovo em lote", "eu aprovo cada
     * um", e "faz e me avisa" de tipo interno ou de cobrança com os limites já guardados); quando
     * falta algo, explica o que falta sem mudar nada.
     *
     * @return array{0: string, 1: list<array{tipo: string, id: int|string}>}
     */
    public function pelaConversa(int $businessId, string $textoNormalizado, ?int $userId, ?string $textoOriginal = null): array
    {
        $degrau = self::pedidoDeDegrau($textoNormalizado);
        $acao = self::tipoDaFrase($textoNormalizado);
        if ($degrau === null || $acao === null || ! in_array($acao, $this->tipos(), true)) {
            return ['Diga o tipo e o degrau, por exemplo: "aprovo as cobranças em lote", "faz os rascunhos de compra e me avisa", "pode cobrar até 500 sem me perguntar" ou "quero aprovar cada orçamento".', []];
        }
        if ($userId === null || $userId <= 0) {
            return ['Só o dono muda o degrau, na tela do motor. Nada foi mudado.', []];
        }

        // "Pode cobrar até N sem me perguntar" (UC-JUNICA-78): o valor vira o limite por título de
        // "Mandar sem me perguntar" (ADR 0498), o mesmo que a tela grava. Só vale para o que manda
        // mensagem ao cliente: é só ali que o motor confere o valor antes de aprovar sozinho.
        $limite = null;
        $minimo = null;
        if (self::pedeLimite($textoNormalizado)) {
            if (! $this->precisaDeLimites($acao)) {
                return [sprintf('O limite de valor só vale para mensagem ao cliente, e "%s" não manda mensagem. Para o motor fazer sozinho, diga "faz e me avisa". Nada foi mudado.', self::rotulo($acao)), []];
            }
            $limite = self::valorDoLimite($textoOriginal ?? $textoNormalizado);
            if ($limite === null) {
                return ['Diga o valor máximo por título com números, por exemplo: "pode cobrar até 500 sem me perguntar". Nada foi mudado.', []];
            }
            $minimo = self::titulosPagosDaFrase($textoNormalizado)
                ?? $this->linha($businessId, $acao)?->min_titulos_pagos
                ?? RegraDeEnvioDoDono::minimoTitulosPagos();
        }

        try {
            $linha = $this->mudar($businessId, $acao, $degrau, $userId, DegrauMudanca::CONVERSA, $limite, $minimo);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return [$e->getMessage().' Nada foi mudado.', []];
        }
        if ($limite !== null) {
            $texto = sprintf(
                'Pronto: "%s" agora é "Faz e me avisa" até R$ %s por título, para cliente com pelo menos %d títulos pagos. '
                .'Com o envio ao cliente ligado, o motor manda sozinho o que couber nisso e conta para você na tela e no resumo da manhã. Acima desse valor, o cartão continua esperando você.',
                self::rotulo($acao),
                number_format((float) $linha->limite_valor, 2, ',', '.'),
                (int) $linha->min_titulos_pagos,
            );

            return [$texto."\n".self::comoDesfazer($acao), [['tipo' => 'degrau', 'id' => (int) $linha->id]]];
        }
        $texto = match ($degrau) {
            Degrau::AVISA => 'Pronto: "%s" agora é "Faz e me avisa". O motor aprova sozinho o que couber nas travas e conta para você na tela e no resumo da manhã.',
            Degrau::LOTE  => 'Pronto: "%s" agora é "Aprovo em lote". Os cartões desse tipo aparecem juntos na tela, com um botão só.',
            default       => 'Pronto: "%s" agora é "Eu aprovo cada um". Nada desse tipo sai sem você aprovar o cartão.',
        };
        $depois = $degrau === Degrau::CADA_UM
            ? 'Para mudar de novo, use "Quanto o motor faz sozinho" na tela Decisões do dia.'
            : self::comoDesfazer($acao);

        return [sprintf($texto, self::rotulo($acao))."\n".$depois, [['tipo' => 'degrau', 'id' => (int) $linha->id]]];
    }

    /** O degrau seguinte que o tipo aceita, ou null no topo. */
    private function proximo(string $acao, string $atual): ?string
    {
        $permitidos = $this->permitidos($acao);
        $pos = array_search($atual, Degrau::ORDEM, true);
        if ($pos === false) {
            return null;
        }
        foreach (array_slice(Degrau::ORDEM, (int) $pos + 1) as $d) {
            if (in_array($d, $permitidos, true)) {
                return $d;
            }
        }

        return null;
    }

    /** @param  list<int>  $recibos */
    private function algumEditado(int $businessId, array $recibos): bool
    {
        if ($recibos === [] || ! Schema::hasTable('jana_acao_aprovacoes')) {
            return false;
        }
        // SUPERADMIN: o motor roda sem sessão (comando, fila, link do celular); a empresa vem por
        // parâmetro e o filtro abaixo é obrigatório (ADR 0093).
        $linhas = AcaoAprovacao::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->whereIn('id', $recibos)
            ->pluck('contexto');
        foreach ($linhas as $contexto) {
            if (isset(ExecutorDeAcoes::json($contexto)['mensagem_aprovada'])) {
                return true;
            }
        }

        return false;
    }
}

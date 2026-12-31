<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Business;
use App\Util\OtelHelper;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * DreService — Demonstração de Resultado hierárquica gerencial.
 *
 * Read-only: agrega Titulo + fin_planos_conta.codigo em estrutura `linhas[]`
 * pronta pro Inertia render. Sem mutação financeira.
 *
 * Espelha o canon Cowork `TelaDRE` em
 * `prototipo-ui/cowork/Wagner/financeiro-telas-extras.jsx:340-483`.
 *
 * Decisões aplicadas (Wagner aprovou 2026-05-20 — memory/requisitos/Financeiro/
 * dre-visual-comparison.md):
 *  Q1: mapping declarativo PHP via DRE_TEMPLATE (prefixos `fin_planos_conta.codigo`)
 *  Q2: % RL = base Receita Líquida COM SINAL preservado
 *  Q3: Δ% vs mês anterior literal (não média 3m)
 *  Q4: a tela só oferece "mes"; `?periodo=trimestre|ano|12m` soma o período inteiro (2026-12-24)
 *  Q5: Resultado operacional SEMPRE highlight preto (zero OK)
 *  Q6: meta margem operacional 12% hardcode F1
 *  Q7: Top 3 categorias receita — mesma query do DRE (sem N+1)
 *
 * Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL): business_id 1º arg sempre.
 * Models usam BusinessScope global scope, mas forçamos `where business_id`
 * defensivo nas queries internas.
 */
class DreService
{
    /**
     * Meta margem operacional (% sobre Receita Líquida) — hardcode F1.
     * F2 vira config `business_settings.dre_margem_meta` (US-FIN-DRE-META).
     */
    private const MARGEM_META_PCT = 12.0;

    /**
     * Linha da despesa "Perdas com clientes" (decisão [W] 2026-12-18): vem das baixas `perda`, não
     * de um plano de contas. O de-para explícito (`dre_linha = despesas`) põe a linha em Despesas
     * operacionais sem depender de o negócio ter a conta no plano.
     */
    public const PERDAS_CODIGO = '5.9';

    public const PERDAS_NOME = 'Perdas com clientes';

    /**
     * Linha da dedução "Descontos concedidos" (decisão [W] 2026-12-22): vem das baixas `desconto`
     * (TituloBaixa::MEIO_DESCONTO), pelo mês da baixa, em (−) Deduções pelo de-para explícito
     * (`dre_linha = deducoes`), sem depender de o negócio ter a conta no plano.
     */
    public const DESCONTOS_CODIGO = '3.1.02.9';

    public const DESCONTOS_NOME = 'Descontos concedidos';

    /** Linhas sintéticas de juros, multa e desconto obtido (US-FIN-104), fora do plano de contas. */
    public const JUROS_CODIGO = 'juros-e-multa';

    /** Linha sintética do ICMS-ST cobrado na venda, que abate a receita bruta (ADR 0482 D9, US-FIN-110). */
    public const ICMS_ST_CODIGO = 'icms-st-cobrado';

    public const ICMS_ST_NOME = '(−) ICMS-ST cobrado do cliente';

    /**
     * Template DRE hierárquico canônico — espelha `TelaDRE` linha 340-359.
     *
     * Cada linha:
     *  - type: 'h' (header de seção) | 'i_group' (items expandidos por
     *          categoria/plano_conta) | 'subtotal'
     *  - label: texto exibido (só pra h/subtotal — i_group puxa do nome
     *           da categoria/plano_conta)
     *  - kind: 'rec' (receita) | 'ded' (dedução/custo/despesa) — só pra h
     *  - codigo_prefix: prefix LIKE em `fin_planos_conta.codigo` (h/i_group)
     *  - tipo: 'receita'|'despesa' filtra `fin_titulos.tipo` via plano_conta.tipo
     *  - sign: -1 inverte sinal do valor (deduções/custos/despesas vêm
     *          como SUM positivo no banco; aplicamos -1 pra render)
     *  - key: identifica subtotal pra `calc` referenciar
     *  - calc: fórmula simples (referencia @key anteriores)
     *  - highlight: bool — bg-stone-900 text-white (só Resultado operacional)
     *  - indent: número de níveis indentação visual (i_group)
     *
     * Mapping prefix → plano contas BR (PlanoContasBrSeeder):
     *  Receita bruta  → `3.1.01.001` Receita Bruta de Vendas + `3.1.01.002` Serviços
     *                   → tratado como prefix `3.1.01.` (matches todos itens de receita op.)
     *  Deduções       → `3.1.02.` (-Devoluções e Cancelamentos)
     *  Custos diretos → `4.` (CUSTO + CMV)
     *  Desp. operac.  → `5.` (DESPESA + filhas)
     *
     * Note: o canon visual JSX usa `1.1.`/`1.9.`/`2.1.`/`2.2.` (esquema didático
     * Cowork), mas o seeder real `PlanoContasBrSeeder` segue padrão BR:
     * 3=Receita, 4=Custo, 5=Despesa. Mantemos o seeder como fonte da verdade.
     */
    public const DRE_TEMPLATE = [
        [
            'type'          => 'h',
            'label'         => 'Receita operacional bruta',
            'kind'          => 'rec',
            'codigo_prefix' => '3.1.01.',
            'dre_linha'     => 'receita_bruta',
            'tipo'          => 'receita',
            'key'           => 'h_rec_bruta',
        ],
        [
            'type'          => 'i_group',
            'codigo_prefix' => '3.1.01.',
            'dre_linha'     => 'receita_bruta',
            'tipo'          => 'receita',
            'indent'        => 1,
        ],
        [
            'type'          => 'h',
            'label'         => '(−) Deduções',
            'kind'          => 'ded',
            'codigo_prefix' => '3.1.02.',
            'dre_linha'     => 'deducoes',
            'tipo'          => 'receita',
            'sign'          => -1,
            'key'           => 'h_deducoes',
        ],
        [
            'type'          => 'i_group',
            'codigo_prefix' => '3.1.02.',
            'dre_linha'     => 'deducoes',
            'tipo'          => 'receita',
            'sign'          => -1,
            'indent'        => 1,
        ],
        [
            'type' => 'subtotal',
            'label' => 'Receita líquida',
            'key'   => 'receita_liquida',
            'calc'  => '@h_rec_bruta + @h_deducoes',
        ],
        [
            'type'          => 'h',
            'label'         => '(−) Custos diretos',
            'kind'          => 'ded',
            'codigo_prefix' => '4.',
            'dre_linha'     => 'custos',
            'tipo'          => 'despesa',
            'sign'          => -1,
            'key'           => 'h_custos',
        ],
        [
            'type'          => 'i_group',
            'codigo_prefix' => '4.',
            'dre_linha'     => 'custos',
            'tipo'          => 'despesa',
            'sign'          => -1,
            'indent'        => 1,
        ],
        [
            'type' => 'subtotal',
            'label' => 'Lucro bruto',
            'key'   => 'lucro_bruto',
            'calc'  => '@receita_liquida + @h_custos',
        ],
        [
            'type'          => 'h',
            'label'         => '(−) Despesas operacionais',
            'kind'          => 'ded',
            'codigo_prefix' => '5.',
            'dre_linha'     => 'despesas',
            'tipo'          => 'despesa',
            'sign'          => -1,
            'key'           => 'h_despesas',
        ],
        [
            'type'          => 'i_group',
            'codigo_prefix' => '5.',
            'dre_linha'     => 'despesas',
            'tipo'          => 'despesa',
            'sign'          => -1,
            'indent'        => 1,
        ],
        [
            'type'      => 'subtotal',
            'label'     => 'Resultado operacional',
            'key'       => 'resultado_operacional',
            'calc'      => '@lucro_bruto + @h_despesas',
            'highlight' => true,
        ],
    ];

    /**
     * Monta DRE hierárquica.
     *
     * @param  int          $businessId   Tier 0 IRREVOGÁVEL (ADR 0093) — sempre via argumento
     * @param  string       $periodoTipo  'mes'|'trimestre'|'ano'|'12m', as mesmas janelas do balancete
     *                                    (resolverPeriodo); a comparação é com o período anterior de mesmo tamanho
     * @param  string|null  $anchorMes    formato 'YYYY-MM'. Default: now()->format('Y-m')
     * @param  bool|null    $semIcmsSt    null = a chave D9 da empresa; true/false só para a prévia do financeiro:aplicar-regra-d9
     *
     * @return array{
     *   meta: array{
     *     periodo_tipo: string,
     *     periodo_label: string,
     *     periodo_label_prev: string,
     *     anchor_mes: string,
     *     prev_mes: string,
     *     base_rl: float,
     *     business_name: string,
     *     business_id: int,
     *     aviso_sem_mapping: bool,
     *     fora_do_resultado: array{receber: float, pagar: float, qtd: int},
     *   },
     *   linhas: array,
     *   margem_operacional: array{atual_pct: float, meta_pct: float, prev_pct: float, delta_pp: float},
     *   top_categorias_receita: array<int, array{label: string, valor: float, pct: float}>,
     * }
     */
    public function montar(int $businessId, string $periodoTipo = 'mes', ?string $anchorMes = null, ?bool $semIcmsSt = null): array
    {
        return OtelHelper::spanBiz('financeiro.dre.montar', function () use ($businessId, $periodoTipo, $anchorMes, $semIcmsSt): array {
            return $this->montarInternal($businessId, $periodoTipo, $anchorMes, $semIcmsSt ?? RegrasDreDaEmpresa::ativa($businessId, 'd9'));
        }, [
            'business_id' => $businessId,
            'periodo_tipo' => $periodoTipo,
        ]);
    }

    /**
     * @return array{
     *   meta: array{periodo_tipo: string, periodo_label: string, periodo_label_prev: string, anchor_mes: string, prev_mes: string, base_rl: float, business_name: string, business_id: int, aviso_sem_mapping: bool, fora_do_resultado: array{receber: float, pagar: float, qtd: int}},
     *   linhas: array,
     *   margem_operacional: array{atual_pct: float, meta_pct: float, prev_pct: float, delta_pp: float},
     *   top_categorias_receita: array<int, array{label: string, valor: float, pct: float}>,
     * }
     */
    private function montarInternal(int $businessId, string $periodoTipo, ?string $anchorMes, bool $semIcmsSt): array
    {
        // ───────── 1) Resolver período (atual + anterior de mesmo tamanho) ─────────
        [$inicio, $fim, $periodoLabel] = $this->resolverPeriodo($periodoTipo, $anchorMes);
        $anchor = $this->resolverMeses($anchorMes)[0];
        $mesesAtual = $this->mesesEntre($inicio, $fim);
        $inicioPrev = $inicio->copy()->subMonthsNoOverflow(count($mesesAtual));
        $prev = $fim->copy()->startOfMonth()->subMonthsNoOverflow(count($mesesAtual));
        $mesesPrev = $this->mesesEntre($inicioPrev, $prev);
        $periodoLabelPrev = match ($periodoTipo) {
            'trimestre', '12m' => $this->mesLabelPtBr($inicioPrev).' a '.$this->mesLabelPtBr($prev),
            'ano' => 'Ano '.$prev->format('Y'),
            default => $this->mesLabelPtBr($prev),
        };
        $meses = array_merge($mesesPrev, $mesesAtual);

        // ───────── 2) Carregar todos os Titulo do período agrupados ─────────
        // 1 query: GROUP BY (competencia_mes, plano_conta_id). Cobre atual + prev.
        // LEFT JOIN fin_planos_conta pra ter codigo + nome. Filtra business_id
        // defensivo (defesa em profundidade; BusinessScope já filtra).
        $rows = Titulo::query()
            ->leftJoin('fin_planos_conta', 'fin_titulos.plano_conta_id', '=', 'fin_planos_conta.id')
            ->where('fin_titulos.business_id', $businessId)
            ->whereIn('fin_titulos.competencia_mes', $meses)
            ->where('fin_titulos.status', '!=', 'cancelado')
            ->where(fn ($q) => $this->semParcelaDeAgrupamento($q, 'fin_titulos.origem_chave'))
            ->select(
                'fin_titulos.competencia_mes AS competencia_mes',
                'fin_titulos.tipo AS titulo_tipo',
                'fin_titulos.plano_conta_id AS plano_conta_id',
                'fin_planos_conta.codigo AS plano_codigo',
                'fin_planos_conta.nome AS plano_nome',
                'fin_planos_conta.tipo AS plano_tipo',
                'fin_planos_conta.dre_linha AS plano_dre_linha',
                DB::raw('SUM(fin_titulos.valor_total) AS total'),
                DB::raw('COUNT(*) AS qtd'),
            )
            ->groupBy(
                'fin_titulos.competencia_mes',
                'fin_titulos.tipo',
                'fin_titulos.plano_conta_id',
                'fin_planos_conta.codigo',
                'fin_planos_conta.nome',
                'fin_planos_conta.tipo',
                'fin_planos_conta.dre_linha',
            )
            ->get();

        // ───────── 4) Detectar mapping ─────────
        // Se nenhum titulo tem plano_codigo OU nenhum codigo bate com prefixos
        // do DRE_TEMPLATE, ligamos aviso_sem_mapping (frontend mostra banner).
        // Lido só dos títulos: a linha de perdas (abaixo) é sintética e não diz nada do plano.
        $avisoSemMapping = $this->detectarSemMapping($rows);
        $foraDoResultado = $this->foraDoResultado($rows->whereIn('competencia_mes', $mesesAtual), $rows->whereIn('competencia_mes', $mesesPrev));

        // ───────── 4.5) Perdas com clientes (baixas `perda`, pelo mês da baixa) ─────────
        $rows = $rows->toBase()->concat($this->perdasComClientes($businessId, $meses));

        // ───────── 4.6) Descontos concedidos (baixas `desconto`, pelo mês da baixa) ─────────
        $rows = $rows->concat($this->linhaPorMeioDeBaixa($businessId, $meses, TituloBaixa::MEIO_DESCONTO, [
            'plano_codigo' => self::DESCONTOS_CODIGO, 'plano_nome' => self::DESCONTOS_NOME,
            'plano_tipo' => 'receita', 'plano_dre_linha' => 'deducoes',
        ]));

        // ───────── 4.7) Juros e multa da baixa, na empresa que ligou a função (US-FIN-104) ─────────
        if (app(\Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::class)->ligado($businessId, 'juros_no_resultado')) {
            $rows = $rows->concat($this->acrescimosDasBaixas($businessId, $meses));
        }

        // ───────── 4.75) ICMS-ST cobrado na venda não é receita; ligado por padrão, a empresa pode desligar (ADR 0482 D9, ADR 0513) ─────────
        if ($semIcmsSt) {
            $rows = $rows->concat($this->icmsStNaReceita($businessId, $meses));
        }

        // ───────── 4.8) Linhas de outras áreas (US-FIN-105): vazio quando a função delas está desligada ─────────
        foreach (app()->tagged(\App\Contracts\Financeiro\LinhasDoResultado::TAG) as $fonte) {
            $rows = $rows->concat(collect($fonte->doPeriodo($businessId, $meses))->map(fn (array $l) => (object) ['competencia_mes' => $l['mes'], 'titulo_tipo' => 'pagar', 'plano_conta_id' => null,
                'plano_codigo' => null, 'plano_nome' => $l['nome'], 'plano_tipo' => 'despesa', 'plano_dre_linha' => $l['linha'], 'total' => $l['centavos'] / 100]));
        }

        // ───────── 3) Particionar por período ─────────
        $rowsAtual = $rows->whereIn('competencia_mes', $mesesAtual);
        $rowsPrev = $rows->whereIn('competencia_mes', $mesesPrev);

        // ───────── 5) Materializar linhas ─────────
        [$linhas, $headerTotais] = $this->materializarLinhas($rowsAtual, $rowsPrev);
        // Depois do resultado e fora da soma: o que a DRE não soube onde pôr aparece, em vez de sumir.
        $linhas = array_merge($linhas, $foraDoResultado['linhas']);

        // ───────── 6) Receita líquida (base RL) ─────────
        $baseRL = (float) ($headerTotais['receita_liquida']['atual'] ?? 0.0);
        $baseRLPrev = (float) ($headerTotais['receita_liquida']['prev'] ?? 0.0);

        // ───────── 6.5) Enriquecer linhas com pct_rl + delta_pct ─────────
        // Hotfix 2026-05-20: frontend (Pages/Financeiro/Dre/Index.tsx) acessa
        // `l.pct_rl.toFixed(1)` e `l.delta_pct.toFixed(0)` em CADA linha.
        // `materializarLinhas()` só popula `v` + `prev` — sem isso, prod gera
        // "TypeError: can't access property 'toFixed', t.pct_rl is undefined".
        // Q2 (aprovada Wagner 2026-05-20): % RL com sinal preservado do numerador,
        // base = Receita Líquida (subtotal). Q3: Δ% vs mês anterior literal.
        //
        // Hotfix 2026-05-20 #2: variáveis locais com nome distinto pra NÃO
        // shadow `$prev` (Carbon do escopo `montarInternal()`) e `$v` (caso
        // seja usado depois). O bug "mesLabelPtBr float given" vinha de
        // `$prev` ter sido sobrescrita pelo último iteration deste loop.
        foreach ($linhas as &$linhaRef) {
            $linhaV = (float) ($linhaRef['v'] ?? 0.0);
            $linhaRef['pct_rl'] = $baseRL != 0.0 ? round(($linhaV / $baseRL) * 100.0, 2) : 0.0;
            $linhaRef['delta_pct'] = round(self::variacaoPct($linhaRef) ?? 0.0, 2);
        }
        unset($linhaRef);

        // ───────── 7) Margem operacional ─────────
        $resOpAtual = (float) ($headerTotais['resultado_operacional']['atual'] ?? 0.0);
        $resOpPrev = (float) ($headerTotais['resultado_operacional']['prev'] ?? 0.0);

        $margemAtual = $baseRL > 0.0 ? round(($resOpAtual / $baseRL) * 100.0, 2) : 0.0;
        $margemPrev = $baseRLPrev > 0.0 ? round(($resOpPrev / $baseRLPrev) * 100.0, 2) : 0.0;

        $margemOperacional = [
            'atual_pct' => $margemAtual,
            'meta_pct'  => self::MARGEM_META_PCT,
            'prev_pct'  => $margemPrev,
            'delta_pp'  => round($margemAtual - $margemPrev, 2),
        ];

        // ───────── 8) Top 3 categorias receita ─────────
        // Reaproveita rowsAtual já carregadas. Top 3 da seção "Receita
        // operacional bruta" (codigo prefix `3.1.01.`) por valor desc.
        $topCategorias = $this->topCategoriasReceita($rowsAtual, $baseRL);

        // ───────── 9) Meta ─────────
        $businessName = (string) ($this->resolverBusinessName($businessId) ?? '');

        return [
            'meta'                   => [
                'periodo_tipo'        => $periodoTipo,
                'periodo_label'       => $periodoLabel,
                'periodo_label_prev'  => $periodoLabelPrev,
                'anchor_mes'          => $anchor->format('Y-m'),
                'prev_mes'            => $prev->format('Y-m'),
                'base_rl'             => $baseRL,
                'business_name'       => $businessName,
                'business_id'         => $businessId,
                'aviso_sem_mapping'   => $avisoSemMapping,
                'fora_do_resultado'   => $foraDoResultado['resumo'],
            ],
            'linhas'                 => $linhas,
            'margem_operacional'     => $margemOperacional,
            'top_categorias_receita' => $topCategorias,
        ];
    }

    /**
     * Despesa "Perdas com clientes" dos meses pedidos: soma das baixas `perda` (TituloBaixa::MEIO_PERDA)
     * pelo mês de `data_baixa`, no formato das rows da DRE. A receita do título continua na
     * competência dele (o título fica quitado, não cancelado); a perda entra como despesa no mês em
     * que foi reconhecida. Fora: a linha de estorno, a baixa que foi estornada e título apagado.
     *
     * Multi-tenant Tier 0: business_id explícito na baixa, no título e no estorno.
     *
     * @param  list<string>  $meses  'YYYY-MM'
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function perdasComClientes(int $businessId, array $meses): \Illuminate\Support\Collection
    {
        return $this->linhaPorMeioDeBaixa($businessId, $meses, TituloBaixa::MEIO_PERDA, [
            'plano_codigo' => self::PERDAS_CODIGO, 'plano_nome' => self::PERDAS_NOME,
            'plano_tipo' => 'despesa', 'plano_dre_linha' => 'despesas',
        ]);
    }

    /**
     * Rows sintéticas da DRE para um meio de baixa sem dinheiro (perda, desconto concedido): soma das
     * baixas daquele meio pelo mês de `data_baixa`. Fora: a linha de estorno, a baixa que foi
     * estornada e título apagado. Multi-tenant Tier 0: business_id na baixa, no título e no estorno.
     *
     * @param  list<string>  $meses  'YYYY-MM'
     * @param  array{plano_codigo: string, plano_nome: string, plano_tipo: string, plano_dre_linha: string}  $linha
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function linhaPorMeioDeBaixa(int $businessId, array $meses, string $meio, array $linha): \Illuminate\Support\Collection
    {
        if ($meses === []) {
            return collect();
        }
        sort($meses);
        $inicio = $meses[0].'-01';
        $fim = Carbon::parse(end($meses).'-01')->endOfMonth()->toDateString();

        // Soma por mês em PHP (sem DATE_FORMAT): a mesma consulta roda em MySQL e SQLite.
        $porMes = [];
        DB::table('fin_titulo_baixas as b')
            ->join('fin_titulos as t', function ($j) use ($businessId) {
                $j->on('t.id', '=', 'b.titulo_id')->where('t.business_id', '=', $businessId);
            })
            ->where('b.business_id', $businessId)
            ->where('b.meio_pagamento', $meio)
            ->whereNull('b.estorno_de_id')
            ->whereNotExists(function ($q) use ($businessId) {
                $q->select(DB::raw(1))->from('fin_titulo_baixas as e')
                  ->whereColumn('e.estorno_de_id', 'b.id')->where('e.business_id', $businessId);
            })
            ->whereNull('t.deleted_at')
            ->whereBetween('b.data_baixa', [$inicio, $fim])
            ->get(['b.data_baixa', 'b.valor_baixa'])
            ->each(function ($b) use (&$porMes, $meses) {
                $mes = substr((string) $b->data_baixa, 0, 7);
                if (in_array($mes, $meses, true)) {
                    $porMes[$mes] = ($porMes[$mes] ?? 0.0) + (float) $b->valor_baixa;
                }
            });

        /** @var list<object> $linhas */
        $linhas = [];
        foreach ($porMes as $mes => $total) {
            $linhas[] = (object) ([
                'competencia_mes' => (string) $mes,
                'titulo_tipo'     => 'receber',
                'plano_conta_id'  => null,
            ] + $linha + ['total' => round($total, 2)]);
        }

        return collect($linhas);
    }

    /**
     * US-FIN-104: juros e multa das baixas, pelo mês de `data_baixa`: o pago é despesa e o recebido abate as despesas. O
     * desconto dado é dedução da receita, como o da baixa por desconto. Fora: estorno e o que foi estornado.
     *
     * @param  list<string>  $meses  'YYYY-MM'
     * @return \Illuminate\Support\Collection<int, object>
     */
    private function acrescimosDasBaixas(int $businessId, array $meses): \Illuminate\Support\Collection
    {
        if ($meses === []) {
            return collect();
        }
        sort($meses);
        /** @var array<string, object> $linhas */
        $linhas = [];
        $somas = [];
        TituloBaixa::semEstornadas(DB::table('fin_titulo_baixas'))
            ->join('fin_titulos as t', fn ($j) => $j->on('t.id', '=', 'fin_titulo_baixas.titulo_id')->where('t.business_id', '=', $businessId))
            ->where('fin_titulo_baixas.business_id', $businessId)->whereNull('t.deleted_at')->where('t.status', '!=', 'cancelado')
            ->whereBetween('fin_titulo_baixas.data_baixa', [$meses[0].'-01', Carbon::parse(end($meses).'-01')->endOfMonth()->toDateString()])
            ->where(fn ($q) => $q->where('fin_titulo_baixas.juros', '!=', 0)->orWhere('fin_titulo_baixas.multa', '!=', 0)->orWhere('fin_titulo_baixas.desconto', '!=', 0))
            ->get(['fin_titulo_baixas.data_baixa', 'fin_titulo_baixas.juros', 'fin_titulo_baixas.multa', 'fin_titulo_baixas.desconto', 't.tipo'])
            ->each(function ($b) use (&$linhas, &$somas, $meses): void {
                $mes = substr((string) $b->data_baixa, 0, 7);
                if (! in_array($mes, $meses, true)) {
                    return;
                }
                // Lei 6.404, art. 187: despesa financeira deduzida da receita financeira, na mesma linha.
                [$entra, $sai] = [(float) $b->juros + (float) $b->multa, (float) $b->desconto];
                foreach ($b->tipo === 'receber'
                    ? [[self::JUROS_CODIGO, 'Juros e multa recebidos', 'despesas', -$entra], [self::DESCONTOS_CODIGO, self::DESCONTOS_NOME, 'deducoes', $sai]]
                    : [[self::JUROS_CODIGO, 'Juros e multa pagos', 'despesas', $entra], [self::JUROS_CODIGO, 'Descontos obtidos', 'despesas', -$sai]] as [$codigo, $nome, $linha, $valor]) {
                    if (abs($valor) < 0.005) {
                        continue;
                    }
                    $somas["{$mes}|{$nome}"] = round(($somas["{$mes}|{$nome}"] ?? 0.0) + $valor, 2);
                    $linhas["{$mes}|{$nome}"] = (object) ['competencia_mes' => $mes, 'titulo_tipo' => $b->tipo, 'plano_conta_id' => null, 'plano_codigo' => $codigo,
                        'plano_nome' => $nome, 'plano_tipo' => $linha === 'deducoes' ? 'receita' : 'despesa', 'plano_dre_linha' => $linha, 'total' => $somas["{$mes}|{$nome}"]];
                }
            });

        return collect(array_values($linhas));
    }

    /**
     * US-FIN-110 (ADR 0482 D9): o ICMS-ST das vendas que estão na receita bruta, com sinal negativo, por mês. O título
     * continua cheio, porque o cliente paga o ST; só a DRE deixa de contá-lo como receita (CPC 47, valor de terceiros).
     *
     * Uma vez por venda, pelo título principal (`parcela_numero` nulo): as parcelas e as baixas em partes têm a mesma
     * competência e a soma dos títulos vivos é o total da venda (TituloAutoService::aplicarPlanoDeParcelas), então não há
     * rateio nem arredondamento. Fora: título cancelado ou apagado e conta que não cai em receita bruta. A receita da
     * venda paga no caixa com a D2 desligada vem do fechamento de caixa, sem ligação com a venda: não é alcançada aqui.
     *
     * Multi-tenant Tier 0: business_id no título, na venda e no plano.
     *
     * @param  list<string>  $meses  'YYYY-MM'
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function icmsStNaReceita(int $businessId, array $meses): \Illuminate\Support\Collection
    {
        if ($meses === [] || ! Schema::hasColumn('transactions', 'icms_st_valor')) {
            return collect();
        }
        /** @var array<string, int> $porMes */
        $porMes = [];
        DB::table('fin_titulos as t')
            ->join('transactions as tx', fn ($j) => $j->on('tx.id', '=', 't.origem_id')->where('tx.business_id', '=', $businessId))
            ->leftJoin('fin_planos_conta as p', fn ($j) => $j->on('p.id', '=', 't.plano_conta_id')->where('p.business_id', '=', $businessId))
            ->where('t.business_id', $businessId)->where('t.origem', 'venda')->where('t.tipo', 'receber')->whereNull('t.parcela_numero')
            ->whereIn('t.competencia_mes', $meses)->where('t.status', '!=', 'cancelado')->whereNull('t.deleted_at')
            ->where('tx.type', 'sell')->where('tx.icms_st_valor', '>', 0)
            ->get(['t.competencia_mes', 't.tipo as titulo_tipo', 'tx.icms_st_valor', 'p.codigo as plano_codigo', 'p.tipo as plano_tipo', 'p.dre_linha as plano_dre_linha'])
            ->each(function (object $r) use (&$porMes): void {
                if ($this->rowPertenceALinha($r, '3.1.01.', 'receita', 'receita_bruta')) {
                    $porMes[$r->competencia_mes] = ($porMes[$r->competencia_mes] ?? 0) + (int) round((float) $r->icms_st_valor * 100);
                }
            });

        /** @var list<object> $linhas */
        $linhas = [];
        foreach ($porMes as $mes => $centavos) {
            $linhas[] = (object) [
                'competencia_mes' => (string) $mes, 'titulo_tipo' => 'receber', 'plano_conta_id' => null, 'plano_codigo' => self::ICMS_ST_CODIGO,
                'plano_nome' => self::ICMS_ST_NOME, 'plano_tipo' => 'receita', 'plano_dre_linha' => 'receita_bruta', 'total' => -$centavos / 100,
            ];
        }

        return collect($linhas);
    }

    /**
     * A parcela nova de um agrupamento (`origem_chave = agrupamento:{id}`) não é receita nem despesa:
     * ela só junta, num título só, valores que já estão nas parcelas de origem (a venda já contou como
     * receita; a devolução, como dedução). Contá-la de novo dobrava a receita (Devolução onda 4,
     * 2026-12-09). Mesma base no DRE, no balancete e no movimento do mês.
     */
    private function semParcelaDeAgrupamento($q, string $coluna)
    {
        return $q->whereNull($coluna)->orWhere($coluna, 'not like', AgrupamentoDeTitulos::PREFIXO_CHAVE.'%');
    }

    /**
     * Resolve mês âncora + mês anterior.
     *
     * @return array{0: Carbon, 1: Carbon}
     */
    private function resolverMeses(?string $anchorMes): array
    {
        if ($anchorMes && preg_match('/^\d{4}-\d{2}$/', $anchorMes)) {
            try {
                $anchor = Carbon::createFromFormat('!Y-m', $anchorMes)->startOfMonth();
            } catch (\Throwable $e) {
                $anchor = Carbon::now()->startOfMonth();
            }
        } else {
            $anchor = Carbon::now()->startOfMonth();
        }

        $prev = $anchor->copy()->subMonthNoOverflow();

        return [$anchor, $prev];
    }

    /**
     * Detecta se o business tem mapping hierárquico nos planos de conta.
     * Verdadeiro = não há nenhum titulo apontando pra plano_conta com codigo
     * que dê match em prefix do template.
     */
    private function detectarSemMapping(\Illuminate\Support\Collection $rows): bool
    {
        if ($rows->isEmpty()) {
            return false; // sem dados ainda; não é "sem mapping", é "sem movimento"
        }

        $prefixes = [];
        foreach (self::DRE_TEMPLATE as $line) {
            if (! empty($line['codigo_prefix'])) {
                $prefixes[$line['codigo_prefix']] = true;
            }
        }

        foreach ($rows as $r) {
            // De-para explícito conta como mapeado (inclusive `fora`: foi decidido).
            if (($r->plano_dre_linha ?? null) !== null && $r->plano_dre_linha !== '') {
                return false;
            }
            $codigo = (string) ($r->plano_codigo ?? '');
            if ($codigo === '') {
                continue;
            }
            foreach (array_keys($prefixes) as $prefix) {
                if (str_starts_with($codigo, $prefix)) {
                    return false; // achou pelo menos 1 match
                }
            }
        }

        return true; // tem titulos mas nenhum bate com prefixos
    }

    /**
     * Títulos do período que não caem em nenhuma linha da DRE: sem conta do plano, ou com uma conta que a
     * DRE não reconhece (o balanço, por exemplo). A conta marcada `fora` no de-para não entra: foi decisão.
     *
     * @return array{resumo: array{receber: float, pagar: float, qtd: int}, linhas: list<array{type: string, label: string, v: float, prev: float, indent: int}>}
     */
    private function foraDoResultado(\Illuminate\Support\Collection $rowsAtual, \Illuminate\Support\Collection $rowsPrev): array
    {
        $grupos = array_filter(self::DRE_TEMPLATE, fn (array $l) => $l['type'] === 'h');
        $soma = function (\Illuminate\Support\Collection $rows, string $tipo) use ($grupos): array {
            $total = 0.0;
            $qtd = 0;
            foreach ($rows as $r) {
                if ($r->titulo_tipo !== $tipo || ($r->plano_dre_linha ?? '') !== '') {
                    continue;
                }
                foreach ($grupos as $g) {
                    if ($this->rowPertenceALinha($r, $g['codigo_prefix'], $g['tipo'], $g['dre_linha'])) {
                        continue 2;
                    }
                }
                $total += (float) $r->total;
                $qtd += (int) $r->qtd;
            }

            return [round($total, 2), $qtd];
        };

        $resumo = ['receber' => 0.0, 'pagar' => 0.0, 'qtd' => 0];
        $linhas = [];
        foreach (['receber' => ['a receber', 1], 'pagar' => ['a pagar', -1]] as $tipo => [$rotulo, $sinal]) {
            [$total, $qtd] = $soma($rowsAtual, $tipo);
            if ($qtd === 0) {
                continue;
            }
            $resumo[$tipo] = $total;
            $resumo['qtd'] += $qtd;
            $linhas[] = [
                'type'   => 'i',
                'label'  => "Sem classificação, fora do resultado: {$qtd} ".($qtd === 1 ? 'lançamento ' : 'lançamentos ').$rotulo,
                'v'      => round($total * $sinal, 2),
                'prev'   => round($soma($rowsPrev, $tipo)[0] * $sinal, 2),
                'indent' => 0,
                'reduz'  => $sinal < 0,
            ];
        }

        return ['resumo' => $resumo, 'linhas' => $linhas];
    }

    /**
     * Os lançamentos que formam uma linha do resultado no mês, pela mesma regra da tela (rowPertenceALinha), com o sinal
     * dela. Perda, desconto, juros e linhas de outras áreas não são títulos: entram pelo total, como na tela (US-FIN-105).
     *
     * @return list<array{data: string|null, numero: string, pessoa: string, conta: string, centavos: int}>
     */
    public function lancamentosDaLinha(int $businessId, string $mes, string $dreLinha, ?int $planoContaId = null): array
    {
        $tpl = collect(self::DRE_TEMPLATE)->firstWhere(fn (array $t) => $t['type'] === 'h' && $t['dre_linha'] === $dreLinha);
        if ($tpl === null) {
            return [];
        }
        $sinal = (int) ($tpl['sign'] ?? 1);
        $itens = [];
        $titulos = [];
        DB::table('fin_titulos as t')->leftJoin('fin_planos_conta as p', 'p.id', '=', 't.plano_conta_id')
            ->where('t.business_id', $businessId)->where('t.competencia_mes', $mes)->where('t.status', '!=', 'cancelado')->whereNull('t.deleted_at')
            ->where(fn ($q) => $this->semParcelaDeAgrupamento($q, 't.origem_chave'))
            ->when($planoContaId !== null, fn ($q) => $q->where('t.plano_conta_id', $planoContaId))
            ->orderBy('t.emissao')->orderBy('t.id')
            ->get(['t.emissao', 't.numero', 't.cliente_descricao', 't.valor_total', 't.tipo as titulo_tipo', 'p.codigo as plano_codigo', 'p.nome as plano_nome', 'p.tipo as plano_tipo', 'p.dre_linha as plano_dre_linha'])
            ->each(function (object $r) use (&$itens, &$titulos, $tpl, $sinal): void {
                if (! $this->rowPertenceALinha($r, $tpl['codigo_prefix'], $tpl['tipo'], $tpl['dre_linha'])) {
                    return;
                }
                $centavos = (int) round((float) $r->valor_total * 100) * $sinal;
                $conta = (string) ($r->plano_nome ?? '(sem categoria)');
                $titulos[$conta] = ($titulos[$conta] ?? 0) + $centavos;
                $itens[] = ['data' => (string) $r->emissao, 'numero' => (string) $r->numero, 'pessoa' => (string) $r->cliente_descricao, 'conta' => $conta, 'centavos' => $centavos];
            });
        if ($planoContaId !== null) {
            return $itens;
        }
        $naSecao = false;
        foreach ($this->montar($businessId, 'mes', $mes)['linhas'] as $l) {
            if (($l['type'] ?? '') !== 'i') {
                $naSecao = $l['label'] === $tpl['label'];
            } elseif ($naSecao && ($sobra = (int) round($l['v'] * 100) - ($titulos[(string) $l['label']] ?? 0)) !== 0 && ! isset($titulos[(string) $l['label']])) {
                $itens[] = ['data' => null, 'numero' => 'Total do mês', 'pessoa' => '', 'conta' => (string) $l['label'], 'centavos' => $sobra];
            }
        }

        return $itens;
    }

    /** O total de uma conta do plano no mês, em centavos, como a tela soma (US-FIN-105). */
    public function totalDoPlano(int $businessId, string $mes, int $planoContaId): int
    {
        return (int) round((float) DB::table('fin_titulos')->where('business_id', $businessId)->where('competencia_mes', $mes)->where('status', '!=', 'cancelado')->whereNull('deleted_at')
            ->where(fn ($q) => $this->semParcelaDeAgrupamento($q, 'origem_chave'))->where('plano_conta_id', $planoContaId)->sum('valor_total') * 100);
    }

    /**
     * Resultado operacional de um conjunto de títulos agrupados, pela MESMA regra da tela (DRE_TEMPLATE +
     * rowPertenceALinha). Existe para a simulação da ADR 0482 (D-G6), que monta os títulos de cada cenário
     * e precisa da conta da DRE sem copiá-la. Cada item: plano_codigo, plano_nome, plano_tipo,
     * plano_dre_linha, titulo_tipo e total. Só calcula; não lê nem grava nada.
     */
    public function resultadoOperacionalDe(\Illuminate\Support\Collection $rows): float
    {
        [, $totais] = $this->materializarLinhas($rows, collect());

        return round((float) ($totais['resultado_operacional']['atual'] ?? 0.0), 2);
    }

    /**
     * Em que linha da DRE esta conta do plano cai, pela MESMA regra da tela; null = fora do resultado. Existe para a
     * conferência da DRE (US-FIN-109) não copiar a regra. Lê plano_codigo, plano_tipo, plano_dre_linha e titulo_tipo.
     */
    public function linhaDaConta(object $row): ?string
    {
        foreach (self::DRE_TEMPLATE as $l) {
            if ($l['type'] === 'i_group' && $this->rowPertenceALinha($row, $l['codigo_prefix'], $l['tipo'], $l['dre_linha'])) {
                return $l['dre_linha'];
            }
        }

        return null;
    }

    /**
     * Variação da linha sobre o período anterior, em %, sem arredondar; null = sem base de comparação.
     * Dedução, custo e despesa são negativos na DRE, mas a variação fala do gasto: de 10.000 para 13.000 é +30%
     * (UC-DRE-14). Se foi bom ou ruim, quem diz é a cor. É a única conta da variação: tela, PDF, Excel e CSV leem daqui.
     *
     * @param  array<string, mixed>  $linha
     */
    public static function variacaoPct(array $linha): ?float
    {
        $v = (float) ($linha['v'] ?? 0.0);
        $prev = (float) ($linha['prev'] ?? 0.0);
        if ($prev == 0.0) {
            return null;
        }
        // O ICMS-ST do cliente mora dentro da receita bruta e também é negativo: item que reduz nos dois períodos.
        $reduz = ($linha['reduz'] ?? false) || (($linha['type'] ?? '') === 'i' && $v <= 0.0 && $prev < 0.0);

        return (($reduz ? $prev - $v : $v - $prev) / abs($prev)) * 100.0;
    }

    /**
     * Materializa o array `linhas[]` percorrendo DRE_TEMPLATE + agregando rows.
     *
     * Retorna [linhas, headerTotais] onde headerTotais é mapa key=>['atual'=>x,'prev'=>y]
     * usado pelo `calc` dos subtotais.
     *
     * @return array{0: array, 1: array<string, array{atual: float, prev: float}>}
     */
    private function materializarLinhas(\Illuminate\Support\Collection $rowsAtual, \Illuminate\Support\Collection $rowsPrev): array
    {
        $linhas = [];
        $totaisPorKey = [];

        foreach (self::DRE_TEMPLATE as $tpl) {
            $type = $tpl['type'];

            if ($type === 'h') {
                $sign = (int) ($tpl['sign'] ?? 1);
                $valAtual = $this->somarPorPrefix($rowsAtual, $tpl['codigo_prefix'], $tpl['tipo'], $tpl['dre_linha']) * $sign;
                $valPrev = $this->somarPorPrefix($rowsPrev, $tpl['codigo_prefix'], $tpl['tipo'], $tpl['dre_linha']) * $sign;

                $linhas[] = [
                    'type'  => 'h',
                    'label' => $tpl['label'],
                    'kind'  => $tpl['kind'] ?? 'rec',
                    'v'     => round($valAtual, 2),
                    'prev'  => round($valPrev, 2),
                    'reduz' => $sign < 0,
                ];

                if (! empty($tpl['key'])) {
                    $totaisPorKey[$tpl['key']] = ['atual' => $valAtual, 'prev' => $valPrev];
                }
            } elseif ($type === 'i_group') {
                $sign = (int) ($tpl['sign'] ?? 1);
                $indent = (int) ($tpl['indent'] ?? 1);
                $items = $this->itemsPorPrefix($rowsAtual, $rowsPrev, $tpl['codigo_prefix'], $tpl['tipo'], $sign, $tpl['dre_linha']);

                foreach ($items as $it) {
                    $linhas[] = [
                        'type'   => 'i',
                        'label'  => $it['label'],
                        'v'      => round($it['v'], 2),
                        'prev'   => round($it['prev'], 2),
                        'indent' => $indent,
                        'reduz'  => $sign < 0,
                    ];
                }
            } elseif ($type === 'subtotal') {
                [$valAtual, $valPrev] = $this->avaliarCalc($tpl['calc'] ?? '', $totaisPorKey);

                $linha = [
                    'type'  => 'subtotal',
                    'label' => $tpl['label'],
                    'key'   => $tpl['key'] ?? '',
                    'v'     => round($valAtual, 2),
                    'prev'  => round($valPrev, 2),
                ];
                if (! empty($tpl['highlight'])) {
                    $linha['highlight'] = true;
                }
                $linhas[] = $linha;

                if (! empty($tpl['key'])) {
                    $totaisPorKey[$tpl['key']] = ['atual' => $valAtual, 'prev' => $valPrev];
                }
            }
        }

        return [$linhas, $totaisPorKey];
    }

    /**
     * SUM(total) das rows que tem plano_codigo começando com $prefix E
     * plano_tipo = $tipo (receita/despesa). Tratamento de NULL plano_tipo
     * cai pra `tipo` do título (receber/pagar).
     */
    private function somarPorPrefix(\Illuminate\Support\Collection $rows, string $prefix, string $tipo, string $dreLinha): float
    {
        $sum = 0.0;
        foreach ($rows as $r) {
            if (! $this->rowPertenceALinha($r, $prefix, $tipo, $dreLinha)) {
                continue;
            }
            $sum += (float) $r->total;
        }

        return $sum;
    }

    /**
     * Items agrupados por plano_conta — pega rowsAtual e rowsPrev, faz outer
     * join por (codigo, nome) e retorna lista ordenada por valor atual desc.
     *
     * @return array<int, array{label: string, v: float, prev: float}>
     */
    private function itemsPorPrefix(\Illuminate\Support\Collection $rowsAtual, \Illuminate\Support\Collection $rowsPrev, string $prefix, string $tipo, int $sign, string $dreLinha): array
    {
        $buckets = [];

        $append = function (\Illuminate\Support\Collection $rows, string $field) use ($prefix, $tipo, $sign, $dreLinha, &$buckets): void {
            foreach ($rows as $r) {
                if (! $this->rowPertenceALinha($r, $prefix, $tipo, $dreLinha)) {
                    continue;
                }
                $codigo = (string) ($r->plano_codigo ?? '');
                $label = (string) ($r->plano_nome ?? '(sem categoria)');
                $key = $codigo.'|'.$label;
                if (! isset($buckets[$key])) {
                    $buckets[$key] = ['label' => $label, 'v' => 0.0, 'prev' => 0.0];
                }
                $buckets[$key][$field] += ((float) $r->total) * $sign;
            }
        };

        $append($rowsAtual, 'v');
        $append($rowsPrev, 'prev');

        $list = array_values($buckets);

        // Ordena por abs(valor atual) desc — mais relevante primeiro
        usort($list, fn ($a, $b) => abs($b['v']) <=> abs($a['v']));

        return $list;
    }

    /**
     * A row entra nesta linha da DRE?
     *
     * 1. De-para explícito (`fin_planos_conta.dre_linha`, decisão [W] 2026-09-23):
     *    quando preenchido, é a ÚNICA regra — a conta cai exatamente na linha
     *    declarada (`fora` = em nenhuma). Prefixo e tipo não são consultados.
     * 2. Sem de-para (NULL): regra original — prefixo do código + tipo do plano.
     */
    private function rowPertenceALinha(object $r, string $prefix, string $tipo, string $dreLinha): bool
    {
        $explicita = $r->plano_dre_linha ?? null;
        if ($explicita !== null && $explicita !== '') {
            return $explicita === $dreLinha;
        }

        $codigo = (string) ($r->plano_codigo ?? '');
        if ($codigo === '' || ! str_starts_with($codigo, $prefix)) {
            return false;
        }

        return $this->planoCasaTipo($r, $tipo);
    }

    /**
     * Verifica se o plano_tipo da row casa com $tipo do template.
     *
     * Plano de contas pode ter tipos: receita, custo, despesa, ativo, passivo,
     * patrimonio. Mapping pro template:
     *   - 'receita'  → plano.tipo = 'receita'
     *   - 'despesa'  → plano.tipo IN ('custo','despesa')
     *
     * Fallback (plano_tipo NULL): usa titulo.tipo (receber → receita; pagar →
     * despesa). Casos legacy onde titulo não tem plano_conta_id.
     */
    private function planoCasaTipo(object $r, string $tipo): bool
    {
        $planoTipo = $r->plano_tipo ?? null;

        if ($planoTipo === null) {
            // Fallback titulo.tipo
            $tituloTipo = (string) ($r->titulo_tipo ?? '');
            if ($tipo === 'receita') {
                return $tituloTipo === 'receber';
            }

            return $tituloTipo === 'pagar';
        }

        if ($tipo === 'receita') {
            return $planoTipo === 'receita';
        }

        // despesa = custo OR despesa
        return in_array($planoTipo, ['custo', 'despesa'], true);
    }

    /**
     * Avalia uma fórmula simples no formato `@key1 + @key2 + @key3` (só `+` e `-`).
     *
     * Retorna [atual, prev].
     *
     * @return array{0: float, 1: float}
     */
    private function avaliarCalc(string $calc, array $totais): array
    {
        $calc = trim($calc);
        if ($calc === '') {
            return [0.0, 0.0];
        }

        $atual = 0.0;
        $prev = 0.0;
        $sign = 1;
        $i = 0;
        $len = strlen($calc);

        while ($i < $len) {
            $ch = $calc[$i];

            if ($ch === ' ') {
                $i++;
                continue;
            }
            if ($ch === '+') {
                $sign = 1;
                $i++;
                continue;
            }
            if ($ch === '-') {
                $sign = -1;
                $i++;
                continue;
            }
            if ($ch === '@') {
                $j = $i + 1;
                while ($j < $len && (ctype_alnum($calc[$j]) || $calc[$j] === '_')) {
                    $j++;
                }
                $key = substr($calc, $i + 1, $j - $i - 1);
                $atual += $sign * (float) ($totais[$key]['atual'] ?? 0.0);
                $prev += $sign * (float) ($totais[$key]['prev'] ?? 0.0);
                $sign = 1;
                $i = $j;
                continue;
            }

            // char inesperado — skip
            $i++;
        }

        return [$atual, $prev];
    }

    /**
     * Top 3 categorias de receita (codigo prefix `3.1.01.`) por valor atual desc.
     *
     * @return array<int, array{label: string, valor: float, pct: float}>
     */
    private function topCategoriasReceita(\Illuminate\Support\Collection $rowsAtual, float $baseRL): array
    {
        $items = $this->itemsPorPrefix($rowsAtual, collect(), '3.1.01.', 'receita', 1, 'receita_bruta');

        // O ICMS-ST que abate a receita (D9) é linha da seção, não categoria de receita.
        $top = array_slice(array_values(array_filter($items, fn (array $it) => $it['label'] !== self::ICMS_ST_NOME)), 0, 3);

        return array_map(function ($it) use ($baseRL) {
            $valor = (float) $it['v'];
            $pct = $baseRL > 0.0 ? round(($valor / $baseRL) * 100.0, 1) : 0.0;

            return [
                'label' => $it['label'],
                'valor' => round($valor, 2),
                'pct'   => $pct,
            ];
        }, $top);
    }

    /**
     * Resolve business.name. Usa cache local — não é hot path.
     */
    private function resolverBusinessName(int $businessId): ?string
    {
        try {
            return Business::query()
                ->where('id', $businessId)
                ->value('name');
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * "2026-05" → "Maio 2026" (PT-BR Carbon).
     */
    private function mesLabelPtBr(Carbon $date): string
    {
        $meses = [
            1 => 'Janeiro',
            2 => 'Fevereiro',
            3 => 'Março',
            4 => 'Abril',
            5 => 'Maio',
            6 => 'Junho',
            7 => 'Julho',
            8 => 'Agosto',
            9 => 'Setembro',
            10 => 'Outubro',
            11 => 'Novembro',
            12 => 'Dezembro',
        ];

        return ($meses[(int) $date->format('n')] ?? '') . ' ' . $date->format('Y');
    }

    // ═══════════════════════════════════════════════════════════════════════
    // ───────────────── Fase 4 deprecação legacy (2026-05-21) ──────────────
    //
    // montarBalanco() + montarBalancete() — visões GERENCIAIS (não contábil-
    // fiscal CFC-compliant) absorvendo telas legacy:
    //   /account/balance-sheet → /financeiro/dre?aba=balanco
    //   /account/trial-balance → /financeiro/dre?aba=balancete
    // (301 redirects já em PR #1283).
    //
    // Wagner aprovou 2026-05-21: versão GERENCIAL usando dados disponíveis
    // (fin_titulos.valor_aberto + fin_contas_bancarias.saldo_cached +
    // fin_titulo_baixas). Banner UI obrigatório: "Versão gerencial; para
    // contabilidade fiscal use contador externo".
    //
    // NÃO refatora montar() existente — adições puras.
    // ═══════════════════════════════════════════════════════════════════════

    /**
     * Balanço Patrimonial Gerencial em data específica (snapshot).
     *
     * Dados:
     *  - Ativo Circulante:
     *      • Saldo em Contas Bancárias = SUM(fin_contas_bancarias.saldo_cached) WHERE saldo_cached IS NOT NULL
     *      • Contas a Receber          = SUM(fin_titulos.valor_aberto) WHERE tipo='receber' AND status IN ('aberto','parcial')
     *  - Passivo Circulante:
     *      • Contas a Pagar            = SUM(fin_titulos.valor_aberto) WHERE tipo='pagar'   AND status IN ('aberto','parcial')
     *  - Patrimônio Líquido (derivado): PL = Ativo Total - Passivo Total
     *  - Data passada: posição DAQUELE dia (posicaoPassada), não os saldos de hoje
     *  - Equação: Ativo = Passivo + PL (validar — equacao_ok sempre true por construção;
     *    serve pra UI checar invariante)
     *
     * Snapshot — data_referencia default = today.
     *
     * Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL): business_id 1º arg sempre.
     *
     * @param  string|null  $anchorData  formato 'YYYY-MM-DD'. Default: today().
     *
     * @return array{
     *   data_referencia: string,
     *   ativo_circulante: array{
     *     saldo_bancos: float,
     *     contas_a_receber: float,
     *     total: float,
     *   },
     *   passivo_circulante: array{
     *     contas_a_pagar: float,
     *     total: float,
     *   },
     *   ativo_total: float,
     *   passivo_total: float,
     *   patrimonio_liquido: float,
     *   equacao_ok: bool,
     *   meta: array{business_id: int, business_name: string, contas_sem_saldo_na_data: int},
     * }
     */
    public function montarBalanco(int $businessId, ?string $anchorData = null): array
    {
        return OtelHelper::spanBiz('financeiro.dre.montar_balanco', function () use ($businessId, $anchorData): array {
            return $this->montarBalancoInternal($businessId, $anchorData);
        }, ['business_id' => $businessId, 'op' => 'balanco']);
    }

    /**
     * @return array{
     *   data_referencia: string,
     *   ativo_circulante: array{saldo_bancos: float, contas_a_receber: float, total: float},
     *   passivo_circulante: array{contas_a_pagar: float, total: float},
     *   ativo_total: float,
     *   passivo_total: float,
     *   patrimonio_liquido: float,
     *   equacao_ok: bool,
     *   meta: array{business_id: int, business_name: string, contas_sem_saldo_na_data: int},
     * }
     */
    private function montarBalancoInternal(int $businessId, ?string $anchorData): array
    {
        $data = $this->resolverDataReferencia($anchorData);
        if ($data->lt(Carbon::now()->startOfDay())) {
            return $this->formatarBalanco($businessId, $data, ...$this->posicaoPassada($businessId, $data));
        }

        // ───────── Saldo em Contas Bancárias ─────────
        // saldo_cached = saldo sincronizado via API banco (Inter/Asaas).
        // Null = não sincronizado; ignoramos (não dá pra inferir).
        $saldoBancos = (float) DB::table('fin_contas_bancarias')
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->whereNotNull('saldo_cached')
            ->sum('saldo_cached');

        // ───────── Contas a Receber (aberto + parcial) ─────────
        $contasReceber = (float) DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->where('tipo', 'receber')
            ->whereIn('status', ['aberto', 'parcial'])
            ->whereNull('deleted_at')
            ->sum('valor_aberto');

        // ───────── Contas a Pagar (aberto + parcial) ─────────
        $contasPagar = (float) DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->where('tipo', 'pagar')
            ->whereIn('status', ['aberto', 'parcial'])
            ->whereNull('deleted_at')
            ->sum('valor_aberto');

        return $this->formatarBalanco($businessId, $data, $saldoBancos, $contasReceber, $contasPagar, 0);
    }

    /**
     * Posição numa data que já passou: título pelo que faltava nele no dia (valor menos as baixas até a
     * data), dos emitidos até lá; conta bancária pelo saldo de hoje menos o que o extrato registrou depois.
     * Conta sem extrato que alcance a data não tem como ser recuada: fica fora da soma e é contada no
     * aviso, porque o saldo de hoje num balanço antigo é número errado com cara de certo. Título
     * cancelado depois da data fica fora (o sistema não guarda quando foi cancelado).
     *
     * @return array{0: float, 1: float, 2: float, 3: int} bancos, a receber, a pagar, contas sem saldo na data
     */
    private function posicaoPassada(int $businessId, Carbon $data): array
    {
        $dia = $data->toDateString();

        $baixado = DB::table('fin_titulo_baixas')
            ->where('business_id', $businessId)
            ->groupBy('titulo_id')
            ->selectRaw('titulo_id, SUM(CASE WHEN data_baixa <= ? THEN valor_baixa ELSE 0 END) AS baixado', [$dia]);
        $porTipo = DB::table('fin_titulos as t')
            ->leftJoinSub($baixado, 'b', 'b.titulo_id', '=', 't.id')
            ->where('t.business_id', $businessId)
            ->whereNull('t.deleted_at')
            ->where('t.status', '!=', 'cancelado')
            ->where('t.emissao', '<=', $dia)
            // Quitado sem baixa registrada (importado do sistema antigo): não se sabe quando foi pago.
            ->where(fn ($q) => $q->where('t.status', '!=', 'quitado')->orWhereNotNull('b.titulo_id'))
            ->groupBy('t.tipo')
            ->selectRaw('t.tipo, SUM(GREATEST(t.valor_total - COALESCE(b.baixado, 0), 0)) AS aberto')
            ->pluck('aberto', 'tipo');

        $bancos = 0.0;
        $semSaldo = 0;
        $contas = DB::table('fin_contas_bancarias')
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->whereNotNull('saldo_cached')
            ->get(['id', 'saldo_cached']);
        foreach ($contas as $c) {
            $extrato = fn () => DB::table('fin_extrato_lancamentos')
                ->where('business_id', $businessId)->where('conta_bancaria_id', $c->id);
            if (! $extrato()->where('data', '<=', $dia)->exists()) {
                $semSaldo++;

                continue;
            }
            $depois = (float) $extrato()->where('data', '>', $dia)
                ->selectRaw("COALESCE(SUM(CASE WHEN tipo = 'D' THEN -ABS(valor) ELSE ABS(valor) END), 0) AS s")->value('s');
            $bancos += (float) $c->saldo_cached - $depois;
        }

        return [$bancos, (float) ($porTipo['receber'] ?? 0), (float) ($porTipo['pagar'] ?? 0), $semSaldo];
    }

    /**
     * @return array{
     *   data_referencia: string,
     *   ativo_circulante: array{saldo_bancos: float, contas_a_receber: float, total: float},
     *   passivo_circulante: array{contas_a_pagar: float, total: float},
     *   ativo_total: float,
     *   passivo_total: float,
     *   patrimonio_liquido: float,
     *   equacao_ok: bool,
     *   meta: array{business_id: int, business_name: string, contas_sem_saldo_na_data: int},
     * }
     */
    private function formatarBalanco(int $businessId, Carbon $data, float $saldoBancos, float $contasReceber, float $contasPagar, int $contasSemSaldo): array
    {
        $ativoCirculanteTotal = round($saldoBancos + $contasReceber, 2);
        $passivoCirculanteTotal = round($contasPagar, 2);

        // PL derivado: Ativo - Passivo (gerencial — sem capital social explícito).
        // F1 simplificado; F2 cruza com plano de contas '2.3' (Patrimônio Líquido)
        // se houver lançamentos (US-FIN-BALANCO-PL-COMPLETO backlog).
        $patrimonioLiquido = round($ativoCirculanteTotal - $passivoCirculanteTotal, 2);

        // Equação Ativo = Passivo + PL (sempre OK por construção, mas validamos
        // pra UI poder mostrar status — invariante explícita).
        $equacaoOk = abs(($passivoCirculanteTotal + $patrimonioLiquido) - $ativoCirculanteTotal) < 0.01;

        return [
            'data_referencia' => $data->format('Y-m-d'),
            'ativo_circulante' => [
                'saldo_bancos'      => round($saldoBancos, 2),
                'contas_a_receber'  => round($contasReceber, 2),
                'total'             => $ativoCirculanteTotal,
            ],
            'passivo_circulante' => [
                'contas_a_pagar' => round($contasPagar, 2),
                'total'          => $passivoCirculanteTotal,
            ],
            'ativo_total'        => $ativoCirculanteTotal,
            'passivo_total'      => $passivoCirculanteTotal,
            'patrimonio_liquido' => $patrimonioLiquido,
            'equacao_ok'         => $equacaoOk,
            'meta' => [
                'business_id'   => $businessId,
                'business_name' => (string) ($this->resolverBusinessName($businessId) ?? ''),
                // Só em data passada: contas cujo extrato não alcança o dia (ficam fora de saldo_bancos).
                'contas_sem_saldo_na_data' => $contasSemSaldo,
            ],
        ];
    }

    /**
     * Movimento do mês por conta do plano — colunas "Lanç. mês" e "Saldo mês" da tela
     * Plano de contas (FIN-6b, protótipo `TelaPContas`).
     *
     * MESMA BASE do balancete e do DRE: `fin_titulos` por `competencia_mes`, sem cancelados
     * e sem apagados, mês resolvido por `resolverPeriodo('mes', …)`. Diferenças DELIBERADAS
     * em relação ao `montarBalancete`, e é por elas que este método existe:
     *  - CONTA os títulos (Lanç. mês), além de somar;
     *  - o saldo tem SINAL pelo tipo do título — receber soma, pagar subtrai — como o
     *    protótipo mostra (receita +, despesa −);
     *  - a conta pai soma TUDO que está abaixo dela, inclusive título lançado direto nela.
     *    O balancete só propaga folhas (`aceita_lancamento`) e deixaria esse valor de fora.
     *  - conta INATIVA também alimenta o total do pai: o dinheiro lançado nela existiu.
     *
     * Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL): business_id 1º arg, where explícito.
     *
     * @return array{mes: string, mes_label: string, contas: array<int, array{lancamentos: int, saldo: float}>}
     *         `contas` indexado pelo id da conta; conta sem movimento fica FORA do mapa.
     *
     * @param  \App\User|null  $quem  quem vai ler: soma só as contas que essa pessoa vê (US-FIN-102); null = todas
     */
    public function movimentoMesPorConta(int $businessId, ?string $anchorMes = null, ?\App\User $quem = null): array
    {
        [$inicio, , $label] = $this->resolverPeriodo('mes', $anchorMes);
        $mes = $inicio->format('Y-m');

        $diretos = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->when(app(\Modules\Financeiro\Services\Recursos\ContasDaLoja::class)->restricao($businessId, $quem), fn ($q, string $so) => $q->whereRaw("({$so})"))
            ->whereNull('deleted_at')
            ->where('status', '!=', 'cancelado')
            ->where('competencia_mes', $mes)
            ->where(fn ($q) => $this->semParcelaDeAgrupamento($q, 'origem_chave'))
            ->whereNotNull('plano_conta_id')
            ->select(
                'plano_conta_id',
                DB::raw('COUNT(*) AS qtd'),
                DB::raw("SUM(CASE WHEN tipo = 'pagar' THEN -valor_total ELSE valor_total END) AS saldo"),
            )
            ->groupBy('plano_conta_id')
            ->get()
            ->keyBy('plano_conta_id');

        if ($diretos->isEmpty()) {
            return ['mes' => $mes, 'mes_label' => $label, 'contas' => []];
        }

        // Todas as contas do negócio (inclusive inativas): o id → código é o que liga o título
        // à árvore, e a árvore é o prefixo do código (1 ⊃ 1.1 ⊃ 1.1.01).
        $contas = DB::table('fin_planos_conta')
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->select('id', 'codigo')
            ->get();

        // LISTA de pares, não mapa indexado pelo código: chave de array PHP numérica ("1", "3")
        // vira INT, e aí `str_starts_with` estoura TypeError sob strict_types e o `===` contra a
        // string nunca casa. É o defeito que derruba o `montarBalancete` em produção (plano BR
        // tem as raízes "1".."5"); medido em 2026-09-23 lendo o balancete da empresa 1.
        $comMovimento = [];
        foreach ($contas as $c) {
            $d = $diretos->get($c->id);
            if ($d !== null) {
                $comMovimento[] = ['codigo' => (string) $c->codigo, 'qtd' => (int) $d->qtd, 'saldo' => (float) $d->saldo];
            }
        }

        $saida = [];
        foreach ($contas as $c) {
            $codigo = (string) $c->codigo;
            $qtd = 0;
            $saldo = 0.0;
            foreach ($comMovimento as $mov) {
                $cod = $mov['codigo'];
                if ($cod === $codigo || str_starts_with($cod, $codigo.'.')) {
                    $qtd += $mov['qtd'];
                    $saldo += $mov['saldo'];
                }
            }
            if ($qtd > 0) {
                $saida[(int) $c->id] = ['lancamentos' => $qtd, 'saldo' => round($saldo, 2)];
            }
        }

        return ['mes' => $mes, 'mes_label' => $label, 'contas' => $saida];
    }

    /**
     * Balancete de Verificação Gerencial — lista hierárquica do plano de contas
     * com saldo acumulado por código (somando filhos pros pais).
     *
     * Pra cada conta com `aceita_lancamento = true`, soma valor_total dos
     * `fin_titulos` cuja `competencia_mes` caia no período + ajustes por
     * `fin_titulo_baixas.data_baixa` (eventos de caixa também entram no
     * saldo da conta).
     *
     * Convenção GERENCIAL:
     *  - Ativo + Despesa + Custo (natureza débito) → saldo D positivo aumenta
     *  - Passivo + Receita + Patrimônio (natureza crédito) → saldo C positivo aumenta
     *  - Cada linha tem `tipo_saldo` D/C pra UI mostrar
     *
     * Período (default mês corrente):
     *  - 'mes'       → mês âncora (1 mês)
     *  - 'trimestre' → 3 meses incluindo âncora
     *  - 'ano'       → 12 meses do ano âncora (Jan-Dez)
     *  - '12m'       → últimos 12 meses (rolling)
     *
     * Skip contas com saldo 0 E sem filhos com movimentação.
     *
     * Multi-tenant Tier 0 (ADR 0093 IRREVOGÁVEL).
     *
     * @param  string       $periodoTipo  'mes'|'trimestre'|'ano'|'12m'
     * @param  string|null  $anchorMes    'YYYY-MM' (default now)
     *
     * @return array{
     *   periodo: array{tipo: string, label: string, inicio_mes: string, fim_mes: string},
     *   linhas: array<int, array{codigo: string, nome: string, nivel: int, natureza: string, tipo: string, saldo: float, tipo_saldo: string, indent: int, is_folha: bool}>,
     *   totais: array{debito: float, credito: float},
     *   meta: array{business_id: int, business_name: string},
     * }
     */
    public function montarBalancete(int $businessId, string $periodoTipo = 'mes', ?string $anchorMes = null): array
    {
        return OtelHelper::spanBiz('financeiro.dre.montar_balancete', function () use ($businessId, $periodoTipo, $anchorMes): array {
            return $this->montarBalanceteInternal($businessId, $periodoTipo, $anchorMes);
        }, ['business_id' => $businessId, 'op' => 'balancete', 'periodo_tipo' => $periodoTipo]);
    }

    /**
     * @return array{
     *   periodo: array{tipo: string, label: string, inicio_mes: string, fim_mes: string},
     *   linhas: array<int, array{codigo: string, nome: string, nivel: int, natureza: string, tipo: string, saldo: float, tipo_saldo: string, indent: int, is_folha: bool}>,
     *   totais: array{debito: float, credito: float},
     *   meta: array{business_id: int, business_name: string},
     * }
     */
    private function montarBalanceteInternal(int $businessId, string $periodoTipo, ?string $anchorMes): array
    {
        [$inicio, $fim, $periodoLabel] = $this->resolverPeriodo($periodoTipo, $anchorMes);
        $mesesRange = $this->mesesEntre($inicio, $fim);

        // ───────── Carregar plano de contas do business ─────────
        // Hierarquia: ordenar por codigo (string sort) — `1`, `1.1`, `1.1.01`, `1.1.01.001`.
        $contas = DB::table('fin_planos_conta')
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->where('ativo', true)
            ->select('id', 'codigo', 'nome', 'tipo', 'nivel', 'natureza', 'aceita_lancamento')
            ->orderBy('codigo')
            ->get();

        if ($contas->isEmpty()) {
            return [
                'periodo' => [
                    'tipo'        => $periodoTipo,
                    'label'       => $periodoLabel,
                    'inicio_mes'  => $inicio->format('Y-m'),
                    'fim_mes'     => $fim->format('Y-m'),
                ],
                'linhas' => [],
                'totais' => ['debito' => 0.0, 'credito' => 0.0],
                'meta' => [
                    'business_id'   => $businessId,
                    'business_name' => (string) ($this->resolverBusinessName($businessId) ?? ''),
                ],
            ];
        }

        // ───────── SUM(valor_total) por plano_conta_id no período ─────────
        // Usa competencia_mes (regime competência — alinha com DRE).
        $somasFolhas = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->where('status', '!=', 'cancelado')
            ->whereIn('competencia_mes', $mesesRange)
            ->where(fn ($q) => $this->semParcelaDeAgrupamento($q, 'origem_chave'))
            ->whereNotNull('plano_conta_id')
            ->select('plano_conta_id', DB::raw('SUM(valor_total) as total'))
            ->groupBy('plano_conta_id')
            ->pluck('total', 'plano_conta_id')
            ->toArray();

        // ───────── Saldo de cada conta = o lançado NELA + tudo abaixo dela ─────────
        // Até 2026-09-23 só as contas marcadas `aceita_lancamento` (folhas) alimentavam os pais,
        // e o título lançado direto numa conta NÃO-folha sumia do balancete. Medido em produção
        // na empresa 1: os 108 títulos de setembro estão na 1.2.1, marcada como não-folha, e a
        // aba mostrava o mês zerado. Aprovado por [W] (regra mestre de valor): o pai soma tudo
        // abaixo dele, como o Plano de contas (DreService::movimentoMesPorConta) já faz.
        //
        // LISTA de pares, não mapa indexado pelo código: chave de array numérica ("1", "3") vira
        // INT e quebra o str_starts_with sob strict_types (o 500 corrigido no #7831).
        $diretos = [];
        foreach ($contas as $c) {
            $valor = (float) ($somasFolhas[$c->id] ?? 0.0);
            if (abs($valor) >= 0.005) {
                $diretos[] = ['codigo' => (string) $c->codigo, 'valor' => $valor];
            }
        }

        $saldoPorId = [];
        foreach ($contas as $c) {
            $codigo = (string) $c->codigo;
            $soma = 0.0;
            foreach ($diretos as $d) {
                if ($d['codigo'] === $codigo || str_starts_with($d['codigo'], $codigo.'.')) {
                    $soma += $d['valor'];
                }
            }
            $saldoPorId[$c->id] = round($soma, 2);
        }

        // ───────── Materializar linhas ─────────
        // Skip contas com saldo 0 e nenhum filho com movimentação.
        $linhas = [];
        $debitoTotal = 0.0;
        $creditoTotal = 0.0;

        foreach ($contas as $c) {
            $saldo = (float) ($saldoPorId[$c->id] ?? 0.0);

            // Skip: saldo 0 e (se for não-folha) sem filhos com movimentação.
            // Folhas com saldo 0 também pulam pra reduzir ruído.
            if (abs($saldo) < 0.01) {
                continue;
            }

            // tipo_saldo: 'D' (devedor) ou 'C' (credor) por natureza.
            $tipoSaldo = $c->natureza === 'debito' ? 'D' : 'C';

            // Indent visual: nivel - 1 (raiz=0)
            $indent = max(0, (int) $c->nivel - 1);

            $linhas[] = [
                'codigo'     => (string) $c->codigo,
                'nome'       => (string) $c->nome,
                'nivel'      => (int) $c->nivel,
                'natureza'   => (string) $c->natureza,
                'tipo'       => (string) $c->tipo,
                'saldo'      => round($saldo, 2),
                'tipo_saldo' => $tipoSaldo,
                'indent'     => $indent,
                'is_folha'   => (bool) $c->aceita_lancamento,
            ];

            // Totais: cada título entra UMA vez, pela conta onde foi lançado (o valor DIRETO dela),
            // nunca pelo saldo agregado — senão o pai contaria de novo o que já está nas filhas.
            $direto = (float) ($somasFolhas[$c->id] ?? 0.0);
            if ($tipoSaldo === 'D') {
                $debitoTotal += $direto;
            } else {
                $creditoTotal += $direto;
            }
        }

        return [
            'periodo' => [
                'tipo'        => $periodoTipo,
                'label'       => $periodoLabel,
                'inicio_mes'  => $inicio->format('Y-m'),
                'fim_mes'     => $fim->format('Y-m'),
            ],
            'linhas' => $linhas,
            'totais' => [
                'debito'  => round($debitoTotal, 2),
                'credito' => round($creditoTotal, 2),
            ],
            'meta' => [
                'business_id'   => $businessId,
                'business_name' => (string) ($this->resolverBusinessName($businessId) ?? ''),
            ],
        ];
    }

    /**
     * Resolve data de referência do Balanço (snapshot).
     *
     * Default = today. Aceita 'YYYY-MM-DD'.
     */
    private function resolverDataReferencia(?string $anchorData): Carbon
    {
        if ($anchorData && preg_match('/^\d{4}-\d{2}-\d{2}$/', $anchorData)) {
            try {
                return Carbon::createFromFormat('Y-m-d', $anchorData)->startOfDay();
            } catch (\Throwable $e) {
                // cai pro default
            }
        }

        return Carbon::now()->startOfDay();
    }

    /**
     * Resolve janela de meses do Balancete por tipo de período.
     *
     * @return array{0: Carbon, 1: Carbon, 2: string} [inicio, fim, label]
     */
    private function resolverPeriodo(string $periodoTipo, ?string $anchorMes): array
    {
        // Resolve âncora (mes/ano)
        if ($anchorMes && preg_match('/^\d{4}-\d{2}$/', $anchorMes)) {
            try {
                $anchor = Carbon::createFromFormat('!Y-m', $anchorMes)->startOfMonth();
            } catch (\Throwable $e) {
                $anchor = Carbon::now()->startOfMonth();
            }
        } else {
            $anchor = Carbon::now()->startOfMonth();
        }

        switch ($periodoTipo) {
            case 'trimestre':
                // 3 meses incluindo âncora (anchor-2 a anchor)
                $inicio = $anchor->copy()->subMonthsNoOverflow(2);
                $fim = $anchor->copy();
                $label = $this->mesLabelPtBr($inicio).' a '.$this->mesLabelPtBr($fim);
                break;

            case 'ano':
                // Ano civil do âncora (Jan-Dez)
                $inicio = $anchor->copy()->startOfYear();
                $fim = $anchor->copy()->endOfYear()->startOfMonth();
                $label = 'Ano '.$anchor->format('Y');
                break;

            case '12m':
                // Rolling 12 meses (anchor-11 a anchor)
                $inicio = $anchor->copy()->subMonthsNoOverflow(11);
                $fim = $anchor->copy();
                $label = 'Últimos 12 meses ('.$this->mesLabelPtBr($inicio).' a '.$this->mesLabelPtBr($fim).')';
                break;

            case 'mes':
            default:
                $inicio = $anchor->copy();
                $fim = $anchor->copy();
                $label = $this->mesLabelPtBr($anchor);
                break;
        }

        return [$inicio, $fim, $label];
    }

    /**
     * Lista de 'YYYY-MM' entre $inicio e $fim (inclusive).
     *
     * @return array<int, string>
     */
    private function mesesEntre(Carbon $inicio, Carbon $fim): array
    {
        $meses = [];
        $cursor = $inicio->copy()->startOfMonth();
        $limite = $fim->copy()->startOfMonth();

        // Safety: clamp pra 36 meses pra evitar loop ruim com input maligno.
        $maxIter = 36;
        while ($cursor->lte($limite) && $maxIter-- > 0) {
            $meses[] = $cursor->format('Y-m');
            $cursor = $cursor->addMonthNoOverflow();
        }

        return $meses;
    }
}

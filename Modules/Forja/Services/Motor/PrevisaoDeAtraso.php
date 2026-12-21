<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Previsão de atraso por cliente a partir do histórico de pagamento da própria empresa
 * (ADR 0496 item 2: regra medida, sem IA).
 *
 * Base: títulos a receber QUITADOS da empresa (`fin_titulos`, mesmo `business_id`) cuja
 * última baixa válida (`fin_titulo_baixas`, sem estorno) caiu nos últimos 12 meses.
 * Data de pagamento = a maior `data_baixa` do título. Atraso = dias entre o vencimento e
 * essa data (nunca negativo). Pago com atraso = atraso maior que zero.
 *
 * Por cliente:
 *  - n títulos pagos, % pagos com atraso, atraso médio e mediano em dias;
 *  - chance de o próximo título atrasar, puxada para a média da empresa:
 *        prob = (atrasados + k · p_empresa) ÷ (n + k)      (k = 4 por padrão)
 *  - com menos de 3 títulos pagos não há base: devolve a média da empresa, marcada
 *    `base = empresa` e `sem_historico = true`.
 * Empresa sem nenhum título pago: média neutra de 50%, também marcada sem histórico.
 *
 * Uma consulta por chamada, para qualquer quantidade de clientes (sem N+1). Determinística:
 * a mesma base e o mesmo `hoje` dão a mesma previsão. Tabela ou coluna ausente = tudo
 * "sem histórico", nunca exceção (empresa sem o módulo Financeiro).
 *
 * Tier 0 (ADR 0093/0141): `business_id` vem de quem chama e entra nas duas tabelas.
 */
final class PrevisaoDeAtraso
{
    /** Peso, em títulos "emprestados", da média da empresa na suavização. */
    public const K_PADRAO = 4;

    /** Mínimo de títulos pagos para o cliente ter base própria. */
    public const MIN_TITULOS_PADRAO = 3;

    /** Média usada quando a empresa não tem nenhum título pago na janela. */
    public const PROB_NEUTRA = 0.5;

    /** Janela do histórico, em meses. */
    private const MESES = 12;

    /** @var array<string, bool> cache das checagens de tabela/coluna nesta instância */
    private array $esquema = [];

    /**
     * Previsão para cada cliente pedido (chave = id do cliente), mais a média da empresa.
     *
     * @param  list<int>  $clienteIds
     * @return array{
     *     empresa: array{n: int, atrasados: int, pct_atrasados: float, atraso_medio_dias: float, atraso_mediano_dias: float, prob_atraso: float, sem_historico: bool},
     *     clientes: array<int, array{cliente_id: int, n: int, atrasados: int, pct_atrasados: float, atraso_medio_dias: float, atraso_mediano_dias: float, prob_atraso: float, base: 'cliente'|'empresa', sem_historico: bool}>
     * }
     */
    public function prever(int $businessId, array $clienteIds, CarbonImmutable $hoje): array
    {
        $k = (int) config('projectmgmt.motor.previsao_atraso_k', self::K_PADRAO);
        $min = (int) config('projectmgmt.motor.previsao_atraso_min_titulos', self::MIN_TITULOS_PADRAO);

        return self::calcular($this->pagos($businessId, $hoje), $clienteIds, $k, $min);
    }

    /**
     * Conta pura, sem banco (testável): recebe os títulos pagos e devolve a previsão.
     *
     * @param  list<array{cliente_id: int, atraso_dias: int}>  $pagos  todos os títulos pagos da empresa na janela
     * @param  list<int>  $clienteIds
     * @return array{
     *     empresa: array{n: int, atrasados: int, pct_atrasados: float, atraso_medio_dias: float, atraso_mediano_dias: float, prob_atraso: float, sem_historico: bool},
     *     clientes: array<int, array{cliente_id: int, n: int, atrasados: int, pct_atrasados: float, atraso_medio_dias: float, atraso_mediano_dias: float, prob_atraso: float, base: 'cliente'|'empresa', sem_historico: bool}>
     * }
     */
    public static function calcular(array $pagos, array $clienteIds, int $k = self::K_PADRAO, int $minTitulos = self::MIN_TITULOS_PADRAO): array
    {
        $k = max(0, $k);
        $minTitulos = max(1, $minTitulos);

        /** @var array<int, list<int>> $porCliente */
        $porCliente = [];
        $todos = [];
        foreach ($pagos as $p) {
            $dias = max(0, $p['atraso_dias']);
            $porCliente[$p['cliente_id']][] = $dias;
            $todos[] = $dias;
        }

        $resumoEmpresa = self::resumo($todos);
        $semBaseEmpresa = $resumoEmpresa['n'] === 0;
        $pEmpresa = $semBaseEmpresa ? self::PROB_NEUTRA : $resumoEmpresa['pct_atrasados'];
        $empresa = $resumoEmpresa + ['prob_atraso' => round($pEmpresa, 4), 'sem_historico' => $semBaseEmpresa];

        $clientes = [];
        $ids = array_unique(array_map('intval', $clienteIds));
        sort($ids);
        foreach ($ids as $id) {
            if ($id <= 0) {
                continue;
            }
            $r = self::resumo($porCliente[$id] ?? []);
            if ($r['n'] < $minTitulos) {
                // Sem base própria: fala a média da empresa, mas mostra o pouco que o cliente tem.
                $clientes[$id] = [
                    'cliente_id'          => $id,
                    'n'                   => $r['n'],
                    'atrasados'           => $r['atrasados'],
                    'pct_atrasados'       => $r['pct_atrasados'],
                    'atraso_medio_dias'   => $empresa['atraso_medio_dias'],
                    'atraso_mediano_dias' => $empresa['atraso_mediano_dias'],
                    'prob_atraso'         => $empresa['prob_atraso'],
                    'base'                => 'empresa',
                    'sem_historico'       => true,
                ];

                continue;
            }
            $clientes[$id] = ['cliente_id' => $id] + $r + [
                'prob_atraso'   => round(self::suavizar($r['atrasados'], $r['n'], $pEmpresa, $k), 4),
                'base'          => 'cliente',
                'sem_historico' => false,
            ];
        }

        return ['empresa' => $empresa, 'clientes' => $clientes];
    }

    /** (atrasados + k · p_empresa) ÷ (n + k). Com n + k = 0 devolve a própria média. */
    public static function suavizar(int $atrasados, int $n, float $pEmpresa, int $k = self::K_PADRAO): float
    {
        $n = max(0, $n);
        $atrasados = min($n, max(0, $atrasados));
        $k = max(0, $k);
        $p = min(1.0, max(0.0, $pEmpresa));
        if ($n + $k === 0) {
            return $p;
        }

        return ($atrasados + $k * $p) / ($n + $k);
    }

    /** Texto curto para o cartão, ex.: "costuma pagar com 12 dias de atraso (8 de 10 títulos)". */
    public static function frase(float $probAtraso, float $atrasoMedioDias, int $n, string $base): string
    {
        if ($base !== 'cliente') {
            return 'sem histórico do cliente: média da empresa, '.(int) round($probAtraso * 100).'% de chance de atraso';
        }
        $dias = (int) round($atrasoMedioDias);
        if ($dias <= 0) {
            return sprintf('costuma pagar em dia (%d títulos pagos)', $n);
        }

        return sprintf('costuma pagar com %d %s de atraso; %d%% de chance de atrasar (%d títulos pagos)', $dias, $dias === 1 ? 'dia' : 'dias', (int) round($probAtraso * 100), $n);
    }

    /**
     * @param  list<int>  $dias
     * @return array{n: int, atrasados: int, pct_atrasados: float, atraso_medio_dias: float, atraso_mediano_dias: float}
     */
    private static function resumo(array $dias): array
    {
        $n = count($dias);
        if ($n === 0) {
            return ['n' => 0, 'atrasados' => 0, 'pct_atrasados' => 0.0, 'atraso_medio_dias' => 0.0, 'atraso_mediano_dias' => 0.0];
        }
        sort($dias);
        $atrasados = count(array_filter($dias, static fn (int $d): bool => $d > 0));
        $meio = intdiv($n, 2);
        $mediana = $n % 2 === 1 ? (float) $dias[$meio] : ($dias[$meio - 1] + $dias[$meio]) / 2;

        return [
            'n'                   => $n,
            'atrasados'           => $atrasados,
            'pct_atrasados'       => round($atrasados / $n, 4),
            'atraso_medio_dias'   => round(array_sum($dias) / $n, 1),
            'atraso_mediano_dias' => round((float) $mediana, 1),
        ];
    }

    /**
     * Títulos a receber quitados da empresa na janela, com o atraso em dias. Uma consulta.
     *
     * @return list<array{cliente_id: int, atraso_dias: int}>
     */
    private function pagos(int $businessId, CarbonImmutable $hoje): array
    {
        if ($businessId <= 0 || ! $this->temBase()) {
            return [];
        }

        $hoje = $hoje->startOfDay();
        $desde = $hoje->subMonths(self::MESES)->toDateString();
        $comEstorno = $this->temColuna('fin_titulo_baixas', 'estorno_de_id');

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo nas duas tabelas (CLI, sem sessão)
        $q = DB::table('fin_titulos as t')
            ->join('fin_titulo_baixas as b', static function (JoinClause $j): void {
                $j->on('b.titulo_id', '=', 't.id')->on('b.business_id', '=', 't.business_id');
            })
            ->where('t.business_id', $businessId)
            ->where('b.business_id', $businessId)
            ->where('t.tipo', 'receber')
            ->where('t.status', 'quitado')
            ->whereNotNull('t.cliente_id')
            ->whereDate('b.data_baixa', '<=', $hoje->toDateString());

        if ($this->temColuna('fin_titulo_baixas', 'meio_pagamento')) {
            // A perda quita sem o cliente pagar: não é data de pagamento.
            TituloBaixa::semPerda($q, 'b.meio_pagamento');
        }
        if ($this->temColuna('fin_titulos', 'deleted_at')) {
            $q->whereNull('t.deleted_at');
        }
        if ($comEstorno) {
            // Estorno é uma linha nova apontando para a baixa estornada: as duas ficam de fora.
            $q->leftJoin('fin_titulo_baixas as e', static function (JoinClause $j): void {
                $j->on('e.estorno_de_id', '=', 'b.id')->on('e.business_id', '=', 'b.business_id');
            })
                ->whereNull('b.estorno_de_id')
                ->whereNull('e.id');
        }

        $linhas = $q->groupBy('t.id', 't.cliente_id', 't.vencimento')
            ->havingRaw('MAX(b.data_baixa) >= ?', [$desde])
            ->orderBy('t.id')
            ->select(['t.id', 't.cliente_id', 't.vencimento'])
            ->selectRaw('MAX(b.data_baixa) as pago_em')
            ->get();

        $saida = [];
        foreach ($linhas as $l) {
            $venc = CarbonImmutable::parse((string) $l->vencimento)->startOfDay();
            $pago = CarbonImmutable::parse((string) $l->pago_em)->startOfDay();
            $saida[] = [
                'cliente_id'  => (int) $l->cliente_id,
                'atraso_dias' => $pago->greaterThan($venc) ? (int) $venc->diffInDays($pago) : 0,
            ];
        }

        return $saida;
    }

    private function temBase(): bool
    {
        return $this->temColuna('fin_titulos', 'cliente_id')
            && $this->temColuna('fin_titulos', 'vencimento')
            && $this->temColuna('fin_titulo_baixas', 'titulo_id')
            && $this->temColuna('fin_titulo_baixas', 'data_baixa');
    }

    private function temColuna(string $tabela, string $coluna): bool
    {
        $chave = $tabela.'.'.$coluna;
        if (! array_key_exists($chave, $this->esquema)) {
            $this->esquema[$chave] = Schema::hasTable($tabela) && Schema::hasColumn($tabela, $coluna);
        }

        return $this->esquema[$chave];
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Relatorios;

use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * O material gasto nas OS é custo das vendas no Lucro e prejuízo (US-PCP-035, ADR 0482 D15).
 *
 * O lucro bruto só lia a venda (`type = 'sell'`), e o material da OS sai do estoque num `production_sell`: o estoque caía e o
 * custo não aparecia em lugar nenhum. `production_sell` também é o consumo da Fabricação e o tecido mandado à facção, que já
 * entram no custo do produto pronto; por isso só conta a saída marcada com `SUB_TIPO` por quem dá baixa em OS.
 *
 * A saída desfeita vira rascunho e deixa de contar. A empresa que não quiser desliga a regra; ausente = ligada (ADR 0514).
 * Tier 0: `$businessId` em toda leitura.
 */
final class CustoDoMaterialDaOs
{
    /** Marca, em `transactions.sub_type`, a saída de estoque que é consumo de uma OS. */
    public const SUB_TIPO = 'consumo_os';

    public const REGRA = 'material_da_os_no_lucro';

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /** O que o Lucro e prejuízo desconta: zero na empresa que desligou a regra. */
    public function noLucro(int $businessId, ?string $de, ?string $ate, mixed $localId = null, mixed $userId = null, mixed $locais = 'all'): float
    {
        return $this->regras->ligada($businessId, self::REGRA) ? $this->doPeriodo($businessId, $de, $ate, $localId, $userId, $locais) : 0.0;
    }

    /** Custo pelos lotes que saíram, a mesma base do custo da venda (`getGrossProfit`), com ou sem a regra. */
    public function doPeriodo(int $businessId, ?string $de, ?string $ate, mixed $localId = null, mixed $userId = null, mixed $locais = 'all'): float
    {
        return (float) $this->saidas($businessId, $de, $ate, $localId, $userId, $locais)
            ->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')
            ->join('transaction_sell_lines_purchase_lines as m', 'm.sell_line_id', '=', 'l.id')
            ->join('purchase_lines as pl', 'pl.id', '=', 'm.purchase_line_id')
            ->selectRaw('COALESCE(SUM((m.quantity - m.qty_returned) * pl.purchase_price_inc_tax), 0) as custo')->value('custo');
    }

    /** Segundo caminho (regra mestre): o custo gravado na própria saída quando ela aconteceu. @return array{saidas: int, custo: float} */
    public function gravadoNasSaidas(int $businessId, ?string $de, ?string $ate): array
    {
        $r = $this->saidas($businessId, $de, $ate, null, null, 'all')->selectRaw('COUNT(*) as n, COALESCE(SUM(t.final_total), 0) as custo')->first();

        return ['saidas' => (int) $r->n, 'custo' => (float) $r->custo];
    }

    private function saidas(int $businessId, ?string $de, ?string $ate, mixed $localId, mixed $userId, mixed $locais): Builder
    {
        return DB::table('transactions as t')->where('t.business_id', $businessId)->where('t.type', 'production_sell')->where('t.status', 'final')->where('t.sub_type', self::SUB_TIPO)
            ->when(! empty($de) && ! empty($ate), fn (Builder $q) => $q->whereDate('t.transaction_date', '>=', $de)->whereDate('t.transaction_date', '<=', $ate))
            ->when(! empty($locais) && $locais !== 'all', fn (Builder $q) => $q->whereIn('t.location_id', (array) $locais))
            ->when(! empty($localId), fn (Builder $q) => $q->where('t.location_id', $localId))
            ->when(! empty($userId), fn (Builder $q) => $q->where('t.created_by', $userId));
    }
}

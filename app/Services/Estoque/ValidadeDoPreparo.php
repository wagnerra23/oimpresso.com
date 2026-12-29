<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Validade e etiqueta do que a ordem de fabricação preparou (US-ESTOQUE-050), na empresa que ligou `validade_do_preparo`.
 *
 *   validade = hora do preparo (a da ordem ao finalizar) + prazo do cadastro do produto (`products.expiry_period`)
 *
 * O prazo em dias aceita fração: 0,5 são 12 horas. O lote guarda só o dia; a hora fica em `mfg_preparos` e sai na etiqueta.
 * A data e o lote digitados na ordem valem sobre os calculados. Tier 0: a empresa é sempre explícita.
 */
final class ValidadeDoPreparo
{
    public const REGRA = 'validade_do_preparo';

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    /** Chamado dentro da transação que finaliza a ordem, com a linha do produto pronto já gravada. */
    public function aplicar(int $empresa, int $ordemId): void
    {
        if (! $this->regras->ligada($empresa, self::REGRA)) {
            return;
        }
        $o = DB::table('transactions as t')->join('purchase_lines as l', 'l.transaction_id', '=', 't.id')->join('products as p', 'p.id', '=', 'l.product_id')->join('business as b', 'b.id', '=', 't.business_id')
            ->where('t.business_id', $empresa)->where('t.type', 'production_purchase')->where('t.id', $ordemId)
            ->first(['t.transaction_date', 't.ref_no', 't.created_by', 'l.id as linha', 'l.exp_date', 'l.lot_number', 'p.expiry_period', 'p.expiry_period_type', 'b.enable_product_expiry', 'b.enable_lot_number']);
        if ($o === null) {
            return;
        }
        $vence = $o->enable_product_expiry && $o->exp_date === null ? self::vence((string) $o->transaction_date, (float) $o->expiry_period, $o->expiry_period_type) : null;
        $lote = $o->enable_lot_number && trim((string) $o->lot_number) === '' ? (string) $o->ref_no : null;
        $linha = array_filter(['exp_date' => $vence?->toDateString(), 'lot_number' => $lote], fn ($v) => $v !== null);
        if ($linha !== []) {
            DB::table('purchase_lines')->where('id', $o->linha)->where('transaction_id', $ordemId)->update($linha + ['updated_at' => now()]);
        }
        DB::table('mfg_preparos')->updateOrInsert(['transaction_id' => $ordemId], ['business_id' => $empresa, 'preparado_em' => $o->transaction_date,
            'validade_em' => $vence?->toDateTimeString(), 'lote' => $lote, 'feito_por' => auth()->id() ?? $o->created_by, 'created_at' => now(), 'updated_at' => now()]);
    }

    /** A ordem reaberta perde a data e o lote que o sistema pôs; o que foi digitado fica. Vale mesmo com a regra já desligada. */
    public function desfazer(int $empresa, int $ordemId): void
    {
        $feito = DB::table('mfg_preparos')->where('business_id', $empresa)->where('transaction_id', $ordemId)->first();
        if ($feito === null) {
            return;
        }
        if ($feito->validade_em !== null) {
            DB::table('purchase_lines')->where('transaction_id', $ordemId)->whereDate('exp_date', substr((string) $feito->validade_em, 0, 10))->update(['exp_date' => null]);
        }
        if ($feito->lote !== null) {
            DB::table('purchase_lines')->where('transaction_id', $ordemId)->where('lot_number', $feito->lote)->update(['lot_number' => null]);
        }
        DB::table('mfg_preparos')->where('id', $feito->id)->delete();
    }

    /**
     * O que vai na etiqueta da ordem finalizada. Nulo sem a regra, ou se a ordem não é desta empresa, de uma filial que a
     * pessoa vê, ou ainda está em rascunho.
     *
     * @param  list<int>|null  $filiais  nulo = todas
     * @return array{ordem_id: int, variation_id: int, lote: string, preparo: string, validade: string|null, por: string}|null
     */
    public function daOrdem(int $empresa, ?array $filiais, int $ordemId): ?array
    {
        if (! $this->regras->ligada($empresa, self::REGRA)) {
            return null;
        }
        $o = DB::table('transactions as t')->join('purchase_lines as l', 'l.transaction_id', '=', 't.id')
            ->leftJoin('mfg_preparos as m', fn ($j) => $j->on('m.transaction_id', '=', 't.id')->on('m.business_id', '=', 't.business_id'))
            ->leftJoin('users as u', fn ($j) => $j->whereRaw('u.id = COALESCE(m.feito_por, t.created_by)'))
            ->where('t.business_id', $empresa)->where('t.type', 'production_purchase')->where('t.mfg_is_final', 1)->where('t.id', $ordemId)
            ->when($filiais !== null, fn ($q) => $q->whereIn('t.location_id', $filiais))
            ->selectRaw('l.variation_id, l.lot_number, l.exp_date, t.ref_no, COALESCE(m.preparado_em, t.transaction_date) as preparado_em, m.validade_em, '.Listas::pessoa().' as por')->first();
        if ($o === null) {
            return null;
        }

        return [
            'ordem_id' => $ordemId, 'variation_id' => (int) $o->variation_id, 'lote' => trim((string) $o->lot_number) ?: (string) $o->ref_no,
            'preparo' => CarbonImmutable::parse($o->preparado_em)->format('d/m/Y H:i'),
            'validade' => match (true) {
                $o->validade_em !== null => CarbonImmutable::parse($o->validade_em)->format('d/m/Y H:i'),
                $o->exp_date !== null => CarbonImmutable::parse($o->exp_date)->format('d/m/Y'),
                default => null,
            },
            'por' => (string) $o->por,
        ];
    }

    public static function vence(string $preparo, float $prazo, ?string $tipo): ?CarbonImmutable
    {
        if ($prazo <= 0) {
            return null;
        }
        $de = CarbonImmutable::parse($preparo);

        return match ($tipo) {
            'days' => $de->addMinutes((int) round($prazo * 1440)),
            // A parte quebrada do mês conta como mês de 30 dias.
            'months' => $de->addMonthsNoOverflow((int) floor($prazo))->addMinutes((int) round(($prazo - floor($prazo)) * 43200)),
            default => null,
        };
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\TaxRate;
use App\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * A venda ou o orçamento gravado com um desconto maior que o valor: qual desconto o total gravado conta? (UC-SEDIT-55)
 *
 * A edição calcula o total por diferença sobre o que está gravado. Com R$ 500,00 de desconto em 213,90 o total ficou travado em zero,
 * e a diferença devolvia os 286,10 que nunca foram cobrados. Com 5093% (era 5,093%, ver UC-VALC-09), devolvia 10.000,00 a mais.
 *
 * Só lê. O desconto gravado não muda.
 */
final class DescontoQueNaoCabia
{
    /**
     * Null quando o desconto gravado cabe na venda, que é o caso de quase todas: a conta da edição segue a de sempre.
     * `mil` diz que o gravado é um número de três casas lido como milhar, e que o total foi cobrado com ele dividido por mil.
     *
     * O desconto é sobre os itens já sem o desconto de cada um; `do_item` é o que o preço final das linhas não traz, por linha.
     *
     * @return array{discount_type: string, discount_amount: float, mil: bool, do_item: array<int, float>}|null
     */
    public static function daVenda(Transaction $venda): ?array
    {
        $tipo = $venda->discount_type === 'percentage' ? 'percentage' : 'fixed';
        $valor = (float) $venda->getRawOriginal('discount_amount');
        if ($valor <= 0) {
            return null;
        }
        [$itens, $porLinha, $quantas] = self::itens((int) $venda->id);
        $doItem = array_sum($porLinha);
        $n = fn (string $campo): float => (float) $venda->getRawOriginal($campo);
        $extras = self::extras($venda, $itens);
        $folga = 0.01 * ($quantas + 1); // a tela arredonda linha por linha
        if ($valor <= ($tipo === 'percentage' ? 100.01 : $itens - $doItem + $extras + $folga)) {
            return null;
        }

        $imposto = 1 + (float) (empty($venda->tax_id) ? 0 : TaxRate::where('business_id', $venda->business_id)->whereKey($venda->tax_id)->value('amount')) / 100;
        $fora = $extras + $n('round_off_amount') - $n('rp_redeemed_amount');
        $porMil = $valor / 1000;
        $cobrado = $tipo === 'percentage' ? ($itens - $doItem) * (1 - $porMil / 100) : $itens - $doItem - $porMil;
        if ($valor >= 1000 && abs($cobrado * $imposto + $fora - $n('final_total')) <= $folga) {
            return ['discount_type' => $tipo, 'discount_amount' => $porMil, 'mil' => true, 'do_item' => $porLinha];
        }

        return ['discount_type' => 'fixed', 'discount_amount' => round($itens - $doItem - ($n('final_total') - $fora) / $imposto, 4), 'mil' => false, 'do_item' => $porLinha];
    }

    /** Frete, embalagem e despesas: o que a venda cobra além dos itens. */
    public static function extras(Transaction $venda, float $itens): float
    {
        $n = fn (string $campo): float => (float) $venda->getRawOriginal($campo);
        $embalagem = $venda->packing_charge_type === 'percent' ? $itens * $n('packing_charge') / 100 : $n('packing_charge');

        return $n('shipping_charges') + $embalagem + $n('additional_expense_value_1') + $n('additional_expense_value_2')
            + $n('additional_expense_value_3') + $n('additional_expense_value_4');
    }

    /** O desconto que a edição mandou é o mesmo que já estava gravado? */
    public static function igual(Transaction $venda, ?string $tipo, float $valor): bool
    {
        return ($venda->discount_type ?: 'fixed') === ($tipo ?: 'fixed') && abs((float) $venda->getRawOriginal('discount_amount') - $valor) < 0.00005;
    }

    /**
     * O desconto do item que o preço final da linha não traz: a venda nova em React manda e grava o preço cheio, com o desconto à parte,
     * em R$ da linha inteira. Nas outras telas o preço final já vem com ele, e a resposta é zero.
     */
    public static function doItem(float $quantidade, float $precoFinal, float $precoCheio, ?string $tipo, float $desconto): float
    {
        if ($desconto <= 0 || $precoFinal < $precoCheio - 0.005) {
            return 0.0;
        }
        $bruto = $quantidade * $precoFinal;

        return $tipo === 'percentage' ? $bruto * $desconto / 100 : min($desconto, $bruto);
    }

    /**
     * Soma das linhas pelo preço final, com os adicionais; o desconto de item que esse preço não traz, por linha; e quantas linhas são.
     *
     * @return array{0: float, 1: array<int, float>, 2: int}
     */
    private static function itens(int $venda): array
    {
        $linhas = DB::table('transaction_sell_lines')->where('transaction_id', $venda)
            ->where(fn ($q) => $q->whereNull('parent_sell_line_id')->orWhere('children_type', 'modifier'))
            ->get(['id', 'quantity', 'unit_price_inc_tax', 'unit_price_before_discount', 'line_discount_type', 'line_discount_amount']);
        $itens = 0.0;
        $doItem = [];
        foreach ($linhas as $l) {
            $itens += (float) $l->quantity * (float) $l->unit_price_inc_tax;
            $doItem[(int) $l->id] = self::doItem((float) $l->quantity, (float) $l->unit_price_inc_tax, (float) $l->unit_price_before_discount, $l->line_discount_type, (float) $l->line_discount_amount);
        }

        return [$itens, $doItem, $linhas->count()];
    }
}

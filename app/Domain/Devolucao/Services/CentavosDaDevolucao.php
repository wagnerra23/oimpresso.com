<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Transaction;
use App\TransactionSellLine;
use Illuminate\Support\Collection;

/**
 * Os centavos da devolução, de venda (UC-DVREG-34) e de compra (UC-DCREG-25), 2027-01-02. Só conta, não grava.
 *
 * A conta do ProductUtil sai com quatro casas: 20,25 com 10% dava 18,2250, que o Financeiro lia como
 * 18,23 numa venda de 18,22, e sobrava uma conta a pagar de R$ 0,01.
 *
 *  1. Cada parte vai ao centavo antes da soma: 20,25 − 2,03 = 18,22.
 *  2. A devolução que leva o que faltava da venda fecha com o que foi pago pelos itens, e a sobra do
 *     arredondamento das parciais entra nela: 100,05 com 10% devolvido em três vezes soma 90,04.
 *
 * Só o tamanho do arredondamento é acertado. Diferença maior é escolha de quem registrou (desconto
 * mudado, preço da etiqueta) e fica como está.
 */
final class CentavosDaDevolucao
{
    /**
     * @param  array{total_before_tax:float|int, tax:float|int, discount:float|int, final_total:float|int}  $totais  do ProductUtil::calculateInvoiceTotal
     * @return array{total_before_tax:float, tax:float, discount:float, final_total:float}
     */
    public function arredondar(array $totais, int $precisao = 2): array
    {
        $antes = self::centavos((float) $totais['total_before_tax'], $precisao);
        $desconto = self::centavos((float) $totais['discount'], $precisao);
        $imposto = self::centavos((float) $totais['tax'], $precisao);

        return ['total_before_tax' => $antes, 'tax' => $imposto, 'discount' => $desconto, 'final_total' => self::centavos($antes - $desconto + $imposto, $precisao)];
    }

    /**
     * O acerto da devolução que leva o que faltava: positivo quando falta devolver, negativo quando
     * passaria do pago. 0 quando não há o que acertar.
     *
     * @param  Collection<int, TransactionSellLine>  $linhas
     * @param  array<int, float>  $voltou  sell_line_id => tudo o que já voltou, com esta, na unidade base
     * @param  float  $devolvido  a soma das devoluções da venda, com esta
     * @param  int  $vezes  em quantas devoluções
     * @param  float  $folgaDoPreco  o que o preço unitário ao centavo muda no total dos itens
     */
    public function acerto(Transaction $venda, Collection $linhas, array $voltou, float $devolvido, int $vezes, float $folgaDoPreco = 0.0): float
    {
        foreach ($linhas as $linha) {
            if (! OcorrenciaDevolucaoVenda::ehPecaDeKit($linha) && abs((float) $linha->quantity - ($voltou[(int) $linha->id] ?? 0.0)) > 0.00005) {
                return 0.0;
            }
        }

        return $this->diferenca($this->pagoPelosItens($venda), $devolvido, $vezes + $linhas->count(), $folgaDoPreco);
    }

    /** O que falta do devido, quando cabe em um centavo por conta arredondada; senão 0. */
    public function diferenca(float $devido, float $devolvido, int $contas, float $folga = 0.0): float
    {
        $falta = self::centavos($devido - $devolvido);

        return abs($falta) <= 0.01 * $contas + $folga + 0.00001 ? $falta : 0.0;
    }

    /**
     * Um centavo sai do desconto; mais que isso é do preço unitário e sai do valor dos itens.
     *
     * @param  array{total_before_tax:float, tax:float, discount:float, final_total:float}  $totais
     * @return array{total_before_tax:float, tax:float, discount:float, final_total:float}
     */
    public function comAcerto(array $totais, float $acerto): array
    {
        $onde = abs($acerto) < 0.011 && $totais['discount'] > 0 ? 'discount' : 'total_before_tax';
        $totais[$onde] = round($totais[$onde] + ($onde === 'discount' ? -$acerto : $acerto), 4);
        $totais['final_total'] = round($totais['final_total'] + $acerto, 4);

        return $totais;
    }

    /** O total da venda sem frete, despesas, arredondamento e resgate de pontos, que a devolução não devolve. */
    private function pagoPelosItens(Transaction $venda): float
    {
        $v = fn (string $campo): float => (float) $venda->getAttribute($campo);

        return $v('final_total') - $v('shipping_charges') - $v('packing_charge') - $v('round_off_amount') + $v('rp_redeemed_amount')
            - $v('additional_expense_value_1') - $v('additional_expense_value_2') - $v('additional_expense_value_3') - $v('additional_expense_value_4');
    }

    /** Meio centavo sobe, sem o resto binário: 2,025 é 2,03. */
    private static function centavos(float $valor, int $precisao = 2): float
    {
        return round(round($valor, 6), $precisao) + 0.0;
    }
}

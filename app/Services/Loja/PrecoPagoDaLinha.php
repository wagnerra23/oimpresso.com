<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Transaction;
use App\TransactionSellLine;
use Illuminate\Support\Collection;

/**
 * Quanto a cliente pagou por peça quando a linha teve desconto (caso P48, UC-VLOJ-69 e 74).
 *
 * A tela da venda grava `unit_price_inc_tax` cheio e o desconto ao lado; o PDV antigo e a edição gravam o preço já
 * líquido. A devolução usa `unit_price_inc_tax`, então a peça de 80,00 vendida por 60,00 voltava como vale de 80,00.
 * E o desconto em R$ é da LINHA na tela da venda e da PEÇA na V3.
 *
 * Em vez de adivinhar pela origem, a conta é conferida contra o total que a cliente pagou: vale a leitura que fecha
 * com `final_total`, a mais perto dele. No empate, a de hoje (preço gravado); se nenhuma fecha, nada muda.
 *
 * Só lê. Atrás da chave `troca_pelo_valor_pago`.
 */
final class PrecoPagoDaLinha
{
    /** Folga por venda, em reais (preço unitário arredondado na tela). */
    private const FOLGA = 0.02;

    /** Quantos fluxos em curso exigem o valor pago mesmo com a chave desligada. */
    private static int $exigido = 0;

    /** @var array<int, array<int, float>> fatores por venda, no pedido */
    private array $memo = [];

    public function __construct(private readonly RegrasDaLoja $regras) {}

    /**
     * Na troca de presente quem recebe o crédito não é quem comprou: vale sempre o que foi pago pela peça,
     * com ou sem a chave `troca_pelo_valor_pago` (UC-VLOJ-239).
     *
     * @template T
     *
     * @param  callable(): T  $acao
     * @return T
     */
    public static function peloValorPago(callable $acao): mixed
    {
        self::$exigido++;
        try {
            return $acao();
        } finally {
            self::$exigido--;
        }
    }

    /** Por quanto multiplicar o preço gravado na linha para chegar ao que foi pago. 1 = o gravado já é o pago. */
    public function fator(int $businessId, TransactionSellLine $linha): float
    {
        if ((float) $linha->line_discount_amount <= 0) {
            return 1.0;
        }
        if (self::$exigido === 0 && ! $this->regras->ligada($businessId, 'troca_pelo_valor_pago')) {
            return 1.0;
        }
        $vendaId = (int) $linha->transaction_id;
        $this->memo[$vendaId] ??= $this->fatores(Transaction::query()->where('business_id', $businessId)->findOrFail($vendaId));

        return $this->memo[$vendaId][(int) $linha->id] ?? 1.0;
    }

    /**
     * Para o relatório (UC-VLOJ-163): por quanto multiplicar o preço gravado de cada linha para chegar ao que foi pago
     * por ela, já com o desconto geral e os pontos rateados. Sem chave, porque só lê e não muda crédito de ninguém.
     *
     * @param  list<int>  $vendas
     * @return array<int, float> por linha
     */
    public function fatoresDasVendas(int $businessId, array $vendas): array
    {
        $saida = [];
        foreach (array_chunk(array_values(array_unique($vendas)), 500) as $lote) {
            $porVenda = TransactionSellLine::query()->whereIn('transaction_id', $lote)->get()->groupBy('transaction_id');
            foreach (Transaction::query()->where('business_id', $businessId)->whereKey($lote)->get() as $venda) {
                $linhas = $porVenda->get($venda->id, collect());
                $proprias = $linhas->whereNull('parent_sell_line_id');
                $fatores = $this->fatores($venda, $proprias);
                $soma = $proprias->sum(fn ($l) => (float) $l->quantity * (float) $l->unit_price_inc_tax * ($fatores[(int) $l->id] ?? 1.0));
                $geral = 1.0;
                if ($soma > 0) {
                    $desconto = (float) $venda->getAttribute('discount_amount');
                    $emReais = ($venda->getAttribute('discount_type') === 'percentage' ? $soma * $desconto / 100 : $desconto)
                        + (float) $venda->getAttribute('rp_redeemed_amount');
                    $geral = min(1.0, max(0.0, 1 - $emReais / $soma));
                }
                foreach ($linhas as $l) {
                    $saida[(int) $l->id] = ($fatores[(int) $l->id] ?? 1.0) * $geral;
                }
            }
        }

        return $saida;
    }

    /**
     * Para o papel e a gaveta da venda (UC-V465): por quanto multiplicar o preço gravado de cada linha para chegar ao
     * total dela, só com o desconto da própria linha. Vazio = o gravado já é o líquido, ou nenhuma leitura fecha.
     *
     * @return array<int, float> por linha
     */
    public function daPropriaLinha(Transaction $venda): array
    {
        return $this->fatores($venda);
    }

    /**
     * @param  Collection<int, TransactionSellLine>|null  $linhas
     * @return array<int, float> por linha; vazio quando o preço gravado já é o pago ou nenhuma leitura fecha
     */
    private function fatores(Transaction $venda, ?Collection $linhas = null): array
    {
        $linhas ??= TransactionSellLine::query()->where('transaction_id', $venda->id)->whereNull('parent_sell_line_id')->get();
        // Com menos de 1 m² e desconto pequeno, mais de uma leitura cabe na folga: vale a mais perto do total (UC-VSHOW-54).
        $melhor = [];
        $menor = $this->distancia($venda, $linhas, []);
        $menor = $menor > self::FOLGA ? INF : $menor;
        foreach (['linha', 'peca'] as $leitura) {
            if ($menor < 0.005) {
                break;
            }
            $fatores = [];
            foreach ($linhas as $l) {
                $fatores[(int) $l->id] = $this->fatorDa($l, $leitura);
            }
            $distancia = $this->distancia($venda, $linhas, $fatores);
            if ($distancia <= self::FOLGA && $distancia < $menor - 0.005) {
                [$melhor, $menor] = [$fatores, $distancia];
            }
        }

        return $melhor;
    }

    private function fatorDa(TransactionSellLine $linha, string $leitura): float
    {
        $cheio = (float) $linha->unit_price_before_discount;
        $desconto = (float) $linha->line_discount_amount;
        if ($cheio <= 0 || $desconto <= 0) {
            return 1.0;
        }
        if ((string) $linha->line_discount_type === 'percentage') {
            return max(0.0, 1 - $desconto / 100);
        }
        $quantidade = (float) $linha->quantity;
        // Item por medida vende menos de 1 (0,121 m²): o desconto da linha se divide pela quantidade de verdade.
        $porPeca = $leitura === 'linha' && $quantidade > 0 ? $desconto / $quantidade : $desconto;

        return max(0.0, 1 - $porPeca / $cheio);
    }

    /**
     * Total da linha em centavos, meio para cima, a mesma conta da tela de venda (`totalDaLinha`, UC-V465). O `round`
     * direto lê o resto do float: 0,15 × 49,90 dá 7,48499999999999943 e perderia o centavo que a tela somou.
     */
    public static function total(float $quantidade, float $preco, float $fator = 1.0): float
    {
        return round((float) sprintf('%.12E', $quantidade * $preco * $fator * 100)) / 100;
    }

    /**
     * Para a janela antiga e o extrato do cliente, que recebem a venda em formatos diferentes: a mesma `daPropriaLinha`.
     * Sem desconto em nenhuma linha, nem consulta.
     *
     * @return array<int, float> por linha
     */
    public function daJanela(int $businessId, object $venda): array
    {
        $linha = collect($venda->sell_lines ?? [])->first(fn ($l) => (float) $l->line_discount_amount > 0);
        if ($linha === null) {
            return [];
        }
        $gravada = Transaction::query()->where('business_id', $businessId)->find((int) $linha->transaction_id);

        return $gravada === null ? [] : $this->daPropriaLinha($gravada);
    }

    /**
     * Quanto a soma das linhas, com o desconto geral e o que entra por fora, fica longe do total que a cliente pagou.
     *
     * @param  Collection<int, TransactionSellLine>  $linhas
     * @param  array<int, float>  $fatores
     */
    private function distancia(Transaction $venda, Collection $linhas, array $fatores): float
    {
        $soma = 0.0;
        foreach ($linhas as $l) {
            $soma += self::total((float) $l->quantity, (float) $l->unit_price_inc_tax, $fatores[(int) $l->id] ?? 1.0);
        }
        $desconto = (float) $venda->getAttribute('discount_amount');
        $soma -= $venda->getAttribute('discount_type') === 'percentage' ? $soma * $desconto / 100 : $desconto;
        $porFora = 0.0;
        foreach (['tax_amount', 'shipping_charges', 'packing_charge', 'round_off_amount', 'additional_expense_value_1',
            'additional_expense_value_2', 'additional_expense_value_3', 'additional_expense_value_4'] as $campo) {
            $porFora += (float) $venda->getAttribute($campo);
        }
        $total = $soma + $porFora - (float) $venda->getAttribute('rp_redeemed_amount');

        return abs($total - (float) $venda->final_total);
    }
}

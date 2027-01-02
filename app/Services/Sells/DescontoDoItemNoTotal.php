<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\TaxRate;
use App\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Quanto de desconto de item a conta das linhas não traz, antes e depois da edição (UC-SEDIT-57).
 *
 * A venda nova e a venda da gráfica gravam o preço final da linha CHEIO, com o desconto ao lado; só o total vem com ele. A edição
 * calcula o total por diferença sobre o preço final: 3 peças de 100,00 com 10% (270,00), mudadas para 2, iam a 170,00 em vez de 180,00.
 *
 * O desconto em R$ tem duas leituras: da linha inteira (venda nova) e da peça (gráfica e edição). Vale a que fecha com o total gravado.
 *
 * Só lê. Linha gravada já com o desconto no preço (PDV antigo, edição) não entra na conta.
 */
final class DescontoDoItemNoTotal
{
    public const LINHA = 'linha';

    public const PECA = 'peca';

    /** O total gravado é o das linhas sem o desconto: venda vinda de fora, que guardou o desconto só como informação. */
    public const NADA = 'nada';

    /** Qual leitura do desconto fecha com o total gravado. No empate, a da peça, que é a que as telas de edição mostram. */
    public static function leitura(Transaction $venda): string
    {
        $linhas = self::gravadas($venda);
        $soma = fn (string $leitura): float => array_sum(self::porLinha($linhas, $leitura));
        [$linha, $peca] = [$soma(self::LINHA), $soma(self::PECA)];
        if ($linha <= 0 && $peca <= 0) {
            return self::PECA;
        }
        $itens = (float) DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)
            ->where(fn ($q) => $q->whereNull('parent_sell_line_id')->orWhere('children_type', 'modifier'))
            ->sum(DB::raw('quantity * unit_price_inc_tax'));
        $longe = fn (float $desconto): float => abs(self::total($venda, $itens - $desconto) - (float) $venda->getRawOriginal('final_total'));
        $folga = 0.01 * (count($linhas) + 1); // a tela arredonda linha por linha
        if ($longe(0.0) <= $folga && min($longe($linha), $longe($peca)) > $folga) {
            return self::NADA;
        }

        return $longe($linha) < $longe($peca) - 0.005 ? self::LINHA : self::PECA;
    }

    /** @return array<int, float> por linha gravada, o desconto que o preço final dela não traz */
    public static function gravado(Transaction $venda, string $leitura): array
    {
        return self::porLinha(self::gravadas($venda), $leitura);
    }

    /**
     * O mesmo, nas linhas que a tela mandou. A linha que volta com o preço e o desconto gravados segue a leitura da venda;
     * a nova, ou a que mudou, é por peça, como a tela de edição mostra.
     *
     * @param  array<mixed>  $itens
     * @param  callable(mixed): float  $n
     */
    public static function enviado(Transaction $venda, array $itens, string $leitura, callable $n): float
    {
        $gravadas = self::gravadas($venda);
        $soma = 0.0;
        foreach (array_filter($itens, 'is_array') as $i) {
            $igual = self::igual($gravadas[(int) ($i['transaction_sell_lines_id'] ?? 0)] ?? null, $i, $n);
            $soma += self::foraDoPreco($n($i['quantity'] ?? 0), $n($i['unit_price_inc_tax'] ?? 0), $n($i['unit_price'] ?? 0), $n($i['item_tax'] ?? 0),
                (string) ($i['line_discount_type'] ?? '') ?: 'fixed', $n($i['line_discount_amount'] ?? 0), $igual ? $leitura : self::PECA);
        }

        return $soma;
    }

    /**
     * A tela antiga e a integração fazem a própria conta, e leem R$ 10,00 da linha inteira como R$ 10,00 por peça, e 5093% ao pé da letra:
     * abrir e salvar sem mexer mudava o total. Aqui, a linha que volta como estava volta também com o preço final gravado.
     *
     * @param  array<mixed>  $itens
     * @param  callable(mixed): float  $n
     * @return array{0: array<mixed>, 1: float} os itens, e quanto falta somar aos itens do total que elas calcularam
     */
    public static function mantidas(Transaction $venda, array $itens, callable $n): array
    {
        $gravadas = self::gravadas($venda);
        if (array_sum(self::porLinha($gravadas, self::PECA)) <= 0) {
            return [$itens, 0.0];
        }
        $leitura = self::leitura($venda);
        $falta = 0.0;
        foreach ($itens as $k => $i) {
            $l = is_array($i) ? ($gravadas[(int) ($i['transaction_sell_lines_id'] ?? 0)] ?? null) : null;
            if ($l === null || self::porLinha([$l], self::PECA)[0] <= 0 || ! self::igual($l, $i, $n, 0.0051)) {
                continue;
            }
            [$qtd, $mult] = [$n($i['quantity'] ?? 0), self::multiplicador($i)];
            $cheio = (float) $l->unit_price_inc_tax * $mult;
            $certo = $qtd * $cheio - self::foraDoPreco($qtd * $mult, (float) $l->unit_price_inc_tax, (float) $l->unit_price_before_discount, (float) $l->item_tax,
                (string) $l->line_discount_type, (float) $l->line_discount_amount, $leitura);
            $diferenca = $certo - $qtd * $n($i['unit_price_inc_tax'] ?? 0);
            if (abs($diferenca) > 0.005 * $qtd + 0.005) { // menos que isso é o arredondamento da tela
                $itens[$k]['unit_price_inc_tax'] = $cheio;
                $falta += $diferenca;
            }
        }

        return [$itens, $falta];
    }

    /**
     * O pedido da tela antiga com as linhas mantidas e o total certo. Quem manda o preço cheio e o total já descontado fica como está:
     * só se acerta o total que é mesmo a soma das linhas ao pé da letra.
     *
     * @param  array<string, mixed>  $input
     * @param  callable(mixed): float  $n
     * @return array<string, mixed>
     */
    public static function naTelaAntiga(Transaction $venda, array $input, callable $n): array
    {
        [$itens, $falta] = self::mantidas($venda, $input['products'], $n);
        if ($falta == 0.0) {
            return $input;
        }
        $soma = 0.0;
        foreach (array_filter($input['products'], 'is_array') as $i) {
            $soma += $n($i['quantity'] ?? 0) * $n($i['unit_price_inc_tax'] ?? 0);
            foreach ((array) ($i['modifier_price'] ?? []) as $k => $preco) {
                $soma += $n($preco) * $n($i['modifier_quantity'][$k] ?? 0);
            }
        }
        $tipo = (string) ($input['discount_type'] ?? 'fixed');
        $desconto = $n($input['discount_amount'] ?? 0);
        $pesa = fn (float $valor): float => self::noTotal($valor, (int) $venda->business_id, $tipo, $desconto, $input['tax_rate_id'] ?? null);
        $embalagem = $n($input['packing_charge'] ?? 0);
        $fora = ($input['packing_charge_type'] ?? '') === 'percent' ? $soma * $embalagem / 100 : $embalagem;
        foreach (['shipping_charges', 'additional_expense_value_1', 'additional_expense_value_2', 'additional_expense_value_3', 'additional_expense_value_4', 'round_off_amount'] as $campo) {
            $fora += $n($input[$campo] ?? 0);
        }
        $aoPeDaLetra = $pesa($soma - ($tipo === 'percentage' ? 0.0 : $desconto)) + $fora - $n($input['rp_redeemed_amount'] ?? 0);
        $mandado = $n($input['final_total']);
        if (abs($mandado - $aoPeDaLetra) > abs($mandado - $aoPeDaLetra - $pesa($falta))) {
            return $input;
        }

        return ['products' => $itens, 'final_total' => number_format($mandado + $pesa($falta), 4, ',', '')] + $input;
    }

    /** Quanto a mais, ou a menos, o total tem quando a soma dos itens muda disto: o desconto geral em % e o imposto pesam sobre ela. */
    public static function noTotal(float $itens, int $empresa, ?string $tipo, float $desconto, mixed $imposto): float
    {
        $pct = empty($imposto) ? 0.0 : (float) TaxRate::where('business_id', $empresa)->whereKey($imposto)->value('amount');

        return $itens * ($tipo === 'percentage' ? 1 - $desconto / 100 : 1) * (1 + $pct / 100);
    }

    /**
     * A linha voltou com o preço e o desconto gravados?
     *
     * @param  array<string, mixed>  $i
     * @param  callable(mixed): float  $n
     */
    private static function igual(?\stdClass $antes, array $i, callable $n, float $folga = 0.00006): bool
    {
        $tipo = (string) ($i['line_discount_type'] ?? '') ?: 'fixed';
        $mult = self::multiplicador($i);

        return $antes !== null && ((string) $antes->line_discount_type ?: 'fixed') === $tipo
            && abs((float) $antes->unit_price_before_discount - $n($i['unit_price'] ?? 0) / $mult) < 0.0051
            && abs((float) $antes->line_discount_amount - $n($i['line_discount_amount'] ?? 0) / ($tipo === 'percentage' ? 1 : $mult)) < $folga;
    }

    /**
     * Vendida em caixa: a tela manda preço e desconto da caixa.
     *
     * @param  array<string, mixed>  $i
     */
    private static function multiplicador(array $i): float
    {
        return AlcadaDaVenda::multiplicador($i);
    }

    /** O desconto que o preço final da linha não traz. Zero quando ele já vem descontado. */
    public static function foraDoPreco(float $quantidade, float $precoFinal, float $precoCheio, float $imposto, string $tipo, float $desconto, string $leitura): float
    {
        if ($desconto <= 0 || $quantidade <= 0 || $leitura === self::NADA) {
            return 0.0;
        }
        // 5093% é 5,093% lido como milhar (UC-VALC-09): o total foi cobrado com ele dividido por mil.
        $pct = $desconto >= 1000 ? $desconto / 1000 : min($desconto, 100.0);
        $comDesconto = $tipo === 'percentage' ? $precoCheio * (1 - $pct / 100) : max(0.0, $precoCheio - $desconto);
        if ($precoFinal <= $comDesconto + $imposto + 0.005) {
            return 0.0;
        }
        $bruto = $quantidade * $precoFinal;

        return $tipo === 'percentage' ? $bruto * $pct / 100 : min($leitura === self::LINHA ? $desconto : $desconto * $quantidade, $bruto);
    }

    /** O total que a venda teria com esta soma de itens, com o desconto geral, o imposto e o que entra por fora. */
    private static function total(Transaction $venda, float $itens): float
    {
        $n = fn (string $campo): float => (float) $venda->getRawOriginal($campo);
        $cobrado = $itens - ($venda->discount_type === 'percentage' ? $itens * $n('discount_amount') / 100 : $n('discount_amount'));
        $imposto = empty($venda->tax_id) ? 0.0 : (float) TaxRate::where('business_id', $venda->business_id)->whereKey($venda->tax_id)->value('amount');

        return $cobrado * (1 + $imposto / 100) + DescontoQueNaoCabia::extras($venda, $itens) + $n('round_off_amount') - $n('rp_redeemed_amount');
    }

    /** @return array<int, \stdClass> linhas da venda, sem as peças do kit e os adicionais, por id */
    private static function gravadas(Transaction $venda): array
    {
        return DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)->whereNull('parent_sell_line_id')
            ->get(['id', 'quantity', 'unit_price_inc_tax', 'unit_price_before_discount', 'item_tax', 'line_discount_type', 'line_discount_amount'])->keyBy('id')->all();
    }

    /**
     * @param  array<int, \stdClass>  $linhas
     * @return array<int, float>
     */
    private static function porLinha(array $linhas, string $leitura): array
    {
        return array_map(fn (\stdClass $l): float => self::foraDoPreco((float) $l->quantity, (float) $l->unit_price_inc_tax, (float) $l->unit_price_before_discount,
            (float) $l->item_tax, (string) $l->line_discount_type, (float) $l->line_discount_amount, $leitura), $linhas);
    }
}

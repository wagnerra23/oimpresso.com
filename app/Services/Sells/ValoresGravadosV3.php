<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Transaction;
use App\TransactionSellLine;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Valores que a venda já tem e a Venda V3 não edita (UC-V457): entram no total da tela, aparecem no fechamento e
 * voltam no envio como estavam. Só leitura; a conta fica em `valores-gravados-dominio.ts`.
 */
final class ValoresGravadosV3
{
    /**
     * Null quando há imposto que a V3 não sabe refazer (por item, ou do pedido com a taxa excluída do cadastro).
     *
     * @param  Collection<int, TransactionSellLine>  $linhas
     * @return array{total: float, arredondamento: float, imposto: array{nome: string, taxa: float}|null, embalagem: array{tipo: string, valor: float}|null, despesas: list<array{nome: string, valor: float}>, pontos: float, icmsSt: float}|null
     */
    public function daVenda(Transaction $venda, Collection $linhas): ?array
    {
        $v = fn (string $coluna): float => (float) $venda->getRawOriginal($coluna);
        if ($linhas->contains(fn (TransactionSellLine $l): bool => ! empty($l->tax_id) || (float) $l->getRawOriginal('item_tax') !== 0.0)) {
            return null;
        }

        $imposto = null;
        if (! empty($venda->tax_id)) {
            $taxa = DB::table('tax_rates')->where('business_id', $venda->business_id)->where('id', $venda->tax_id)
                ->whereNull('deleted_at')->first(['name', 'amount']);
            if ($taxa === null) {
                return null;
            }
            $imposto = ['nome' => (string) $taxa->name, 'taxa' => (float) $taxa->amount];
        }

        $despesas = [];
        for ($i = 1; $i <= 4; $i++) {
            if ($v("additional_expense_value_{$i}") !== 0.0) {
                $despesas[] = ['nome' => trim((string) $venda->getAttribute("additional_expense_key_{$i}")), 'valor' => $v("additional_expense_value_{$i}")];
            }
        }

        return [
            'total' => $v('final_total'),
            'arredondamento' => $v('round_off_amount'),
            'imposto' => $imposto,
            // Como no Blade: sem tipo de serviço, a embalagem não entra na conta.
            'embalagem' => ! empty($venda->types_of_service_id) && $v('packing_charge') !== 0.0
                ? ['tipo' => $venda->packing_charge_type === 'percent' ? 'percent' : 'fixed', 'valor' => $v('packing_charge')]
                : null,
            'despesas' => $despesas,
            'pontos' => $v('rp_redeemed_amount'),
            'icmsSt' => $v('icms_st_valor'),
        ];
    }

    /**
     * O acréscimo que a tela pode mudar: o primeiro valor à parte. Null quando ele é da OS (mão de obra, serviço de
     * terceiro, peça sem cadastro), porque a nota separa esse valor pelo nome, ou quando está negativo.
     *
     * @return array{valor: string, motivo: string}|null
     */
    public static function acrescimoEditavel(Transaction $venda): ?array
    {
        $valor = (float) $venda->getRawOriginal('additional_expense_value_1');
        $motivo = trim((string) $venda->getAttribute('additional_expense_key_1'));
        if ($valor < 0 || str_ends_with($motivo, ' da OS')) {
            return null;
        }

        return ['valor' => number_format($valor, 2, ',', '.'), 'motivo' => $valor > 0 ? $motivo : ''];
    }

    /** @return array{unitarioComImposto: float, garantiaId: int|null, atendenteId: int|null, quantidadeSecundaria: float} */
    public static function daLinha(TransactionSellLine $linha): array
    {
        $garantia = DB::table('sell_line_warranties')->where('sell_line_id', $linha->id)->value('warranty_id');

        return [
            'unitarioComImposto' => (float) $linha->getRawOriginal('unit_price_inc_tax'),
            'garantiaId' => $garantia !== null ? (int) $garantia : null,
            'atendenteId' => ! empty($linha->res_service_staff_id) ? (int) $linha->res_service_staff_id : null,
            'quantidadeSecundaria' => (float) $linha->getRawOriginal('secondary_unit_quantity'),
        ];
    }
}

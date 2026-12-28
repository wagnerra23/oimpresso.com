<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Facades\DB;

/**
 * Faturar por entrega (US-COMVIS-046): cada entrega em partes vira uma venda das peças que saíram, e a venda da OS, no
 * fim, cobra só o que falta.
 *
 * Conta em centavos inteiros, sem perder nem criar centavo: o cobrado de uma peça até a entrega é
 *   piso(valor da peça × quantidade entregue ÷ quantidade da peça)
 * e a entrega cobra a diferença para o que já foi cobrado. A última fecha no valor exato da peça.
 * Instalação, frete, adicionais, desconto e visitas ficam para a venda final. Só calcula; quem grava é o OsViraVenda.
 */
final class FaturaPorEntrega
{
    /**
     * @param  array<int, array{cent: int, quantidade: int}>  $pecas  por item da OS
     * @param  array<int, int>  $entregue  quantidade entregue até agora, por item da OS
     * @param  array<int, int>  $cobrado   centavos já cobrados, por item da OS
     * @return array<int, int> centavos a cobrar agora, por item
     */
    public static function parcela(array $pecas, array $entregue, array $cobrado): array
    {
        $saida = [];
        foreach ($pecas as $id => $p) {
            $q = min($p['quantidade'], max(0, $entregue[$id] ?? 0));
            $ate = $p['quantidade'] > 0 ? intdiv($p['cent'] * $q, $p['quantidade']) : 0;
            if (($agora = $ate - ($cobrado[$id] ?? 0)) > 0) {
                $saida[$id] = $agora;
            }
        }

        return $saida;
    }

    /** @return array<int, int> centavos já cobrados por peça da OS */
    public static function cobrado(int $businessId, int $osId): array
    {
        $soma = [];
        foreach (DB::table('comvis_faturas_parciais')->where('business_id', $businessId)->where('os_id', $osId)->pluck('itens_json') as $json) {
            foreach (json_decode((string) $json, true) ?: [] as $id => $cent) {
                $soma[(int) $id] = ($soma[(int) $id] ?? 0) + (int) $cent;
            }
        }

        return $soma;
    }
}

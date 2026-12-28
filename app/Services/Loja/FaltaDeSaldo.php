<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use Illuminate\Support\Facades\DB;

/**
 * O que dizer quando a venda é recusada por falta de saldo (UC-VLOJ-809): a peça, quanto falta, em que loja e, se ela está
 * com uma cliente em condicional aberta desta loja, o número da condicional. Antes a frase vinha meio em inglês e a peça
 * que estava fora parecia erro de cadastro. Só lê; empresa e loja sempre explícitas.
 */
final class FaltaDeSaldo
{
    public function mensagem(int $businessId, int $locationId, int $variationId, float $falta): string
    {
        $peca = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $businessId)->where('v.id', $variationId)->first(['p.name', 'p.type', 'v.name as grade', 'v.sub_sku']);
        $nome = $peca === null ? 'esta peça' : trim($peca->name.($peca->type === 'variable' ? ', '.$peca->grade : '').($peca->sub_sku ? " ({$peca->sub_sku})" : ''));
        $loja = (string) DB::table('business_locations')->where('business_id', $businessId)->where('id', $locationId)->value('name');
        $frase = "Sem saldo de {$nome}".($loja === '' ? '' : " em {$loja}").': '.($falta === 1.0 ? 'falta 1' : 'faltam '.self::qtd($falta)).'.';

        $fora = DB::table('consignacao_remessa_itens as i')->join('consignacao_remessas as r', 'r.id', '=', 'i.remessa_id')
            ->where('r.business_id', $businessId)->where('i.business_id', $businessId)->where('r.location_id', $locationId)
            ->where('r.tipo', ConsignacaoRemessa::TIPO_CONDICIONAL)->where('r.estado', ConsignacaoRemessa::ESTADO_ABERTA)->where('i.variation_id', $variationId)
            ->groupBy('r.id', 'r.numero')->havingRaw('SUM(i.quantidade - i.quantidade_vendida - i.quantidade_devolvida) > 0')
            ->orderBy('r.id')->limit(3)->pluck(DB::raw('SUM(i.quantidade - i.quantidade_vendida - i.quantidade_devolvida) as q'), 'r.numero')
            ->map(fn ($q, $numero) => $numero.' ('.self::qtd((float) $q).')')->values()->all();

        return $fora === [] ? $frase : $frase.' Está com cliente em condicional: '.implode(', ', $fora).'.';
    }

    private static function qtd(float $q): string
    {
        return rtrim(rtrim(number_format($q, 4, ',', '.'), '0'), ',');
    }
}

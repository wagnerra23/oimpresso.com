<?php

declare(strict_types=1);

namespace Modules\Marketplaces\Listeners;

use App\Events\SaldoLivreMudou;
use App\VariationLocationDetails;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Marketplaces\Jobs\EnviarSaldoMercadoLivreJob;
use Modules\Marketplaces\Services\MercadoLivre\SaldoNoAnuncio;

/**
 * Saldo mudou: agenda o envio para o anúncio do Mercado Livre (o irmão de EstoqueMudouParaWoo). Custa uma consulta quando
 * o produto não tem anúncio. Falha aqui nunca derruba venda, compra ou ajuste.
 */
class EstoqueMudouParaMercadoLivre
{
    public static function aoSalvar(VariationLocationDetails $vld): void
    {
        if ($vld->wasRecentlyCreated || $vld->wasChanged('qty_available')) {
            self::agendar([(int) $vld->product_id]);
        }
    }

    public static function aoReservar(SaldoLivreMudou $evento): void
    {
        self::agendar($evento->produtos);
    }

    /** @param  list<int>  $produtos */
    private static function agendar(array $produtos): void
    {
        try {
            foreach (DB::table('mkt_listings')->whereIn('product_id', $produtos)->where('status', 'active')->distinct()->get(['business_id', 'product_id']) as $a) {
                if (app(SaldoNoAnuncio::class)->ligado((int) $a->business_id)) {
                    EnviarSaldoMercadoLivreJob::dispatch((int) $a->business_id, (int) $a->product_id)->delay(now()->addMinute())->afterCommit();
                }
            }
        } catch (\Throwable $e) {
            Log::warning('mercado livre: falha ao agendar envio de saldo', ['erro' => class_basename($e)]);
        }
    }
}

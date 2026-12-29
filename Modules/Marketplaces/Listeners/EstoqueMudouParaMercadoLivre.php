<?php

declare(strict_types=1);

namespace Modules\Marketplaces\Listeners;

use App\Events\SaldoLivreMudou;
use App\VariationLocationDetails;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Marketplaces\Jobs\EnviarSaldoMercadoLivreJob;
use Modules\Marketplaces\Services\MercadoLivre\SaldoNoAnuncio;

/**
 * Saldo mudou: agenda o envio para o anúncio do Mercado Livre (o irmão de EstoqueMudouParaWoo), do próprio produto e dos
 * kits que o levam. Custa duas consultas quando não há anúncio. Falha aqui nunca derruba venda, compra ou ajuste.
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
            $anuncios = DB::table('mkt_listings')->whereIn('product_id', $produtos)->where('status', 'active')->distinct()->get(['business_id', 'product_id']);
            foreach ($anuncios->concat(self::kitsAnunciados($produtos))->unique('product_id') as $a) {
                if (app(SaldoNoAnuncio::class)->ligado((int) $a->business_id)) {
                    EnviarSaldoMercadoLivreJob::dispatch((int) $a->business_id, (int) $a->product_id)->delay(now()->addMinute())->afterCommit();
                }
            }
        } catch (\Throwable $e) {
            Log::warning('mercado livre: falha ao agendar envio de saldo', ['erro' => class_basename($e)]);
        }
    }

    /**
     * Kits anunciados que têm um destes produtos na composição (UC-VLOJ-820): vendeu o componente, muda quantos kits cabem.
     * Só kits da mesma empresa do produto.
     *
     * @param  list<int>  $produtos
     * @return Collection<int, \stdClass>
     */
    private static function kitsAnunciados(array $produtos): Collection
    {
        $kits = DB::table('mkt_listings as l')
            ->join('products as p', fn ($j) => $j->on('p.id', '=', 'l.product_id')->on('p.business_id', '=', 'l.business_id'))
            ->join('variations as v', 'v.product_id', '=', 'p.id')
            ->where('l.status', 'active')->where('p.type', 'combo')->whereNull('v.deleted_at')
            ->whereIn('l.business_id', DB::table('products')->whereIn('id', $produtos)->select('business_id'))
            ->get(['l.business_id', 'l.product_id', 'v.combo_variations']);
        if ($kits->isEmpty()) {
            return $kits;
        }
        $variacoes = DB::table('variations')->whereIn('product_id', $produtos)->pluck('id')->map(fn ($id) => (int) $id)->all();

        return $kits->filter(fn (object $k) => array_intersect(
            array_map('intval', array_column((array) json_decode((string) $k->combo_variations, true), 'variation_id')), $variacoes,
        ) !== []);
    }
}

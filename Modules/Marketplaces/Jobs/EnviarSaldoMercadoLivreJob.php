<?php

declare(strict_types=1);

namespace Modules\Marketplaces\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUniqueUntilProcessing;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Marketplaces\Entities\Anuncio;
use Modules\Marketplaces\Entities\Marketplace;
use Modules\Marketplaces\Services\MercadoLivre\SaldoNoAnuncio;

/**
 * Manda o saldo de um produto para os anúncios dele no Mercado Livre. Único por empresa e produto e com atraso no envio,
 * como o da WooCommerce: uma rajada de baixas vira um envio só, com o saldo final. A trava solta quando o job começa, para
 * a venda feita durante o envio agendar outro.
 */
class EnviarSaldoMercadoLivreJob implements ShouldBeUniqueUntilProcessing, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 4;

    public int $uniqueFor = 600;

    public function __construct(public int $businessId, public int $productId) {}

    public function uniqueId(): string
    {
        return $this->businessId.':'.$this->productId;
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(SaldoNoAnuncio $saldo): void
    {
        if (! $saldo->ligado($this->businessId)) {
            return;
        }
        $falhou = null;
        // SUPERADMIN: job sem sessão; a empresa vai explícita na consulta.
        foreach (Anuncio::withoutGlobalScopes()->where('business_id', $this->businessId)->where('product_id', $this->productId)->where('status', 'active')
            ->whereIn('marketplace_id', Marketplace::query()->where('slug', Marketplace::MERCADO_LIVRE)->select('id'))->get() as $anuncio) {
            try {
                $saldo->enviar($anuncio);
            } catch (\Throwable $e) {
                $falhou = $e; // um anúncio que falha não segura os outros
            }
        }
        if ($falhou !== null) {
            throw $falhou;
        }
    }
}

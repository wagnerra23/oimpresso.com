<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;

/**
 * Anota na OS que o link de aprovação saiu. Vem encadeado ao envio do WhatsApp, então só roda quando ele deu certo.
 * Pedido refeito no meio do caminho (outra hora de pedido) não é marcado pelo envio antigo.
 */
class MarcarLinkEnviadoJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public function __construct(
        public readonly int $businessId,
        public readonly int $serviceOrderId,
        public readonly string $pedidoEm,
    ) {}

    public function handle(): void
    {
        DB::table('service_orders')->where('business_id', $this->businessId)->where('id', $this->serviceOrderId)
            ->where('approval_requested_at', $this->pedidoEm)->update(['approval_link_sent_at' => now()]);
    }
}

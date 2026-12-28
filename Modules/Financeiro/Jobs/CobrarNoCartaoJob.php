<?php

declare(strict_types=1);

namespace Modules\Financeiro\Jobs;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\CartaoParceladoDoTitulo;
use Modules\PaymentGateway\Services\PaymentGatewayService;

/** Pede a página do cartão ao Asaas (US-FIN-107). O endereço, ou o motivo de não ter saído, fica escrito na conta. */
final class CobrarNoCartaoJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $businessId,
        public readonly int $tituloId,
        public readonly int $userId,
        public readonly int $contaId,
        public readonly int $parcelas,
    ) {
    }

    public function handle(CartaoParceladoDoTitulo $cartao, PaymentGatewayService $gateway, ContextoEmpresa $contexto): void
    {
        $contexto->comEmpresa($this->businessId, function () use ($cartao, $gateway): void {
            $r = $cartao->cobrar(Titulo::query()->where('business_id', $this->businessId)->findOrFail($this->tituloId), $this->contaId, $this->parcelas, $gateway);
            DB::table('fin_titulo_comments')->insert(['business_id' => $this->businessId, 'titulo_id' => $this->tituloId, 'user_id' => $this->userId,
                'body' => ($r['ok'] ? '' : 'Cartão: ').$r['mensagem'], 'created_at' => now()]);
        });
    }
}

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
use Modules\Financeiro\Services\EmissaoDeBoletoDoTitulo;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;

/** Um boleto do lote (US-FIN-101). O que o banco recusar fica escrito na conta, com o motivo. */
final class EmitirBoletoDoTituloJob implements ShouldQueue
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
    ) {
    }

    public function handle(EmissaoDeBoletoDoTitulo $emissao, PaymentGatewayContract $gateway, ContextoEmpresa $contexto): void
    {
        $contexto->comEmpresa($this->businessId, function () use ($emissao, $gateway): void {
            $r = $emissao->emitir(Titulo::query()->where('business_id', $this->businessId)->findOrFail($this->tituloId), $gateway, $this->contaId);
            if (! $r['ok']) {
                DB::table('fin_titulo_comments')->insert(['business_id' => $this->businessId, 'titulo_id' => $this->tituloId, 'user_id' => $this->userId, 'body' => 'Boleto do lote não saiu: '.$r['mensagem'], 'created_at' => now()]);
            }
        });
    }
}

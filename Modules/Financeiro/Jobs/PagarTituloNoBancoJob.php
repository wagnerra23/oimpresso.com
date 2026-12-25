<?php

declare(strict_types=1);

namespace Modules\Financeiro\Jobs;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\PagamentoBancoService;

/** Um pagamento do lote (US-FIN-101). Uma tentativa só: na dúvida, quem repete é a pessoa, e o banco tem a trava do serviço. */
final class PagarTituloNoBancoJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $businessId,
        public readonly int $tituloId,
        public readonly int $userId,
        public readonly string $chavePix,
        public readonly int $contaId,
        public readonly string $valor,
    ) {
    }

    public function handle(PagamentoBancoService $banco, ContextoEmpresa $contexto): void
    {
        $contexto->comEmpresa($this->businessId, function () use ($banco): void {
            try {
                $banco->solicitar($this->businessId, $this->tituloId, $this->userId, 'pix', $this->chavePix, $this->contaId, $this->valor);
            } catch (\DomainException $e) { // mudou entre confirmar o lote e chegar a vez dela
                DB::table('fin_titulo_comments')->insert(['business_id' => $this->businessId, 'titulo_id' => $this->tituloId, 'user_id' => $this->userId, 'body' => 'Não foi paga no lote: '.$e->getMessage(), 'created_at' => now()]);
            }
        });
    }
}

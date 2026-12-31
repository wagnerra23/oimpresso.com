<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Officeimpresso\Services\SituacaoPagamento;
use Modules\PaymentGateway\Services\CobrancaDoTesteComContrato;
use RuntimeException;

/**
 * US-RB-086 · o contrato de mensalidade nasceu: acerta a cobrança do fim do teste daquele cliente.
 *
 * Vai para a fila para o banco fora do ar não impedir o contrato. Esgotou as tentativas, a equipe é avisada, e a rotina
 * `paymentgateway:emit-trial-expired` tenta de novo toda manhã.
 */
class CancelarCobrancaDoTesteJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    public int $backoff = 60;

    /** @param  int  $businessId  empresa que cobra a mensalidade (dona do contrato), não a do cliente */
    public function __construct(
        public readonly int $businessId,
        public readonly int $contactId,
    ) {
        $this->onQueue('paymentgateway');
    }

    public function handle(CobrancaDoTesteComContrato $acerto, SituacaoPagamento $situacao): void
    {
        $empresas = $situacao->empresasDoContato($this->businessId, $this->contactId);
        $falhas = $empresas === [] ? [] : $acerto->acertar($empresas)['falhas'];
        if ($falhas !== []) {
            throw new RuntimeException('Cobrança do fim do teste não cancelada no banco: #'.implode(', #', array_keys($falhas)));
        }
    }

    public function failed(\Throwable $exception): void
    {
        app(CobrancaDoTesteComContrato::class)->avisarFalha($this->contactId);
    }
}

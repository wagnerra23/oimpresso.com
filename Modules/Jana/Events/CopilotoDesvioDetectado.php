<?php

namespace Modules\Jana\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Evento disparado quando AlertaService detecta desvio acima do threshold.
 * Ver SPEC.md seção "Eventos de domínio".
 */
class CopilotoDesvioDetectado
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Tier 0 (ADR 0093): o listener roda em fila, onde não há sessão. Por isso o evento leva a
     * empresa da meta. NULL só para a meta da plataforma, que não pertence a nenhuma empresa.
     *
     * @param int|null $business_id Empresa da meta (NULL = meta da plataforma).
     * @param int    $meta_id    ID da meta com desvio.
     * @param float  $desvio_pct Percentual de desvio (positivo = acima, negativo = abaixo).
     * @param string $severidade 'baixa' | 'media' | 'alta'
     * @param string $data_ref   Data de referência da última apuração (Y-m-d).
     */
    public function __construct(
        public readonly ?int $business_id,
        public readonly int $meta_id,
        public readonly float $desvio_pct,
        public readonly string $severidade,
        public readonly string $data_ref,
    ) {
    }
}

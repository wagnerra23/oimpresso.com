<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Lgpd;

use App\Contracts\Privacidade\ApagaDadosDaPessoa;
use RuntimeException;

/** Pedido de apagar feito na ficha do cliente: leva o CPF ao DsrService, que limpa as conversas e lembranças da Jana. */
final class ApagaDadosNaJana implements ApagaDadosDaPessoa
{
    public function __construct(private readonly DsrService $dsr) {}

    public function apagar(int $businessId, int $contactId, ?string $documento): array
    {
        if (! in_array(strlen((string) $documento), [11, 14], true)) {
            return ['Conversas com a Jana ('.self::SEM_CPF.')' => 0]; // UC-VLOJ-531: não é o mesmo que não ter nada
        }
        $r = $this->dsr->esquecerTitular((string) $documento, $businessId);
        if ($r->status === 'failed') {
            throw new RuntimeException('Jana: '.$r->errorMessage);
        }

        return ['Conversas com a Jana' => (int) array_sum(array_column($r->refsByEntity, 'rows_matched'))];
    }
}

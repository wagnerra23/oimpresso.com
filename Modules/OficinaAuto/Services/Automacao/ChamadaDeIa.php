<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Automacao;

use Closure;
use Modules\OficinaAuto\Exceptions\RegraDaOficina;

/** Única porta da oficina para a IA paga: confere o limite da empresa antes e registra o uso depois. */
final class ChamadaDeIa
{
    /** @param Closure():mixed $chamar */
    public function pedir(int $businessId, string $uso, Closure $chamar): mixed
    {
        // LIMITE: ligar aqui ao limite por empresa da Jana.
        try {
            return $chamar();
        } catch (\Throwable $e) {
            report($e);
            throw new RegraDaOficina('A IA não respondeu agora. Tente de novo daqui a pouco.');
        }
    }
}

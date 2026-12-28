<?php

declare(strict_types=1);

namespace App\Contracts\Rh\Nulo;

use App\Contracts\Rh\LicencasDaEquipe;
use DomainException;

/** Sem o módulo de RH não há tipo de férias, então nada é lançado. */
final class SemLicencas implements LicencasDaEquipe
{
    public function tipoDeFerias(int $businessId): ?int
    {
        return null;
    }

    public function conflita(int $businessId, int $userId, string $inicio, string $fim): bool
    {
        return false;
    }

    public function lancarAprovada(int $businessId, int $userId, int $tipoId, string $inicio, string $fim, string $motivo, string $referencia): void
    {
        throw new DomainException('O módulo de RH não está instalado.');
    }
}

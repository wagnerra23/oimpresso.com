<?php

declare(strict_types=1);

namespace App\Contracts\Rh;

/**
 * Férias e licenças para o plano de férias (app/Services/Gestao/PlanoDeFerias). O módulo Essentials
 * implementa e registra; sem ele vale Nulo\SemLicencas. A seta fica módulo → núcleo.
 *
 * Tier 0 (ADR 0093): business_id explícito.
 */
interface LicencasDaEquipe
{
    /** O tipo de licença que a empresa marcou como férias. */
    public function tipoDeFerias(int $businessId): ?int;

    /** A pessoa já tem licença pedida ou aprovada nesses dias? */
    public function conflita(int $businessId, int $userId, string $inicio, string $fim): bool;

    /** Grava a licença já aprovada; o ponto refaz os dias. */
    public function lancarAprovada(int $businessId, int $userId, int $tipoId, string $inicio, string $fim, string $motivo, string $referencia): void;
}

<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services\Portal;

use Modules\Associacoes\Entities\Associada;

/**
 * Quem entrou pelas telas da associada (ver {@see PortaDaAssociada}). Desde 2026-12-05 a entrada é sempre
 * pelo link do app do paciente: `doNucleo` é sempre true.
 */
final class EntradaDaAssociada
{
    public function __construct(
        public readonly int $businessId,
        public readonly Associada $associada,
        public readonly bool $liberado,
        public readonly bool $doNucleo,
    ) {}
}

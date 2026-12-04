<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services\Portal;

use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\PortalAssociada;

/**
 * Quem entrou pelas telas da associada e por qual link (ver {@see PortaDaAssociada}).
 * `area` é a linha do link da área, só quando a entrada veio por ele (o PIN da área mora nela).
 */
final class EntradaDaAssociada
{
    public function __construct(
        public readonly int $businessId,
        public readonly Associada $associada,
        public readonly bool $liberado,
        public readonly bool $doNucleo,
        public readonly ?PortalAssociada $area,
    ) {}
}

<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services\Portal;

use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\PortalAssociada;

/**
 * Quem um token da área da associada abre (AreaDaAssociada::abrir). `doNucleo`: o token é o do app
 * do paciente; o PIN dele se confere em `/paciente/{token}`. `linhaAntiga`: o link antigo da
 * associação, que ainda tem PIN próprio na área.
 */
final class AcessoDaArea
{
    public function __construct(
        public readonly Associada $associada,
        public readonly int $businessId,
        public readonly bool $pinAceito,
        public readonly bool $doNucleo,
        public readonly ?PortalAssociada $linhaAntiga,
    ) {}
}

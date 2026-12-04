<?php

declare(strict_types=1);

namespace Modules\Fisio\Services;

use Modules\NucleoPaciente\Services\Portal\SessaoDoPortal as SessaoDoNucleo;

/** PIN aceito nesta sessão ou aparelho lembrado; o dono é o NucleoPaciente (ADR 0485 D4). */
class SessaoDoPortal extends SessaoDoNucleo {}

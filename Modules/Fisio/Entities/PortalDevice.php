<?php

declare(strict_types=1);

namespace Modules\Fisio\Entities;

use Modules\NucleoPaciente\Entities\PortalDevice as PortalDeviceDoNucleo;

/** Aparelho lembrado do app do paciente; o dono é o NucleoPaciente (ADR 0485 D4). */
class PortalDevice extends PortalDeviceDoNucleo {}

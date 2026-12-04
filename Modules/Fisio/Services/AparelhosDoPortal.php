<?php

declare(strict_types=1);

namespace Modules\Fisio\Services;

use Modules\NucleoPaciente\Services\Portal\AparelhosDoPortal as AparelhosDoNucleo;

/** "Lembrar este aparelho" do app do paciente; o dono é o NucleoPaciente (ADR 0485 D4). */
final class AparelhosDoPortal extends AparelhosDoNucleo {}

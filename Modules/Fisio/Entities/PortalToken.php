<?php

declare(strict_types=1);

namespace Modules\Fisio\Entities;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\NucleoPaciente\Entities\PortalToken as PortalTokenDoNucleo;

/**
 * O link do app do paciente é do NucleoPaciente (ADR 0485 D4). Esta classe só acrescenta a ficha de
 * fisioterapia (`patient`, mesmo id do paciente) para as telas do portal que ainda moram no Fisio.
 */
class PortalToken extends PortalTokenDoNucleo
{
    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }
}

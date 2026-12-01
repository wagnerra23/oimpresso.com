<?php

declare(strict_types=1);

namespace Modules\Fisio\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Fisio\Entities\Concerns\SemExclusaoDeDadoClinico;

/**
 * `fisio_questionnaire_requests` — questionário que a clínica pediu para o paciente responder no
 * portal (US-FISIO-011). Pendente = sem `questionnaire_id` e sem `cancelled_at`. Escopo por
 * empresa (ADR 0093); sem DELETE (cancelar é `cancelled_at`).
 *
 * @property int $id
 * @property int $business_id
 * @property int $patient_id
 * @property string $instrument
 * @property ?int $requested_by
 * @property \Illuminate\Support\Carbon $requested_at
 * @property ?int $questionnaire_id
 * @property ?\Illuminate\Support\Carbon $cancelled_at
 */
class QuestionnaireRequest extends Model
{
    use HasBusinessScope;
    use SemExclusaoDeDadoClinico;

    protected $table = 'fisio_questionnaire_requests';

    protected $guarded = ['id'];

    protected $casts = [
        'requested_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function pendente(): bool
    {
        return $this->questionnaire_id === null && $this->cancelled_at === null;
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    /** @return BelongsTo<Questionnaire, $this> */
    public function questionnaire(): BelongsTo
    {
        return $this->belongsTo(Questionnaire::class, 'questionnaire_id');
    }
}

<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Link do app do paciente (ADR 0485 D4): um por paciente vivo, banco guarda só hashes do token e do PIN.
 *
 * A tabela continua `fisio_portal_tokens` nesta etapa: os links já enviados aos pacientes seguem valendo
 * sem migração de dado. `patient_id` é o id do paciente do núcleo (`np_pacientes.id`), que é o mesmo id
 * da ficha do Fisio (ADR 0466 item 3).
 *
 * @property int $id
 * @property int $business_id
 * @property int $patient_id
 * @property string $token_hash
 * @property string $pin_hash
 * @property int $attempts
 * @property ?\Illuminate\Support\Carbon $locked_until
 * @property \Illuminate\Support\Carbon $expires_at
 * @property ?\Illuminate\Support\Carbon $revoked_at
 */
class PortalToken extends Model
{
    use HasBusinessScope;

    protected $table = 'fisio_portal_tokens';

    protected $guarded = ['id'];

    protected $hidden = ['token_hash', 'pin_hash'];

    protected $casts = [
        'attempts' => 'integer',
        'locked_until' => 'datetime',
        'expires_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    /** @return BelongsTo<Paciente, $this> */
    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'patient_id');
    }
}

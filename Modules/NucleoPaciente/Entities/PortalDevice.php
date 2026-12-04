<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aparelho lembrado no app do paciente (ADR 0485 D4): o segredo fica só no cookie; aqui, o hash.
 * Tabela `fisio_portal_devices`, mantida pelo mesmo motivo do `PortalToken`.
 *
 * @property int $id
 * @property int $business_id
 * @property int $token_id
 * @property string $device_hash
 * @property \Illuminate\Support\Carbon $remembered_until
 * @property ?\Illuminate\Support\Carbon $revoked_at
 */
class PortalDevice extends Model
{
    use HasBusinessScope;

    protected $table = 'fisio_portal_devices';

    protected $guarded = ['id'];

    protected $hidden = ['device_hash'];

    protected $casts = [
        'remembered_until' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    /** @return BelongsTo<PortalToken, $this> */
    public function token(): BelongsTo
    {
        return $this->belongsTo(PortalToken::class, 'token_id');
    }
}

<?php

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * `assoc_portal_devices` — aparelho lembrado na área da associada (UC-AMB-20/21). O segredo fica
 * só no cookie; aqui, o sha256, amarrado à linha do link e ao business (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $token_id
 * @property string $device_hash
 * @property \Illuminate\Support\Carbon $remembered_until
 * @property \Illuminate\Support\Carbon|null $revoked_at
 */
class AparelhoDaAssociada extends Model
{
    use HasBusinessScope;

    protected $table = 'assoc_portal_devices';

    protected $guarded = ['id'];

    protected $hidden = ['device_hash'];

    protected $casts = [
        'remembered_until' => 'datetime',
        'revoked_at' => 'datetime',
    ];
}

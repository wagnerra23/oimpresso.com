<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * US-RB-072 — ver a migration `2026_12_24_180000_contrato_da_mensalidade`. Tier 0: business_id em toda linha.
 *
 * @property int $id
 * @property int $business_id
 * @property int $empresa_id
 * @property int $contact_id
 * @property int $dias_de_atraso
 * @property \Illuminate\Support\Carbon|null $bloqueado_em
 * @property \Illuminate\Support\Carbon|null $liberado_em
 * @property string|null $liberado_por
 * @property \Illuminate\Support\Carbon|null $confianca_ate
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Bloqueio extends Model
{
    use HasBusinessScope;

    protected $table = 'rb_bloqueios';

    protected $guarded = ['id'];

    protected $casts = ['bloqueado_em' => 'datetime', 'liberado_em' => 'datetime', 'confianca_ate' => 'date'];
}

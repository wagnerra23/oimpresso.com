<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/** US-RB-071 — ver a migration `2026_12_24_180000_contrato_da_mensalidade`. Tier 0: business_id em toda linha. */
class Acordo extends Model
{
    use HasBusinessScope;

    protected $table = 'rb_acordos';

    protected $guarded = ['id'];

    protected $casts = ['faturas_originais' => 'array', 'quebrado_em' => 'datetime'];
}

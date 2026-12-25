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
 * @property int $contact_id
 * @property array<int|string, mixed> $faturas_originais
 * @property int $divida_centavos
 * @property int $encargos_centavos
 * @property int $total_centavos
 * @property int $parcelas
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $quebrado_em
 * @property int|null $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Acordo extends Model
{
    use HasBusinessScope;

    protected $table = 'rb_acordos';

    protected $guarded = ['id'];

    protected $casts = ['faturas_originais' => 'array', 'quebrado_em' => 'datetime'];
}

<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/** US-RB-072 — ver a migration `2026_12_24_180000_contrato_da_mensalidade`. Tier 0: business_id em toda linha. */
class Lancamento extends Model
{
    use HasBusinessScope;

    protected $table = 'rb_lancamentos';

    protected $guarded = ['id'];

    protected $casts = [
        'valor_centavos' => 'integer', 'consumido_centavos' => 'integer', 'vezes' => 'integer', 'usadas' => 'integer',
        'a_partir_de' => 'date', 'encerrado_em' => 'datetime', 'aguarda_aprovacao' => 'boolean',
    ];
}

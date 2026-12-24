<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/** US-RB-072 — cupom de desconto da mensalidade: prazo para usar e limite de contratos. */
class Cupom extends Model
{
    use HasBusinessScope;

    protected $table = 'rb_cupons';

    protected $fillable = ['business_id', 'codigo', 'percentual', 'valor_centavos', 'vezes', 'valido_ate', 'limite', 'usados'];

    protected $casts = ['percentual' => 'decimal:2', 'valor_centavos' => 'integer', 'vezes' => 'integer', 'valido_ate' => 'date',
        'limite' => 'integer', 'usados' => 'integer'];
}

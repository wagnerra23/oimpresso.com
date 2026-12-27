<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * US-RB-072 — cupom de desconto da mensalidade: prazo para usar e limite de contratos.
 *
 * @property int $id
 * @property int $business_id
 * @property string $codigo
 * @property string|null $percentual
 * @property int|null $valor_centavos
 * @property int|null $vezes
 * @property \Illuminate\Support\Carbon|null $valido_ate
 * @property int|null $limite
 * @property int $usados
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Cupom extends Model
{
    use HasBusinessScope;

    protected $table = 'rb_cupons';

    protected $fillable = ['business_id', 'codigo', 'percentual', 'valor_centavos', 'vezes', 'valido_ate', 'limite', 'usados'];

    protected $casts = ['percentual' => 'decimal:2', 'valor_centavos' => 'integer', 'vezes' => 'integer', 'valido_ate' => 'date',
        'limite' => 'integer', 'usados' => 'integer'];

    /** Ainda dá para aplicar? */
    public function vale(): bool
    {
        return ($this->valido_ate === null || $this->valido_ate->gte(\Illuminate\Support\Carbon::today())) && ($this->limite === null || $this->usados < $this->limite);
    }
}

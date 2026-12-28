<?php

declare(strict_types=1);

namespace Modules\Fisio\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * `fisio_health_receipts_baixas`: a marca do Receita Saúde do que foi recebido pela tela do Financeiro
 * (US-FISIO-023). Mesmas marcas de {@see ReciboSaude}; não copia valor nem data.
 *
 * @property int $id
 * @property int $business_id
 * @property int $titulo_baixa_id
 * @property string $marca
 * @property string|null $receipt_number
 * @property int $marked_by
 * @property \Illuminate\Support\Carbon $marked_at
 */
class ReciboSaudeDaBaixa extends Model
{
    use HasBusinessScope;

    protected $table = 'fisio_health_receipts_baixas';

    protected $guarded = ['id'];

    protected $casts = ['marked_at' => 'datetime', 'titulo_baixa_id' => 'integer'];
}

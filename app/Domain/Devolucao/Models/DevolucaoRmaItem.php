<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Item de um RMA (onda 5, 2026-12-09): o que vai ao fabricante, vindo de um item "Devolver" de
 * uma ocorrência efetivada.
 *
 * `location_id` é o local onde o item estava quando o RMA foi aberto (o depósito do destino
 * "estoque" da devolução); nulo = o item foi para Perdas e não há estoque a mexer. `quantidade`
 * está na unidade base, como a do item da ocorrência. `custo` = custo de compra da variação.
 *
 * Multi-tenant Tier 0 (ADR 0093) via HasBusinessScope.
 *
 * @property int $id
 * @property int $business_id
 * @property int $rma_id
 * @property int $ocorrencia_item_id
 * @property int $product_id
 * @property int $variation_id
 * @property int|null $location_id
 * @property string $quantidade
 * @property string $custo
 */
class DevolucaoRmaItem extends Model
{
    use HasBusinessScope;

    protected $table = 'devolucao_rma_itens';

    protected $guarded = ['id'];

    protected $casts = [
        'quantidade' => 'decimal:4',
        'custo' => 'decimal:4',
    ];

    /**
     * @return BelongsTo<DevolucaoRma, $this>
     */
    public function rma(): BelongsTo
    {
        return $this->belongsTo(DevolucaoRma::class, 'rma_id');
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Item da remessa em consignação (onda 8). Quantidades na unidade base do produto.
 *
 *   em poder = quantidade (saiu) − quantidade_vendida − quantidade_devolvida
 *
 * `quantidade_vendida` e `quantidade_devolvida` são a soma dos acertos que valem (não cancelados).
 * `preco_unitario` é o preço combinado na remessa, com imposto (decisão do Luiz: vale o da remessa).
 * `stock_adjustment_line_id` é a linha do ajuste de estoque que tirou a mercadoria da loja.
 *
 * Multi-tenant Tier 0 (ADR 0093) via HasBusinessScope.
 *
 * @property int $id
 * @property int $business_id
 * @property int $remessa_id
 * @property int $product_id
 * @property int $variation_id
 * @property string $quantidade
 * @property string $quantidade_vendida
 * @property string $quantidade_devolvida
 * @property string $preco_unitario
 * @property int|null $stock_adjustment_line_id
 */
class ConsignacaoRemessaItem extends Model
{
    use HasBusinessScope;

    protected $table = 'consignacao_remessa_itens';

    protected $guarded = ['id'];

    protected $casts = [
        'quantidade' => 'decimal:4',
        'quantidade_vendida' => 'decimal:4',
        'quantidade_devolvida' => 'decimal:4',
        'preco_unitario' => 'decimal:4',
    ];

    public function emPoder(): float
    {
        return round((float) $this->quantidade - (float) $this->quantidade_vendida - (float) $this->quantidade_devolvida, 4);
    }
}

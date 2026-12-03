<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Item de uma ocorrência de devolução (ADR 0465).
 *
 * Aponta para EXATAMENTE UMA linha de origem: `transaction_sell_line_id` (venda) ou
 * `purchase_line_id` (compra, onda 5). `quantidade` está na unidade base, como o
 * `quantity_returned` da linha, e é sempre maior que zero.
 *
 * Multi-tenant Tier 0 (ADR 0093) via HasBusinessScope.
 *
 * @property int $id
 * @property int $business_id
 * @property int $ocorrencia_id
 * @property int|null $transaction_sell_line_id
 * @property int|null $purchase_line_id
 * @property string $quantidade
 * @property int|null $sub_unit_id
 * @property string $preco_unitario
 * @property string $total
 * @property string|null $motivo
 * @property int|null $destino_location_id
 * @property string $destino_tipo
 * @property int|null $movimento_transaction_id
 * @property string $resolucao
 * @property string|null $percentual_abatimento
 */
class DevolucaoOcorrenciaItem extends Model
{
    use HasBusinessScope;

    public const DESTINO_ESTOQUE = 'estoque';

    public const DESTINO_PERDA = 'perda';

    /**
     * Motivos do item (protótipo Devolução V3.2) e o destino PADRÃO de cada um (ADR 0465 decisão 6).
     * `perda` = entra no local da venda e sai num ajuste de perda; `estoque` = volta ao estoque.
     * O local do destino `estoque` é o local da venda, a não ser que a empresa aponte outro em
     * `devolucao_motivo_destinos` (por exemplo, "Avarias e retrabalho" para defeito).
     */
    public const MOTIVOS = [
        'defeito' => ['rotulo' => 'Defeito de fabricação', 'destino_tipo' => self::DESTINO_ESTOQUE],
        'fornecedor' => ['rotulo' => 'Defeito do material do fornecedor', 'destino_tipo' => self::DESTINO_ESTOQUE],
        'divergencia' => ['rotulo' => 'Divergência com o pedido', 'destino_tipo' => self::DESTINO_ESTOQUE],
        'personalizado' => ['rotulo' => 'Personalizado sem reaproveitamento', 'destino_tipo' => self::DESTINO_PERDA],
        'desistencia' => ['rotulo' => 'Desistência do cliente', 'destino_tipo' => self::DESTINO_ESTOQUE],
        'recusa' => ['rotulo' => 'Recusa no recebimento', 'destino_tipo' => self::DESTINO_ESTOQUE],
    ];

    public const RESOLUCAO_DEVOLVER = 'devolver';

    /** Onda 4. */
    public const RESOLUCAO_REFAZER = 'refazer';

    /** Onda 4. */
    public const RESOLUCAO_ABATER = 'abater';

    /** Onda 4. */
    public const RESOLUCAO_NAO_ENTRA = 'nao_entra';

    protected $table = 'devolucao_ocorrencia_itens';

    protected $guarded = ['id'];

    protected $casts = [
        'quantidade' => 'decimal:4',
        'preco_unitario' => 'decimal:4',
        'total' => 'decimal:4',
        'percentual_abatimento' => 'decimal:2',
    ];

    /**
     * @return BelongsTo<DevolucaoOcorrencia, $this>
     */
    public function ocorrencia(): BelongsTo
    {
        return $this->belongsTo(DevolucaoOcorrencia::class, 'ocorrencia_id');
    }

    /** Exatamente uma linha de origem (venda OU compra) e quantidade maior que zero. */
    public function linhaDeOrigemValida(): bool
    {
        $temVenda = $this->transaction_sell_line_id !== null;
        $temCompra = $this->purchase_line_id !== null;

        return $temVenda !== $temCompra && (float) $this->quantidade > 0;
    }
}

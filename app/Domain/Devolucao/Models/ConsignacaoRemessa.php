<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Remessa em consignação ao revendedor (Devolução V3.2, onda 8): CS-0001…
 *
 * A mercadoria sai do estoque da loja (ajuste de estoque `stock_adjustment_id`, valor 0) e fica "em
 * poder" do revendedor até o acerto (ocorrência `area = consignacao`, AC-0001…). Aberta enquanto
 * algum item tem unidades em poder; encerrada quando tudo foi vendido ou voltou.
 *
 * Multi-tenant Tier 0 (ADR 0093) via HasBusinessScope.
 *
 * @property int $id
 * @property int $business_id
 * @property int $sequencial
 * @property string $numero
 * @property int $contact_id
 * @property int $location_id
 * @property string|null $rota
 * @property bool $com_nota
 * @property string $estado
 * @property \Illuminate\Support\Carbon $saida_em
 * @property string|null $observacao
 * @property int|null $stock_adjustment_id
 * @property \Illuminate\Support\Carbon|null $encerrada_em
 * @property \Illuminate\Support\Carbon|null $cancelada_em
 * @property int|null $created_by
 */
class ConsignacaoRemessa extends Model
{
    use HasBusinessScope;

    public const ESTADO_ABERTA = 'aberta';

    public const ESTADO_ENCERRADA = 'encerrada';

    public const ESTADO_CANCELADA = 'cancelada';

    public const PREFIXO = 'CS';

    protected $table = 'consignacao_remessas';

    protected $guarded = ['id'];

    protected $casts = [
        'sequencial' => 'integer',
        'com_nota' => 'boolean',
        'saida_em' => 'date',
        'encerrada_em' => 'datetime',
        'cancelada_em' => 'datetime',
    ];

    /**
     * @return HasMany<ConsignacaoRemessaItem, $this>
     */
    public function itens(): HasMany
    {
        return $this->hasMany(ConsignacaoRemessaItem::class, 'remessa_id');
    }

    public static function formatarNumero(int $sequencial): string
    {
        return sprintf('%s-%04d', self::PREFIXO, $sequencial);
    }
}

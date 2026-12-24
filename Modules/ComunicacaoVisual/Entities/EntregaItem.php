<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;

/**
 * Quantidade de uma peça da OS numa entrega ou avaria (US-COMVIS-028).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $entrega_id
 * @property int $os_item_id
 * @property int $quantidade
 */
class EntregaItem extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)

    protected $table = 'comvis_entrega_itens';

    protected $fillable = ['business_id', 'entrega_id', 'os_item_id', 'quantidade'];

    protected $casts = ['business_id' => 'integer', 'entrega_id' => 'integer', 'os_item_id' => 'integer', 'quantidade' => 'integer'];

    protected static function booted(): void
    {
        static::creating(function (EntregaItem $row) {
            if ($row->business_id === null) {
                $row->business_id = session('user.business_id') ?? session('business.id')
                    ?? throw new \LogicException('Comunicação Visual: sem business_id para criar '.$row::class.' (sem sessão). Passe o business_id explícito.');
            }
        });
    }
}

<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Serviços do mês que o cliente do contrato confere antes de faturar (US-COMVIS-048).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $contrato_id
 * @property string $mes
 * @property array<mixed>|null $itens_json
 * @property string $total
 * @property string $situacao
 * @property string|null $conferido_por
 * @property \Illuminate\Support\Carbon|null $conferido_em
 * @property string|null $observacao
 * @property int|null $orcamento_id
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class MedicaoDoContrato extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_medicoes';

    protected $fillable = ['business_id', 'contrato_id', 'mes', 'itens_json', 'total', 'situacao', 'conferido_por', 'conferido_em', 'observacao', 'orcamento_id', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'contrato_id' => 'integer', 'itens_json' => 'array', 'total' => 'decimal:2', 'conferido_em' => 'datetime', 'orcamento_id' => 'integer', 'user_id' => 'integer'];
}

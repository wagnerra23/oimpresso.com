<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Medida de uma peça tirada na visita (US-COMVIS-062). Corrigir cria outra linha; a antiga aponta para a nova.
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $visita_id
 * @property int|null $orcamento_item_id
 * @property int|null $material_id
 * @property string $descricao
 * @property string $largura_m
 * @property string $altura_m
 * @property int $quantidade
 * @property string|null $observacoes
 * @property int|null $substituida_por
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class VisitaMedida extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_visita_medidas';

    protected $fillable = ['business_id', 'visita_id', 'orcamento_item_id', 'material_id', 'descricao', 'largura_m', 'altura_m', 'quantidade', 'observacoes', 'substituida_por', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'visita_id' => 'integer', 'orcamento_item_id' => 'integer', 'material_id' => 'integer', 'largura_m' => 'decimal:3', 'altura_m' => 'decimal:3', 'quantidade' => 'integer', 'substituida_por' => 'integer'];
}

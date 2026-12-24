<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Prazo de garantia de cada parte da OS: LED, fonte, adesivo, estrutura e mão de obra (US-COMVIS-069).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $os_id
 * @property string $parte
 * @property \Illuminate\Support\Carbon $vale_ate
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class GarantiaDaOs extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_garantias';

    protected $fillable = ['business_id', 'os_id', 'parte', 'vale_ate'];

    protected $casts = ['business_id' => 'integer', 'os_id' => 'integer', 'vale_ate' => 'date'];
}

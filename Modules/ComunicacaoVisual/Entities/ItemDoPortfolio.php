<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Foto de trabalho feito que o cliente deixou usar (US-COMVIS-049).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $os_id
 * @property string $titulo
 * @property string $situacao
 * @property string|null $autorizado_por
 * @property \Illuminate\Support\Carbon|null $autorizado_em
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class ItemDoPortfolio extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_portfolio';

    protected $fillable = ['business_id', 'os_id', 'titulo', 'situacao', 'autorizado_por', 'autorizado_em', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'os_id' => 'integer', 'autorizado_em' => 'datetime', 'user_id' => 'integer'];
}

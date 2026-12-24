<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Treinamento de segurança de quem instala, com validade (US-COMVIS-043).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $user_id
 * @property string $tipo
 * @property \Illuminate\Support\Carbon $validade
 */
class Treinamento extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_treinamentos';

    protected $fillable = ['business_id', 'user_id', 'tipo', 'validade'];

    protected $casts = ['business_id' => 'integer', 'user_id' => 'integer', 'validade' => 'date'];
}

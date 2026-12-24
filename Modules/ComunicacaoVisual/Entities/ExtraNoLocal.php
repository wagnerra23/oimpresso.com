<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Serviço a mais pedido no local da instalação: só vale com o sim do cliente pelo link (US-COMVIS-042).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $os_id
 * @property int|null $instalacao_id
 * @property string $descricao
 * @property string $valor
 * @property \Illuminate\Support\Carbon $expira_em
 * @property string $situacao
 * @property string|null $decidido_por
 * @property \Illuminate\Support\Carbon|null $decidido_em
 * @property int|null $user_id
 */
class ExtraNoLocal extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_extras';

    protected $fillable = ['business_id', 'os_id', 'instalacao_id', 'descricao', 'valor', 'token_hash', 'expira_em', 'situacao', 'decidido_por', 'decidido_em', 'ip', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'os_id' => 'integer', 'instalacao_id' => 'integer', 'valor' => 'decimal:2', 'expira_em' => 'datetime', 'decidido_em' => 'datetime'];
}

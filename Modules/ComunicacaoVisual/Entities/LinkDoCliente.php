<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Página que o cliente, a loja, o terceirizado ou quem acha a placa abre sem login (US-COMVIS-072). Só o sha256 do token fica no banco.
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property string $tipo
 * @property int $ref_id
 * @property string $token_hash
 * @property \Illuminate\Support\Carbon|null $expira_em
 * @property \Illuminate\Support\Carbon|null $respondido_em
 * @property string|null $respondido_por
 * @property string|null $ip
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class LinkDoCliente extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_links';

    protected $fillable = ['business_id', 'tipo', 'ref_id', 'token_hash', 'expira_em', 'respondido_em', 'respondido_por', 'ip', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'ref_id' => 'integer', 'expira_em' => 'datetime', 'respondido_em' => 'datetime', 'user_id' => 'integer'];
}

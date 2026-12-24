<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Campanha em rede: uma arte, muitas lojas, cada uma com medida e endereço (US-COMVIS-051).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $contato_id
 * @property string $nome
 * @property \Illuminate\Support\Carbon|null $prazo
 * @property array<mixed>|null $modelos_json
 * @property int|null $piloto_id
 * @property \Illuminate\Support\Carbon|null $piloto_aprovado_em
 * @property string|null $piloto_aprovado_por
 * @property int $arte_versao
 * @property string $situacao
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Campanha extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_campanhas';

    protected $fillable = ['business_id', 'contato_id', 'nome', 'prazo', 'modelos_json', 'piloto_id', 'piloto_aprovado_em', 'piloto_aprovado_por', 'arte_versao', 'situacao', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'contato_id' => 'integer', 'prazo' => 'date', 'modelos_json' => 'array', 'piloto_id' => 'integer', 'piloto_aprovado_em' => 'datetime', 'arte_versao' => 'integer', 'user_id' => 'integer'];
}

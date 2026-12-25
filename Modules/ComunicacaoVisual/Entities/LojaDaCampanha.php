<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Uma loja dentro da campanha, com os itens, a onda, a OS e o problema dela (US-COMVIS-073).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $campanha_id
 * @property int $local_id
 * @property array<mixed>|null $itens_json
 * @property int|null $onda
 * @property \Illuminate\Support\Carbon|null $data_prevista
 * @property int|null $os_id
 * @property int|null $visita_id
 * @property int|null $arte_versao
 * @property string $situacao
 * @property string|null $problema
 * @property \Illuminate\Support\Carbon|null $confirmada_em
 * @property string|null $confirmada_por
 * @property bool $loja_instala
 * @property string|null $ia_parecer
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class LojaDaCampanha extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_campanha_lojas';

    protected $fillable = ['business_id', 'campanha_id', 'local_id', 'itens_json', 'onda', 'data_prevista', 'os_id', 'visita_id', 'arte_versao', 'situacao', 'problema', 'confirmada_em', 'confirmada_por', 'loja_instala', 'ia_parecer'];

    protected $casts = ['business_id' => 'integer', 'campanha_id' => 'integer', 'local_id' => 'integer', 'itens_json' => 'array', 'onda' => 'integer', 'data_prevista' => 'date', 'os_id' => 'integer', 'visita_id' => 'integer', 'arte_versao' => 'integer', 'confirmada_em' => 'datetime', 'loja_instala' => 'boolean'];
}

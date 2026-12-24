<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Modules\ComunicacaoVisual\Entities\Concerns\PreencheNegocio;

/**
 * Placa ou letreiro no lugar: o que é, onde está e o que já foi feito (US-COMVIS-053).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $local_id
 * @property int|null $os_id
 * @property int $numero
 * @property string|null $tipo
 * @property string $descricao
 * @property string|null $texto
 * @property string|null $material
 * @property \Illuminate\Support\Carbon|null $instalado_em
 * @property int|null $vida_util_meses
 * @property string|null $planta_x
 * @property string|null $planta_y
 * @property array<mixed>|null $conferencia_json
 * @property string $situacao
 * @property string $codigo_qr
 * @property int|null $user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class PontoInstalado extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use PreencheNegocio;

    protected $table = 'comvis_pontos';

    protected $fillable = ['business_id', 'local_id', 'os_id', 'numero', 'tipo', 'descricao', 'texto', 'material', 'instalado_em', 'vida_util_meses', 'planta_x', 'planta_y', 'conferencia_json', 'situacao', 'codigo_qr', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'local_id' => 'integer', 'os_id' => 'integer', 'numero' => 'integer', 'instalado_em' => 'date', 'vida_util_meses' => 'integer', 'conferencia_json' => 'array', 'user_id' => 'integer'];
}

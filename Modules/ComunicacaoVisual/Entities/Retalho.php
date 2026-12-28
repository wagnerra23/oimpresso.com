<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;

/**
 * Sobra de bobina ou chapa guardada com a medida (US-COMVIS-036).
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $material_id
 * @property string $largura_m
 * @property string $altura_m
 * @property string|null $onde
 * @property int|null $os_origem_id
 * @property int|null $os_uso_id
 * @property \Illuminate\Support\Carbon|null $baixado_em
 */
class Retalho extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)

    protected $table = 'comvis_retalhos';

    protected $fillable = ['business_id', 'material_id', 'largura_m', 'altura_m', 'onde', 'os_origem_id', 'os_uso_id', 'baixado_em', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'material_id' => 'integer', 'os_origem_id' => 'integer', 'os_uso_id' => 'integer', 'baixado_em' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(function (Retalho $row) {
            if ($row->business_id === null) {
                $row->business_id = session('user.business_id') ?? session('business.id')
                    ?? throw new \LogicException('Comunicação Visual: sem business_id para criar '.$row::class.' (sem sessão). Passe o business_id explícito.');
            }
        });
    }
}

<?php

namespace Modules\LinhaCuidado\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Lição da trilha de dor concluída no plano (lc_trilha · US-LC-009 · ADR 0461 D2).
 *
 * @property int                        $id
 * @property int                        $business_id
 * @property int                        $plano_id
 * @property string                     $licao
 * @property string                     $origem
 * @property int|null                   $registrado_por
 * @property \Illuminate\Support\Carbon $concluida_em
 */
class LicaoConcluida extends Model
{
    use HasBusinessScope;

    protected $table = 'lc_trilha';

    protected $fillable = ['business_id', 'plano_id', 'licao', 'origem', 'registrado_por', 'concluida_em'];

    protected $casts = ['plano_id' => 'integer', 'registrado_por' => 'integer', 'concluida_em' => 'datetime'];
}

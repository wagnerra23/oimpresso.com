<?php

namespace Modules\LinhaCuidado\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Resposta de instrumento comum num marco do plano (lc_respostas · US-LC-003 · ADR 0461 D2/D8).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property string                          $instrumento
 * @property string                          $marco
 * @property array<string, mixed>            $respostas
 * @property float|null                      $escore
 * @property string                          $versao_regra
 * @property string                          $origem
 * @property int|null                        $registrado_por
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Resposta extends Model
{
    use HasBusinessScope;

    protected $table = 'lc_respostas';

    protected $fillable = ['business_id', 'plano_id', 'instrumento', 'marco', 'respostas', 'escore', 'versao_regra', 'origem', 'registrado_por'];

    protected $casts = ['plano_id' => 'integer', 'respostas' => 'array', 'escore' => 'float', 'registrado_por' => 'integer'];
}

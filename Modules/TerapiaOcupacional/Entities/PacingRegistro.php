<?php

namespace Modules\TerapiaOcupacional\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Lançamento do diário de pacing pelo paciente (to_pacing_registros · US-TO-004): energia e dor de 0 a 10
 * e blocos de atividade feitos, por período do dia. O paciente corrige o próprio lançamento do dia.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property \Illuminate\Support\Carbon      $dia
 * @property string                          $periodo
 * @property int                             $energia
 * @property int                             $dor
 * @property int                             $blocos
 * @property string|null                     $nota
 * @property \Illuminate\Support\Carbon      $created_at
 * @property \Illuminate\Support\Carbon      $updated_at
 */
class PacingRegistro extends Model
{
    use HasBusinessScope;

    protected $table = 'to_pacing_registros';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'dia', 'periodo', 'energia', 'dor', 'blocos', 'nota'];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'dia' => 'date',
        'energia' => 'integer',
        'dor' => 'integer',
        'blocos' => 'integer',
    ];

    /** @return list<string> */
    public static function periodos(): array
    {
        return array_keys((array) config('terapiaocupacional.pacing.periodos', []));
    }
}
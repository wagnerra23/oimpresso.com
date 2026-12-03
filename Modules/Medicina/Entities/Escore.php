<?php

namespace Modules\Medicina\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Questionário aplicado pelo médico e o escore calculado (med_escores · US-MED-003). Só inclusão.
 * A tela diz "escore calculado", nunca diagnóstico (RDC 657/2022 · ADR 0461 D8).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string                          $instrumento
 * @property list<int>                       $respostas
 * @property int                             $escore
 * @property int                             $maximo
 * @property bool                            $atencao
 * @property \Illuminate\Support\Carbon      $aplicado_em
 * @property int                             $medico_id
 * @property int                             $user_id
 * @property \Illuminate\Support\Carbon      $created_at
 */
class Escore extends Model
{
    use HasBusinessScope;
    use SoInclusao;

    public const UPDATED_AT = null;

    protected $table = 'med_escores';

    protected $fillable = [
        'business_id', 'plano_id', 'paciente_id', 'instrumento', 'respostas', 'escore', 'maximo', 'atencao', 'aplicado_em', 'medico_id', 'user_id',
    ];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'respostas' => 'array',
        'escore' => 'integer',
        'maximo' => 'integer',
        'atencao' => 'boolean',
        'aplicado_em' => 'date',
        'medico_id' => 'integer',
        'user_id' => 'integer',
        'created_at' => 'datetime',
    ];
}

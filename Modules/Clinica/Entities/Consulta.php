<?php

namespace Modules\Clinica\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma consulta marcada pela recepção (clinica_consultas · PR U2 · U2-04). Só agenda: nenhum dado
 * clínico mora aqui — a Recepção lê e escreve sem tocar o prontuário.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $contact_id
 * @property int|null                        $profissional_user_id
 * @property \Illuminate\Support\Carbon      $inicio
 * @property int                             $duracao_min
 * @property string                          $situacao
 * @property int                             $marcada_por
 * @property \Illuminate\Support\Carbon|null $cancelada_em
 */
class Consulta extends Model
{
    use HasBusinessScope;

    public const MARCADA = 'marcada';

    public const CANCELADA = 'cancelada';

    protected $table = 'clinica_consultas';

    protected $fillable = ['business_id', 'contact_id', 'profissional_user_id', 'inicio', 'duracao_min', 'situacao', 'marcada_por', 'cancelada_em'];

    protected $casts = ['inicio' => 'datetime', 'cancelada_em' => 'datetime', 'duracao_min' => 'integer'];
}

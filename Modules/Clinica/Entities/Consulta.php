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
 * @property int|null                        $sala_id
 * @property int|null                        $unidade_id
 * @property int|null                        $servico_id
 * @property int|null                        $convenio_id
 * @property string|null                     $serie
 * @property bool|null                       $falta_avisada
 */
class Consulta extends Model
{
    use HasBusinessScope;

    public const MARCADA = 'marcada';

    public const CANCELADA = 'cancelada';

    public const ATENDIDA = 'atendida';

    public const FALTOU = 'faltou';

    /** Ocupam o horário na agenda. */
    public const OCUPAM = [self::MARCADA, self::ATENDIDA];

    protected $table = 'clinica_consultas';

    protected $fillable = ['business_id', 'contact_id', 'profissional_user_id', 'inicio', 'duracao_min', 'situacao', 'marcada_por', 'cancelada_em',
        'sala_id', 'unidade_id', 'servico_id', 'convenio_id', 'serie', 'falta_avisada', 'desfecho_em', 'desfecho_por'];

    protected $casts = ['inicio' => 'datetime', 'cancelada_em' => 'datetime', 'desfecho_em' => 'datetime', 'duracao_min' => 'integer', 'falta_avisada' => 'boolean'];
}

<?php

namespace Modules\Clinica\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Um atendimento no prontuário da clínica (clinica_atendimentos · ADR 0474 D6/D7). Evolução e nota
 * privada cifradas em repouso. A nota privada só sai para o autor ({@see \Modules\Clinica\Services\Atendimentos}).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $contact_id
 * @property int                             $user_id
 * @property string                          $profissao
 * @property \Illuminate\Support\Carbon      $atendido_em
 * @property string                          $evolucao
 * @property string|null                     $nota_privada
 * @property string                          $situacao
 * @property int|null                        $aceito_por
 * @property \Illuminate\Support\Carbon|null $aceito_em
 */
class Atendimento extends Model
{
    use HasBusinessScope;

    public const VALIDO = 'valido';

    public const PENDENTE = 'pendente';

    protected $table = 'clinica_atendimentos';

    protected $fillable = ['business_id', 'contact_id', 'user_id', 'profissao', 'atendido_em', 'evolucao', 'nota_privada', 'situacao', 'aceito_por', 'aceito_em'];

    protected $casts = [
        'atendido_em' => 'date',
        'evolucao' => 'encrypted',
        'nota_privada' => 'encrypted',
        'aceito_em' => 'datetime',
    ];

    protected $hidden = ['nota_privada'];
}
<?php

namespace Modules\Clinica\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * A ficha da clínica na empresa dela (clinica_clinicas · ADR 0474 D1).
 *
 * @property int                        $id
 * @property int                        $business_id
 * @property string                     $nome
 * @property string                     $origem
 * @property string                     $plano
 * @property int                        $responsavel_user_id
 * @property string                     $aceite_versao
 * @property \Illuminate\Support\Carbon $aceite_em
 */
class Clinica extends Model
{
    use HasBusinessScope;

    public const ORIGENS = ['convite', 'site'];

    protected $table = 'clinica_clinicas';

    protected $fillable = ['business_id', 'nome', 'origem', 'plano', 'responsavel_user_id', 'aceite_versao', 'aceite_em'];

    protected $casts = ['aceite_em' => 'datetime'];
}
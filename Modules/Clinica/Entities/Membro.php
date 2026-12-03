<?php

namespace Modules\Clinica\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma pessoa da equipe da clínica (clinica_membros · ADR 0474 D6): a profissão e, para o
 * supervisionado, quem supervisiona. O nível é papel do Spatie ({@see \Modules\Clinica\Services\NiveisDaClinica}).
 *
 * @property int         $id
 * @property int         $business_id
 * @property int         $user_id
 * @property string|null $profissao
 * @property int|null    $supervisor_user_id
 */
class Membro extends Model
{
    use HasBusinessScope;

    protected $table = 'clinica_membros';

    protected $fillable = ['business_id', 'user_id', 'profissao', 'supervisor_user_id'];
}
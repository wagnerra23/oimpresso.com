<?php

namespace Modules\Clinica\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Atendimento que ficou pela metade (clinica_rascunhos · PR U2 · U2-05). Cifrado em repouso como o
 * prontuário; só o autor lê ({@see \Modules\Clinica\Services\RascunhosDeAtendimento}).
 *
 * @property int         $id
 * @property int         $business_id
 * @property int         $user_id
 * @property int         $contact_id
 * @property string|null $evolucao
 * @property string|null $nota_privada
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Rascunho extends Model
{
    use HasBusinessScope;

    protected $table = 'clinica_rascunhos';

    protected $fillable = ['business_id', 'user_id', 'contact_id', 'evolucao', 'nota_privada'];

    protected $casts = ['evolucao' => 'encrypted', 'nota_privada' => 'encrypted'];

    protected $hidden = ['evolucao', 'nota_privada'];
}

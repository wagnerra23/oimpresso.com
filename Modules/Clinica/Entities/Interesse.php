<?php

namespace Modules\Clinica\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * "Quero saber quando sair" de um plano pago (clinica_interesses · ADR 0474 D8). Sem preço, sem cobrança.
 *
 * @property int         $id
 * @property int         $business_id
 * @property int         $user_id
 * @property string      $plano
 * @property string|null $recurso
 */
class Interesse extends Model
{
    use HasBusinessScope;

    protected $table = 'clinica_interesses';

    protected $fillable = ['business_id', 'user_id', 'plano', 'recurso'];
}
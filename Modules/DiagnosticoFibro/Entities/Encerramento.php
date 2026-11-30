<?php

namespace Modules\DiagnosticoFibro\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Avaliação encerrada sem usar o cálculo (dfib_encerramentos, US-DFIB-005 · ADR 0458 D12). Só inclusão.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $avaliacao_id
 * @property int                             $user_id
 * @property string|null                     $motivo
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Encerramento extends Model
{
    use HasBusinessScope, SoInclusao;

    public const UPDATED_AT = null;

    protected $table = 'dfib_encerramentos';

    protected $fillable = ['business_id', 'avaliacao_id', 'user_id', 'motivo'];
}

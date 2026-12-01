<?php

namespace Modules\ServicoSocial\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Modules\ServicoSocial\Entities\Concerns\SoInclusao;

/**
 * Transferência formal do material sigiloso no desligamento do assistente social
 * (ss_transferencias · US-SS-001 · Res. CFESS 556/2009). Só inclusão.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $perfil_id
 * @property int                             $de_user_id
 * @property int|null                        $para_user_id
 * @property string                          $destino
 * @property string                          $motivo
 * @property int                             $registros
 * @property int                             $feita_por
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Transferencia extends Model
{
    use HasBusinessScope, SoInclusao;

    public const DESTINOS = ['assistente_social', 'lacrado'];

    public const UPDATED_AT = null;

    protected $table = 'ss_transferencias';

    protected $fillable = ['business_id', 'perfil_id', 'de_user_id', 'para_user_id', 'destino', 'motivo', 'registros', 'feita_por'];

    protected $casts = ['perfil_id' => 'integer', 'de_user_id' => 'integer', 'para_user_id' => 'integer', 'registros' => 'integer'];
}

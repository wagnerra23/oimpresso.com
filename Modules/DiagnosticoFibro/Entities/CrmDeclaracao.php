<?php

namespace Modules\DiagnosticoFibro\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Declaração do CRM do médico pela clínica (dfib_crm_declaracoes, US-DFIB-005). Só inclusão: a
 * última declaração do médico na empresa vale.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $user_id
 * @property string                          $crm_numero
 * @property string                          $crm_uf
 * @property string                          $situacao
 * @property string                          $fonte
 * @property \Illuminate\Support\Carbon      $conferido_em
 * @property int                             $declarado_por
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class CrmDeclaracao extends Model
{
    use HasBusinessScope, SoInclusao;

    public const UPDATED_AT = null;

    protected $table = 'dfib_crm_declaracoes';

    protected $fillable = ['business_id', 'user_id', 'crm_numero', 'crm_uf', 'situacao', 'fonte', 'conferido_em', 'declarado_por'];

    protected $casts = ['conferido_em' => 'date'];
}

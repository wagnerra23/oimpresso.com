<?php

namespace Modules\DiagnosticoFibro\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Assinatura do médico sobre a conclusão (dfib_assinaturas, US-DFIB-012 · ADR 0458 D2). Só
 * inclusão: assinar não se desfaz. Uma por avaliação.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $avaliacao_id
 * @property int                             $registro_id
 * @property int                             $user_id
 * @property string                          $medico_nome
 * @property string                          $crm_numero
 * @property string                          $crm_uf
 * @property int                             $crm_declaracao_id
 * @property string                          $documento_hash
 * @property bool                            $prontuario_entregue
 * @property string|null                     $prontuario_referencia
 * @property string|null                     $prontuario_motivo
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Assinatura extends Model
{
    use HasBusinessScope, SoInclusao;

    public const UPDATED_AT = null;

    protected $table = 'dfib_assinaturas';

    protected $fillable = [
        'business_id', 'avaliacao_id', 'registro_id', 'user_id', 'medico_nome', 'crm_numero', 'crm_uf',
        'crm_declaracao_id', 'documento_hash', 'prontuario_entregue', 'prontuario_referencia', 'prontuario_motivo',
    ];

    protected $casts = ['prontuario_entregue' => 'boolean'];
}

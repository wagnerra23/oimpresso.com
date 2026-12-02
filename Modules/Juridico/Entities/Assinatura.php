<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Modules\Juridico\Entities\Concerns\SoInclusao;

/**
 * Assinatura ICP-Brasil de uma parte num documento do caso (jr_assinaturas · US-JURIDICO-003). Guarda o CMS
 * destacado (.p7s) e os dados do certificado já conferidos contra o texto exato do documento. Só inclusão.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $documento_id
 * @property string                          $papel
 * @property string                          $documento_hash
 * @property string                          $certificado_titular
 * @property string                          $certificado_emissor
 * @property string                          $certificado_serial
 * @property string                          $certificado_sha256
 * @property \Illuminate\Support\Carbon      $certificado_validade
 * @property bool                            $cadeia_verificada
 * @property string                          $assinatura_cms
 * @property int                             $enviada_por
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Assinatura extends Model
{
    use HasBusinessScope, SoInclusao;

    public const PAPEIS = ['outorgante', 'advogado'];

    public const UPDATED_AT = null;

    protected $table = 'jr_assinaturas';

    protected $fillable = [
        'business_id', 'documento_id', 'papel', 'documento_hash', 'certificado_titular', 'certificado_emissor',
        'certificado_serial', 'certificado_sha256', 'certificado_validade', 'cadeia_verificada', 'assinatura_cms', 'enviada_por',
    ];

    protected $hidden = ['assinatura_cms'];

    protected $casts = [
        'documento_id' => 'integer',
        'certificado_validade' => 'datetime',
        'cadeia_verificada' => 'boolean',
        'enviada_por' => 'integer',
    ];
}

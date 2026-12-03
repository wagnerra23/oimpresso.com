<?php

namespace Modules\ServicoSocial\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Modules\ServicoSocial\Entities\Concerns\SoInclusao;

/**
 * Assinatura ICP-Brasil de uma seção, da conclusão conjunta ou de um documento
 * (ss_assinaturas · US-SS-002/003). Guarda o CMS destacado e os dados do certificado. Só inclusão.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property string                          $alvo
 * @property int                             $alvo_id
 * @property string|null                     $profissao
 * @property int                             $user_id
 * @property string                          $conselho
 * @property string|null                     $registro
 * @property string|null                     $uf
 * @property string                          $documento_hash
 * @property string                          $certificado_titular
 * @property string                          $certificado_emissor
 * @property string                          $certificado_serial
 * @property string                          $certificado_sha256
 * @property \Illuminate\Support\Carbon      $certificado_validade
 * @property bool                            $cadeia_verificada
 * @property string                          $assinatura_cms
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Assinatura extends Model
{
    use HasBusinessScope, SoInclusao;

    public const ALVOS = ['secao', 'conclusao', 'documento'];

    public const UPDATED_AT = null;

    protected $table = 'ss_assinaturas';

    protected $fillable = [
        'business_id', 'alvo', 'alvo_id', 'profissao', 'user_id', 'conselho', 'registro', 'uf', 'documento_hash',
        'certificado_titular', 'certificado_emissor', 'certificado_serial', 'certificado_sha256', 'certificado_validade',
        'cadeia_verificada', 'assinatura_cms',
    ];

    protected $hidden = ['assinatura_cms'];

    protected $casts = [
        'alvo_id' => 'integer',
        'user_id' => 'integer',
        'certificado_validade' => 'datetime',
        'cadeia_verificada' => 'boolean',
    ];
}

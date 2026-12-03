<?php

namespace Modules\LinhaCuidado\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Assinatura ICP-Brasil de um documento clínico, por versão (lc_assinaturas · US-LC-018 · ADR 0472 ·
 * Res. CFM 1.821/2007). Guarda o hash do documento exato que foi assinado, nunca o texto.
 *
 * Imutável: o que foi assinado não muda. A única alteração aceita é marcar `invalidada_em` quando o
 * documento mudou depois da assinatura; aí vale só uma nova versão. Não se apaga.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property string                          $alvo
 * @property int                             $alvo_id
 * @property int                             $versao
 * @property string                          $documento_hash
 * @property int                             $user_id
 * @property string|null                     $conselho
 * @property string|null                     $registro
 * @property string|null                     $uf
 * @property string                          $fornecedor
 * @property string                          $certificado_titular
 * @property string                          $certificado_emissor
 * @property string                          $certificado_serial
 * @property \Illuminate\Support\Carbon|null $certificado_validade
 * @property bool                            $cadeia_verificada
 * @property string                          $assinatura
 * @property \Illuminate\Support\Carbon|null $invalidada_em
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class AssinaturaDocumento extends Model
{
    use HasBusinessScope;

    protected $table = 'lc_assinaturas';

    protected $fillable = [
        'business_id', 'alvo', 'alvo_id', 'versao', 'documento_hash', 'user_id', 'conselho', 'registro', 'uf',
        'fornecedor', 'certificado_titular', 'certificado_emissor', 'certificado_serial', 'certificado_validade', 'cadeia_verificada',
        'assinatura', 'invalidada_em',
    ];

    protected $casts = [
        'alvo_id' => 'integer',
        'versao' => 'integer',
        'user_id' => 'integer',
        'certificado_validade' => 'datetime',
        'cadeia_verificada' => 'boolean',
        'invalidada_em' => 'datetime',
    ];

    protected $hidden = ['assinatura'];

    protected static function booted(): void
    {
        static::updating(static function (self $a) {
            if (array_diff(array_keys($a->getDirty()), ['invalidada_em', 'updated_at']) !== []) {
                throw new LogicException('Assinatura não muda: o documento alterado exige nova versão.');
            }
        });
        static::deleting(static fn () => throw new LogicException('Assinatura não se apaga.'));
    }

    public function valida(): bool
    {
        return $this->invalidada_em === null;
    }
}
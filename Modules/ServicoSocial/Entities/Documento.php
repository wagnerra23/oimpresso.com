<?php

namespace Modules\ServicoSocial\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Estudo social ou parecer social no modelo CFESS (ss_documentos · US-SS-002). Os campos são
 * cifrados. Assinado com ICP-Brasil, não muda mais: correção é documento novo.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string                          $tipo
 * @property array<string, string>           $campos
 * @property int                             $autor_user_id
 * @property int|null                        $assinatura_id
 * @property string|null                     $documento_hash
 * @property \Illuminate\Support\Carbon|null $assinado_em
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Documento extends Model
{
    use HasBusinessScope;

    protected $table = 'ss_documentos';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'tipo', 'campos', 'autor_user_id', 'assinatura_id', 'documento_hash', 'assinado_em'];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'autor_user_id' => 'integer',
        'assinatura_id' => 'integer',
        'campos' => 'encrypted:array',
        'assinado_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (self $d) {
            if ($d->getOriginal('assinado_em') !== null) {
                throw new LogicException('Documento assinado não se altera: faça um documento novo.');
            }
        });
        static::deleting(static fn () => throw new LogicException('Documento do Serviço Social não se apaga.'));
    }

    public function assinado(): bool
    {
        return $this->assinado_em !== null;
    }

    /** @return array<string, string> campo => rótulo do modelo */
    public static function camposDoTipo(string $tipo): array
    {
        return (array) config("servicosocial.documentos.{$tipo}.campos", []);
    }
}

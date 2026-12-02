<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;
use Modules\Juridico\Entities\Concerns\SoInclusao;

/**
 * Procuração ou contrato de honorários gerado no caso (jr_documentos · US-JURIDICO-003). O texto final e o
 * hash ficam gravados: é exatamente esse texto que cada parte assina no assinador ICP-Brasil. Corrigir é
 * gerar de novo.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $caso_id
 * @property string                          $modelo
 * @property string                          $versao_modelo
 * @property array<string, string>           $campos
 * @property string                          $texto
 * @property string                          $texto_hash
 * @property int                             $autor_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Assinatura> $assinaturas
 */
class Documento extends Model
{
    use HasBusinessScope, SoInclusao;

    public const UPDATED_AT = null;

    protected $table = 'jr_documentos';

    protected $fillable = ['business_id', 'caso_id', 'modelo', 'versao_modelo', 'campos', 'texto', 'texto_hash', 'autor_id'];

    protected $casts = ['caso_id' => 'integer', 'campos' => 'array', 'autor_id' => 'integer'];

    protected static function booted(): void
    {
        static::creating(static function (self $d) {
            if (! array_key_exists($d->modelo, (array) config('juridico.modelos'))) {
                throw new InvalidArgumentException("Modelo de documento desconhecido: {$d->modelo}.");
            }
            $d->texto_hash = hash('sha256', (string) $d->texto);
        });
    }

    /** @return HasMany<Assinatura, $this> */
    public function assinaturas(): HasMany
    {
        return $this->hasMany(Assinatura::class, 'documento_id');
    }

    /** @return list<string> partes que assinam este modelo. */
    public function assinantes(): array
    {
        return array_values((array) config("juridico.modelos.{$this->modelo}.assinantes", []));
    }
}

<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use InvalidArgumentException;

/**
 * Caso do advogado (jr_casos · US-JURIDICO-001). Nasce com a autorização do associado e só abre para o
 * advogado escolhido enquanto ela estiver ativa.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $autorizacao_id
 * @property int                             $advogado_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string                          $tipo
 * @property string                          $situacao
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Autorizacao                $autorizacao
 * @property-read Advogado                   $advogado
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Prazo>     $prazos
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Cnis>      $leiturasCnis
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Documento> $documentos
 */
class Caso extends Model
{
    use HasBusinessScope;

    protected $table = 'jr_casos';

    protected $fillable = ['business_id', 'autorizacao_id', 'advogado_id', 'plano_id', 'paciente_id', 'tipo', 'situacao'];

    protected $casts = [
        'autorizacao_id' => 'integer',
        'advogado_id' => 'integer',
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $c) {
            if (! array_key_exists($c->tipo, (array) config('juridico.tipos_caso'))) {
                throw new InvalidArgumentException("Tipo de caso desconhecido: {$c->tipo}.");
            }
            if (! array_key_exists($c->situacao, (array) config('juridico.situacoes_caso'))) {
                throw new InvalidArgumentException("Situação de caso desconhecida: {$c->situacao}.");
            }
        });
    }

    /** @return BelongsTo<Autorizacao, $this> */
    public function autorizacao(): BelongsTo
    {
        return $this->belongsTo(Autorizacao::class, 'autorizacao_id');
    }

    /** @return BelongsTo<Advogado, $this> */
    public function advogado(): BelongsTo
    {
        return $this->belongsTo(Advogado::class, 'advogado_id');
    }

    /** @return HasMany<Prazo, $this> */
    public function prazos(): HasMany
    {
        return $this->hasMany(Prazo::class, 'caso_id');
    }

    /** @return HasMany<Cnis, $this> */
    public function leiturasCnis(): HasMany
    {
        return $this->hasMany(Cnis::class, 'caso_id');
    }

    /** @return HasMany<Documento, $this> */
    public function documentos(): HasMany
    {
        return $this->hasMany(Documento::class, 'caso_id');
    }
}

<?php

namespace Modules\TerapiaOcupacional\Entities;

use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Termo de telessaúde emitido pela TO (to_termos · US-TO-005 · Res. COFFITO 619/2025). Guarda o texto e o
 * hash da versão emitida; o aceite e a revogação do paciente são eventos ({@see TermoEvento}). Só inclusão.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string                          $versao
 * @property list<string>                    $modalidades
 * @property string                          $texto
 * @property string                          $texto_hash
 * @property int                             $autor_id
 * @property string                          $crefito_registro
 * @property string                          $crefito_uf
 * @property \Illuminate\Support\Carbon      $created_at
 * @property-read User|null                  $autor
 * @property-read \Illuminate\Database\Eloquent\Collection<int, TermoEvento> $eventos
 */
class Termo extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    public const MODALIDADES_TELE = ['tele_sincrona', 'tele_assincrona'];

    protected $table = 'to_termos';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'versao', 'modalidades', 'texto', 'texto_hash', 'autor_id', 'crefito_registro', 'crefito_uf'];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'autor_id' => 'integer',
        'modalidades' => 'array',
    ];

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    /** @return HasMany<TermoEvento, $this> */
    public function eventos(): HasMany
    {
        return $this->hasMany(TermoEvento::class, 'termo_id');
    }

    /** Último evento (aceite ou revogação), ou null se o paciente ainda não respondeu. */
    public function ultimoEvento(): ?TermoEvento
    {
        $eventos = $this->relationLoaded('eventos') ? $this->eventos : $this->eventos()->get();

        return $eventos->sortBy([['created_at', 'asc'], ['id', 'asc']])->last();
    }

    /** pendente | aceito | revogado */
    public function situacao(): string
    {
        $ultimo = $this->ultimoEvento();

        return match ($ultimo?->tipo) {
            'aceite' => 'aceito',
            'revogacao' => 'revogado',
            default => 'pendente',
        };
    }

    public function cobre(string $modalidade): bool
    {
        return $this->situacao() === 'aceito' && in_array($modalidade, (array) $this->modalidades, true);
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Termo não se altera: emita uma versão nova.'));
        static::deleting(static fn () => throw new LogicException('Termo não se apaga.'));
    }
}
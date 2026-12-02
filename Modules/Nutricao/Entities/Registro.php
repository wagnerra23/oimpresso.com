<?php

namespace Modules\Nutricao\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use LogicException;

/**
 * Registro do prontuário nutricional (nut_registros · Res. CFN 594/2017 · US-NUT-001).
 * Só inclusão: corrigir é um registro novo com `retifica_id`; o banco também recusa UPDATE/DELETE.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string                          $tipo
 * @property string                          $texto
 * @property int|null                        $retifica_id
 * @property int                             $autor_id
 * @property string                          $crn_registro
 * @property string                          $crn_uf
 * @property \Illuminate\Support\Carbon      $created_at
 * @property-read User|null                  $autor
 * @property-read Registro|null              $retificado
 */
class Registro extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'nut_registros';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'tipo', 'texto', 'retifica_id', 'autor_id', 'crn_registro', 'crn_uf'];

    protected $casts = [
        // Campo clínico cifrado em repouso (ADR 0472 · C1-09).
        'texto' => CifradoEmRepouso::class,
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'retifica_id' => 'integer',
        'autor_id' => 'integer',
    ];

    /** @return list<string> */
    public static function tipos(): array
    {
        return array_keys((array) config('nutricao.tipos_registro', []));
    }

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    /** @return BelongsTo<Registro, $this> */
    public function retificado(): BelongsTo
    {
        return $this->belongsTo(self::class, 'retifica_id');
    }

    protected static function booted(): void
    {
        static::creating(static function (self $r) {
            if (! in_array($r->tipo, self::tipos(), true)) {
                throw new InvalidArgumentException("Tipo de registro desconhecido: {$r->tipo}.");
            }
        });
        static::updating(static fn () => throw new LogicException('Prontuário não se altera: grave uma retificação.'));
        static::deleting(static fn () => throw new LogicException('Prontuário não se apaga (Res. CFN 594/2017).'));
    }
}
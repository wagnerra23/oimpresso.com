<?php

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Convite gerado pela empresa de destino (np_convites, ADR 0459 D2). Só aceita gravar o uso ou a
 * revogação, uma vez; o banco também recusa (trigger). Código puro nunca é gravado.
 *
 * @property int                         $id
 * @property int                         $business_id
 * @property string                      $codigo_hash
 * @property int|null                    $criado_por
 * @property \Illuminate\Support\Carbon  $expires_at
 * @property \Illuminate\Support\Carbon|null $usado_em
 * @property \Illuminate\Support\Carbon|null $revogado_em
 * @property int|null                    $revogado_por
 * @property \Illuminate\Support\Carbon  $created_at
 */
class Convite extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    /** Únicas colunas que mudam depois de criado, e só de vazio para preenchido. */
    private const MUTAVEIS = ['usado_em', 'revogado_em', 'revogado_por'];

    protected $table = 'np_convites';

    protected $fillable = ['business_id', 'codigo_hash', 'criado_por', 'expires_at'];

    protected $casts = ['expires_at' => 'datetime', 'usado_em' => 'datetime', 'revogado_em' => 'datetime'];

    protected $hidden = ['codigo_hash'];

    public function vigente(): bool
    {
        return $this->usado_em === null && $this->revogado_em === null && $this->expires_at->isFuture();
    }

    protected static function booted(): void
    {
        static::updating(static function (self $c) {
            foreach (array_keys($c->getDirty()) as $coluna) {
                if (! in_array($coluna, self::MUTAVEIS, true) || $c->getOriginal($coluna) !== null) {
                    throw new LogicException("Convite só registra uso ou revogação, uma vez ({$coluna}).");
                }
            }
        });
        static::deleting(static fn () => throw new LogicException('Convite não se apaga: revogue.'));
    }
}

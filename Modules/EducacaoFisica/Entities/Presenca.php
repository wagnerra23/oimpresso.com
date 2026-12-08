<?php

namespace Modules\EducacaoFisica\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Presença numa aula (ef_presencas · US-EF-005), uma por matrícula e dia. Só inclusão.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $turma_id
 * @property int                             $matricula_id
 * @property \Illuminate\Support\Carbon      $aula_em
 * @property string                          $via
 */
class Presenca extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'ef_presencas';

    protected $fillable = ['business_id', 'turma_id', 'matricula_id', 'aula_em', 'via'];

    protected $casts = ['turma_id' => 'integer', 'matricula_id' => 'integer', 'aula_em' => 'date'];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Presença não se altera.'));
        static::deleting(static fn () => throw new LogicException('Presença não se apaga.'));
    }
}

<?php

namespace Modules\Nutricao\Entities;

use App\Casts\CifradoEmRepousoJson;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Recordatório 24h (nut_recordatorios · US-NUT-003): o que o paciente comeu num dia, contado ao
 * nutricionista. Itens em texto livre — sem cálculo de nutrientes enquanto a TACO não for liberada.
 *
 * @property int                                                                         $id
 * @property int                                                                         $business_id
 * @property int                                                                         $plano_id
 * @property int                                                                         $paciente_id
 * @property \Illuminate\Support\Carbon                                                  $dia
 * @property list<array{refeicao: string, horario: ?string, alimento: string, quantidade: string}> $itens
 * @property int                                                                         $autor_id
 * @property \Illuminate\Support\Carbon                                                  $created_at
 */
class Recordatorio extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'nut_recordatorios';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'dia', 'itens', 'autor_id'];

    protected $casts = ['plano_id' => 'integer', 'paciente_id' => 'integer', 'autor_id' => 'integer', 'dia' => 'date', 'itens' => CifradoEmRepousoJson::class];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Recordatório não se altera: grave outro.'));
        static::deleting(static fn () => throw new LogicException('Recordatório não se apaga.'));
    }
}

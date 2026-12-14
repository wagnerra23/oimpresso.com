<?php

namespace Modules\Medicina\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Medicamento em uso (med_medicamentos · US-MED-001). Registro do que o paciente usa — o
 * oimpresso NÃO prescreve nem calcula dose (ADR 0461 D6). Não se apaga: fica suspenso.
 * `origem = memed` e `prescricao_externa_id` vêm da receita pela Memed (US-MED-002, `ReceitaController`, atrás da flag).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $paciente_id
 * @property string                          $nome
 * @property string|null                     $posologia
 * @property \Illuminate\Support\Carbon|null $inicio
 * @property string                          $situacao
 * @property \Illuminate\Support\Carbon|null $suspenso_em
 * @property string                          $origem
 * @property string|null                     $prescricao_externa_id
 * @property int                             $medico_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Medicamento extends Model
{
    use HasBusinessScope;

    public const SITUACOES = ['em_uso', 'suspenso'];

    public const ORIGENS = ['informado', 'memed'];

    protected $table = 'med_medicamentos';

    protected $fillable = [
        'business_id', 'paciente_id', 'nome', 'posologia', 'inicio', 'situacao', 'suspenso_em', 'origem', 'prescricao_externa_id', 'medico_id',
    ];

    protected $casts = ['paciente_id' => 'integer', 'medico_id' => 'integer', 'inicio' => 'date', 'suspenso_em' => 'date'];

    protected static function booted(): void
    {
        static::deleting(static fn () => throw new LogicException('Medicamento não se apaga: marque como suspenso.'));
    }
}

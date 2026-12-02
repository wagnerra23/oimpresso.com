<?php

namespace Modules\Medicina\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Alergia do paciente (med_alergias · US-MED-001). Não se apaga: fica inativa, com a data.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $paciente_id
 * @property string                          $substancia
 * @property string|null                     $reacao
 * @property string                          $gravidade
 * @property string                          $situacao
 * @property \Illuminate\Support\Carbon|null $inativada_em
 * @property int                             $medico_id
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Alergia extends Model
{
    use HasBusinessScope;

    public const GRAVIDADES = ['leve', 'moderada', 'grave'];

    public const SITUACOES = ['ativa', 'inativa'];

    protected $table = 'med_alergias';

    protected $fillable = ['business_id', 'paciente_id', 'substancia', 'reacao', 'gravidade', 'situacao', 'inativada_em', 'medico_id'];

    protected $casts = ['paciente_id' => 'integer', 'medico_id' => 'integer', 'inativada_em' => 'date'];

    protected static function booted(): void
    {
        static::deleting(static fn () => throw new LogicException('Alergia não se apaga: marque como inativa.'));
    }
}

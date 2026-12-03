<?php

namespace Modules\TerapiaOcupacional\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Cota diária de blocos de atividade combinada com a TO (to_pacing_cotas · US-TO-004). A mais recente do
 * plano vale; as anteriores ficam como histórico. Só inclusão.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property int                             $blocos_dia
 * @property string|null                     $orientacao
 * @property int                             $autor_id
 * @property string                          $crefito_registro
 * @property string                          $crefito_uf
 * @property \Illuminate\Support\Carbon      $created_at
 */
class PacingCota extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'to_pacing_cotas';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'blocos_dia', 'orientacao', 'autor_id', 'crefito_registro', 'crefito_uf'];

    protected $casts = ['plano_id' => 'integer', 'paciente_id' => 'integer', 'blocos_dia' => 'integer', 'autor_id' => 'integer'];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Cota não se altera: combine uma nova.'));
        static::deleting(static fn () => throw new LogicException('Cota não se apaga.'));
    }
}
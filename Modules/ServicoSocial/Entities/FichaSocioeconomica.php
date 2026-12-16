<?php

namespace Modules\ServicoSocial\Entities;

use App\Casts\CifradoEmRepousoJson;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Ficha socioeconômica compatível com o CadÚnico (ss_fichas_socioeconomicas · US-SS-005), digitada a
 * partir da folha resumo. Só inclusão: corrigir é registrar de novo; a vigente é a mais recente.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string|null                     $codigo_familiar
 * @property \Illuminate\Support\Carbon      $cadunico_atualizado_em
 * @property int                             $pessoas
 * @property string                          $renda_per_capita
 * @property string|null                     $faixa
 * @property list<string>                    $beneficios
 * @property string|null                     $moradia
 * @property string|null                     $observacao
 * @property int                             $autor_user_id
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class FichaSocioeconomica extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'ss_fichas_socioeconomicas';

    protected $fillable = [
        'business_id', 'plano_id', 'paciente_id', 'codigo_familiar', 'cadunico_atualizado_em', 'pessoas', 'renda_per_capita',
        'faixa', 'beneficios', 'moradia', 'observacao', 'autor_user_id',
    ];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'pessoas' => 'integer',
        'codigo_familiar' => 'encrypted',
        'cadunico_atualizado_em' => 'date',
        'renda_per_capita' => 'decimal:2',
        'beneficios' => CifradoEmRepousoJson::class,
        'observacao' => 'encrypted',
    ];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Ficha socioeconômica não se altera: registre de novo.'));
        static::deleting(static fn () => throw new LogicException('Ficha socioeconômica não se apaga.'));
    }
}

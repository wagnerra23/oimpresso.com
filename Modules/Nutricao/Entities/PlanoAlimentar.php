<?php

namespace Modules\Nutricao\Entities;

use App\Casts\CifradoEmRepouso;
use App\Casts\CifradoEmRepousoJson;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Plano alimentar prescrito (nut_planos_alimentares · US-NUT-003): refeições com alimento e porção
 * em texto, com o CRN do autor carimbado. O vigente é o mais recente por `vigente_desde`
 * ({@see self::vigenteDoPlano()}) — é o que o app do paciente lê na US-NUT-004.
 *
 * @property int                                                                                   $id
 * @property int                                                                                   $business_id
 * @property int                                                                                   $plano_id
 * @property int                                                                                   $paciente_id
 * @property \Illuminate\Support\Carbon                                                            $vigente_desde
 * @property list<array{refeicao: string, horario: ?string, itens: list<array{alimento: string, porcao: string}>}> $refeicoes
 * @property string|null                                                                           $orientacao
 * @property int                                                                                   $autor_id
 * @property string                                                                                $crn_registro
 * @property string                                                                                $crn_uf
 * @property \Illuminate\Support\Carbon                                                            $created_at
 */
class PlanoAlimentar extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'nut_planos_alimentares';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'vigente_desde', 'refeicoes', 'orientacao', 'autor_id', 'crn_registro', 'crn_uf'];

    protected $casts = ['plano_id' => 'integer', 'paciente_id' => 'integer', 'autor_id' => 'integer', 'vigente_desde' => 'date', 'refeicoes' => CifradoEmRepousoJson::class, 'orientacao' => CifradoEmRepouso::class];

    /** O plano vigente hoje para um plano de cuidado (o mais recente que já começou), ou null. */
    public static function vigenteDoPlano(int $planoId): ?self
    {
        return static::query()->where('plano_id', $planoId)->whereDate('vigente_desde', '<=', now()->toDateString())
            ->orderByDesc('vigente_desde')->orderByDesc('id')->first();
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Plano alimentar não se altera: prescreva outro.'));
        static::deleting(static fn () => throw new LogicException('Plano alimentar não se apaga.'));
    }
}

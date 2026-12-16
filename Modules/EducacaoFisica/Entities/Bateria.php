<?php

namespace Modules\EducacaoFisica\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Bateria de testes (ef_baterias · US-EF-004). A situação da reavaliação sai da última bateria:
 * `em_dia` até 6 semanas, `alerta` entre 6 e 12, `vencida` depois de 12, `sem_bateria` sem
 * nenhuma ({@see self::reavaliacao()}). Os limites estão em `config('educacaofisica.reavaliacao_semanas')`.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property \Illuminate\Support\Carbon      $aplicada_em
 * @property int|null                        $tc6_m
 * @property int|null                        $sentar_levantar_30s
 * @property string|null                     $tug_s
 * @property int                             $borg
 * @property int                             $dor_antes
 * @property int                             $dor_depois
 * @property string|null                     $observacao
 * @property int                             $autor_id
 * @property \Illuminate\Support\Carbon      $created_at
 */
class Bateria extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'ef_baterias';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'aplicada_em', 'tc6_m', 'sentar_levantar_30s', 'tug_s', 'borg', 'dor_antes', 'dor_depois', 'observacao', 'autor_id'];

    protected $casts = [
        'plano_id' => 'integer', 'paciente_id' => 'integer', 'autor_id' => 'integer', 'aplicada_em' => 'date',
        'tc6_m' => 'integer', 'sentar_levantar_30s' => 'integer', 'tug_s' => 'decimal:1', 'borg' => 'integer',
        'dor_antes' => 'integer', 'dor_depois' => 'integer',
        'observacao' => CifradoEmRepouso::class,
    ];

    /** @return 'sem_bateria'|'em_dia'|'alerta'|'vencida' */
    public static function reavaliacao(?Carbon $ultima, ?Carbon $hoje = null): string
    {
        if ($ultima === null) {
            return 'sem_bateria';
        }
        [$alerta, $vencida] = (array) config('educacaofisica.reavaliacao_semanas', [6, 12]);
        $semanas = $ultima->copy()->startOfDay()->diffInDays(($hoje ?? now())->copy()->startOfDay()) / 7;

        return match (true) {
            $semanas > $vencida => 'vencida',
            $semanas > $alerta => 'alerta',
            default => 'em_dia',
        };
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Bateria não se altera: aplique outra.'));
        static::deleting(static fn () => throw new LogicException('Bateria não se apaga.'));
    }
}

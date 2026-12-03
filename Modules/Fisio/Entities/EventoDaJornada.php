<?php

declare(strict_types=1);

namespace Modules\Fisio\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Modules\Fisio\Entities\Concerns\SemExclusaoDeDadoClinico;
use Modules\Fisio\Exceptions\DadoClinicoImutavelException;

/**
 * `fisio_jornada_eventos` — linha do tempo da pessoa (E1-07 · ADR 0478): o que aconteceu e quando,
 * sem conteúdo clínico (o título é fixo por tipo). Um evento por referência; só inclusão.
 *
 * @property int $id
 * @property int $business_id
 * @property int $patient_id
 * @property string $tipo
 * @property string $titulo
 * @property string $referencia_tipo
 * @property int $referencia_id
 * @property \Illuminate\Support\Carbon $ocorreu_em
 * @property \Illuminate\Support\Carbon $created_at
 */
class EventoDaJornada extends Model
{
    use HasBusinessScope;
    use SemExclusaoDeDadoClinico;

    public const UPDATED_AT = null;

    /** Tipo => título mostrado na linha do tempo. */
    public const TIPOS = [
        'consulta_agendada' => 'Consulta marcada',
        'escalas_respondidas' => 'Respondeu como está antes da consulta',
        'consulta_realizada' => 'Consulta realizada',
        'laudo_secao_assinada' => 'Uma parte do laudo foi assinada',
        'laudo_pronto' => 'Laudo pronto',
    ];

    protected $table = 'fisio_jornada_eventos';

    protected $guarded = ['id'];

    protected $casts = [
        'ocorreu_em' => 'datetime',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $e): void {
            throw DadoClinicoImutavelException::alteracao($e->getTable());
        });
    }
}

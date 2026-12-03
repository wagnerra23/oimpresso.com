<?php

declare(strict_types=1);

namespace Modules\Fisio\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Modules\Fisio\Entities\Concerns\SemExclusaoDeDadoClinico;
use Modules\Fisio\Exceptions\DadoClinicoImutavelException;

/**
 * `fisio_escalas_pre_consulta` — dor, fadiga e função (0 a 10) respondidas pelo paciente antes da
 * consulta (E1-03 · ADR 0478). Uma por atendimento. Relato do paciente: imutável e sem DELETE.
 * O software só mostra os números e a diferença para a vez anterior; não interpreta (RDC 657/2022).
 *
 * @property int $id
 * @property int $business_id
 * @property int $patient_id
 * @property ?int $appointment_id
 * @property int $dor
 * @property int $fadiga
 * @property int $funcao
 * @property string $canal
 * @property \Illuminate\Support\Carbon $created_at
 */
class EscalaPreConsulta extends Model
{
    use HasBusinessScope;
    use SemExclusaoDeDadoClinico;

    public const UPDATED_AT = null;

    /** As três escalas, na ordem da tela: chave => [rótulo, ponta 0, ponta 10]. */
    public const ESCALAS = [
        'dor' => ['Dor', 'sem dor', 'a pior dor'],
        'fadiga' => ['Cansaço', 'sem cansaço', 'exausta'],
        'funcao' => ['O que conseguiu fazer', 'nada do que queria', 'tudo o que queria'],
    ];

    protected $table = 'fisio_escalas_pre_consulta';

    protected $guarded = ['id'];

    protected $casts = [
        'dor' => 'integer',
        'fadiga' => 'integer',
        'funcao' => 'integer',
        'created_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $e): void {
            throw DadoClinicoImutavelException::alteracao($e->getTable());
        });
    }
}

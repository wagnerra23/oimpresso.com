<?php

declare(strict_types=1);

namespace Modules\Fisio\Entities;

use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Fisio\Casts\TextoClinico;
use Modules\Fisio\Entities\Concerns\CifraOTextoClinico;
use Modules\Fisio\Entities\Concerns\SemExclusaoDeDadoClinico;
use Modules\Fisio\Exceptions\DadoClinicoImutavelException;

/**
 * `fisio_progression_decisions` — decisão do fisioterapeuta sobre a sugestão de progressão pela
 * regra de dor (US-FISIO-082; ADR 0461). O software só SUGERE (`RegraProgressao`); quem decide é o
 * profissional, e a decisão fica registrada com a evidência que o servidor usou. Escopo por
 * empresa (ADR 0093). Prontuário: sem UPDATE nem DELETE (aqui e por trigger no banco).
 *
 * @property int $id
 * @property int $business_id
 * @property int $patient_id
 * @property ?int $program_id
 * @property string $rule reduzir_carga | aumentar_duracao
 * @property string $decision aprovada | recusada
 * @property array $evidence dores e datas usadas, mais a versão da regra
 * @property \Illuminate\Support\Carbon $evidence_until data do último check-in da evidência
 * @property ?string $note
 * @property int $decided_by
 * @property \Illuminate\Support\Carbon $decided_at
 * @property ?\Illuminate\Support\Carbon $created_at
 */
class ProgressionDecision extends Model
{
    use CifraOTextoClinico;
    use HasBusinessScope;
    use SemExclusaoDeDadoClinico;

    public const UPDATED_AT = null;

    public const REGRAS = ['reduzir_carga', 'aumentar_duracao'];

    public const DECISOES = ['aprovada', 'recusada'];

    protected $table = 'fisio_progression_decisions';

    protected $guarded = ['id'];

    protected $casts = [
        'note' => TextoClinico::class,
        'evidence' => 'array',
        'evidence_until' => 'date:Y-m-d',
        'decided_at' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(function (self $decisao): void {
            throw DadoClinicoImutavelException::alteracao($decisao->getTable());
        });
    }

    /** @return BelongsTo<Patient, $this> */
    public function patient(): BelongsTo
    {
        return $this->belongsTo(Patient::class, 'patient_id');
    }

    /** @return BelongsTo<User, $this> */
    public function decisor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }
}
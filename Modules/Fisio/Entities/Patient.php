<?php

declare(strict_types=1);

namespace Modules\Fisio\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use App\Contact;
use App\User;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Schema;
use Modules\Fisio\Casts\CorpoClinico;
use Modules\Fisio\Database\Factories\PatientFactory;
use Modules\Fisio\Entities\Concerns\SemExclusaoDeDadoClinico;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * `fisio_patients` — perfil clínico 1:1 de um `contact` (o paciente É um contact; ADR 0437 §3).
 * Escopo por empresa (ADR 0093). "Excluir" = `blocked_at` (Lei 13.787/2018): sem DELETE.
 *
 * @property int $id
 * @property int $business_id
 * @property int $contact_id
 * @property ?int $paciente_id o paciente do NucleoPaciente; igual ao id desta ficha (ADR 0466 item 3)
 * @property ?int $responsible_user_id fisioterapeuta responsável (usuário da mesma empresa); nulo nos pacientes anteriores à coluna
 * @property ?string $main_complaint
 * @property ?array $goals
 * @property int $sessions_per_week
 * @property string $status
 * @property ?array $condition_flags
 * @property ?\Illuminate\Support\Carbon $blocked_at
 * @property ?\Illuminate\Support\Carbon $booking_blocked_at autoagendamento pausado por faltas (A21)
 * @property ?\Illuminate\Support\Carbon $booking_unblocked_at
 */
class Patient extends Model
{
    use HasBusinessScope;
    /** @use HasFactory<PatientFactory> */
    use HasFactory;
    use SemExclusaoDeDadoClinico;

    /**
     * Marcadores de condição (lista fechada). São os mesmos códigos de
     * `fisio_exercises.contraindication_flags`: texto livre aqui faria o alerta de
     * contraindicação nunca casar (UC-FPI-03; etapas/01-biblioteca §3.3.1).
     */
    public const CONDITION_FLAGS = [
        'protese_quadril_posterior',
        'protese_quadril_anterior',
        'pos_op_manguito',
        'pos_lca',
        'gestante',
        'osteoporose',
        'risco_queda',
        'hipertensao_nao_controlada',
    ];

    protected $table = 'fisio_patients';

    protected $guarded = ['id'];

    protected $casts = [
        // Campo clínico cifrado em repouso (ADR 0473 · C1-09).
        'main_complaint' => CifradoEmRepouso::class,
        // Objetivos em lista: seguem a função `cifrar`, como o prontuário (UC-FGES-09).
        'goals' => CorpoClinico::class,
        'condition_flags' => 'array',
        'sessions_per_week' => 'integer',
        'responsible_user_id' => 'integer',
        'blocked_at' => 'datetime',
        'booking_blocked_at' => 'datetime',
        'booking_unblocked_at' => 'datetime',
    ];

    /** O núcleo do paciente está instalado nesta base? Lido uma vez por processo. */
    private static ?bool $comNucleo = null;

    /**
     * A ficha de fisioterapia nasce com o id do paciente do NucleoPaciente, que é o dono do paciente
     * (ADR 0466 item 3): `fisio_patients.id` = `np_pacientes.id`. Situação, responsável e bloqueio
     * continuam sendo gravados aqui pelo Fisio e são espelhados no paciente do núcleo, até as telas do
     * cadastro passarem para o núcleo (ADR 0466 item 5).
     */
    protected static function booted(): void
    {
        static::creating(static function (self $ficha): void {
            if (! self::comNucleo() || $ficha->getKey() !== null) {
                return;
            }
            $paciente = Paciente::garantir((int) $ficha->business_id, (int) $ficha->contact_id, [
                'situacao' => (string) ($ficha->status ?? 'ativo'),
                'responsavel_user_id' => $ficha->responsible_user_id,
                'blocked_at' => $ficha->blocked_at,
            ]);
            $ficha->setAttribute($ficha->getKeyName(), $paciente->id);
            $ficha->setAttribute('paciente_id', $paciente->id);
        });

        static::updated(static function (self $ficha): void {
            if (! self::comNucleo() || ! $ficha->wasChanged(['status', 'responsible_user_id', 'blocked_at'])) {
                return;
            }
            Paciente::withoutGlobalScopes() // SUPERADMIN: o paciente desta ficha, na empresa da ficha (explícita).
                ->where('business_id', (int) $ficha->business_id)
                ->whereKey((int) ($ficha->paciente_id ?? $ficha->id))
                ->update([
                    'situacao' => (string) $ficha->status,
                    'responsavel_user_id' => $ficha->responsible_user_id,
                    'blocked_at' => $ficha->blocked_at,
                    'updated_at' => now(),
                ]);
        });
    }

    private static function comNucleo(): bool
    {
        return self::$comNucleo ??= class_exists(Paciente::class)
            && Schema::hasTable('np_pacientes')
            && Schema::hasColumn('fisio_patients', 'paciente_id');
    }

    protected static function newFactory(): PatientFactory
    {
        return PatientFactory::new();
    }

    /**
     * Paciente da empresa da sessão, ou 404. Filtro explícito por `business_id` além do escopo
     * global: se o escopo não se aplicar, a busca continua presa à empresa (auditoria d8).
     * Sem empresa na sessão, nada é encontrado.
     */
    public static function daSessaoOuFalha(int $id): self
    {
        return static::query()->where('business_id', (int) session('user.business_id'))->findOrFail($id);
    }

    public function estaBloqueado(): bool
    {
        return $this->blocked_at !== null;
    }

    /** @return BelongsTo<Contact, $this> */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /**
     * Fisioterapeuta responsável. Inclui usuário excluído (soft delete) para a ficha continuar
     * mostrando quem atendia. Quem pode ser responsável é validado na escrita (ResponsavelPaciente).
     *
     * @return BelongsTo<User, $this>
     */
    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(User::class, 'responsible_user_id')->withTrashed();
    }

    /** @return HasMany<Record, $this> */
    public function records(): HasMany
    {
        return $this->hasMany(Record::class, 'patient_id');
    }

    /** @return HasMany<Program, $this> */
    public function programs(): HasMany
    {
        return $this->hasMany(Program::class, 'patient_id');
    }

    /** @return HasMany<Checkin, $this> */
    public function checkins(): HasMany
    {
        return $this->hasMany(Checkin::class, 'patient_id');
    }

    /** @return HasMany<Consent, $this> */
    public function consents(): HasMany
    {
        return $this->hasMany(Consent::class, 'patient_id');
    }

    /** @return HasMany<Questionnaire, $this> */
    public function questionnaires(): HasMany
    {
        return $this->hasMany(Questionnaire::class, 'patient_id');
    }

    /** @return HasMany<PortalToken, $this> */
    public function portalTokens(): HasMany
    {
        return $this->hasMany(PortalToken::class, 'patient_id');
    }

    /** @return HasMany<GameLedger, $this> */
    public function ledger(): HasMany
    {
        return $this->hasMany(GameLedger::class, 'patient_id');
    }
}
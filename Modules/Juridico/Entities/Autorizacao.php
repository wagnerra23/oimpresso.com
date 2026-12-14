<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;
use InvalidArgumentException;
use LogicException;

/**
 * A escolha do associado (jr_autorizacoes · US-JURIDICO-002 · LGPD art. 7º I, art. 8º §5º e art. 11 II a).
 * Diz qual advogado, o que ele vê (escopo, parte por parte) e para quê. Revogar grava a data e corta o acesso
 * na hora; a linha nunca se apaga nem muda depois de revogada (model e trigger): é a prova do consentimento.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property int                             $advogado_id
 * @property list<string>                    $escopo
 * @property string                          $finalidade
 * @property string                          $meio
 * @property \Illuminate\Support\Carbon      $concedida_em
 * @property int|null                        $registrada_por      vazio quando o associado escolheu no app
 * @property \Illuminate\Support\Carbon|null $revogada_em
 * @property int|null                        $revogada_por
 * @property string|null                     $motivo_revogacao
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Advogado                   $advogado
 * @property-read Caso|null                  $caso
 */
class Autorizacao extends Model
{
    use HasBusinessScope;

    /** Campos que a revogação pode preencher; nada mais muda. */
    private const REVOGACAO = ['revogada_em', 'revogada_por', 'motivo_revogacao', 'updated_at'];

    protected $table = 'jr_autorizacoes';

    /** Escolha feita pelo próprio associado no app do paciente (US-JURIDICO-011): sem usuário da equipe. */
    public const MEIO_APP = 'app_do_associado';

    protected $fillable = [
        'business_id', 'plano_id', 'paciente_id', 'advogado_id', 'escopo', 'finalidade', 'meio', 'concedida_em',
        'registrada_por', 'revogada_em', 'revogada_por', 'motivo_revogacao',
    ];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'advogado_id' => 'integer',
        'escopo' => 'array',
        'concedida_em' => 'datetime',
        'revogada_em' => 'datetime',
        'registrada_por' => 'integer',
        'revogada_por' => 'integer',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $a) {
            $validos = array_keys((array) config('juridico.escopos'));
            $escopo = (array) $a->escopo;
            if ($escopo === [] || array_diff($escopo, $validos) !== []) {
                throw new InvalidArgumentException('Escopo da autorização inválido.');
            }
            if ($a->meio !== self::MEIO_APP && ! array_key_exists($a->meio, (array) config('juridico.meios'))) {
                throw new InvalidArgumentException("Meio de autorização desconhecido: {$a->meio}.");
            }
            // Só a escolha feita no app fica sem quem registrou; a da equipe sempre tem o usuário.
            if ($a->meio !== self::MEIO_APP && empty($a->getAttribute('registrada_por'))) {
                throw new InvalidArgumentException('A autorização registrada pela equipe precisa de quem registrou.');
            }
        });
        static::updating(static function (self $a) {
            if ($a->getOriginal('revogada_em') !== null) {
                throw new LogicException('Autorização revogada não muda: registre uma nova.');
            }
            if (array_diff(array_keys($a->getDirty()), self::REVOGACAO) !== []) {
                throw new LogicException('A autorização só muda para ser revogada.');
            }
        });
        static::deleting(static fn () => throw new LogicException('Autorização não se apaga: revogue.'));
    }

    /** @return BelongsTo<Advogado, $this> */
    public function advogado(): BelongsTo
    {
        return $this->belongsTo(Advogado::class, 'advogado_id');
    }

    /** @return HasOne<Caso, $this> */
    public function caso(): HasOne
    {
        return $this->hasOne(Caso::class, 'autorizacao_id');
    }

    /**
     * @param  Builder<Autorizacao>  $q
     * @return Builder<Autorizacao>
     */
    public function scopeAtivas(Builder $q): Builder
    {
        return $q->whereNull($q->qualifyColumn('revogada_em'));
    }

    public function ativa(): bool
    {
        return $this->revogada_em === null;
    }

    public function peloAssociado(): bool
    {
        return $this->meio === self::MEIO_APP;
    }

    /** Rótulo de como o associado manifestou a escolha. */
    public function rotuloDoMeio(): string
    {
        return $this->peloAssociado() ? (string) config('juridico.meio_app') : (string) config("juridico.meios.{$this->meio}", $this->meio);
    }

    public function libera(string $parte): bool
    {
        return $this->ativa() && in_array($parte, (array) $this->escopo, true);
    }
}

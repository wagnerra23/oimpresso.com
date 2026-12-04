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
 * Enquanto ativa, só muda para ser revogada ou para registrar o pedido de aviso pelo WhatsApp (US-JURIDICO-007).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property int                             $advogado_id
 * @property list<string>                    $escopo
 * @property string                          $finalidade
 * @property string                          $meio
 * @property bool                            $avisos_whatsapp
 * @property \Illuminate\Support\Carbon      $concedida_em
 * @property int|null                        $registrada_por   null quando o próprio associado concedeu no app (meio `app`)
 * @property \Illuminate\Support\Carbon|null $revogada_em
 * @property int|null                        $revogada_por
 * @property string|null                     $motivo_revogacao
 * @property bool                            $revogada_pelo_associado
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Advogado                   $advogado
 * @property-read Caso|null                  $caso
 */
class Autorizacao extends Model
{
    use HasBusinessScope;

    /** Campos que a revogação pode preencher; nada mais muda. */
    private const REVOGACAO = ['revogada_em', 'revogada_por', 'motivo_revogacao', 'revogada_pelo_associado', 'updated_at'];

    /** Meio da escolha feita pelo próprio associado no app do paciente (US-JURIDICO-011). */
    public const MEIO_APP = 'app';

    /** O pedido do associado de receber aviso de prazo pelo WhatsApp (US-JURIDICO-007): muda enquanto ativa. */
    private const PEDIDO_DE_AVISO = ['avisos_whatsapp', 'updated_at'];

    protected $table = 'jr_autorizacoes';

    protected $fillable = [
        'business_id', 'plano_id', 'paciente_id', 'advogado_id', 'escopo', 'finalidade', 'meio', 'avisos_whatsapp', 'concedida_em',
        'registrada_por', 'revogada_em', 'revogada_por', 'motivo_revogacao', 'revogada_pelo_associado',
    ];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'advogado_id' => 'integer',
        'escopo' => 'array',
        'avisos_whatsapp' => 'boolean',
        'concedida_em' => 'datetime',
        'revogada_em' => 'datetime',
        'registrada_por' => 'integer',
        'revogada_por' => 'integer',
        'revogada_pelo_associado' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $a) {
            $validos = array_keys((array) config('juridico.escopos'));
            $escopo = (array) $a->escopo;
            if ($escopo === [] || array_diff($escopo, $validos) !== []) {
                throw new InvalidArgumentException('Escopo da autorização inválido.');
            }
            if (! array_key_exists($a->meio, (array) config('juridico.meios'))) {
                throw new InvalidArgumentException("Meio de autorização desconhecido: {$a->meio}.");
            }
        });
        static::updating(static function (self $a) {
            if ($a->getOriginal('revogada_em') !== null) {
                throw new LogicException('Autorização revogada não muda: registre uma nova.');
            }
            $mudou = array_keys($a->getDirty());
            if (array_diff($mudou, self::REVOGACAO) !== [] && array_diff($mudou, self::PEDIDO_DE_AVISO) !== []) {
                throw new LogicException('A autorização só muda para ser revogada (ou para registrar o pedido de aviso do associado).');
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

    public function libera(string $parte): bool
    {
        return $this->ativa() && in_array($parte, (array) $this->escopo, true);
    }
}

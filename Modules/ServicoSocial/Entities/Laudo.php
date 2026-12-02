<?php

namespace Modules\ServicoSocial\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use LogicException;

/**
 * Laudo biopsicossocial conjunto de um plano de cuidado (ss_laudos · US-SS-003 · Res. CFESS
 * 557/2009). Cada profissão escreve a sua seção; a conclusão conjunta só abre com todas as seções
 * assinadas e só fecha com a assinatura de todas as profissões do laudo. Sai como subsídio técnico.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property string                          $fhir_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property array<string, bool>|null        $conclusao_respostas
 * @property string|null                     $conclusao_texto
 * @property \Illuminate\Support\Carbon|null $conclusao_travada_em
 * @property \Illuminate\Support\Carbon|null $concluido_em
 * @property int|null                        $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Secao> $secoes
 */
class Laudo extends Model
{
    use HasBusinessScope;

    /** Situação derivada: em_secoes → em_conclusao → concluido. */
    public const SITUACOES = [
        'em_secoes' => 'Seções em andamento',
        'em_conclusao' => 'Conclusão conjunta',
        'concluido' => 'Concluído',
    ];

    protected $table = 'ss_laudos';

    protected $fillable = ['business_id', 'fhir_id', 'plano_id', 'paciente_id', 'conclusao_respostas', 'conclusao_texto', 'conclusao_travada_em', 'concluido_em', 'created_by'];

    protected $casts = [
        // Campo clínico cifrado em repouso (ADR 0472 · C1-09).
        'conclusao_texto' => CifradoEmRepouso::class,
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'conclusao_respostas' => 'array',
        'conclusao_travada_em' => 'datetime',
        'concluido_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (self $l) {
            if ($l->getOriginal('concluido_em') !== null) {
                throw new LogicException('Laudo concluído não se altera: faça um laudo novo.');
            }
            if ($l->getOriginal('conclusao_travada_em') !== null && $l->isDirty(['conclusao_respostas', 'conclusao_texto'])) {
                throw new LogicException('A conclusão já tem assinatura: o texto não muda mais.');
            }
        });
        static::deleting(static fn () => throw new LogicException('Laudo não se apaga.'));
    }

    /** @return HasMany<Secao, $this> */
    public function secoes(): HasMany
    {
        return $this->hasMany(Secao::class, 'laudo_id');
    }

    public function situacao(): string
    {
        if ($this->concluido_em !== null) {
            return 'concluido';
        }
        $secoes = $this->relationLoaded('secoes') ? $this->secoes : $this->secoes()->get();

        return $secoes->isNotEmpty() && $secoes->every(fn (Secao $s) => $s->assinada()) ? 'em_conclusao' : 'em_secoes';
    }
}

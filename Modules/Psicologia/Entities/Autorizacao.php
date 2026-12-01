<?php

namespace Modules\Psicologia\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * O autor libera os registros privados dele de um paciente a outro psicólogo (psi_autorizacoes ·
 * US-PSI-001). Revogar grava `revogada_em`; a linha fica para a trilha.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $autor_id
 * @property int                             $psicologo_id
 * @property int                             $paciente_id
 * @property \Illuminate\Support\Carbon      $concedida_em
 * @property \Illuminate\Support\Carbon|null $revogada_em
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Psicologo                  $autor
 * @property-read Psicologo                  $psicologo
 */
class Autorizacao extends Model
{
    use HasBusinessScope;

    protected $table = 'psi_autorizacoes';

    protected $fillable = ['business_id', 'autor_id', 'psicologo_id', 'paciente_id', 'concedida_em', 'revogada_em'];

    protected $casts = [
        'autor_id' => 'integer',
        'psicologo_id' => 'integer',
        'paciente_id' => 'integer',
        'concedida_em' => 'datetime',
        'revogada_em' => 'datetime',
    ];

    /** @return BelongsTo<Psicologo, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(Psicologo::class, 'autor_id');
    }

    /** @return BelongsTo<Psicologo, $this> */
    public function psicologo(): BelongsTo
    {
        return $this->belongsTo(Psicologo::class, 'psicologo_id');
    }

    /**
     * @param  Builder<self>  $q
     * @return Builder<self>
     */
    public function scopeVigentes(Builder $q): Builder
    {
        return $q->whereNull('revogada_em');
    }

    protected static function booted(): void
    {
        static::deleting(static fn () => throw new LogicException('Autorização não se apaga: revogue.'));
    }
}
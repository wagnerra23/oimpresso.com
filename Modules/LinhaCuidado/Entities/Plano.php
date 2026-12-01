<?php

namespace Modules\LinhaCuidado\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Plano de cuidado compartilhado (lc_planos, FHIR CarePlan · ADR 0461 D3 · US-LC-001/004).
 * O paciente é `paciente_id`, lido só pelo Model do dono ({@see \Modules\LinhaCuidado\Services\PacientesDaLinha}).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property string                          $fhir_id
 * @property int                             $linha_id
 * @property int                             $paciente_id
 * @property string                          $titulo
 * @property string                          $situacao
 * @property \Illuminate\Support\Carbon      $inicio
 * @property \Illuminate\Support\Carbon|null $fim
 * @property int|null                        $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Linha                      $linha
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Membro> $membros
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Meta>   $metas
 */
class Plano extends Model
{
    use HasBusinessScope;

    /** Situação => status do FHIR CarePlan. */
    public const SITUACOES = [
        'rascunho' => 'draft',
        'ativo' => 'active',
        'pausado' => 'on-hold',
        'concluido' => 'completed',
        'cancelado' => 'revoked',
    ];

    /** Situações em que o plano está aberto: um paciente tem no máximo um plano aberto por linha. */
    public const ABERTAS = ['rascunho', 'ativo', 'pausado'];

    protected $table = 'lc_planos';

    protected $fillable = ['business_id', 'fhir_id', 'linha_id', 'paciente_id', 'titulo', 'situacao', 'inicio', 'fim', 'created_by'];

    protected $casts = [
        'linha_id' => 'integer',
        'paciente_id' => 'integer',
        'inicio' => 'date',
        'fim' => 'date',
    ];

    /** @return BelongsTo<Linha, $this> */
    public function linha(): BelongsTo
    {
        return $this->belongsTo(Linha::class, 'linha_id');
    }

    /** @return HasMany<Membro, $this> */
    public function membros(): HasMany
    {
        return $this->hasMany(Membro::class, 'plano_id');
    }

    /** @return HasMany<Meta, $this> */
    public function metas(): HasMany
    {
        return $this->hasMany(Meta::class, 'plano_id');
    }

    public function aberto(): bool
    {
        return in_array($this->situacao, self::ABERTAS, true);
    }
}

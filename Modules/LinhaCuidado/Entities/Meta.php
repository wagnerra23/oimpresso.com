<?php

namespace Modules\LinhaCuidado\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Meta do plano (lc_metas, FHIR Goal · ADR 0461 D3 · US-LC-004): dono (um profissional da
 * equipe), prazo e situação, vista por toda a equipe.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $responsavel_id
 * @property string                          $descricao
 * @property \Illuminate\Support\Carbon      $prazo
 * @property string                          $situacao
 * @property int|null                        $created_by
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Plano                      $plano
 * @property-read Membro                     $responsavel
 */
class Meta extends Model
{
    use HasBusinessScope;

    /** Situação => lifecycleStatus / achievementStatus do FHIR Goal. */
    public const SITUACOES = [
        'proposta' => 'proposed',
        'em_andamento' => 'active',
        'alcancada' => 'achieved',
        'nao_alcancada' => 'not-achieved',
        'cancelada' => 'cancelled',
    ];

    public const ABERTAS = ['proposta', 'em_andamento'];

    protected $table = 'lc_metas';

    protected $fillable = ['business_id', 'plano_id', 'responsavel_id', 'descricao', 'prazo', 'situacao', 'created_by'];

    protected $casts = [
        'plano_id' => 'integer',
        'responsavel_id' => 'integer',
        'prazo' => 'date',
    ];

    /** @return BelongsTo<Plano, $this> */
    public function plano(): BelongsTo
    {
        return $this->belongsTo(Plano::class, 'plano_id');
    }

    /** @return BelongsTo<Membro, $this> */
    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(Membro::class, 'responsavel_id');
    }
}

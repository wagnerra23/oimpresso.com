<?php

namespace Modules\LinhaCuidado\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Evolução publicada no plano (lc_evolucoes · US-LC-006 · ADR 0461 D4): só o resumo que o
 * profissional liberou, nunca gerado a partir do prontuário.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $membro_id
 * @property string                          $origem
 * @property string                          $titulo
 * @property string                          $resumo
 * @property array<string, float|int>|null   $escores
 * @property \Illuminate\Support\Carbon      $publicado_em
 * @property-read Membro                     $membro
 */
class Evolucao extends Model
{
    use HasBusinessScope;

    protected $table = 'lc_evolucoes';

    protected $fillable = ['business_id', 'plano_id', 'membro_id', 'origem', 'titulo', 'resumo', 'escores', 'publicado_em'];

    protected $casts = ['plano_id' => 'integer', 'membro_id' => 'integer', 'escores' => 'array', 'publicado_em' => 'datetime', 'titulo' => CifradoEmRepouso::class, 'resumo' => CifradoEmRepouso::class];

    /** @return BelongsTo<Membro, $this> */
    public function membro(): BelongsTo
    {
        return $this->belongsTo(Membro::class, 'membro_id');
    }
}

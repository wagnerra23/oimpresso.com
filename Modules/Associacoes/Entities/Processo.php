<?php

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Instância de processo (assoc_processos · US-ASSOC-008): um pedido aberto a partir de um modelo,
 * com a etapa atual, o responsável, o prazo e a linha do tempo. Atraso avisa e não bloqueia.
 *
 * @property int $id
 * @property int $business_id
 * @property int $modelo_id
 * @property int $associacao_id
 * @property int|null $associada_id
 * @property string $titulo
 * @property int|null $responsavel_id
 * @property \Illuminate\Support\Carbon|null $prazo
 * @property int $etapa
 * @property \Illuminate\Support\Carbon $etapa_desde
 * @property string $situacao
 * @property \Illuminate\Support\Carbon|null $concluido_em
 * @property-read ProcessoModelo|null $modelo
 */
class Processo extends Model
{
    use HasBusinessScope;

    protected $table = 'assoc_processos';

    protected $fillable = [
        'business_id', 'modelo_id', 'associacao_id', 'associada_id', 'titulo', 'responsavel_id', 'prazo',
        'etapa', 'etapa_desde', 'situacao', 'concluido_em', 'created_by',
    ];

    protected $casts = ['prazo' => 'date', 'etapa_desde' => 'date', 'concluido_em' => 'datetime', 'etapa' => 'integer'];

    /** @return BelongsTo<ProcessoModelo, $this> */
    public function modelo(): BelongsTo
    {
        return $this->belongsTo(ProcessoModelo::class, 'modelo_id');
    }

    /** @return HasMany<ProcessoEvento, $this> */
    public function eventos(): HasMany
    {
        return $this->hasMany(ProcessoEvento::class, 'processo_id');
    }
}

<?php

namespace Modules\Financeiro\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Financeiro\Models\Concerns\BusinessScope;

/**
 * Valor novo de um título pedido por quem não é o dono, à espera da confirmação dele
 * (decisão [W] 2026-12-14). O título só muda quando o dono confirma.
 *
 * Tier 0: BusinessScope filtra pela empresa da sessão.
 *
 * @property int $id
 * @property int $business_id
 * @property int $titulo_id
 * @property string $valor_anterior
 * @property string $valor_novo
 * @property string $status
 * @property int $solicitado_por
 * @property int|null $decidido_por
 * @property \Illuminate\Support\Carbon|null $decidido_em
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Titulo|null $titulo
 */
class TituloValorPendencia extends Model
{
    use BusinessScope;

    public const PENDENTE = 'pendente';
    public const CONFIRMADO = 'confirmado';
    public const RECUSADO = 'recusado';
    public const SUBSTITUIDO = 'substituido';

    protected $table = 'fin_titulo_valor_pendencias';

    protected $fillable = [
        'business_id', 'titulo_id', 'valor_anterior', 'valor_novo', 'status',
        'solicitado_por', 'decidido_por', 'decidido_em',
    ];

    protected $casts = [
        'valor_anterior' => 'decimal:4',
        'valor_novo' => 'decimal:4',
        'decidido_em' => 'datetime',
    ];

    /** @return BelongsTo<Titulo, $this> */
    public function titulo(): BelongsTo
    {
        return $this->belongsTo(Titulo::class, 'titulo_id');
    }
}

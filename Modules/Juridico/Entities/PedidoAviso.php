<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * O associado pediu o aviso de prazo pelo WhatsApp (jr_pedidos_aviso · US-JURIDICO-007). Pedido e cancelamento
 * são feitos por ele no app. Só o cancelamento muda a linha; pedir de novo cria outra; nada se apaga.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $caso_id
 * @property int                             $paciente_id
 * @property \Illuminate\Support\Carbon      $pedido_em
 * @property \Illuminate\Support\Carbon|null $cancelado_em
 */
class PedidoAviso extends Model
{
    use HasBusinessScope;

    private const CANCELAMENTO = ['cancelado_em', 'updated_at'];

    protected $table = 'jr_pedidos_aviso';

    protected $fillable = ['business_id', 'caso_id', 'paciente_id', 'pedido_em', 'cancelado_em'];

    protected $casts = [
        'caso_id' => 'integer',
        'paciente_id' => 'integer',
        'pedido_em' => 'datetime',
        'cancelado_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (self $p) {
            if ($p->getOriginal('cancelado_em') !== null || array_diff(array_keys($p->getDirty()), self::CANCELAMENTO) !== []) {
                throw new LogicException('O pedido de aviso só muda para ser cancelado.');
            }
        });
        static::deleting(static fn () => throw new LogicException('Pedido de aviso não se apaga: cancele.'));
    }

    /**
     * @param  Builder<PedidoAviso>  $q
     * @return Builder<PedidoAviso>
     */
    public function scopeAtivos(Builder $q): Builder
    {
        return $q->whereNull($q->qualifyColumn('cancelado_em'));
    }
}

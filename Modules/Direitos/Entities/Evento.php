<?php

namespace Modules\Direitos\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

/**
 * Histórico do pedido (dr_eventos · US-DIREITOS-006/007): mudança de situação ou aviso por WhatsApp.
 * Só inclusão (model e trigger MySQL).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $pedido_id
 * @property string                          $tipo
 * @property string|null                     $situacao
 * @property array<string, mixed>|null       $detalhe
 * @property int|null                        $autor_id
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Evento extends Model
{
    use HasBusinessScope;

    public const TIPOS = ['situacao', 'aviso'];

    public const UPDATED_AT = null;

    protected $table = 'dr_eventos';

    protected $fillable = ['business_id', 'pedido_id', 'tipo', 'situacao', 'detalhe', 'autor_id'];

    protected $casts = [
        'pedido_id' => 'integer',
        'detalhe' => 'array',
    ];

    protected static function booted(): void
    {
        static::creating(static function (self $e) {
            if (! in_array($e->tipo, self::TIPOS, true)) {
                throw new InvalidArgumentException("Tipo de evento desconhecido: {$e->tipo}.");
            }
        });
        static::updating(static fn () => throw new LogicException('O histórico do pedido não se altera.'));
        static::deleting(static fn () => throw new LogicException('O histórico do pedido não se apaga.'));
    }
}

<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Evento da linha do tempo do caso (jr_eventos_funcionais · US-JURIDICO-013/016). A descrição é dado de saúde e
 * fica cifrada. `marco` destaca o evento no dossiê.
 *
 * @property int                        $id
 * @property int                        $business_id
 * @property int                        $caso_id
 * @property \Illuminate\Support\Carbon $data
 * @property string                     $tipo
 * @property string                     $descricao
 * @property bool                       $marco
 * @property int|null                   $prova_id
 */
class EventoFuncional extends Model
{
    use HasBusinessScope;

    public const TIPOS = ['clinico', 'funcional', 'trabalho', 'processo'];

    protected $table = 'jr_eventos_funcionais';

    protected $fillable = ['business_id', 'caso_id', 'data', 'tipo', 'descricao', 'marco', 'prova_id'];

    protected $casts = [
        'caso_id' => 'integer',
        'data' => 'date',
        'descricao' => 'encrypted',
        'marco' => 'boolean',
        'prova_id' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $e) {
            if (! in_array($e->tipo, self::TIPOS, true)) {
                throw new InvalidArgumentException("Tipo de evento desconhecido: {$e->tipo}.");
            }
        });
    }
}

<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Aviso de prazo que saiu para o associado pelo WhatsApp (jr_avisos_prazo · US-JURIDICO-007). Um por prazo e
 * marco: `registro` (quando o advogado cria o prazo) e `vespera` (no dia anterior ao vencimento). Guarda só o
 * fato do envio, nunca o texto.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $prazo_id
 * @property string                          $marco
 * @property \Illuminate\Support\Carbon      $enviado_em
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class AvisoPrazo extends Model
{
    use HasBusinessScope;

    public const MARCOS = ['registro', 'vespera'];

    protected $table = 'jr_avisos_prazo';

    protected $fillable = ['business_id', 'prazo_id', 'marco', 'enviado_em'];

    protected $casts = ['prazo_id' => 'integer', 'enviado_em' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(static function (self $a) {
            if (! in_array($a->marco, self::MARCOS, true)) {
                throw new InvalidArgumentException("Marco de aviso desconhecido: {$a->marco}.");
            }
        });
    }
}

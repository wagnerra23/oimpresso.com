<?php

namespace Modules\Juridico\Services\Lacunas;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\Juridico\Entities\Concerns\SoInclusao;

/**
 * Pedido para fechar uma lacuna (jr_pedidos_lacuna · US-JURIDICO-018 · ADR 0468). É o REGISTRO do que o advogado
 * revisou e decidiu pedir — ao cliente ou a um profissional. O sistema não envia mensagem: o advogado copia o texto
 * e manda pelo canal dele. Só inclusão; o texto pode ter dado de saúde e fica cifrado.
 *
 * O model fica junto do serviço da onda (área da onda 5 do LOTE-J2); a casa natural é Entities/ — mover é só namespace.
 *
 * @property int    $id
 * @property int    $business_id
 * @property int    $caso_id
 * @property int    $quesito_id
 * @property string $destinatario
 * @property string $texto
 * @property int    $registrado_por
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class PedidoDaLacuna extends Model
{
    use HasBusinessScope;
    use SoInclusao;

    public const UPDATED_AT = null;

    protected $table = 'jr_pedidos_lacuna';

    protected $fillable = ['business_id', 'caso_id', 'quesito_id', 'destinatario', 'texto', 'registrado_por'];

    protected $casts = [
        'caso_id' => 'integer',
        'quesito_id' => 'integer',
        'texto' => 'encrypted',
        'registrado_por' => 'integer',
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $p) {
            if (! array_key_exists($p->destinatario, ModelosDeSolicitacao::DESTINATARIOS)) {
                throw new InvalidArgumentException("Destinatário desconhecido: {$p->destinatario}.");
            }
        });
    }
}

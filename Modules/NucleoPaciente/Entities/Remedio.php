<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * `np_remedios` — "Meus remédios" da própria pessoa (US-ASSOC-041 · ADR 0487 item 1). Só a lista: o app
 * não opina sobre dose nem interação. Escopo por empresa (ADR 0093). A associação não lê esta tabela.
 *
 * @property int $id
 * @property int $business_id
 * @property int $paciente_id
 * @property string $nome
 * @property ?string $como_toma
 * @property string $origem
 * @property ?int $documento_id
 * @property \Illuminate\Support\Carbon $created_at
 */
class Remedio extends Model
{
    use HasBusinessScope;

    public const DIGITADO = 'digitado';

    /** Lido da foto da receita e conferido item a item pela pessoa (ADR 0487 item 3). */
    public const RECEITA = 'receita';

    protected $table = 'np_remedios';

    protected $fillable = ['business_id', 'paciente_id', 'nome', 'como_toma', 'origem', 'documento_id'];

    protected $casts = [
        'documento_id' => 'integer',
    ];
}

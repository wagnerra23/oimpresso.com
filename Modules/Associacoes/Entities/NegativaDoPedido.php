<?php

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Onde o pedido travou (assoc_negativas · US-ASSOC-014). Registrado pela associada (link + PIN) ou pela
 * associação. Nunca público: a associação vê os casos agrupados por órgão e etapa, sem nome.
 *
 * @property int $id
 * @property int $business_id
 * @property int $associada_id
 * @property int|null $processo_id
 * @property string $orgao
 * @property string|null $cidade
 * @property string $etapa
 * @property string|null $o_que_disseram
 * @property int|null $documento_id
 * @property bool $pela_associada
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class NegativaDoPedido extends Model
{
    use HasBusinessScope;

    public const ORGAOS = ['inss' => 'INSS', 'detran' => 'Detran', 'sefaz' => 'Secretaria da Fazenda', 'prefeitura' => 'Prefeitura', 'transporte' => 'Transporte (passe livre)', 'outro' => 'Outro'];

    public const ETAPAS = ['pedido' => 'No pedido', 'pericia' => 'Na perícia ou avaliação', 'analise' => 'Na análise', 'recurso' => 'No recurso', 'outro' => 'Outra etapa'];

    protected $table = 'assoc_negativas';

    protected $fillable = ['business_id', 'associada_id', 'processo_id', 'orgao', 'cidade', 'etapa', 'o_que_disseram', 'documento_id', 'pela_associada', 'user_id'];

    protected $casts = ['pela_associada' => 'boolean'];
}

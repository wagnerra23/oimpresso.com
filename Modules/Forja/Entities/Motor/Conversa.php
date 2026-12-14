<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Uma troca da conversa do dono com o motor: a pergunta, a resposta e as fontes citadas.
 * A resposta é montada por regra; a IA só reescreve se ligada e nunca muda número
 * (ADR 0496 item 3). A conversa nunca muda configuração nem decide tarefa.
 *
 * Tier 0 (ADR 0093): HasBusinessScope filtra pela empresa da sessão; quem grava e lê
 * passa `business_id` explícito em toda consulta.
 *
 * @see memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string $pergunta
 * @property string $resposta
 * @property list<array{tipo: string, id: int|string}> $fontes
 * @property string $redigido_por regra | ia
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Conversa extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_conversas';

    protected $fillable = ['business_id', 'user_id', 'pergunta', 'resposta', 'fontes', 'redigido_por'];

    protected $casts = ['business_id' => 'integer', 'user_id' => 'integer', 'fontes' => 'array'];

    public const REGRA = 'regra';
    public const IA = 'ia';
}

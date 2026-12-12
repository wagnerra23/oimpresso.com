<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Resumo da manhã do motor: um por empresa e por dia, com as decisões do topo.
 * O texto é montado por regra; a IA só reescreve se ligada, e nunca muda número
 * (ADR 0496 item 3). O aviso é só dentro do sistema (`notificado_em`); nada vai
 * por WhatsApp ou e-mail nesta fase (ADR 0497).
 *
 * Tier 0 (ADR 0093): HasBusinessScope filtra pela empresa da sessão. Em CLI o
 * escopo não filtra — quem monta o resumo passa `business_id` explícito em toda consulta.
 *
 * @see memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md
 *
 * @property int $id
 * @property int $business_id
 * @property \Illuminate\Support\Carbon $data
 * @property string $texto
 * @property list<array<string, mixed>> $tarefas
 * @property array<string, float>|null $numeros
 * @property string $redigido_por regra | ia
 * @property \Illuminate\Support\Carbon|null $notificado_em
 * @property \Illuminate\Support\Carbon|null $lido_em
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Resumo extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_resumos';

    protected $fillable = ['business_id', 'data', 'texto', 'tarefas', 'numeros', 'redigido_por', 'notificado_em', 'lido_em'];

    protected $casts = ['data' => 'date', 'tarefas' => 'array', 'numeros' => 'array', 'notificado_em' => 'datetime', 'lido_em' => 'datetime'];

    public const REGRA = 'regra';
    public const IA = 'ia';
}

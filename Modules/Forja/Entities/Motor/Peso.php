<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Contagem de sucessos/tentativas por tipo de ação — a chance é (s + 1) ÷ (t + 2).
 *
 * Tier 0 (ADR 0093): HasBusinessScope filtra pela empresa da sessão. Em CLI o
 * escopo não filtra — o ciclo passa `business_id` explícito em toda consulta.
 *
 * @see memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md
 *
 * @property int $id
 * @property int $business_id
 * @property string $acao_chave
 * @property int $sucessos
 * @property int $tentativas
 */
class Peso extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_pesos';

    protected $fillable = ['business_id', 'acao_chave', 'sucessos', 'tentativas'];

    protected $casts = ['sucessos' => 'integer', 'tentativas' => 'integer'];
}

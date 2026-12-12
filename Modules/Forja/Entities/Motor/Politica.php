<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Política do motor por empresa: liga/desliga, limiar de aviso e canais externos (desligados por padrão).
 *
 * Tier 0 (ADR 0093): HasBusinessScope filtra pela empresa da sessão. Em CLI o
 * escopo não filtra — o ciclo passa `business_id` explícito em toda consulta.
 *
 * @see memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md
 *
 * @property int $id
 * @property int $business_id
 * @property bool $ligado
 * @property float|null $limiar_aviso
 * @property int $max_imediatos_dia
 * @property bool $resumo_whatsapp
 * @property bool $envio_cliente
 * @property list<string>|null $objetivos
 * @property string $hora_resumo
 * @property bool $compartilha_aprendizado
 */
class Politica extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_politicas';

    protected $fillable = ['business_id', 'ligado', 'limiar_aviso', 'max_imediatos_dia', 'resumo_whatsapp', 'envio_cliente', 'objetivos', 'hora_resumo', 'compartilha_aprendizado'];

    protected $casts = ['ligado' => 'boolean', 'limiar_aviso' => 'float', 'max_imediatos_dia' => 'integer', 'resumo_whatsapp' => 'boolean', 'envio_cliente' => 'boolean', 'objetivos' => 'array', 'compartilha_aprendizado' => 'boolean'];
}

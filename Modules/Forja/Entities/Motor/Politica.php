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
 * @property bool $envio_fornecedor   mensagem aprovada pelo dono sai para fornecedor (onda B, padrão false)
 * @property bool $envio_funcionario  idem, para funcionário
 * @property bool $envio_parceiro     idem, para parceiro
 * @property list<string>|null $objetivos
 * @property string $hora_resumo
 * @property bool $compartilha_aprendizado
 */
class Politica extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_politicas';

    protected $fillable = ['business_id', 'ligado', 'limiar_aviso', 'max_imediatos_dia', 'resumo_whatsapp', 'envio_cliente', 'envio_fornecedor', 'envio_funcionario', 'envio_parceiro', 'objetivos', 'hora_resumo', 'compartilha_aprendizado'];

    protected $casts = ['ligado' => 'boolean', 'limiar_aviso' => 'float', 'max_imediatos_dia' => 'integer', 'resumo_whatsapp' => 'boolean', 'envio_cliente' => 'boolean', 'envio_fornecedor' => 'boolean', 'envio_funcionario' => 'boolean', 'envio_parceiro' => 'boolean', 'objetivos' => 'array', 'compartilha_aprendizado' => 'boolean'];

    /** O dono pausou o motor desta empresa? Sem política gravada o motor trabalha (o padrão). */
    public static function emPausa(int $businessId): bool
    {
        return self::query()->where('business_id', $businessId)->where('ligado', false)->exists();
    }
}

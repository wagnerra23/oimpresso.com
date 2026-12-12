<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Resultado medido no banco ao fim da janela. Imutável: é o recibo do que aconteceu (no MySQL há gatilho; aqui o model trava).
 *
 * Tier 0 (ADR 0093): HasBusinessScope filtra pela empresa da sessão. Em CLI o
 * escopo não filtra — o ciclo passa `business_id` explícito em toda consulta.
 *
 * @see memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md
 */
class Resultado extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_resultados';

    protected $fillable = ['business_id', 'tarefa_id', 'acao_chave', 'grupo', 'contou_para_peso', 'sucesso', 'rs_em_jogo', 'rs_recuperado', 'medido_em', 'dados'];

    protected $casts = ['contou_para_peso' => 'boolean', 'sucesso' => 'boolean', 'rs_em_jogo' => 'float', 'rs_recuperado' => 'float', 'medido_em' => 'date', 'dados' => 'array'];

    protected static function booted(): void
    {
        static::updating(function (): void {
            throw new \LogicException('forja_motor_resultados é imutável: registre um resultado novo, não reescreva.');
        });
    }
}

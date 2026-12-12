<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Tarefa proposta pelo motor. Só o dono decide (aprovar, parquear, recusar com motivo).
 *
 * Tier 0 (ADR 0093): HasBusinessScope filtra pela empresa da sessão. Em CLI o
 * escopo não filtra — o ciclo passa `business_id` explícito em toda consulta.
 *
 * @see memory/decisions/0496-motor-de-decisao-regra-medida-ia-so-escreve.md
 */
class Tarefa extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_tarefas';

    protected $fillable = ['business_id', 'ciclo_data', 'objetivo', 'acao_tipo', 'acao_chave', 'chave', 'titulo', 'explicacao', 'rs_em_jogo', 'chance', 'urgencia', 'minutos_dono', 'risco', 'pontuacao', 'grupo', 'aviso', 'status', 'decidida_em', 'decidida_por', 'motivo', 'aprovacao_id'];

    protected $casts = ['ciclo_data' => 'date', 'explicacao' => 'array', 'rs_em_jogo' => 'float', 'chance' => 'float', 'urgencia' => 'float', 'minutos_dono' => 'integer', 'risco' => 'float', 'pontuacao' => 'float', 'decidida_em' => 'datetime'];

    public const PROPOSTA = 'proposta';
    public const APROVADA = 'aprovada';
    public const PARQUEADA = 'parqueada';
    public const RECUSADA = 'recusada';
    public const EXPIRADA = 'expirada';
    public const CONTROLE = 'controle';

    public const GRUPO_TRATADO = 'tratado';
    public const GRUPO_CONTROLE = 'controle';
}

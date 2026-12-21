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
 *
 * @property int $id
 * @property int $business_id
 * @property \Illuminate\Support\Carbon $ciclo_data
 * @property string $objetivo
 * @property string $acao_tipo
 * @property string $acao_chave
 * @property string $chave
 * @property string $titulo
 * @property array<string, mixed> $explicacao
 * @property float $rs_em_jogo
 * @property float $chance
 * @property float $urgencia
 * @property int $minutos_dono
 * @property float $risco
 * @property float $pontuacao
 * @property string $grupo
 * @property string|null $aviso
 * @property string $status
 * @property \Illuminate\Support\Carbon|null $decidida_em
 * @property int|null $decidida_por
 * @property string|null $motivo
 * @property int|null $aprovacao_id
 * @property array<string, mixed>|null $preparado
 * @property \Illuminate\Support\Carbon|null $executada_em
 * @property array<string, mixed>|null $execucao
 * @property \Illuminate\Support\Carbon|null $avisada_dono_em  quando o cartão urgente foi ao WhatsApp do dono (US-FORJA-014)
 * @property \Illuminate\Support\Carbon|null $desfazer_ate  até quando o dono pode desfazer a aprovação (onda B); antes disso nada roda
 * @property string|null $lote_id  aprovação em lote: desfazer o lote volta todos os cartões dele
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property \Illuminate\Support\Carbon|null $com_o_dono_em  o dono pegou para si a tarefa que estava com quem responde pela área (ADR 0506)
 */
class Tarefa extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_tarefas';

    protected $fillable = ['business_id', 'ciclo_data', 'objetivo', 'acao_tipo', 'acao_chave', 'chave', 'titulo', 'explicacao', 'rs_em_jogo', 'chance', 'urgencia', 'minutos_dono', 'risco', 'pontuacao', 'grupo', 'aviso', 'status', 'decidida_em', 'decidida_por', 'motivo', 'aprovacao_id', 'preparado', 'executada_em', 'execucao', 'desfazer_ate', 'lote_id', 'com_o_dono_em'];

    protected $casts = ['ciclo_data' => 'date', 'explicacao' => 'array', 'rs_em_jogo' => 'float', 'chance' => 'float', 'urgencia' => 'float', 'minutos_dono' => 'integer', 'risco' => 'float', 'pontuacao' => 'float', 'decidida_em' => 'datetime', 'preparado' => 'array', 'executada_em' => 'datetime', 'execucao' => 'array', 'avisada_dono_em' => 'datetime', 'desfazer_ate' => 'datetime', 'com_o_dono_em' => 'datetime'];

    public const PROPOSTA = 'proposta';
    public const APROVADA = 'aprovada';
    public const PARQUEADA = 'parqueada';
    public const RECUSADA = 'recusada';
    public const EXPIRADA = 'expirada';
    public const CONTROLE = 'controle';

    public const GRUPO_TRATADO = 'tratado';
    public const GRUPO_CONTROLE = 'controle';
}

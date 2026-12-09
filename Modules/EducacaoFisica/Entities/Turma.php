<?php

namespace Modules\EducacaoFisica\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Turma da grade semanal (ef_turmas · US-EF-005). A janela da aula vai de 15 min antes do início
 * até o fim ({@see self::janela()}); fora dela não há QR nem check-in.
 *
 * @property int         $id
 * @property int         $business_id
 * @property string      $nome
 * @property string      $modalidade
 * @property int         $dia_semana
 * @property string      $horario
 * @property int         $duracao_min
 * @property int         $vagas
 * @property bool        $ativa
 * @property int         $criada_por
 */
class Turma extends Model
{
    use HasBusinessScope;

    public const ANTECEDENCIA_MIN = 15;

    protected $table = 'ef_turmas';

    protected $fillable = ['business_id', 'nome', 'modalidade', 'dia_semana', 'horario', 'duracao_min', 'vagas', 'ativa', 'criada_por'];

    protected $casts = ['dia_semana' => 'integer', 'duracao_min' => 'integer', 'vagas' => 'integer', 'ativa' => 'boolean', 'criada_por' => 'integer'];

    /** Janela da aula do dia dado, ou null se a turma não tem aula nesse dia. @return array{0: Carbon, 1: Carbon}|null */
    public function janela(Carbon $dia): ?array
    {
        if ((int) $dia->isoWeekday() !== $this->dia_semana) {
            return null;
        }
        $inicio = $dia->copy()->setTimeFromTimeString($this->horario);

        return [$inicio->copy()->subMinutes(self::ANTECEDENCIA_MIN), $inicio->copy()->addMinutes($this->duracao_min)];
    }

    public function ocupadas(): int
    {
        return Matricula::query()->where('turma_id', $this->id)->where('situacao', Matricula::ATIVA)->count();
    }
}

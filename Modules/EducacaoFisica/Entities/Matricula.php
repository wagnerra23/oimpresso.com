<?php

namespace Modules\EducacaoFisica\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Paciente numa turma (ef_matriculas · US-EF-005): `ativa`, `espera` (fila por `chegou_em`) ou
 * `saiu`. Quem mexe na situação é só {@see \Modules\EducacaoFisica\Services\Turmas}.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $turma_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string                          $situacao
 * @property \Illuminate\Support\Carbon      $chegou_em
 * @property \Illuminate\Support\Carbon|null $saiu_em
 * @property-read Turma                      $turma
 */
class Matricula extends Model
{
    use HasBusinessScope;

    public const ATIVA = 'ativa';

    public const ESPERA = 'espera';

    public const SAIU = 'saiu';

    protected $table = 'ef_matriculas';

    protected $fillable = ['business_id', 'turma_id', 'plano_id', 'paciente_id', 'situacao', 'chegou_em', 'saiu_em'];

    protected $casts = ['turma_id' => 'integer', 'plano_id' => 'integer', 'paciente_id' => 'integer', 'chegou_em' => 'datetime', 'saiu_em' => 'datetime'];

    /** @return BelongsTo<Turma, $this> */
    public function turma(): BelongsTo
    {
        return $this->belongsTo(Turma::class, 'turma_id');
    }
}

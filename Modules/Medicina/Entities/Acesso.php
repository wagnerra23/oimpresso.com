<?php

namespace Modules\Medicina\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;

/**
 * Log de acesso ao prontuário médico (med_acessos · US-MED-005 · ADR 0461 D4). Só inclusão — o
 * banco também recusa. Guarda ids e campos, nunca conteúdo clínico.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int|null                        $plano_id
 * @property int|null                        $paciente_id
 * @property int|null                        $user_id
 * @property string                          $acao
 * @property array<string, mixed>|null       $detalhes
 * @property \Illuminate\Support\Carbon      $created_at
 */
class Acesso extends Model
{
    use HasBusinessScope;
    use SoInclusao;

    public const ACOES = [
        'prontuario_visto', 'registro_criado', 'adendo_criado',
        'alergia_incluida', 'alergia_alterada', 'medicamento_incluido', 'medicamento_alterado',
        'escore_aplicado', 'medico_cadastrado', 'medico_desativado',
        // Publicação no plano da equipe (US-MED-014).
        'publicado_na_linha',
        // Documentos médicos (US-MED-004/006/007).
        'documento_emitido',
        // Receita pela Memed (US-MED-002).
        'receita_memed_registrada',
    ];

    public const UPDATED_AT = null;

    protected $table = 'med_acessos';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'user_id', 'acao', 'detalhes'];

    protected $casts = ['plano_id' => 'integer', 'paciente_id' => 'integer', 'user_id' => 'integer', 'detalhes' => 'array', 'created_at' => 'datetime'];

    protected static function booted(): void
    {
        static::creating(static function (self $a) {
            if (! in_array($a->acao, self::ACOES, true)) {
                throw new InvalidArgumentException("Ação de log desconhecida: {$a->acao}.");
            }
        });
    }
}

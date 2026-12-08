<?php

namespace Modules\Psicologia\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

/**
 * Log de todo acesso ao prontuário psicológico (psi_acessos · US-PSI-001), inclusive tentativa
 * negada. Guarda só ids e ação — nunca conteúdo. Só inclusão: o banco também recusa.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int|null                        $user_id
 * @property int|null                        $paciente_id
 * @property string                          $acao
 * @property array<string, mixed>|null       $detalhes
 * @property \Illuminate\Support\Carbon      $created_at
 */
class Acesso extends Model
{
    use HasBusinessScope;

    public const ACOES = [
        'perfil_salvo',
        'prontuario_visto', 'registro_criado', 'prontuario_exportado',
        'autorizacao_concedida', 'autorizacao_revogada',
        'evolucao_publicada',
        'escala_aplicada', 'alerta_risco',
        'documento_emitido',
        'acesso_negado',
    ];

    public const UPDATED_AT = null;

    protected $table = 'psi_acessos';

    protected $fillable = ['business_id', 'user_id', 'paciente_id', 'acao', 'detalhes'];

    protected $casts = ['user_id' => 'integer', 'paciente_id' => 'integer', 'detalhes' => 'array'];

    protected static function booted(): void
    {
        static::creating(static function (self $a) {
            if (! in_array($a->acao, self::ACOES, true)) {
                throw new InvalidArgumentException("Ação de log desconhecida: {$a->acao}.");
            }
        });
        static::updating(static fn () => throw new LogicException('Log de acesso não se altera.'));
        static::deleting(static fn () => throw new LogicException('Log de acesso não se apaga.'));
    }
}
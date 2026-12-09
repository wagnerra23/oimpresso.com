<?php

namespace Modules\LinhaCuidado\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;

/**
 * Log de acesso ao caso (lc_acessos · ADR 0461 D4 · US-LC-002). Só inclusão — o banco também recusa.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int|null                        $plano_id
 * @property int|null                        $user_id
 * @property string                          $acao
 * @property array<string, mixed>|null       $detalhes
 * @property \Illuminate\Support\Carbon      $created_at
 */
class Acesso extends Model
{
    use HasBusinessScope;

    public const ACOES = [
        'plano_visto', 'plano_criado', 'plano_alterado',
        'membro_incluido', 'membro_saiu', 'coordenador_definido',
        'meta_criada', 'meta_alterada',
        // Dossiê do paciente (ADR 0471): abrir o dossiê também fica no log.
        'dossie_visto',
        // Instrumentos comuns (US-LC-003).
        'resposta_registrada',
        // Evolução publicada e consentimento (US-LC-006).
        'evolucao_publicada', 'consentimento_registrado', 'consentimento_revogado',
        // Mural de discussão de caso (US-LC-007).
        'mural_mensagem',
        // Trilha educativa de dor (US-LC-009).
        'trilha_licao_concluida',
    ];

    public const UPDATED_AT = null;

    protected $table = 'lc_acessos';

    protected $fillable = ['business_id', 'plano_id', 'user_id', 'acao', 'detalhes'];

    protected $casts = ['plano_id' => 'integer', 'user_id' => 'integer', 'detalhes' => 'array'];

    protected static function booted(): void
    {
        static::creating(static function (self $a) {
            if (! in_array($a->acao, self::ACOES, true)) {
                throw new InvalidArgumentException("Ação de log desconhecida: {$a->acao}.");
            }
        });
        static::updating(static fn () => throw new LogicException('Log de acesso não se altera: grave um evento novo.'));
        static::deleting(static fn () => throw new LogicException('Log de acesso não se apaga.'));
    }
}

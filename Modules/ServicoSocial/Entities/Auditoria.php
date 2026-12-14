<?php

namespace Modules\ServicoSocial\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\ServicoSocial\Entities\Concerns\SoInclusao;

/**
 * Auditoria do Serviço Social (ss_auditoria · US-SS-001/002/003): todo acesso ao sigiloso (inclusive
 * o negado), toda mudança de laudo e de documento. Guarda ids e campos — nunca o texto. Só inclusão.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int|null                        $user_id
 * @property string                          $acao
 * @property int|null                        $plano_id
 * @property string|null                     $alvo
 * @property int|null                        $alvo_id
 * @property array<string, mixed>|null       $detalhes
 * @property \Illuminate\Support\Carbon      $created_at
 */
class Auditoria extends Model
{
    use HasBusinessScope, SoInclusao;

    public const ACOES = [
        'perfil_registrado', 'desligamento',
        'sigiloso_criado', 'sigiloso_visto', 'sigiloso_negado',
        'documento_criado', 'documento_alterado', 'documento_assinado',
        'laudo_criado', 'laudo_visto', 'secao_salva', 'secao_assinada',
        'conclusao_salva', 'conclusao_assinada', 'assinatura_recusada',
        // E1-04/E1-05 (ADR 0478): rascunho da Jana e o aviso "seu laudo ficou pronto".
        'rascunho_ia_gerado', 'rascunho_ia_usado', 'rascunho_ia_revisado', 'rascunho_ia_descartado', 'laudo_pronto_avisado',
        // US-SS-004: encaminhamento à rede a partir do checklist de direitos.
        'encaminhamento_criado', 'encaminhamento_atualizado',
        // US-SS-005: ficha socioeconômica compatível com o CadÚnico.
        'ficha_registrada',
    ];

    public const UPDATED_AT = null;

    protected $table = 'ss_auditoria';

    protected $fillable = ['business_id', 'user_id', 'acao', 'plano_id', 'alvo', 'alvo_id', 'detalhes'];

    protected $casts = ['user_id' => 'integer', 'plano_id' => 'integer', 'alvo_id' => 'integer', 'detalhes' => 'array'];

    protected static function booted(): void
    {
        static::creating(static function (self $a) {
            if (! in_array($a->acao, self::ACOES, true)) {
                throw new InvalidArgumentException("Ação de auditoria desconhecida: {$a->acao}.");
            }
        });
    }
}

<?php

namespace Modules\Associacoes\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Documento da associação (assoc_documentos): estatuto, ata da diretoria, certidão. Não se apaga:
 * sai da lista com `removido_em` + motivo (ADR 0451 D3). O arquivo mora no Modules/Arquivos.
 *
 * @property int $id
 * @property int $business_id
 * @property int $associacao_id
 * @property string $tipo
 * @property string|null $descricao
 * @property int|null $arquivo_id
 * @property \Illuminate\Support\Carbon|null $validade
 * @property \Illuminate\Support\Carbon $enviado_em
 * @property \Illuminate\Support\Carbon|null $removido_em
 * @property string|null $removido_motivo
 * @property int|null $enviado_por
 * @property int|null $removido_por
 * @property string|null $situacao enviado|em_conferencia|aceito|recusado (null só antes da migration 2026_12_04_300001)
 * @property int|null $conferido_por
 * @property \Illuminate\Support\Carbon|null $conferido_em
 * @property string|null $recusa_motivo
 * @property int|null $substitui_id
 * @property \Illuminate\Support\Carbon|null $substituido_em
 * @property string|null $hash_sha256
 * @property int|null $associada_id
 * @property \Illuminate\Support\Carbon|null $aviso_vencimento_em
 */
class DocumentoAssociacao extends Model
{
    use HasBusinessScope;

    /**
     * Os da prontidão (relação dos dirigentes em diante) vêm da Lei 13.019/2014, art. 34, e do
     * catálogo resources/uniafibro/oportunidades.php ([W] 2026-11-30). 'outro' fica por último.
     */
    public const TIPOS = [
        'estatuto', 'ata_diretoria', 'certidao',
        'relacao_dirigentes', 'comprovante_endereco', 'conta_bancaria', 'relatorio_anual',
        'utilidade_publica_municipal', 'utilidade_publica_estadual',
        // ADR 0470: a ata gerada pela tela de assembleias.
        'ata_assembleia',
        // US-ASSOC-035: a lista de presença assinada de uma atividade.
        'lista_presenca',
        // US-ASSOC-009: as 5 certidões por esfera (catálogo em CatalogoDeDocumentos).
        'certidao_federal', 'certidao_fgts', 'certidao_trabalhista', 'certidao_estadual', 'certidao_municipal',
        // US-ASSOC-007/014: o que a associada envia pelo link + PIN (não sensível).
        'documento_identidade', 'comprovante_residencia', 'negativa_pedido',
        'outro',
    ];

    /** Situações do motor de documentos (ADR 0463 D3). */
    public const SITUACOES = ['enviado', 'em_conferencia', 'aceito', 'recusado'];

    protected $table = 'assoc_documentos';

    protected $fillable = [
        'business_id', 'associacao_id', 'tipo', 'descricao', 'arquivo_id', 'validade',
        'enviado_em', 'enviado_por', 'removido_em', 'removido_motivo', 'removido_por',
        // US-ASSOC-007: situação, conferência, versão, hash e quem enviou pelo link + PIN.
        'situacao', 'conferido_por', 'conferido_em', 'recusa_motivo', 'substitui_id', 'substituido_em',
        'hash_sha256', 'associada_id', 'aviso_vencimento_em',
    ];

    protected $casts = [
        'validade' => 'date',
        'enviado_em' => 'datetime',
        'removido_em' => 'datetime',
        'conferido_em' => 'datetime',
        'substituido_em' => 'datetime',
        'aviso_vencimento_em' => 'date',
    ];

    protected static function booted(): void
    {
        static::deleting(static fn () => throw new LogicException('Documento da associação não se apaga: preencha removido_em e removido_motivo.'));
    }

    public function associacao(): BelongsTo
    {
        return $this->belongsTo(Associacao::class, 'associacao_id');
    }
}

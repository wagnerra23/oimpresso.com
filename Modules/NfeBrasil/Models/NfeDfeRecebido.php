<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Models;

use App\Concerns\HasBusinessScope;
use App\Scopes\NotasDaLoja;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Arquivos\Concerns\HasArquivos;
use Modules\Arquivos\Entities\Arquivo;

/**
 * NF-e recebida pelo destinatário (terceiro emitiu contra meu CNPJ).
 *
 * Caso primário: Gold Comunicação Visual recebe NF-e de fornecedores de placas
 * (US-NFE-049, ADR 0116). Sucessor canônico de App\Manifesto (legacy órfão removido).
 *
 * Multi-tenant: business_id global scope via HasBusinessScope (ADR 0093).
 * @property string|null $cnpj_destinatario a loja emissora que recebeu a nota (R-NFE-053); nulo = a empresa
 */
class NfeDfeRecebido extends Model
{
    use HasBusinessScope;
    use HasArquivos; // ADR 0123 — adopcao trait Sprint 3 US-ARQ-019

    protected $table = 'nfe_dfe_recebidos';

    protected static function booted(): void
    {
        static::addGlobalScope(new NotasDaLoja());
    }

    protected $fillable = [
        'business_id',
        'chave_44',
        'nsu',
        'cnpj_emitente',
        'cnpj_destinatario',
        'nome_emitente',
        'valor_total',
        'num_protocolo',
        'data_emissao',
        'xml_path',
        'transaction_id',
        'origem',
        'status_manifestacao',
        'manifestado_em',
        'prazo_confirmacao_em',
    ];

    protected $casts = [
        'valor_total'         => 'decimal:2',
        'data_emissao'        => 'datetime',
        'manifestado_em'      => 'datetime',
        'prazo_confirmacao_em' => 'date',
        'nsu'                 => 'integer',
    ];

    public const ORIGEM_NSU    = 'nsu';
    public const ORIGEM_UPLOAD = 'upload';

    /** O que a entrada responde quando a SEFAZ já avisou do cancelamento (UC-EST-80). */
    public const AVISO_CANCELADA = 'O fornecedor cancelou esta nota na SEFAZ. Não dê entrada por ela: peça a nota que vale. Se a mercadoria ficou com você, lance a compra à mão.';

    public const STATUS_PENDENTE      = 'pendente';
    public const STATUS_CIENCIA       = 'ciencia';
    public const STATUS_CONFIRMADA    = 'confirmada';
    public const STATUS_DESCONHECIDA  = 'desconhecida';
    public const STATUS_NAO_REALIZADA = 'nao_realizada';

    public function itens(): HasMany
    {
        return $this->hasMany(NfeDfeItem::class, 'dfe_recebido_id');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(NfeDfeEvento::class, 'dfe_recebido_id');
    }

    /**
     * Dias restantes até prazo de Confirmação (180d NT 2014.002).
     * Negativo = já vencido. Null se sem prazo definido.
     */
    public function canceladaPeloFornecedor(): bool
    {
        return $this->eventos()->where('tipo', NfeDfeEvento::TIPO_CANCELADA_PELO_FORNECEDOR)->exists();
    }

    public function diasAtePrazoConfirmacao(): ?int
    {
        if (! $this->prazo_confirmacao_em) {
            return null;
        }
        return (int) now()->startOfDay()->diffInDays($this->prazo_confirmacao_em, false);
    }

    /**
     * "Pendente de manifestação" = PENDENTE ou CIÊNCIA (UC-FDFE-02, CU-FISC-07): dar ciência
     * NÃO encerra a obrigação — só suspende o prazo; a nota ainda precisa de confirmação.
     * Nome do contrato (Fiscal/Dfe.casos.md); `podeManifestar()` é o mesmo predicado.
     */
    public function isPendenteManifestacao(): bool
    {
        return $this->status_manifestacao === self::STATUS_PENDENTE
            || $this->status_manifestacao === self::STATUS_CIENCIA;
    }

    public function podeManifestar(): bool
    {
        return $this->isPendenteManifestacao();
    }

    /**
     * Accessor — retorna Arquivo XML preferindo arquivos table (ADR 0123),
     * fallback null se ainda usando coluna legacy xml_path.
     *
     * Sprint 3 US-ARQ-019. Migration backfill US-ARQ-020 popula arquivos rows
     * pra xml_path existentes.
     */
    public function getXmlArquivoAttribute(): ?Arquivo
    {
        if (! method_exists($this, 'arquivos')) return null;
        return $this->arquivos()
            ->where('sub_destination', 'nfe-xml')
            ->where('bucket', 'active')
            ->latest('created_at')
            ->first();
    }
}

<?php

namespace Modules\NFSe\Models;

use App\Scopes\NotasDaLoja;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\NFSe\Models\Concerns\NfseBusinessScope;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Colunas criadas por migrations do NfeBrasil (D-NFSE-CONSOLIDA), fora do alcance da
 * inferência de schema do Larastan — declaradas aqui. Cast decimal:2 ⇒ string.
 *
 * @property string|null $valor_iss_retido  ISS retido pelo tomador (US-FIN-072); NULL em nota anterior à coluna
 * @property string|null $valor_ret_pis
 * @property string|null $valor_ret_cofins
 * @property string|null $valor_ret_csll
 * @property string|null $valor_ret_inss
 * @property string|null $valor_ret_irrf
 * @property array<string,mixed>|null $declarado  INSS, imposto de renda, material e obra que quem emitiu marcou
 */
class NfseEmissao extends Model
{
    use SoftDeletes, NfseBusinessScope, LogsActivity;

    protected $table = 'nfse_emissoes';

    protected static function booted(): void
    {
        static::addGlobalScope(new NotasDaLoja());
    }

    protected $fillable = [
        'business_id', 'numero', 'serie', 'rps_numero', 'competencia',
        'tomador_cnpj', 'tomador_cpf', 'tomador_nome', 'tomador_email', 'tomador_municipio_ibge',
        'lc116_codigo', 'ctrib_nac', 'cnae', 'descricao',
        'valor_servicos', 'valor_deducoes', 'valor_base_calculo',
        'aliquota_iss', 'valor_iss', 'iss_retido', 'valor_iss_retido',
        'retencao_federal_sujeito', 'valor_ret_pis', 'valor_ret_cofins', 'valor_ret_csll', 'valor_ret_inss', 'valor_ret_irrf', 'declarado',
        'status', 'provider_protocolo', 'provider_codigo_verificacao',
        'pdf_url', 'xml_envio', 'xml_retorno', 'erro_mensagem',
        'idempotency_key', 'recurring_invoice_id', 'transaction_id', 'substitui_id',
    ];

    protected $casts = [
        'competencia'    => 'date',
        'valor_servicos' => 'decimal:2',
        'valor_deducoes' => 'decimal:2',
        'valor_base_calculo' => 'decimal:2',
        'aliquota_iss'   => 'decimal:4',
        'valor_iss'      => 'decimal:2',
        'iss_retido'     => 'boolean',
        'valor_iss_retido' => 'decimal:2',
        'retencao_federal_sujeito' => 'boolean',
        'valor_ret_pis'    => 'decimal:2',
        'valor_ret_cofins' => 'decimal:2',
        'valor_ret_csll'   => 'decimal:2',
        'valor_ret_inss'   => 'decimal:2',
        'valor_ret_irrf'   => 'decimal:2',
        'declarado'        => 'array',
    ];

    public function isEmitida(): bool  { return $this->status === 'emitida'; }
    public function isCancelada(): bool { return $this->status === 'cancelada'; }
    public function isErro(): bool      { return $this->status === 'erro'; }
    public function isPendente(): bool  { return in_array($this->status, ['rascunho', 'processando']); }

    /**
     * Recusada que ainda pede alguém: dos últimos 90 dias, e sem outra nota do mesmo serviço da venda que tenha saído ou esteja saindo
     * depois dela. É o mesmo serviço quando o código da LC 116, a descrição, o valor e o mês são iguais, ou quando a recusada já não
     * cabe na venda, porque o que saiu cobre o total (quem reenviou corrigiu o código, o texto ou o valor). Dois serviços da mesma
     * venda com valor igual são duas notas: a que saiu não esconde a outra. Na dúvida a recusada continua à vista.
     *
     * @param  Builder<NfseEmissao>  $query
     */
    public function scopeRecusadaEmAberto(Builder $query): void
    {
        $query->where('nfse_emissoes.status', 'erro')
            ->where('nfse_emissoes.created_at', '>=', now()->subDays(90))
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('nfse_emissoes as depois')
                ->whereColumn('depois.business_id', 'nfse_emissoes.business_id')
                ->whereColumn('depois.transaction_id', 'nfse_emissoes.transaction_id')
                ->whereColumn('depois.id', '>', 'nfse_emissoes.id')
                ->whereIn('depois.status', ['emitida', 'processando'])
                ->whereNull('depois.deleted_at')
                ->where(fn ($s) => $s->where(fn ($m) => $m->whereRaw("trim(leading '0' from depois.lc116_codigo) = trim(leading '0' from nfse_emissoes.lc116_codigo)") // 07.10 e 7.10
                    ->whereColumn('depois.descricao', 'nfse_emissoes.descricao')
                    ->whereColumn('depois.valor_servicos', 'nfse_emissoes.valor_servicos')->whereColumn('depois.competencia', 'nfse_emissoes.competencia'))
                    ->orWhereRaw("nfse_emissoes.valor_servicos + (select sum(v.valor_servicos) from nfse_emissoes v
                        where v.business_id = nfse_emissoes.business_id and v.transaction_id = nfse_emissoes.transaction_id
                            and v.status in ('emitida', 'processando') and v.deleted_at is null)
                        > (select t.final_total from transactions t where t.id = nfse_emissoes.transaction_id and t.business_id = nfse_emissoes.business_id) + 0.004")));
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            'rascunho'     => 'Rascunho',
            'processando'  => 'Processando...',
            'emitida'      => 'Emitida',
            'cancelada'    => 'Cancelada',
            'erro'         => 'Erro',
            default        => $this->status,
        };
    }

    public function statusColor(): string
    {
        return match ($this->status) {
            'emitida'      => 'success',
            'cancelada'    => 'warning',
            'erro'         => 'danger',
            'processando'  => 'info',
            default        => 'secondary',
        };
    }

    public function transaction()
    {
        return $this->belongsTo(\App\Transaction::class);
    }

    /**
     * Auditoria LGPD — registra mudanças em emissões NFSe (PII tomador + valor + status).
     * D7.b Wave 14: audit trail append-only via activity_log (LGPD Art. 37).
     *
     * Exclui campos volumosos (xml_envio/xml_retorno/pdf_url) — auditoria foca em
     * mudança de estado, não em conteúdo SOAP/PDF (storage cost + ruído).
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logFillable()
            ->logExcept(['xml_envio', 'xml_retorno', 'pdf_url'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('nfse.emissao');
    }
}

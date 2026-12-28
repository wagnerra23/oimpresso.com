<?php

namespace Modules\NfeBrasil\Models;

use App\Concerns\HasBusinessScope;
use App\Scopes\NotasDaLoja;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Arquivos\Concerns\HasArquivos;
use Modules\Arquivos\Entities\Arquivo;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Emissão fiscal — NFe (55), NFC-e (65), CT-e (67).
 *
 * Idempotência por (business_id, transaction_id): re-emitir mesma venda
 * UPos = no-op. Sequência única por (business_id, modelo, serie, numero) —
 * regra fiscal (não pode haver lacuna sem inutilização registrada).
 *
 * Status canônicos (lista conferida contra o ENUM real da tabela em 2026-09-01 —
 * 'enviando' e 'erro_envio' existiam no schema desde 2026_05_10 e faltavam aqui):
 *   pendente     — aguardando envio SEFAZ
 *   enviando     — TX curta abriu, SEFAZ ainda não respondeu (PR #434, 3 fases)
 *   autorizada   — SEFAZ retornou cstat=100 (NF-e) ou 104 (NFC-e)
 *   rejeitada    — cstat 200..600 (erro de validação) — pode retentar
 *   denegada     — cstat 110, 301, 302, 205 — emitente irregular, NÃO emite
 *   cancelada    — evento 110111 com cstat=135
 *   inutilizada  — número pulado via processo de inutilização
 *   erro_envio   — falha de transporte antes de resposta SEFAZ
 *   contingencia — US-NFE-006: emitida offline (tp_emis 4 ou 9), XML persistido,
 *                  aguardando RetentarContingenciaJob. NÃO é erro: é nota válida
 *                  ainda não transmitida. Perder esse estado é problema fiscal.
 *
 * As anotações abaixo existem porque Larastan não infere atributo dinâmico de
 * Eloquent a partir da migration — sem elas o acesso vira "undefined property".
 *
 * `$status` é anotado como `string` DE PROPÓSITO, e não como união literal. O
 * Larastan deriva o tipo de `database/schema/mysql-schema.sql`, que é um baseline
 * DATADO: as migrations posteriores rodam por cima dele e NÃO o atualizam (medido —
 * o dump não tem `reforma_tributaria_modo`, de 2026_07_03, nem as colunas da
 * US-NFE-006). Sem esta anotação o Larastan enxerga só os 8 valores do dump e
 * "prova" que `!== 'contingencia'` é sempre verdadeiro — derrubando o gate por um
 * fato que o schema real desmente. A lista canônica dos 9 status é a do topo deste
 * docblock; anotar a união aqui só criaria um segundo lugar pra apodrecer.
 *
 * @property string $status
 * @property int $tp_emis
 * @property int $retry_count
 * @property \Illuminate\Support\Carbon|null $last_retry_at
 */
class NfeEmissao extends Model
{
    use HasBusinessScope;
    use HasArquivos; // ADR 0123 — adopcao trait Sprint 3 US-ARQ-019
    use LogsActivity; // D7 LGPD — audit trail accountability Art. 37. PII fiscal preservada por exceção CONFAZ (PII-LGPD-FISCAL.md)
    use SoftDeletes;

    protected $table = 'nfe_emissoes';

    protected $fillable = [
        'business_id', 'transaction_id',
        'location_id', // thread 26 · local emissor (nulo = business)
        'modelo', 'serie', 'numero', 'chave_44',
        'status', 'cstat', 'motivo',
        'xml_path', 'danfe_path',
        'valor_total', 'emitido_em', 'metadata',
        // US-NFE-006 / ADR TECH-0002 — contingência.
        'tp_emis', 'retry_count', 'last_retry_at',
    ];

    protected $casts = [
        'numero'      => 'integer',
        'valor_total' => 'decimal:2',
        'emitido_em'  => 'datetime',
        'metadata'    => 'array',
        'tp_emis'     => 'integer',
        'retry_count' => 'integer',
        'last_retry_at' => 'datetime',
    ];

    /** tpEmis SEFAZ — só os números; o rótulo do 9 diverge entre docs canon (ver migration). */
    public const TP_EMIS_NORMAL = 1;

    public const TP_EMIS_EPEC = 4;          // NF-e modelo 55

    public const TP_EMIS_SVC_AN = 6;        // NF-e modelo 55 — SEFAZ Virtual do AN (US-NFE-071)

    public const TP_EMIS_SVC_RS = 7;        // NF-e modelo 55 — SEFAZ Virtual do RS (US-NFE-071)

    public const TP_EMIS_OFFLINE_NFCE = 9;  // NFC-e modelo 65

    /** ADR TECH-0002: 5 falhas de retransmissão => status=rejeitada + alerta ao gestor. */
    public const MAX_RETRIES_CONTINGENCIA = 5;

    public function eventos(): HasMany
    {
        return $this->hasMany(NfeEvento::class, 'emissao_id');
    }

    /**
     * D7 audit trail (Spatie\Activitylog) — accountability LGPD Art. 37.
     * Loga apenas status/cstat/motivo/numero/chave_44 (sem XML body — XML fica em arquivos table).
     * Ver memory/requisitos/NfeBrasil/PII-LGPD-FISCAL.md §3.1
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'cstat', 'motivo', 'numero', 'chave_44', 'emitido_em'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('nfe_emissao');
    }

    public function scopeAutorizadas(Builder $q): Builder
    {
        return $q->where('status', 'autorizada');
    }

    public function scopeDoBusinessAtual(Builder $q): Builder
    {
        return $q->where('business_id', session('business.id'));
    }

    public function isAutorizada(): bool
    {
        return $this->status === 'autorizada';
    }

    /** Nota do roteiro de teste (`NotaDeTeste`) não aparece em lista, total, SPED nem numeração: só quem tira o escopo a vê. */
    protected static function booted(): void
    {
        static::addGlobalScope(new NotasDaLoja());
        static::addGlobalScope('sem_teste', fn ($q) => $q->whereNull($q->qualifyColumn('metadata') . '->teste'));
    }

    /** Minutos que a SEFAZ do estado da nota aceita para cancelar (`nfebrasil.prazo_cancelamento`). */
    public static function prazoDeCancelamento(string $modelo, ?string $chave): int
    {
        $prazos = (array) config('nfebrasil.prazo_cancelamento', []);
        if ($modelo === '65') {
            return (int) ($prazos['65'] ?? 30);
        }

        return (int) ($prazos['55_por_uf'][substr((string) $chave, 0, 2)] ?? $prazos['55'] ?? 24 * 60);
    }

    /** Minutos que faltam para o prazo acabar; negativo = acabou; null = nota sem data ou não autorizada. */
    public function minutosParaCancelar(): ?int
    {
        if ($this->status !== 'autorizada' || ! $this->emitido_em) {
            return null;
        }

        return self::prazoDeCancelamento((string) $this->modelo, $this->chave_44) - (int) $this->emitido_em->diffInMinutes(now());
    }

    /** Depois do prazo, só a devolução ou a nota de estorno. */
    public function isCancelavel(): bool
    {
        return ($this->minutosParaCancelar() ?? -1) >= 0;
    }

    /** "30 minutos", "24 horas" ou "7 dias". */
    public static function prazoPorExtenso(int $minutos): string
    {
        return match (true) {
            $minutos < 60 => "{$minutos} minutos",
            $minutos <= 48 * 60 => intdiv($minutos, 60) . ' horas',
            default => intdiv($minutos, 24 * 60) . ' dias',
        };
    }

    /**
     * Autorizadas ainda no prazo, em SQL: a mesma regra de isCancelavel(), para lista e contador baterem.
     *
     * @param \Illuminate\Database\Eloquent\Builder<self> $q
     * @return \Illuminate\Database\Eloquent\Builder<self>
     */
    public function scopeNoPrazoDeCancelar($q)
    {
        $desde = fn (int $minutos) => now()->subMinutes($minutos);
        $porUf = (array) config('nfebrasil.prazo_cancelamento.55_por_uf', []);

        return $q->where('status', 'autorizada')->whereNotNull('emitido_em')->where(function ($w) use ($desde, $porUf) {
            $w->where(fn ($x) => $x->where('modelo', '65')->where('emitido_em', '>=', $desde(self::prazoDeCancelamento('65', null))));
            $w->orWhere(fn ($x) => $x->where('modelo', '!=', '65')->where('emitido_em', '>=', $desde(self::prazoDeCancelamento('55', null))));
            foreach ($porUf as $uf => $minutos) {
                $w->orWhere(fn ($x) => $x->where('modelo', '!=', '65')->where('chave_44', 'like', $uf . '%')->where('emitido_em', '>=', $desde((int) $minutos)));
            }
        });
    }

    /**
     * Accessor — retorna Arquivo XML preferindo arquivos table (ADR 0123),
     * fallback null se ainda usando coluna legacy xml_path.
     *
     * Sprint 3 US-ARQ-019. Migration backfill US-ARQ-020 popula arquivos rows
     * pra xml_path existentes. Após estabilização, US-ARQ-021 remove coluna
     * legacy.
     *
     * Uso:
     *   $emissao->xml_arquivo  // ?Arquivo
     *   $emissao->xml_arquivo?->signedUrl()  // download URL temporario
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

    /**
     * Accessor — retorna Arquivo DANFE (PDF). Idem xml_arquivo.
     */
    public function getDanfeArquivoAttribute(): ?Arquivo
    {
        if (! method_exists($this, 'arquivos')) return null;
        return $this->arquivos()
            ->where('sub_destination', 'nfe-danfe')
            ->where('bucket', 'active')
            ->latest('created_at')
            ->first();
    }
}

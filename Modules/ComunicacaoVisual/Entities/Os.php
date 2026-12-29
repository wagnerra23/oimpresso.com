<?php

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Os — Ordem de Serviço de comunicação visual.
 *
 * Representa o fluxo produtivo após aprovação do orçamento.
 * Cada etapa reflete o estágio físico do trabalho na gráfica/plotagem:
 *   arte → producao → finalizando → entrega → instalacao → concluida
 *
 * Uma OS pode ser criada:
 *   a) automaticamente ao aprovar um Orcamento (orcamento_id preenchido)
 *   b) avulsa, sem orçamento prévio (orcamento_id = null)
 *
 * Responsável de produção (responsavel_producao_id) é separado do vendedor —
 * quem vende não é necessariamente quem produz.
 *
 * Multi-tenant Tier 0 ([ADR 0093](memory/decisions/0093-multi-tenant-isolation-tier-0.md)):
 * global scope obrigatório — filtra por business_id da sessão automaticamente.
 *
 * @property int         $id
 * @property int         $business_id
 * @property int|null    $orcamento_id
 * @property string      $numero                     OS-YYYY-NNNNN
 * @property string      $status_etapa               arte|producao|finalizando|entrega|instalacao|concluida|cancelada
 * @property string|null $data_inicio
 * @property string|null $data_prazo
 * @property string|null $data_conclusao
 * @property int|null    $vendedor_id
 * @property int|null    $responsavel_producao_id
 * @property float       $valor_total
 * @property int|null    $transaction_id             venda do core gerada ao concluir (OsViraVenda)
 * @property string|null $observacoes
 * @property \Illuminate\Support\Carbon|null $pronta_em
 * @property string|null $prateleira
 * @property \Illuminate\Support\Carbon|null $parada_desde
 * @property string|null $parada_motivo
 * @property \Illuminate\Support\Carbon|null $arte_aprovada_em
 * @property string|null $arte_aprovada_por
 *
 * @see memory/requisitos/ComunicacaoVisual/SPEC.md
 */
class Os extends Model
{
    use SoftDeletes;
    use LogsActivity;
    use EscopoPorNegocioDaSessao;

    /**
     * Audit trail Spatie ActivityLog (Wave 18 D7 LGPD compliance).
     *
     * Loga transições de etapa + datas + valor — crítico pra rastreabilidade
     * produção e audit fiscal.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status_etapa', 'data_inicio', 'data_prazo', 'data_conclusao', 'valor_total'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('comvis.os');
    }


    protected $table = 'comvis_os';

    protected $fillable = [
        'business_id',
        'orcamento_id',
        'numero',
        'status_etapa',
        'data_inicio',
        'data_prazo',
        'data_conclusao',
        'vendedor_id',
        'responsavel_producao_id',
        'valor_total',
        'transaction_id',
        'observacoes',
    ];

    protected $casts = [
        'business_id'             => 'integer',
        'orcamento_id'            => 'integer',
        'vendedor_id'             => 'integer',
        'responsavel_producao_id' => 'integer',
        'data_inicio'             => 'date',
        'data_prazo'              => 'date',
        'parada_desde'            => 'date',
        'pronta_em'               => 'datetime',
        'arte_aprovada_em'        => 'datetime',
        'data_conclusao'          => 'date',
        'valor_total'             => 'decimal:2',
        'transaction_id'          => 'integer',
    ];

    /** Etapas em ordem canônica — usado pelo Controller pra validar transições. */
    public const ETAPAS = [
        'arte',
        'producao',
        'finalizando',
        'entrega',
        'instalacao',
        'concluida',
        'cancelada',
    ];

    // ------------------------------------------------------------------
    // Global scope multi-tenant Tier 0 (ADR 0093)
    // ------------------------------------------------------------------

    // O filtro por empresa vem da trait EscopoPorNegocioDaSessao: o mesmo closure que morava
    // aqui (filtra `comvis_os.business_id` pela sessão; sem sessão não filtra), movido para o
    // MultiTenantScopeArchitectureTest reconhecê-lo. Comportamento inalterado.
    protected static function booted(): void
    {
        static::creating(function (Os $row) {
            if ($row->business_id === null) {
                $row->business_id = session('user.business_id') ?? session('business.id')
                    ?? throw new \LogicException('Comunicação Visual: sem business_id para criar '.$row::class.' (sem sessão). Passe o business_id explícito.');
            }
        });

        // B1 (auditoria 2026-12-06): OS que chega a `concluida` vira venda, se a flag estiver ligada.
        // Falha no faturamento não desfaz a conclusão da OS (mesma postura do ServiceOrderObserver da
        // OficinaAuto): fica no log e a OS segue sem `transaction_id`, pronta para tentar de novo.
        static::updated(function (Os $os) {
            // US-COMVIS-085: mudou a etapa ou a unidade, a reserva acompanha (cancelar solta, reabrir guarda de novo).
            if ($os->status_etapa !== 'concluida' && $os->wasChanged(['status_etapa', 'producao_location_id'])) {
                app(\Modules\ComunicacaoVisual\Services\ReservaDeMaterialDaOs::class)->acertar((int) $os->business_id, (int) $os->id);
            }
            if (! $os->wasChanged('status_etapa') || $os->status_etapa !== 'concluida') {
                return;
            }
            // US-COMVIS-083: o material que ninguém apontou sai do estoque na entrega, pela mesma postura: falha não desfaz a conclusão.
            try {
                app(\Modules\ComunicacaoVisual\Services\BaixaDeMaterial::class)->daEntrega($os, auth()->id());
                app(\Modules\ComunicacaoVisual\Services\ReservaDeMaterialDaOs::class)->acertar((int) $os->business_id, (int) $os->id, true);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('ComunicacaoVisual: material da OS não saiu do estoque', ['business_id' => $os->business_id, 'os_id' => $os->id, 'motivo' => $e->getMessage()]);
            }
            if (! \Modules\ComunicacaoVisual\Services\OsViraVenda::ligadoNaOs((int) $os->business_id, (int) $os->id)) {
                return;
            }
            try {
                app(\Modules\ComunicacaoVisual\Services\OsViraVenda::class)
                    ->faturar((int) $os->business_id, (int) $os->id, auth()->id());
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('ComunicacaoVisual: OS concluída não virou venda', [
                    'business_id' => $os->business_id, 'os_id' => $os->id, 'motivo' => $e->getMessage(),
                ]);
            }
        });

        $acertarReserva = static fn (Os $os) => app(\Modules\ComunicacaoVisual\Services\ReservaDeMaterialDaOs::class)->acertar((int) $os->business_id, (int) $os->id);
        static::deleted($acertarReserva);
        static::restored($acertarReserva);
    }

    // ------------------------------------------------------------------
    // Relations
    // ------------------------------------------------------------------

    /**
     * Orçamento que originou esta OS (pode ser null).
     */
    public function orcamento(): BelongsTo
    {
        return $this->belongsTo(Orcamento::class, 'orcamento_id');
    }

    /**
     * Itens copiados do orçamento aprovado (UC-FLX-01): medidas e material, sem preço.
     */
    public function itens(): HasMany
    {
        return $this->hasMany(OsItem::class, 'os_id')->orderBy('ordem');
    }

    // ------------------------------------------------------------------
    // Scopes
    // ------------------------------------------------------------------

    public function scopeEtapa(Builder $query, string $etapa): Builder
    {
        return $query->where('comvis_os.status_etapa', $etapa);
    }

    public function scopeEmAberto(Builder $query): Builder
    {
        return $query->whereNotIn('comvis_os.status_etapa', ['concluida', 'cancelada']);
    }

    public function scopeAtrasadas(Builder $query): Builder
    {
        return $query->whereNotNull('comvis_os.data_prazo')
                     ->where('comvis_os.data_prazo', '<', now()->toDateString())
                     ->whereNotIn('comvis_os.status_etapa', ['concluida', 'cancelada']);
    }
}

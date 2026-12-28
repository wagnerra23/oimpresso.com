<?php

namespace Modules\OficinaAuto\Entities;

use App\Domain\Fsm\Concerns\GuardsFsmTransitions;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Arquivos\Concerns\HasArquivos;
use Modules\OficinaAuto\Entities\Concerns\EscopoPorNegocioDaSessao;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * ServiceOrder — Ordem de Serviço da oficina automotiva (mecânica pesada caminhão basculante · Martinho LIVE prod · sub-vertical 4 ADR 0194).
 *
 * Schema ADR 0137 §"Escopo arquitetural V0" (amendado por ADR 0194 2026-05-26):
 * - 1 OS = 1 venda (transaction_id FK UltimatePOS transactions, nullable durante draft)
 * - status: string livre na V0; FSM canônica chega em US-OFICINA-003 (ADR 0129)
 *   - OS Simples (Martinho · sub-vertical 4 mecânica pesada caminhão basculante): aberta → em_servico → concluida
 *   - OS Complexa (Vargas · sub-vertical 2 recapagem · V1): aberta → orcamento → aprovada → em_producao → concluida → entregue
 *
 * order_type enum {manutencao, mecanica} (locação erradicada — ADR 0265):
 * - order_type=manutencao → fluxo Martinho mecânica pesada (predominante prod biz=164) — sub-vertical 4 default
 * - order_type=mecanica   → fluxo de reparo de caminhão (ADR 0194 · oficina_mecanica_os)
 *
 * Multi-tenant Tier 0 (ADR 0093): global scope obrigatório.
 *
 * @property int          $id
 * @property int          $business_id
 * @property int|null     $transaction_id
 * @property int          $vehicle_id
 * @property string       $order_type
 * @property string|null  $delivery_address
 * @property \Illuminate\Support\Carbon|null $expected_return_date
 * @property string|null  $daily_rate
 * @property int|null     $mileage_at_service
 * @property int|null     $fuel_level_at_entry  Nível combustível na entrada 0–100% (US-OFICINA-039)
 * @property array|null   $entry_damages        Avarias marcadas no check-in (US-OFICINA-038)
 * @property string       $status
 * @property \Illuminate\Support\Carbon|null $entered_at
 * @property \Illuminate\Support\Carbon|null $expected_completion
 * @property \Illuminate\Support\Carbon|null $completed_at
 * @property \Illuminate\Support\Carbon|null $delivered_at
 * @property \Illuminate\Support\Carbon|null $approval_requested_at  F3 OS-V2-3 — gate enviado (pending)
 * @property \Illuminate\Support\Carbon|null $approval_link_sent_at  o link saiu de fato pelo WhatsApp
 * @property \Illuminate\Support\Carbon|null $approval_decided_at    F3 OS-V2-3 — decisão do cliente
 * @property string|null  $approval_decision  F3 OS-V2-3 — approved | declined | null
 * @property array<int, array{product_id: int|null, total: float}>|null $approval_items  UC-OBD-17 — itens e valores que o cliente aprovou
 * @property string|null  $notes
 * @property int|null     $garantia_de_id           Devolução V3.2 onda 4 — OS original (garantia/retrabalho)
 * @property int|null     $devolucao_ocorrencia_id  Devolução V3.2 onda 4 — ocorrência que abriu a OS
 * @property string|null  $retrabalho_tipo          Devolução V3.2 onda 4 — garantia | cobravel
 * @property string|null  $retrabalho_motivo        Devolução V3.2 onda 4 — motivo da refação
 *
 * @property-read bool    $is_overdue       Accessor — sempre false (locação erradicada, ADR 0265; atraso de reparo vive no Controller via expected_completion)
 * @property-read int     $dias_locacao     Accessor — dias decorridos desde entered_at
 * @property-read float   $valor_receber    Accessor — sempre 0.0 (locação erradicada, ADR 0265; valor de reparo = total_items)
 * @property-read string  $approval_state   Accessor F3 OS-V2-3 — none|pending|approved|declined
 *
 * @see memory/requisitos/OficinaAuto/SPEC.md US-OFICINA-001
 */
class ServiceOrder extends Model
{
    use EscopoPorNegocioDaSessao; // Tier 0 ADR 0093 — mesmo filtro da closure antiga, agora reconhecido pelo MultiTenantScopeArchitectureTest
    use GuardsFsmTransitions; // US-OFICINA-006 — bloqueia UPDATE direto em current_stage_id sem ExecuteStageActionService/ServiceOrderPipelineStarter (ADR 0129/0143), igual a JobSheet
    use HasArquivos; // Gap 1 (2026-05-26) — anexo OS-level laudo geral / foto chassi via Modules/Arquivos backbone (ADR 0123). Complementa foto inline por item DVI (OaInspectionItem).
    use LogsActivity; // D7.b LGPD audit trail (Wave 14)
    use SoftDeletes;

    protected $table = 'service_orders';

    /** Rótulo do status livre, para OS que não está no fluxo de etapas. */
    public const ROTULOS_DE_STATUS = [
        'aberta'       => 'Aberta',
        'orcamento'    => 'Em Orçamento',
        'aprovada'     => 'Aprovada',
        'em_servico'   => 'Em Serviço',
        'em_producao'  => 'Em Produção',
        'concluida'    => 'Concluída',
        'entregue'     => 'Entregue',
        'cancelada'    => 'Cancelada',
    ];

    protected $fillable = [
        'business_id',
        'transaction_id',
        'vehicle_id',
        'contact_id',          // Sweep ADR 0265 — Create envia cliente (dono do caminhão 3º); scopado por business na validação
        'order_type',
        'delivery_address',
        'expected_return_date',
        'daily_rate',
        'mileage_at_service',
        'fuel_level_at_entry', // US-OFICINA-039 — nível combustível na entrada (0–100%)
        'entry_damages',       // US-OFICINA-038 — avarias marcadas no check-in (array JSON)
        'box_label',           // Wave 2.1 US-OFICINA-027 — texto livre "Elevador 1"
        'assigned_user_id',    // Wave 2.1 US-OFICINA-027 — mecânico responsável (FK lógica)
        'status',
        'entered_at',
        'expected_completion',
        'completed_at',
        'delivered_at',
        'approval_requested_at', // F3 OS-V2-3 — gate de aprovação (pending)
        'approval_decided_at',   // F3 OS-V2-3 — decisão do cliente (approved/declined)
        'approval_decision',     // F3 OS-V2-3 — approved | declined | null
        'notes',
        'garantia_de_id',          // Devolução V3.2 onda 4 — OS original desta OS de garantia/retrabalho
        'devolucao_ocorrencia_id', // Devolução V3.2 onda 4 — ocorrência que abriu a OS (uma por ocorrência)
        'retrabalho_tipo',         // Devolução V3.2 onda 4 — garantia | cobravel
        'retrabalho_motivo',       // Devolução V3.2 onda 4 — motivo da refação
    ];

    protected $casts = [
        'business_id'           => 'integer',
        'transaction_id'        => 'integer',
        'vehicle_id'            => 'integer',
        'mileage_at_service'    => 'integer',
        'fuel_level_at_entry'   => 'integer',  // US-OFICINA-039 (0–100)
        'entry_damages'         => 'array',    // US-OFICINA-038 (avarias de entrada)
        'assigned_user_id'      => 'integer',  // Wave 2.1 US-OFICINA-027
        'daily_rate'            => 'decimal:2',
        'expected_return_date'  => 'date',
        'entered_at'            => 'datetime',
        'expected_completion'   => 'datetime',
        'completed_at'          => 'datetime',
        'delivered_at'          => 'datetime',
        'approval_requested_at' => 'datetime', // F3 OS-V2-3
        'approval_decided_at'   => 'datetime', // F3 OS-V2-3
        'approval_link_sent_at' => 'datetime', // hora em que o link saiu de fato pelo WhatsApp
        'approval_items'        => 'array',    // UC-OBD-17
        'garantia_de_id'          => 'integer', // Devolução V3.2 onda 4
        'devolucao_ocorrencia_id' => 'integer', // Devolução V3.2 onda 4
    ];

    // ------------------------------------------------------------------
    // Global scope multi-tenant Tier 0 (ADR 0093)
    // ------------------------------------------------------------------

    protected static function booted(): void
    {
        // Função `unidades` (por empresa, desligada por padrão): quem só trabalha numa unidade só vê as OS dela.
        static::addGlobalScope('unidade', fn ($q) => app(\Modules\OficinaAuto\Services\Recursos\UnidadesDaOficina::class)->filtrar($q));

        // Escopo por empresa: trait EscopoPorNegocioDaSessao (mesmo filtro, movido para trait).
        static::creating(function (ServiceOrder $row) {
            if ($row->business_id === null) {
                $row->business_id = session('user.business_id') ?? session('business.id') ?? 0;
            }
        });
    }

    // ------------------------------------------------------------------
    // Relations
    // ------------------------------------------------------------------

    public function vehicle(): BelongsTo
    {
        return $this->belongsTo(Vehicle::class, 'vehicle_id');
    }

    /**
     * Transaction UltimatePOS (Sells). Pode ser null durante draft.
     */
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(\App\Transaction::class, 'transaction_id');
    }

    /**
     * Cliente da OS — pode diferir de vehicle.contact_id em locações
     * (caçamba do Martinho é alugada pra construtora diferente do dono).
     * Coluna contact_id adicionada na hotfix PR #730 (Wave 7+1).
     */
    public function contact(): BelongsTo
    {
        return $this->belongsTo(\App\Contact::class, 'contact_id');
    }

    /** De quem a OS cobra: o cliente dela ou, na falta, o dono do veículo (regra do ServiceOrderObserver). */
    public function clienteDaCobranca(): ?int
    {
        $id = $this->contact_id ?? $this->vehicle?->getAttribute('contact_id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Itens da OS (peças + mão-de-obra + serviços terceiros) — US-OFICINA-027.
     *
     * Schema `oficina_service_order_items` migrado git desde 2026-05-17 (Wave 27 G1),
     * Model + Service + Pest entregues isolados. Esta relação completa o wire-up
     * pra Observer `computeFinalTotal` somar OS de manutenção e pra UI consumir
     * via Inertia payload (drawer Cowork canon seção "PEÇAS & MÃO DE OBRA").
     */
    public function items(): HasMany
    {
        return $this->hasMany(ServiceOrderItem::class, 'service_order_id');
    }

    /**
     * OS original de que esta é a garantia/retrabalho (Devolução V3.2 onda 4). Null na OS comum.
     * Mesma empresa por construção (OsDeGarantiaDaDevolucao valida a origem no business).
     */
    public function garantiaDe(): BelongsTo
    {
        return $this->belongsTo(self::class, 'garantia_de_id');
    }

    /**
     * Mecânico responsável pela OS (Wave 2.1 US-OFICINA-027).
     *
     * FK lógica pra users.id sem cascade — Service layer valida existência.
     * Renderizado no drawer ServiceOrderRichSheet (Wave 2.2) KV grid modo manutenção.
     */
    public function assignedUser(): BelongsTo
    {
        return $this->belongsTo(\App\User::class, 'assigned_user_id');
    }

    /**
     * Itens DVI (Vistoria Digital) — Wave 3 US-OFICINA-035.
     *
     * Global scope multi-tenant em OaInspectionItem garante isolamento Tier 0.
     * Eager-load em show JSON quando UI Wave 3b consumir.
     *
     * @return HasMany<OaInspectionItem, $this>
     */
    public function dviInspectionItems(): HasMany
    {
        return $this->hasMany(OaInspectionItem::class, 'service_order_id');
    }

    /**
     * Breakdown DVI agregado pra UI card (8 ok · 2 atenção · 1 crítico + R$ total).
     *
     * Accessor evita re-execução de queries quando frontend lê duas vezes.
     * NÃO eager pra evitar N+1 — usar explicitamente $order->dvi_breakdown depois
     * de $order->load('dviInspectionItems') OU chamar DviInspectionService::breakdownPorSeverity.
     *
     * @return array{ok:int, atencao:int, critico:int, total_recomendado:float}
     */
    public function getDviBreakdownAttribute(): array
    {
        $items = $this->dviInspectionItems;

        return [
            'ok'                => $items->where('severity', 'ok')->count(),
            'atencao'           => $items->where('severity', 'atencao')->count(),
            'critico'           => $items->where('severity', 'critico')->count(),
            'total_recomendado' => (float) $items->whereIn('severity', ['atencao', 'critico'])->sum('valor_recomendado'),
        ];
    }

    // ------------------------------------------------------------------
    // Accessors (UI helpers + cálculos derived)
    // ------------------------------------------------------------------

    /**
     * Atraso de locação — conceito erradicado (ADR 0265: Oficina é reparo, não locação).
     *
     * Sempre `false`: não existe mais o tipo de OS de locação. O accessor é mantido porque
     * o payload é consumido pelo kanban de Caçambas (ProducaoOficina, FSM `locada` LIVE prod —
     * dívida F3 charter v4) e pela ServiceOrders Index. O atraso de REPARO é calculado por
     * `expected_completion` na camada de Controller (ServiceOrderController), não aqui.
     */
    public function getIsOverdueAttribute(): bool
    {
        return false;
    }

    /**
     * Dias decorridos desde a entrada (entered_at) até hoje.
     *
     * Pra locação ativa: dias rodando atualmente.
     * Sem entered_at → 0.
     */
    public function getDiasLocacaoAttribute(): int
    {
        if ($this->entered_at === null) {
            return 0;
        }

        return (int) max(0, $this->entered_at->startOfDay()->diffInDays(Carbon::now()->startOfDay()));
    }

    /**
     * Valor a receber por locação — conceito erradicado (ADR 0265: Oficina é reparo).
     *
     * Sempre `0.0`: não existe mais o tipo de OS de locação. Mantido porque o payload é
     * consumido pelo kanban de Caçambas (ProducaoOficina, FSM `locada` LIVE prod — dívida F3)
     * e pela ServiceOrders Index. O valor de REPARO sai de `total_items` (peças + mão-de-obra),
     * computado pelo ServiceOrderObserver::computeFinalTotal.
     */
    public function getValorReceberAttribute(): float
    {
        return 0.0;
    }

    /**
     * Total agregado de itens da OS (US-OFICINA-027) — soma `valor_total` de
     * todos itens não-deletados. Base do `ServiceOrderObserver::computeFinalTotal`
     * pra `order_type='manutencao'` (cálculo `peça×qty + hora×horas` que substitui
     * o hardcode 0.0 pré-ADR 0194).
     */
    public function getTotalItemsAttribute(): float
    {
        return round((float) $this->items()->sum('valor_total'), 2);
    }

    /** UC-OBD-15: depois de concluída (venda feita e peça baixada) ou cancelada, o orçamento não muda mais. */
    public function itensFechados(): bool
    {
        return $this->transaction_id !== null || in_array($this->status, ['concluida', 'entregue', 'cancelada'], true);
    }

    /**
     * Estado do gate de aprovação (F3 OS-V2-3) — fonte única consumida pelo drawer.
     *
     * Deriva de `status` + colunas de aprovação (NUNCA simulação no frontend):
     *   - approved : OS já aprovada (status='aprovada') OU decisão registrada 'approved'
     *   - declined : cliente recusou (approval_decision='declined') e ainda não reenviado
     *   - pending  : orçamento enviado (approval_requested_at) e sem decisão, em orcamento
     *   - none     : nada enviado ainda
     *
     * @return 'none'|'pending'|'approved'|'declined'
     */
    public function getApprovalStateAttribute(): string
    {
        if ($this->status === 'aprovada' || $this->approval_decision === 'approved') {
            return 'approved';
        }

        if ($this->approval_decision === 'declined') {
            return 'declined';
        }

        if ($this->approval_requested_at !== null && $this->status === 'orcamento') {
            return 'pending';
        }

        return 'none';
    }

    // ------------------------------------------------------------------
    // LGPD audit trail (D7.b — Wave 14)
    // ------------------------------------------------------------------

    /**
     * Spatie ActivityLog — registra mudanças em campos PII-relevantes
     * (vehicle_id, contact_id, daily_rate, delivery_address, status) com
     * `logOnlyDirty`. Audit trail append-only conforme retention.php contrato.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'vehicle_id',
                'contact_id',
                'order_type',
                'status',
                'delivery_address',
                'expected_return_date',
                'daily_rate',
                'fuel_level_at_entry',
                'entry_damages',
                'completed_at',
                'approval_decision', // F3 OS-V2-3 — decisão do cliente (audit trail LGPD)
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('oficinaauto.service_order');
    }
}

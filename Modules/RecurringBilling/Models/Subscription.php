<?php

namespace Modules\RecurringBilling\Models;

use App\Contact;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Support\CicloDaAssinatura;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Contrato de assinatura — vincula Contact (cliente) a um Plan + define
 * próximo vencimento + override opcional de gateway por conta_bancaria.
 *
 * Status canônicos:
 *   trialing  — período de teste, sem cobrança
 *   active    — cobrança regular
 *   paused    — pausado pelo cliente/admin (sem nova fatura)
 *   past_due  — fatura vencida sem pagamento (régua dunning ativa)
 *   canceled  — encerrado, fim do contrato
 *
 * @property int|null $licencas_contratadas licenças do Office Impresso contratadas (decisão [W] 2026-12-21); null = não informado
 * @property bool|null $preco_proprio a fatura sai pelo valor do contrato; null = contrato de antes da regra, segue o plano
 *
 * @property int|null $plan_id
 * @property-read Plan|null $plan
 * @property-read \App\Contact|null $contact
 * @property \Illuminate\Support\Carbon $next_due_date
 * @property \Illuminate\Support\Carbon|null $paused_until
 * @property \Illuminate\Support\Carbon|null $trial_ends_at
 * @property \Illuminate\Support\Carbon|null $vigencia_fim
 * @property string|null $renovacao
 * @property int|null $vigencia_meses
 * @property \Illuminate\Support\Carbon|null $fidelidade_ate
 * @property string|null $multa_fidelidade_percentual
 * @property \Illuminate\Support\Carbon|null $cancelar_em
 * @property int|null $preco_por_licenca_centavos
 * @property string|null $reajuste_indice
 * @property \Illuminate\Support\Carbon|null $reajuste_em
 * @property string|null $reajuste_percentual
 * @property string|null $reajuste_teto
 * @property int|null $pagador_contact_id
 * @property int|null $contrato_principal_id
 * @property string|null $pedido_do_cliente
 * @property int|null $vendedor_id
 * @property string|null $comissao_percentual
 * @property int|null $revenda_contact_id
 * @property string|null $repasse_percentual
 * @property string|null $nivel_atendimento
 * @property string|null $envio_chave
 */
class Subscription extends Model
{
    use HasBusinessScope;

    use SoftDeletes;
    use LogsActivity; // D7 LGPD audit trail (Wave 14)

    protected $table = 'rb_subscriptions';

    /**
     * Auditoria LGPD (D7) — registra mudanças de status/plano/cancelamento.
     * De `metadata` só loga valor/ciclo/forma_pagamento; o resto (payload gateway, PII) fica fora.
     * Caller deve redact via PiiRedactor antes de logar campos livres.
     *
     * @see Modules\RecurringBilling\Config\retention.php
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'status', 'plan_id', 'contact_id', 'next_due_date',
                'canceled_at', 'paused_at', 'payment_method', 'churn_reason',
                'licencas_contratadas', 'preco_por_licenca_centavos', 'vigencia_fim', 'renovacao', 'cancelar_em',
                'pagador_contact_id', 'reajuste_indice', 'reajuste_em', 'reajuste_percentual', 'reajuste_teto', 'fidelidade_ate', 'contrato_principal_id',
                'comissao_percentual', 'repasse_percentual',
                // Valor/ciclo/forma negociados vivem em metadata (store + AssinaturaCobrancaService).
                // Só as chaves de cobrança: o resto da metadata (mandato Pix, refs de gateway) fica
                // fora da trilha. Auditoria RB d4, 2026-11-19.
                'metadata->valor', 'metadata->ciclo', 'metadata->forma_pagamento',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('recurringbilling.subscription');
    }

    protected $fillable = [
        'business_id', 'plan_id', 'contact_id', 'status',
        'start_date', 'next_due_date', 'billing_anchor_date',
        'canceled_at', 'paused_at',
        'conta_bancaria_id', 'metadata',
        // v9,75 — Onda 1 schema aditivo
        'payment_method', 'last_jobsheet_id',
        'total_paid_cached', 'failed_count_cached', 'total_revenue_cached',
        'paused_until', 'churn_reason', 'contact_phone_cached',
        // Licenças do Office Impresso contratadas (decisão [W] 2026-12-21). null = não informado.
        'licencas_contratadas',
        // US-RB-072 — contrato: vigência, renovação, preço por licença, reajuste, pagador.
        'trial_ends_at', 'vigencia_fim', 'renovacao', 'vigencia_meses', 'fidelidade_ate', 'multa_fidelidade_percentual',
        'cancelar_em', 'preco_por_licenca_centavos', 'reajuste_indice', 'reajuste_em', 'reajuste_percentual', 'reajuste_teto', 'pagador_contact_id',
        'contrato_principal_id', 'pedido_do_cliente', 'vendedor_id', 'comissao_percentual', 'revenda_contact_id', 'repasse_percentual',
        'nivel_atendimento', 'envio_chave', 'preco_proprio',
    ];

    protected $casts = [
        'start_date'           => 'date',
        'next_due_date'        => 'date',
        'billing_anchor_date'  => 'date',
        'canceled_at'          => 'datetime',
        'paused_at'            => 'datetime',
        'metadata'             => 'array',
        // v9,75
        'paused_until'         => 'date',
        'licencas_contratadas' => 'integer',
        'trial_ends_at'        => 'date',
        'vigencia_fim'         => 'date',
        'fidelidade_ate'       => 'date',
        'cancelar_em'          => 'date',
        'reajuste_em'          => 'date',
        'preco_por_licenca_centavos' => 'integer',
        'preco_proprio'        => 'boolean',
        'total_revenue_cached' => 'decimal:2',
    ];

    /**
     * UC-RBCTR-49 — contrato novo guarda o próprio preço e ciclo: mudar o plano não muda o cliente. O que já existia
     * fica como estava (`preco_proprio` nulo) e segue o plano, até o dono decidir.
     */
    protected static function booted(): void
    {
        static::creating(function (self $s): void {
            if ($s->plan_id === null || $s->preco_proprio !== null || ! FuncoesDaMensalidade::esquemaPronto()) {
                return;
            }
            // SUPERADMIN: criação por rotina não tem sessão; a empresa do contrato filtra o plano.
            $plano = Plan::withoutGlobalScopes()->where('business_id', $s->business_id)->find($s->plan_id);
            if ($plano === null) {
                return;
            }
            $meta = (array) $s->metadata;
            if (! is_numeric($meta['valor'] ?? null) || (float) $meta['valor'] <= 0) {
                $meta['valor'] = (string) $plano->valor;
            }
            if (empty($meta['ciclo']) && CicloDaAssinatura::doPlano((string) $plano->ciclo) !== null) {
                $meta['ciclo'] = CicloDaAssinatura::daTela((string) $plano->ciclo);
            }
            $s->metadata = $meta;
            $s->preco_proprio = true;
        });
        // Cancelado ainda em teste: o teste valeu até hoje. Sem isso, quem nunca pagou passaria por cliente que saiu.
        static::updating(function (self $s): void {
            if ($s->isDirty('status') && $s->status === 'canceled' && $s->getOriginal('status') === 'trialing' && FuncoesDaMensalidade::esquemaPronto()
                && ($s->trial_ends_at === null || $s->trial_ends_at->lt(Carbon::today()))) {
                $s->trial_ends_at = Carbon::today();
            }
        });
    }

    /** O reajuste combinado de todo contrato novo: IPCA, no aniversário. Só roda com a função `reajuste` ligada. */
    public static function reajusteDeContratoNovo(string $inicio): array
    {
        return FuncoesDaMensalidade::esquemaPronto()
            ? ['reajuste_indice' => 'ipca', 'reajuste_em' => Carbon::parse($inicio)->addYearNoOverflow()->toDateString()] : [];
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(Plan::class, 'plan_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function contaBancaria(): BelongsTo
    {
        return $this->belongsTo(ContaBancaria::class, 'conta_bancaria_id');
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class, 'subscription_id');
    }

    /**
     * Última fatura — usado pelo SubscriptionIndexPresenter pra derivar
     * `visual_status` (em_dia/retentando/falhou) na Page Cobrança Recorrente.
     */
    public function lastInvoice()
    {
        return $this->hasOne(Invoice::class, 'subscription_id')->latestOfMany();
    }

    /**
     * Cartão salvo em que a assinatura é cobrada (US-RB-011). O token nunca sai em array/JSON
     * (`CartaoSalvo::$hidden`); o drawer lê só bandeira e últimos 4.
     *
     * @return BelongsTo<CartaoSalvo, $this>
     */
    public function cartaoSalvo(): BelongsTo
    {
        return $this->belongsTo(CartaoSalvo::class, 'cartao_salvo_id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(SubscriptionNote::class, 'subscription_id');
    }

    public function pinnedNote()
    {
        return $this->hasOne(SubscriptionNote::class, 'subscription_id')
            ->where('is_pinned', true)
            ->latest('updated_at');
    }

    public function favorites(): HasMany
    {
        return $this->hasMany(SubscriptionFavorite::class, 'subscription_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(SubscriptionEvent::class, 'subscription_id');
    }

    public function scopeAtivas(Builder $q): Builder
    {
        return $q->whereIn('status', ['active', 'trialing', 'past_due']);
    }

    /** Saiu antes de o teste grátis acabar e nunca pagou: não é cliente que foi embora. */
    public function desistiuNoTeste(): bool
    {
        return $this->status === 'canceled' && $this->trial_ends_at !== null && $this->canceled_at !== null
            && $this->canceled_at->lte($this->trial_ends_at->copy()->endOfDay()) && (int) $this->total_paid_cached === 0;
    }

    /** Cancelados que chegaram a ser clientes. */
    public function scopeQueForamClientes(Builder $q): Builder
    {
        return $q->where('status', 'canceled')->whereNotNull('canceled_at')->when(FuncoesDaMensalidade::esquemaPronto(), fn (Builder $w) => $w->where(fn (Builder $x) => $x
            ->whereNull('trial_ends_at')->orWhere('total_paid_cached', '>', 0)->orWhereRaw('DATE(canceled_at) > trial_ends_at')));
    }

    public function isAtiva(): bool
    {
        return in_array($this->status, ['active', 'trialing', 'past_due'], true);
    }
}

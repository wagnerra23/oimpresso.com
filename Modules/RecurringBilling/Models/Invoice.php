<?php

namespace Modules\RecurringBilling\Models;

use App\Contact;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Fatura — uma cobrança individual gerada por uma Subscription
 * (ou avulsa, sem subscription_id quando o operador cobrar uma única vez).
 *
 * `gateway` + `gateway_ref` são populados após a 1ª ChargeAttempt.
 * `numero_documento` é o display público "INV-2026-0001".
 *
 * Triggered events:
 *   - InvoicePaid (status=paid) — listener em NfeBrasil emite NFe (US-RB-044)
 *
 * @property-read \App\Contact|null $contact
 */
class Invoice extends Model
{
    use HasBusinessScope;

    use SoftDeletes;
    use LogsActivity; // D7 LGPD audit trail (Wave 14)

    protected $table = 'rb_invoices';

    /**
     * Auditoria LGPD (D7) — registra ciclo de vida da fatura
     * (open → paid → canceled). NÃO loga `metadata` (payload gateway com PII).
     *
     * @see Modules\RecurringBilling\Config\retention.php
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'status', 'valor', 'vencimento', 'pago_em',
                'gateway', 'gateway_ref', 'numero_documento',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('recurringbilling.invoice');
    }

    protected $fillable = [
        'business_id', 'subscription_id', 'contact_id',
        'numero_documento', 'valor', 'status',
        'vencimento', 'pago_em',
        'gateway', 'gateway_ref',
        'conta_bancaria_id', 'metadata',
    ];

    protected $casts = [
        'valor'      => 'decimal:2',
        'vencimento' => 'date',
        'pago_em'    => 'datetime',
        'metadata'   => 'array',
    ];

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'subscription_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function contaBancaria(): BelongsTo
    {
        return $this->belongsTo(ContaBancaria::class, 'conta_bancaria_id');
    }

    public function chargeAttempts(): HasMany
    {
        return $this->hasMany(ChargeAttempt::class, 'invoice_id');
    }

    public function scopeAbertas(Builder $q): Builder
    {
        return $q->whereIn('status', ['open', 'overdue']);
    }

    public function scopeVencidas(Builder $q): Builder
    {
        return $q->where('status', 'open')
            ->where('vencimento', '<', now()->toDateString());
    }

    /** Em aberto com o vencimento passado: `overdue` só é gravado por um banco, o resto fica `open`. */
    /** Sem as que já viraram acordo: a dívida delas está nas parcelas, mesmo quando o banco ainda não cancelou a antiga. */
    public function scopeForaDeAcordo(Builder $q): Builder
    {
        return ! FuncoesDaMensalidade::esquemaPronto() ? $q : $q->where(fn (Builder $w) => $w->whereNull('rb_invoices.metadata->no_acordo')
            ->orWhereIn('rb_invoices.metadata->no_acordo', DB::table('rb_acordos')->whereColumn('rb_acordos.business_id', 'rb_invoices.business_id')->where('status', 'cancelado')->select('id')));
    }

    public function scopeEmAtraso(Builder $q): Builder
    {
        return $q->where(fn (Builder $w) => $w->where('status', 'overdue')
            ->orWhere(fn (Builder $x) => $x->where('status', 'open')->whereDate('vencimento', '<', now()->toDateString())));
    }

    public function isPaga(): bool
    {
        return $this->status === 'paid';
    }
}

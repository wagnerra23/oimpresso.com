<?php

namespace Modules\RecurringBilling\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Timeline append-only de eventos por assinatura.
 * Mistura eventos automáticos (sistema/SEFAZ) com notas humanas (Eliana/Wagner/contact).
 *
 * Kinds canônicos (visual canon recurring-data.jsx TIMELINES):
 *   event-create   — assinatura criada
 *   event-status   — mudança de status (cancelada/pausada/reativada)
 *   event-plan     — mudança de plano (upgrade/downgrade)
 *   event-charge   — cobrança disparada/paga
 *   event-retry    — tentativa de re-cobrança
 *   event-nf       — emissão de NFe/NFS-e (e reenvios)
 *   note           — nota livre humano
 *
 * Append-only: o model recusa update e delete (booted). A cascata do banco ao apagar a
 * assinatura não passa por aqui. Auditoria RB d2, 2026-11-19.
 * Multi-tenant Tier 0 IRREVOGÁVEL: business_id global scope.
 */
class SubscriptionEvent extends Model
{
    use HasBusinessScope;

    protected $table = 'rb_subscription_events';

    protected $fillable = [
        'business_id', 'subscription_id', 'kind',
        'by_actor', 'body', 'occurred_at',
    ];

    protected $casts = [
        'occurred_at' => 'datetime',
    ];

    public const KIND_CREATE  = 'event-create';
    public const KIND_STATUS  = 'event-status';
    public const KIND_PLAN    = 'event-plan';
    public const KIND_CHARGE  = 'event-charge';
    public const KIND_RETRY   = 'event-retry';
    public const KIND_NF      = 'event-nf';
    public const KIND_NOTE    = 'note';

    protected static function booted(): void
    {
        static::updating(function () {
            throw new \LogicException('rb_subscription_events é append-only: evento não se altera.');
        });
        static::deleting(function () {
            throw new \LogicException('rb_subscription_events é append-only: evento não se apaga.');
        });
    }

    /** Uma linha no histórico do contrato, com o primeiro nome de quem fez. */
    public static function anotar(Subscription $sub, string $texto, string $tipo = self::KIND_STATUS, ?int $usuario = null): self
    {
        return self::create(['business_id' => $sub->business_id, 'subscription_id' => $sub->getKey(), 'kind' => $tipo,
            'by_actor' => (string) ((int) $usuario > 0 ? DB::table('users')->where('id', $usuario)->value('first_name') ?? 'sistema' : 'sistema'), 'body' => $texto, 'occurred_at' => now()]);
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'subscription_id');
    }

    public function scopeRecent(Builder $q, int $limit = 20): Builder
    {
        return $q->orderByDesc('occurred_at')->limit($limit);
    }
}

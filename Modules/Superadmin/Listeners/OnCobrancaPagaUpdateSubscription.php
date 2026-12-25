<?php

declare(strict_types=1);

namespace Modules\Superadmin\Listeners;

use App\Business;
use Carbon\Carbon;
use Illuminate\Support\Facades\Log;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;
use Modules\Superadmin\Services\SubscriptionLifecycleService;

/**
 * Renova licença SaaS quando cobrança 'subscription_license' é paga.
 *
 * ADR 0170 Onda 5 SIMPLIFICADA — PaymentGateway entra como gateway adicional
 * em Superadmin::Subscription. Pattern imitado de
 * PesaPalController::pesaPalPaymentConfirmation 1:1, com fonte de trigger
 * trocada (evento canônico vs callback HTTP).
 *
 * Fluxo:
 *   webhook BCB → CobrancaPaga(origemType='subscription_license') →
 *   este listener → Subscription.status='approved' + dates set →
 *   desbloqueia business.officeimpresso_bloqueado=false se estava true →
 *   próximo /oauth/token Delphi do tenant passa.
 *
 * Multi-tenant Tier 0 (ADR 0093):
 *   - Cobranca.business_id = 1 (Wagner — dono da cobrança)
 *   - Subscription.business_id = <tenant_id> (cross-tenant Wagner-only,
 *     pattern legacy UltimatePOS documentado em Subscription.php:30)
 *   - Business update busca pelo id da Subscription. `App\Business` não tem escopo
 *     global, então não há escopo a tirar.
 *
 * Valor: aprova só se valorPagoCentavos == valor cobrado (valorEsperadoCentavos);
 * divergiu → log warning e não aprova.
 *
 * Idempotência: se Subscription.status === 'approved' → return (não duplica).
 * Status que o SubscriptionLifecycleService não aprova (cancelada, recusada…) →
 * log warning e não aprova nem desbloqueia.
 * Race: se Subscription.id no event não bate em DB → log + return (Wagner
 * reconcilia manualmente).
 */
final class OnCobrancaPagaUpdateSubscription
{
    public function handle(CobrancaPaga $event): void
    {
        if ($event->origemType !== 'subscription_license') {
            return;
        }

        if ($event->origemId === null) {
            Log::warning('[onda5] CobrancaPaga origem_type=subscription_license sem origem_id', [
                'cobranca_id' => $event->cobrancaId,
            ]);

            return;
        }

        $subscription = Subscription::find($event->origemId);
        if (!$subscription) {
            Log::error('[onda5] CobrancaPaga sem Subscription correspondente', [
                'cobranca_id' => $event->cobrancaId,
                'origem_id' => $event->origemId,
            ]);

            return;
        }

        $renova = $subscription->status === 'approved';
        if ($renova && (! \Modules\Superadmin\Services\LicencaDaEmpresa::segueAsRegrasNovas($subscription, 'superadmin_licencas.renovar_com_pagamento') || $this->jaContou($subscription, $event->cobrancaId))) {
            return;
        }

        $package = Package::find($subscription->package_id);
        if (!$package) {
            Log::error('[onda5] Subscription aponta pra Package inexistente', [
                'subscription_id' => $subscription->id,
                'package_id' => $subscription->package_id,
            ]);

            return;
        }

        // O valor pago tem de ser o valor cobrado. Sem esta conferência, qualquer
        // CobrancaPaga com a origem certa aprovava a assinatura — inclusive um pagamento
        // parcial ou um evento reprocessado de outra cobrança. Divergiu: não aprova, e o
        // log fica para conciliação manual.
        $esperadoCentavos = self::valorEsperadoCentavos($subscription, $package);
        if ($event->valorPagoCentavos !== $esperadoCentavos) {
            Log::warning('[onda5] CobrancaPaga com valor diferente do preço da assinatura — não aprovada', [
                'cobranca_id' => $event->cobrancaId,
                'subscription_id' => $subscription->id,
                'esperado_centavos' => $esperadoCentavos,
                'pago_centavos' => $event->valorPagoCentavos,
            ]);

            return;
        }

        if ($renova) {
            $this->renovar($subscription, $package, (string) $event->cobrancaId);

            return;
        }

        $dates = $this->calcPackageDates((int) $subscription->business_id, $package);

        // A transição passa pelo SubscriptionLifecycleService (RUNBOOK do módulo): é ele
        // quem decide se o status atual aceita aprovação e grava tudo numa transação.
        // Spatie LogsActivity append-only registra a mudança (LGPD D7.b CC Art. 206).
        $aprovou = app(SubscriptionLifecycleService::class)->approve(
            $subscription,
            Carbon::parse($dates['start']),
            Carbon::parse($dates['end']),
            [
                'trial_end_date' => $dates['trial'],
                'paid_via' => 'paymentgateway_pix_automatico',
                'payment_transaction_id' => (string) $event->cobrancaId,
            ],
            pagou: true,
        );

        if (!$aprovou) {
            Log::warning('[onda5] CobrancaPaga para assinatura em status que não aceita aprovação', [
                'cobranca_id' => $event->cobrancaId,
                'subscription_id' => $subscription->id,
                'status' => $subscription->status,
            ]);

            return;
        }

        $business = Business::find($subscription->business_id);
        if ($business && (bool) $business->officeimpresso_bloqueado === true) {
            $business->officeimpresso_bloqueado = false;
            $business->save();
            Log::info('[onda5] business desbloqueado por pagamento SaaS', [
                'business_id' => $business->id,
                'cobranca_id' => $event->cobrancaId,
                'subscription_id' => $subscription->id,
            ]);
        }
    }

    /** A mesma cobrança não conta duas vezes: nem a que aprovou a assinatura, nem uma renovação já gravada. */
    private function jaContou(Subscription $s, int|string $cobrancaId): bool
    {
        return Subscription::where('business_id', $s->business_id)->where('payment_transaction_id', (string) $cobrancaId)->lockForUpdate()->exists();
    }

    /**
     * US-RB-075 — a mensalidade seguinte, paga, vira um período novo que começa quando o atual acaba. O período atual não
     * muda, como na renovação feita à mão na tela.
     */
    private function renovar(Subscription $atual, Package $package, string $cobrancaId): void
    {
        \Illuminate\Support\Facades\DB::transaction(function () use ($atual, $package, $cobrancaId): void {
            // A empresa trava dois avisos que chegam juntos: iguais, contam uma vez; de pagamentos diferentes, o segundo
            // período começa onde o primeiro acaba. Por isso as datas só são contadas aqui dentro.
            Business::whereKey($atual->business_id)->lockForUpdate()->value('id');
            if ($this->jaContou($atual, $cobrancaId)) {
                return;
            }
            // Leitura com trava: enxerga o período que o outro aviso acabou de gravar, mesmo dentro de uma transação maior.
            $fim = Subscription::where('business_id', $atual->business_id)->approved()->lockForUpdate()->max('end_date');
            $hoje = Carbon::today();
            $dates = $this->calcPackageDates((int) $atual->business_id, $package, $fim === null ? $hoje : Carbon::parse($fim)->addDay()->max($hoje));
            $nova = $atual->replicate();
            $nova->fill(['start_date' => $dates['start'], 'end_date' => $dates['end'], 'trial_end_date' => $dates['trial'], 'status' => 'approved',
                'paid_via' => 'paymentgateway_pix_automatico', 'payment_transaction_id' => $cobrancaId]);
            $nova->save();
        });
    }

    /**
     * Centavos que a cobrança desta assinatura cobrou. Mesma regra das duas origens da
     * cobrança `subscription_license`: `package_price` da assinatura e, se ele for zero,
     * o preço do pacote (EmitTrialExpiredCobrancasCommand); o confirm do
     * SubscriptionController usa `package->price`, que o `_add_subscription` acabou de
     * copiar para `package_price`. Arredondamento igual ao das duas: round(preço × 100).
     */
    public static function valorEsperadoCentavos(Subscription $subscription, Package $package): int
    {
        $centavos = (int) round(((float) $subscription->package_price) * 100);
        if ($centavos <= 0) {
            $centavos = (int) round(((float) $package->price) * 100);
        }

        return $centavos;
    }

    /**
     * Calcula dates do package — pattern BaseController::_get_package_dates
     * inlined (BaseController é instance method, listener é stateless).
     *
     * @return array{start: string, end: string, trial: \Carbon\Carbon}
     */
    private function calcPackageDates(int $businessId, Package $package, ?Carbon $inicio = null): array
    {
        $start = $inicio ?? Subscription::end_date($businessId);
        if (!$start instanceof Carbon) {
            $start = Carbon::parse($start);
        }

        $output = ['start' => $start->toDateString(), 'end' => '', 'trial' => null];

        if ($package->interval === 'days') {
            $output['end'] = (clone $start)->addDays((int) $package->interval_count)->toDateString();
        } elseif ($package->interval === 'months') {
            $output['end'] = (clone $start)->addMonths((int) $package->interval_count)->toDateString();
        } elseif ($package->interval === 'years') {
            $output['end'] = (clone $start)->addYears((int) $package->interval_count)->toDateString();
        }

        $output['trial'] = (clone $start)->addDays((int) ($package->trial_days ?? 0));

        return $output;
    }
}

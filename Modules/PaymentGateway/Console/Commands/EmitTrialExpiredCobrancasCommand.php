<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Console\Commands;

use App\Account;
use App\Business;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Jobs\CancelarCobrancasDaVendaJob;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\CobrancaDoTesteComContrato;
use Modules\Superadmin\Entities\Subscription;

/**
 * Cron diário — emite cobrança PIX Automático pra Subscriptions waiting com
 * trial expirado e sem cobrança ativa.
 *
 * ADR 0170 Onda 5.B SIMPLIFICADA — par do BusinessAutoSubscriptionObserver.
 * Fluxo end-to-end:
 *   1. Wagner cadastra Business → Observer cria Subscription waiting + trial
 *   2. Cron diário (este command) → trial expirado → emite cobrança
 *   3. Tenant autoriza mandato BCB → CobrancaPaga → Subscription approved
 *
 * Schedule (SuperadminServiceProvider em env=live):
 *   $schedule->command('paymentgateway:emit-trial-expired')->daily();
 *
 * Idempotência:
 *   - Cobrança usa idempotency_key 'onda5b-sub-{subscription_id}-{YYYY-MM}'
 *     (mensal — Subscription nasce 1x, mas se trial+cobrança+vencida+nova_cobrança
 *     ocorrer no mesmo mês, evita dupla emissão).
 *   - Skip Subscriptions que já têm cobrança em status emitida|paga este mês.
 *
 * Antes de emitir (US-RB-086): cancela no banco a cobrança do teste de quem já tem contrato de mensalidade. É a garantia
 * para o contrato que nasceu com o banco fora do ar e para o CNPJ corrigido depois; o caminho normal é o job do contrato.
 *
 * Multi-tenant Tier 0:
 *   - Cobranca.business_id = 1 (Wagner emite)
 *   - Subscription.business_id = <tenant> (cross-tenant withoutGlobalScopes)
 *   - Business resolução pra payer data: withoutGlobalScopes obrigatório
 */
class EmitTrialExpiredCobrancasCommand extends Command
{
    protected $signature = 'paymentgateway:emit-trial-expired
                            {--dry-run : Só lista candidatas, não emite}';

    protected $description = 'Emite cobrança PIX Automático pra Subscriptions waiting com trial expirado (Onda 5.B daily cron)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');

        if ($dryRun) {
            $this->warn('[dry-run] Nenhuma cobrança será emitida.');
        }

        $naoCancelou = $this->acertarQuemTemContrato($dryRun);

        // 1. Pré-condições Wagner biz=1 — canon Onda 5 (Wagner 2026-05-19):
        // resolve via payment_gateway_credentials.conta_bancaria_id (wizard step 3)
        // SUPERADMIN: cron diário sem sessão; resolve a credencial BCB de cobrança do operador (biz=1, Wagner) que emite as mensalidades SaaS.
        $credencial = PaymentGatewayCredential::query()
            ->withoutGlobalScopes()
            ->where('business_id', 1)
            ->where('gateway_key', 'bcb_pix')
            ->where('ativo', true)
            ->whereNotNull('conta_bancaria_id')
            ->orderByDesc('id')
            ->first();

        if (!$credencial) {
            $this->error('Sem credencial BCB ativa em biz=1 com Conta destino vinculada. Cadastre em /settings/payment-gateways e vincule Conta destino no step 3.');

            return self::FAILURE;
        }

        $account = Account::find($credencial->conta_bancaria_id);
        if (!$account) {
            $this->error('Account UltimatePOS não encontrada (credencial #' . $credencial->id . ').');

            return self::FAILURE;
        }

        // 2. Candidatas: Subscription waiting + trial expirado + sem cobrança ativa
        $today = now()->toDateString();
        $candidates = Subscription::query()
            ->where('status', 'waiting')
            ->whereNotNull('trial_end_date')
            ->whereDate('trial_end_date', '<=', $today)
            ->where('paid_via', 'paymentgateway_pix_automatico')
            ->orderBy('id')
            ->get();

        $this->line(sprintf('%d Subscription(s) waiting com trial expirado.', $candidates->count()));

        $emitted = 0;
        $skipped = 0;
        $failed = 0;

        foreach ($candidates as $subscription) {
            // SUPERADMIN: cron sem sessão; checa cobrança ativa da Subscription cross-tenant pela origem (cobrança vive em biz=1, Subscription pertence ao tenant alvo).
            $hasCobrancaAtiva = Cobranca::query()
                ->withoutGlobalScopes()
                ->where('origem_type', 'subscription_license')
                ->where('origem_id', $subscription->id)
                ->whereIn('status', ['emitida', 'paga'])
                ->whereYear('created_at', now()->year)
                ->whereMonth('created_at', now()->month)
                ->exists();

            if ($hasCobrancaAtiva) {
                $this->line(sprintf('  Sub #%d biz=%d: já tem cobrança ativa este mês — skip', $subscription->id, $subscription->business_id));
                $skipped++;
                continue;
            }

            // Empresa que já tem plano aprovado e valendo não está saindo de teste: a `waiting` é sobra
            // do cadastro. Cobrar aqui seria cobrar duas vezes o mesmo cliente.
            $planoValendo = Subscription::active_subscription($subscription->business_id);
            if ($planoValendo && $planoValendo->status === 'approved') {
                $this->line(sprintf('  Sub #%d biz=%d: já tem plano aprovado valendo — skip', $subscription->id, $subscription->business_id));
                $skipped++;
                continue;
            }

            // US-RB-086: cliente com contrato de mensalidade já é cobrado pela Recorrência. A `waiting` nasceu sozinha no
            // cadastro da empresa e cobrar por ela seria a segunda cobrança do mesmo mês.
            if (app(\Modules\Officeimpresso\Services\SituacaoPagamento::class)->temContrato((int) $subscription->business_id)) {
                $this->line(sprintf('  Sub #%d biz=%d: já paga a mensalidade por contrato — skip', $subscription->id, $subscription->business_id));
                $skipped++;
                continue;
            }

            if ($dryRun) {
                $this->line(sprintf('  Sub #%d biz=%d: WOULD emit cobrança PIX Automático', $subscription->id, $subscription->business_id));
                $emitted++;
                continue;
            }

            try {
                DB::transaction(function () use ($subscription, $account): void {
                    // SUPERADMIN: cross-tenant intencional — resolve o Business do tenant alvo (outro business_id) só pra montar o descritivo/payer da cobrança SaaS emitida por biz=1.
                    $tenant = Business::withoutGlobalScopes()->find($subscription->business_id);
                    if (!$tenant) {
                        throw new \RuntimeException('Business tenant #' . $subscription->business_id . ' não encontrado');
                    }

                    $package = $subscription->package;
                    $valorCentavos = (int) round(((float) $subscription->package_price) * 100);
                    if ($valorCentavos <= 0 && $package) {
                        $valorCentavos = (int) round(((float) $package->price) * 100);
                    }
                    if ($valorCentavos <= 0) {
                        throw new \RuntimeException('Valor cobrança = 0 (Subscription #' . $subscription->id . ')');
                    }

                    $input = new EmitirCobrancaInput(
                        businessId: 1,
                        contactId: 0,
                        valorCentavos: $valorCentavos,
                        vencimento: new \DateTimeImmutable('+7 days'),
                        descricao: 'Mensalidade SaaS — ' . ($package->name ?? 'Premium') . ' — ' . $tenant->name,
                        idempotencyKey: 'onda5b-sub-' . $subscription->id . '-' . now()->format('Y-m'),
                        origemType: 'subscription_license',
                        origemId: $subscription->id,
                        meta: ['target_business_id' => $subscription->business_id, 'auto_onboarding' => true],
                    );

                    $result = app(PaymentGatewayContract::class)
                        ->for($account)
                        ->emitirPixAutomatico($input);

                    $subscription->payment_transaction_id = (string) $result->cobrancaId;
                    $subscription->save();
                });

                $emitted++;
                $this->line(sprintf('  Sub #%d biz=%d: ✓ cobrança emitida', $subscription->id, $subscription->business_id));

                Log::info('[onda5b] trial expirado — cobrança PIX Automático emitida', [
                    'subscription_id' => $subscription->id,
                    'business_id'     => $subscription->business_id,
                ]);
            } catch (\Throwable $e) {
                $failed++;
                $this->error(sprintf('  Sub #%d biz=%d: FALHOU — %s', $subscription->id, $subscription->business_id, $e->getMessage()));
                Log::error('[onda5b] trial expirado — falha emitir cobrança', [
                    'subscription_id' => $subscription->id,
                    'business_id'     => $subscription->business_id,
                    'exception'       => $e->getMessage(),
                ]);
            }
        }

        $this->newLine();
        $this->info(sprintf(
            '✓ Resumo: %d candidatas · %s %d · skipped %d · failed %d',
            $candidates->count(),
            $dryRun ? 'WOULD emit' : 'emitted',
            $emitted,
            $skipped,
            $failed,
        ));

        return $failed + $naoCancelou > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** @return int quantas o banco não cancelou (amanhã tenta de novo) */
    private function acertarQuemTemContrato(bool $dryRun): int
    {
        $acerto = app(CobrancaDoTesteComContrato::class);
        if ($dryRun) {
            foreach ($acerto->pares()->where('do_teste', true)->whereIn('status', CancelarCobrancasDaVendaJob::ABERTAS) as $par) {
                $this->line(sprintf('  Cobrança #%d biz=%d: WOULD cancel, o cliente tem contrato', $par['cobranca'], $par['empresa']));
            }

            return 0;
        }
        $feito = $acerto->acertar();
        $this->line(sprintf('Cobranças do teste de quem tem contrato: %d cancelada(s), %d já paga(s), %d que o banco não cancelou.', count($feito['canceladas']), count($feito['pagas']), count($feito['falhas'])));

        return count($feito['falhas']);
    }
}

<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use App\Util\OtelHelper;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Plan;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Models\SubscriptionEvent;
use Modules\RecurringBilling\Support\CicloDaAssinatura;
use Throwable;

/**
 * US-RB-003 · Geração de faturas recorrentes (job diário).
 *
 * Pra cada Subscription ativa cujo `next_due_date <= today + leadDays`:
 *
 *   1. Idempotência — se já existe Invoice da mesma competência (YYYY-MM)
 *      pra essa subscription (status != canceled), não cria outra, mas avança
 *      next_due_date (senão a assinatura fica presa na mesma competência).
 *   2. Cria Invoice (status=open, vencimento=next_due_date, valor=plan.valor,
 *      conta_bancaria_id da subscription, numero_documento RB-{id}-{YYYY-MM}).
 *   3. Avança Subscription.next_due_date += ciclo (monthly/quarterly/semiannual/
 *      yearly) usando addMonth*NoOverflow (Carbon — preserva anchor dia 31 → fev).
 *   4. Logga SubscriptionEvent kind=event-charge pra timeline append-only.
 *
 * Tudo dentro de DB::transaction per-subscription pra atomicidade.
 *
 * Multi-tenant Tier 0 ([ADR 0093](../../../memory/decisions/0093-multi-tenant-isolation-tier-0.md)):
 *   - businessId 1º arg sempre (commands/jobs sem session())
 *   - Models usam HasBusinessScope trait → global scope automático
 *   - NUNCA withoutGlobalScopes
 *
 * Tests biz=1 ([ADR 0101](../../../memory/decisions/0101-tests-business-id-1-nunca-cliente.md)):
 *   biz=99 NUNCA vaza dados de biz=1 (Pest valida).
 *
 * @see Modules\RecurringBilling\Console\Commands\GenerateInvoicesCommand
 * @see memory/requisitos/RecurringBilling/SPEC.md (US-RB-003)
 */
class InvoiceGeneratorService
{
    /**
     * Gera faturas pendentes pra todas Subscriptions ativas do business.
     *
     * @param  int          $businessId  Multi-tenant Tier 0 obrigatório
     * @param  string|null  $date        YYYY-MM-DD pra simular "hoje" (default: hoje real)
     * @param  bool         $dryRun      true = não escreve nada, só conta
     * @param  int          $leadDays    Antecipação em dias (default 0 = só vencidas hoje ou antes)
     *
     * @return array{generated:int, skipped:int, errors:int, advanced:int}
     */
    /**
     * @param  list<int>|null  $somenteSubscriptions  restringe a estas assinaturas (o motor do Pix
     *                                                 Automático gera antecipado só as com mandato
     *                                                 aprovado); null = todas, o comportamento de sempre
     */
    public function run(int $businessId, ?string $date = null, bool $dryRun = false, int $leadDays = 0, ?array $somenteSubscriptions = null): array
    {
        return OtelHelper::spanBiz('rb.invoice.gerador.run', function () use ($businessId, $date, $dryRun, $leadDays, $somenteSubscriptions): array {
            return $this->runInternal($businessId, $date, $dryRun, $leadDays, $somenteSubscriptions);
        }, [
            'module'      => 'RecurringBilling',
            'op'          => 'invoice.gerador.run',
            'business_id' => $businessId,
            'dry_run'     => $dryRun,
            'lead_days'   => $leadDays,
        ]);
    }

    /**
     * @return array{generated:int, skipped:int, errors:int, advanced:int}
     */
    private function runInternal(int $businessId, ?string $date, bool $dryRun, int $leadDays, ?array $somenteSubscriptions = null): array
    {
        $today = $date !== null && $date !== '' ? Carbon::parse($date) : Carbon::today();
        $cutoff = $today->copy()->addDays(max(0, $leadDays))->toDateString();

        $candidates = Subscription::query()
            ->where('business_id', $businessId)
            ->where('status', 'active')
            ->whereDate('next_due_date', '<=', $cutoff)
            ->when($somenteSubscriptions !== null, fn ($q) => $q->whereIn('id', $somenteSubscriptions))
            ->with('plan')
            ->orderBy('id')
            ->get();

        $stats = ['generated' => 0, 'skipped' => 0, 'errors' => 0, 'advanced' => 0];

        foreach ($candidates as $sub) {
            try {
                $stats = $this->processarSubscription($sub, $businessId, $dryRun, $stats);
            } catch (Throwable $e) {
                $stats['errors']++;
                Log::channel('single')->error('rb:generate-invoices falhou pra subscription', [
                    'subscription_id' => $sub->id,
                    'business_id'     => $businessId,
                    'error'           => $e->getMessage(),
                ]);
            }
        }

        return $stats;
    }

    /**
     * @param  array{generated:int, skipped:int, errors:int, advanced:int}  $stats
     *
     * @return array{generated:int, skipped:int, errors:int, advanced:int}
     */
    private function processarSubscription(Subscription $sub, int $businessId, bool $dryRun, array $stats): array
    {
        /** @var Plan|null $plan */
        $plan = $sub->plan;
        if ($plan !== null) {
            $planId    = (int) $plan->getKey();
            $planValor = (float) $plan->getAttribute('valor');
            $planNome  = (string) $plan->getAttribute('name');
            $planCiclo = (string) $plan->getAttribute('ciclo');
            // O valor e o ciclo editados na assinatura vencem os do plano. Desligado por padrão: muda
            // quanto e quando se cobra. Quem muda sai em `rb:conferir-assinaturas`. Ligar é decisão [W].
            if ((bool) config('recurringbilling.fatura_usa_valor_da_assinatura', false)) {
                [$planValor, $planCiclo] = self::efetivo($sub);
            }
        } else {
            // UC-RBSUB-05 ([W] 2026-10-19, remédio "a"): assinatura com valor negociado não casa
            // com plano nenhum (o store() grava plan_id = null) e fatura pelo que ela própria
            // guarda — metadata.valor e metadata.ciclo, como o RecurringBillingController@store
            // grava. Sem esses dois, segue sendo erro: o gerador não inventa valor nem ciclo.
            $negociado = $this->valorNegociado($sub);
            if ($negociado === null) {
                $stats['errors']++;
                Log::channel('single')->error('rb:generate-invoices subscription sem plan e sem valor negociado', [
                    'subscription_id' => $sub->getKey(),
                    'plan_id'         => $sub->getAttribute('plan_id'),
                    'business_id'     => $businessId,
                ]);

                return $stats;
            }
            $planId    = null;
            [$planValor, $planCiclo] = $negociado;
            $planNome  = 'Valor negociado da assinatura';
        }

        $vencimento = Carbon::parse($sub->getAttribute('next_due_date'));
        $subId       = (int) $sub->getKey();

        // Idempotência — invoice mesma competência (YYYY-MM) já existe?
        $exists = Invoice::query()
            ->where('business_id', $businessId)
            ->where('subscription_id', $subId)
            ->whereYear('vencimento', $vencimento->year)
            ->whereMonth('vencimento', $vencimento->month)
            ->whereNotIn('status', ['canceled'])
            ->exists();

        $proximo = $this->avancarCiclo($vencimento, $planCiclo);

        if ($exists) {
            $stats['skipped']++;
            if ($dryRun) {
                return $stats;
            }

            // A competência já está faturada (fatura criada por outro caminho, ou um run
            // anterior que gravou a fatura e não chegou a mover a data). Sem avançar o
            // vencimento, a assinatura voltava a ser candidata todo dia e nunca mais
            // faturava. Avança só a data: não cria fatura, e a UNIQUE
            // (business_id, numero_documento) segue barrando duplicata.
            DB::transaction(function () use ($sub, $businessId, $subId, $vencimento, $proximo): void {
                // Condicional na data lida: se outro processo já moveu, não move de novo.
                $moveu = Subscription::query()
                    ->where('business_id', $businessId)
                    ->whereKey($subId)
                    ->whereDate('next_due_date', $vencimento->toDateString())
                    ->update(['next_due_date' => $proximo]);

                if ($moveu === 0) {
                    return;
                }

                SubscriptionEvent::create([
                    'business_id'     => $businessId,
                    'subscription_id' => $subId,
                    'kind'            => SubscriptionEvent::KIND_NOTE,
                    'by_actor'        => 'system:rb:generate-invoices',
                    'body'            => sprintf(
                        'Competência %s já tinha fatura — nenhuma fatura nova. Próximo ciclo: %s.',
                        $vencimento->format('m/Y'),
                        Carbon::parse($proximo)->format('d/m/Y'),
                    ),
                    'occurred_at'     => now(),
                ]);
                $sub->setAttribute('next_due_date', $proximo);
            });
            $stats['advanced']++;

            return $stats;
        }

        if ($dryRun) {
            $stats['generated']++;

            return $stats;
        }
        $numeroDocumento = sprintf('RB-%d-%s', $subId, $vencimento->format('Y-m'));

        // Decisão [W] 2026-12-18: cliente que retém IR e/ou PIS/COFINS/CSLL paga o líquido. A fatura
        // guarda o bruto; a retenção fica congelada aqui e é o que boleto/Pix/webhook descontam.
        // Configuração inválida lança e a assinatura conta como erro: não se inventa percentual.
        $retencao = app(RetencaoDaFatura::class)->calcular(
            $businessId,
            (array) ($sub->getAttribute('metadata') ?? []),
            Centavos::de(number_format($planValor, 2, '.', '')),
        );

        DB::transaction(function () use ($sub, $businessId, $subId, $planId, $planValor, $planNome, $planCiclo, $vencimento, $proximo, $numeroDocumento, $retencao): void {
            $fatura = Invoice::create([
                'business_id'       => $businessId,
                'subscription_id'   => $subId,
                'contact_id'        => $sub->getAttribute('contact_id'),
                'numero_documento'  => $numeroDocumento,
                'valor'             => $planValor,
                'status'            => 'open',
                'vencimento'        => $vencimento->toDateString(),
                'conta_bancaria_id' => $sub->getAttribute('conta_bancaria_id'),
                'metadata'          => [
                    'generated_by'  => 'rb:generate-invoices',
                    'generated_at'  => now()->toIso8601String(),
                    'plan_id'       => $planId,
                    'plan_name'     => $planNome,
                    'plan_ciclo'    => $planCiclo,
                    'valor_origem'  => $planId === null ? 'assinatura' : 'plano',
                    'us'            => 'US-RB-003',
                ] + ($retencao === null ? [] : ['retencao' => $retencao]),
            ]);

            // US-RB-058: a fatura vira título a receber no Financeiro, na mesma transação (flag
            // recurringbilling.titulo_no_financeiro; idempotente pela origem recurring:{fatura}).
            app(TituloDaFatura::class)->lancar($fatura, $planNome);

            $sub->update(['next_due_date' => $proximo]);

            SubscriptionEvent::create([
                'business_id'     => $businessId,
                'subscription_id' => $subId,
                'kind'            => SubscriptionEvent::KIND_CHARGE,
                'by_actor'        => 'system:rb:generate-invoices',
                'body'            => sprintf(
                    'Fatura %s gerada — vencimento %s — R$ %s. Próximo ciclo: %s.',
                    $numeroDocumento,
                    $vencimento->format('d/m/Y'),
                    number_format($planValor, 2, ',', '.'),
                    Carbon::parse($proximo)->format('d/m/Y'),
                ),
                'occurred_at'     => now(),
            ]);
        });

        $stats['generated']++;
        $stats['advanced']++;

        return $stats;
    }

    /**
     * Valor e ciclo da assinatura sem plano, lidos de metadata.valor / metadata.ciclo.
     *
     * O valor chega validado como `numeric` pelo StoreAssinaturaRequest (ponto decimal, nunca
     * vírgula), então não passa por parser pt-BR. Arredonda a 2 casas: é dinheiro.
     *
     * @return array{0: float, 1: string}|null [valor, ciclo do plano] ou null se faltar um dos dois
     */
    private function valorNegociado(Subscription $sub): ?array
    {
        $meta = (array) ($sub->getAttribute('metadata') ?? []);
        $valor = $meta['valor'] ?? null;
        $ciclo = self::CICLO_DA_ASSINATURA[(string) ($meta['ciclo'] ?? '')] ?? null;
        if (! is_numeric($valor) || (float) $valor <= 0 || $ciclo === null) {
            return null;
        }

        return [round((float) $valor, 2), $ciclo];
    }

    /**
     * O valor e o ciclo (nome do plano) que a tela mostra: o gravado na assinatura; sem ele, o do plano.
     *
     * @return array{0: float, 1: string}
     */
    public static function efetivo(Subscription $sub): array
    {
        $meta = (array) ($sub->getAttribute('metadata') ?? []);
        $valor = is_numeric($meta['valor'] ?? null) && (float) $meta['valor'] > 0
            ? (float) $meta['valor']
            : (float) ($sub->plan?->getAttribute('valor') ?? 0);

        return [round($valor, 2), CicloDaAssinatura::doPlano(CicloDaAssinatura::de($sub))
            ?? (string) ($sub->plan?->getAttribute('ciclo') ?? 'monthly')];
    }

    /** O ciclo da assinatura (StoreAssinaturaRequest) → o ciclo do plano (rb_plans.ciclo). */
    private const CICLO_DA_ASSINATURA = [
        'mensal'     => 'monthly',
        'trimestral' => 'quarterly',
        'semestral'  => 'semiannual',
        'anual'      => 'yearly',
    ];

    /**
     * Avança a data conforme o ciclo do plano. Carbon addMonthsNoOverflow
     * preserva o anchor dia 31 (jan 31 + 1 mês = fev 28, depois fev 28 + 1 = mar 28
     * — anchor "vira" 28, é o comportamento esperado pra cobrança recorrente real).
     *
     * Enum rb_plans.ciclo: monthly|quarterly|semiannual|yearly|custom
     */
    private function avancarCiclo(Carbon $base, string $ciclo): string
    {
        return match ($ciclo) {
            'monthly'    => $base->copy()->addMonthNoOverflow()->toDateString(),
            'quarterly'  => $base->copy()->addMonthsNoOverflow(3)->toDateString(),
            'semiannual' => $base->copy()->addMonthsNoOverflow(6)->toDateString(),
            'yearly'     => $base->copy()->addYearNoOverflow()->toDateString(),
            'custom'     => $base->copy()->addMonthNoOverflow()->toDateString(), // fallback monthly
            default      => $base->copy()->addMonthNoOverflow()->toDateString(),
        };
    }
}

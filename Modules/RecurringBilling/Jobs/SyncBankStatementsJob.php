<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Jobs;

use Carbon\Carbon;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\PaymentGateway\Services\Drivers\C6Driver;
use Modules\PaymentGateway\Services\Drivers\CoraDriver;
use Modules\PaymentGateway\Services\Drivers\SicrediApiDriver;
use Modules\RecurringBilling\Services\Banking\Drivers\C6StatementDriver;
use Modules\RecurringBilling\Services\Banking\Drivers\CoraStatementDriver;
use Modules\RecurringBilling\Services\Banking\Drivers\InterStatementDriver;
use Modules\RecurringBilling\Services\Banking\Drivers\SicrediStatementDriver;
use Modules\RecurringBilling\Services\Banking\InterBankingClient;
use Modules\RecurringBilling\Services\Banking\StatementPersister;

/**
 * Sincroniza extrato dos últimos `$diasRetro` dias pra cada conta com
 * credencial Inter, C6, Cora ou Sicredi ativa (C6 e Cora pela API de extrato, Sicredi pelos boletos
 * liquidados da API de Cobrança, desde 2026-12-15). Idempotente via UNIQUE em
 * `(conta_bancaria_id, idempotency_key)` — re-sync 2× não duplica.
 *
 * Roda diário 07:00 BRT (live) via `app/Console/Kernel.php`. Pode ser
 * disparado on-demand passando `$contaBancariaId` específica.
 *
 * @see US-RB-046
 */
class SyncBankStatementsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Gateways com API de extrato ligada a este sync. */
    private const GATEWAYS = ['inter', 'c6', 'cora', 'sicredi_api'];

    public int $tries = 3;
    public int $backoff = 120;

    public function __construct(
        private readonly ?int $contaBancariaId = null,
        private readonly int $diasRetro = 7,
    ) {}

    public function handle(): void
    {
        // SUPERADMIN: varredura de plataforma DELIBERADA (US-RB-046) — o cron das
        // 07:00 BRT sincroniza o extrato de TODA conta Inter ativa, de todos os
        // tenants, num processo só. Cada iteração usa a credencial da PRÓPRIA
        // conta e grava com o `business_id` dela (ver `syncConta`): não há
        // mistura de dado entre tenants.
        //
        // O bypass é declarado AQUI de propósito, em vez de herdado do
        // early-return de `BusinessScopeImpl` (que só não aplica o scope porque
        // não existe sessão em fila). Sem esta linha, "cross-tenant deliberado" é
        // indistinguível de "esqueceram de filtrar" — e a próxima mudança neste
        // job nasceria cross-tenant em silêncio. ADR 0093 + memory/proibicoes.md
        // §"Multi-tenant Tier 0". Escopo travado por
        // `SyncBankStatementsJobTest` ("multi-tenant: ...").
        $query = ContaBancaria::query()
            ->withoutGlobalScope(BusinessScopeImpl::class)
            // Credencial Inter, C6, Cora ou Sicredi ativa do PaymentGateway ligada à conta (onda 4, 2026-11-24).
            ->comCredencialGateway(self::GATEWAYS);

        if ($this->contaBancariaId) {
            $query->where('id', $this->contaBancariaId);
        }

        $from = now()->subDays($this->diasRetro)->startOfDay();
        $to   = now()->endOfDay();

        $query->each(function (ContaBancaria $conta) use ($from, $to) {
            try {
                $this->syncConta($conta, $from, $to);
            } catch (\Throwable $e) {
                Log::warning('SyncBankStatementsJob: erro conta', [
                    'conta_id'    => $conta->id,
                    'business_id' => $conta->business_id,
                    'error'       => $e->getMessage(),
                ]);
            }
        });
    }

    private function syncConta(ContaBancaria $conta, Carbon $from, Carbon $to): void
    {
        $credencial = $conta->credencialGateway(self::GATEWAYS);
        if ($credencial === null) {
            return;
        }
        // O sandbox/stage do C6, da Cora e do Sicredi devolve dado fictício: gravá-lo poria lançamentos de
        // teste na Conciliação da conta real. Só a credencial de produção alimenta o extrato.
        if (in_array($credencial->gateway_key, ['c6', 'cora', 'sicredi_api'], true) && $credencial->ambiente !== 'production') {
            return;
        }
        $driver = match ($credencial->gateway_key) {
            'c6'    => new C6StatementDriver(app(C6Driver::class), $credencial),
            'cora'  => new CoraStatementDriver(app(CoraDriver::class), $credencial),
            'sicredi_api' => new SicrediStatementDriver(app(SicrediApiDriver::class), $credencial),
            default => new InterStatementDriver(new InterBankingClient($credencial->config_json ?? [], $conta->business_id)),
        };

        $linhas = $driver->fetchStatement($from, $to);

        // Gravação comum a todos os drivers (Inter, OFX, próximos bancos) — US-FIN-084.
        (new StatementPersister())->gravar($conta, $linhas, 'api');
    }
}

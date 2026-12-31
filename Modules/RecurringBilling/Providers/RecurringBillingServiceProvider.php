<?php

namespace Modules\RecurringBilling\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

class RecurringBillingServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'RecurringBilling';

    protected string $moduleNameLower = 'recurringbilling';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->registerMensalidadePelaJana();
        $this->registerCommands();
        $this->registerCommandSchedules();
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->registerObservers();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));

        // US-RB-057: cobrança paga (origem_type=invoice) → fatura paga + InvoicePaid (desligado por config).
        \Illuminate\Support\Facades\Event::listen(
            \Modules\PaymentGateway\Events\CobrancaPaga::class,
            [\Modules\RecurringBilling\Listeners\MarcarFaturaPagaDaCobranca::class, 'handle'],
        );

        // US-FIN-103: o banco registrou o boleto de uma mensalidade que já foi recebida em dinheiro ou Pix → ele cai.
        \Illuminate\Support\Facades\Event::listen(
            \Modules\PaymentGateway\Events\CobrancaEmitida::class,
            [\Modules\RecurringBilling\Listeners\CancelarBoletoDeFaturaPaga::class, 'handle'],
        );

        // US-RB-011: fatura paga no cartão → token do cartão salvo na assinatura (desligado por config).
        \Illuminate\Support\Facades\Event::listen(
            \Modules\PaymentGateway\Events\CobrancaPaga::class,
            [\Modules\RecurringBilling\Listeners\SalvarCartaoDaCobrancaPaga::class, 'handle'],
        );

        // US-RB-020/021: o banco mudou o status da recorrência Pix Automático → o mandato acompanha.
        \Illuminate\Support\Facades\Event::listen(
            \Modules\PaymentGateway\Events\RecorrenciaPixAtualizada::class,
            [\Modules\RecurringBilling\Listeners\AtualizarMandatoDaAssinatura::class, 'handle'],
        );

        // US-RB-066: o título da fatura quitado à mão (dinheiro, Pix direto) → fatura paga + InvoicePaid;
        // o estorno da baixa reabre a fatura. A porta é pública do Financeiro.
        // US-RB-072: a fatura paga libera quem estava bloqueado e lança o encargo do atraso; a cancelada devolve o
        // crédito e o desconto que ela usou. Só age na empresa com a função ligada.
        \Illuminate\Support\Facades\Event::listen(
            \Modules\RecurringBilling\Events\InvoicePaid::class,
            [\Modules\RecurringBilling\Listeners\SeguirFaturaNoContrato::class, 'paga'],
        );
        \Illuminate\Support\Facades\Event::listen(
            \Modules\RecurringBilling\Events\FaturaCancelada::class,
            [\Modules\RecurringBilling\Listeners\SeguirFaturaNoContrato::class, 'cancelada'],
        );

        if (class_exists(\Modules\Financeiro\Events\TituloQuitacaoMudou::class)) {
            \Illuminate\Support\Facades\Event::listen(
                \Modules\Financeiro\Events\TituloQuitacaoMudou::class,
                [\Modules\RecurringBilling\Listeners\MarcarFaturaPagaDoTitulo::class, 'handle'],
            );
        }
    }

    /**
     * UC-JUNICA-83: a mensalidade pedida na conversa da Jana vira rascunho de assinatura, que abre no drawer
     * "Nova assinatura" ao lado. A Jana chega aqui pelo contrato do núcleo, nunca por `rb_*`.
     */
    protected function registerMensalidadePelaJana(): void
    {
        $this->app->bind(\App\Contracts\Jana\MensalidadeParaCriar::class, \Modules\RecurringBilling\Services\Jana\AssinaturaNovaDaJana::class);
        $this->app->tag([\Modules\RecurringBilling\Services\Jana\AssinaturaNovaDaJana::class], \App\Contracts\Jana\FichaAoLado::TAG);
    }

    /**
     * Observers — Onda 2 v9,75 cached fields denormalizados.
     *
     * SubscriptionCachedFieldsObserver mantém rb_subscriptions cached cols
     * (total_paid_cached / failed_count_cached / total_revenue_cached /
     * contact_phone_cached) em sincronia com rb_invoices state changes +
     * Contact updates.
     *
     * Backfill bulk: php artisan rb:backfill-cached-fields
     */
    protected function registerObservers(): void
    {
        $observer = new \Modules\RecurringBilling\Observers\SubscriptionCachedFieldsObserver();

        \Modules\RecurringBilling\Models\Invoice::saved(function ($invoice) use ($observer) {
            $observer->invoiceSaved($invoice);
        });

        \Modules\RecurringBilling\Models\Invoice::deleted(function ($invoice) use ($observer) {
            $observer->invoiceDeleted($invoice);
        });

        \Modules\RecurringBilling\Models\Subscription::saving(function ($sub) use ($observer) {
            $observer->subscriptionSaving($sub);
        });

        // US-RB-086: o contrato nasceu, voltou a valer ou trocou de cliente → a cobrança do fim do teste que já tinha saído
        // cai no banco. Só nas empresas que cobram a mensalidade do sistema: o contrato do cliente de um cliente não passa aqui.
        \Modules\RecurringBilling\Models\Subscription::saved(function ($sub) {
            if (($sub->wasRecentlyCreated || $sub->wasChanged(['status', 'contact_id'])) && $sub->status !== 'canceled'
                && in_array((int) $sub->business_id, \Modules\Officeimpresso\Services\SituacaoPagamento::quemCobra(), true)) {
                \Modules\PaymentGateway\Jobs\CancelarCobrancaDoTesteJob::dispatch((int) $sub->business_id, (int) $sub->contact_id)->afterCommit();
            }
        });
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);

        $this->registerInterPixServices();
        $this->registerRepositories();
        $this->registerPolicies();
        $this->registerContratosDoNucleo();
    }

    /**
     * As mensalidades para a Jana (ficha `mensalidades`) e para o motor da Forja (sinais
     * `mensalidade_paga_sem_nota` e `mensalidade_sem_boleto`), pelos contratos do núcleo: nenhum dos dois lê `rb_*`.
     */
    protected function registerContratosDoNucleo(): void
    {
        $this->app->tag([\Modules\RecurringBilling\Services\Jana\MensalidadesAoLado::class], \App\Contracts\Jana\FichaAoLado::TAG);
        $this->app->tag([
            \Modules\RecurringBilling\Services\Motor\MensalidadePagaSemNotaSinal::class,
            \Modules\RecurringBilling\Services\Motor\MensalidadeSemBoletoSinal::class,
        ], \App\Contracts\Motor\SinaisDoModulo::TAG);
    }

    /**
     * Policies — Onda 3 v9,75 autorização granular Subscription.
     */
    protected function registerPolicies(): void
    {
        \Illuminate\Support\Facades\Gate::policy(
            \Modules\RecurringBilling\Models\Subscription::class,
            \Modules\RecurringBilling\Policies\SubscriptionPolicy::class
        );
    }

    /**
     * Wave 18 D4 saturação RecurringBilling (69→95) — Repositories como singleton.
     *
     * SoC brutal (Constituição v2 §5): Controllers/Services injetam via type-hint
     * em vez de chamar Model::where() inline. Singleton porque Repositories
     * são stateless (sem estado mutável entre requests).
     *
     * @see Modules\RecurringBilling\Repositories\SubscriptionRepository
     * @see Modules\RecurringBilling\Repositories\InvoiceRepository
     */
    protected function registerRepositories(): void
    {
        $this->app->singleton(\Modules\RecurringBilling\Repositories\SubscriptionRepository::class);
        $this->app->singleton(\Modules\RecurringBilling\Repositories\InvoiceRepository::class);

        // Wave 18 RETRY D4 saturação granular — Services extraídos de Controllers/inline
        $this->app->singleton(\Modules\RecurringBilling\Services\AssinaturaService::class);
        // BoletoCredentialResolver e a interface dele saíram em 2026-11-24 (onda 5b): a
        // credencial de gateway é a do PaymentGateway (ContaBancaria::credencialGateway,
        // CobrancaNoGateway::credencial).
    }

    /**
     * Registra services Inter PJ PIX cobrança imediata (US-RB-050) + webhook
     * receiver (US-RB-051). Singleton — InterPixCobrancaService partilha cliente
     * HTTP mTLS + token cache OAuth entre chamadas do mesmo request.
     *
     * Implementação física do service vem em PRs paralelos (M1+M2). Wiring aqui
     * registra o binding pra Laravel resolver via container. Multi-tenant Tier 0
     * IRREVOGÁVEL (ADR 0093): credenciais lidas SEMPRE de `payment_gateway_credentials`
     * (até 2026-11-24, `rb_boleto_credentials`) por `business_id`, NUNCA de `config('services.inter')`. Config aqui é só
     * shared infra (api_base_url, paths default).
     */
    protected function registerInterPixServices(): void
    {
        $serviceClass = 'Modules\\RecurringBilling\\Services\\Inter\\InterPixCobrancaService';

        if (class_exists($serviceClass)) {
            $this->app->singleton($serviceClass);
        }
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                \Modules\RecurringBilling\Console\Commands\SyncBankBalancesCommand::class,
                \Modules\RecurringBilling\Console\Commands\RecurringHealthCommand::class,
                \Modules\RecurringBilling\Console\Commands\BackfillCachedFieldsCommand::class,
                \Modules\RecurringBilling\Console\Commands\GenerateInvoicesCommand::class,
                \Modules\RecurringBilling\Console\Commands\BackfillGatewayCommand::class,
                // US-RB-021 — cobrança automática por Pix Automático BCB (default desligado).
                \Modules\RecurringBilling\Console\Commands\CobrarPixAutomaticoCommand::class,
                // Empresa de cobrança com o mesmo CNPJ da origem ([W] 2026-12-20).
                \Modules\RecurringBilling\Console\Commands\CriarEmpresaDeCobrancaCommand::class,
                \Modules\RecurringBilling\Console\Commands\ConfigurarNfseCobrancaCommand::class,
                \Modules\RecurringBilling\Console\Commands\LancarAssinaturasLegadoCommand::class,
                \Modules\RecurringBilling\Console\Commands\EmitirBoletosDaFaturaCommand::class,
                \Modules\RecurringBilling\Console\Commands\ConferirAssinaturasCommand::class,
                // US-RB-072 — o contrato da mensalidade.
                \Modules\RecurringBilling\Console\Commands\FuncoesCommand::class,
                \Modules\RecurringBilling\Console\Commands\RegrasNovasCommand::class,
                \Modules\RecurringBilling\Console\Commands\ContratosDoDiaCommand::class,
                \Modules\RecurringBilling\Console\Commands\AtualizarIndicesCommand::class,
            ]);
        }
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            $schedule = $this->app->make(\Illuminate\Console\Scheduling\Schedule::class);

            // US-RB-003 — Gera rb_invoices das rb_subscriptions ativas com next_due_date <= hoje.
            // Sem este schedule, assinaturas ficam "paradas" — vencimento nunca avança automaticamente
            // e nenhuma fatura nova aparece pra cobrar.
            $schedule->command('rb:generate-invoices')
                ->dailyAt('03:00')
                ->timezone('America/Sao_Paulo')
                ->withoutOverlapping()
                ->environments(['live'])
                ->onFailure(function () {
                    \Illuminate\Support\Facades\Log::channel('single')->error(
                        'Schedule rb:generate-invoices FALHOU — assinaturas ativas não geraram fatura no ciclo. Verificar logs + rodar manual.'
                    );
                });

            // US-RB-079 — IPCA e IGP-M do Banco Central, todo dia 12 (o índice do mês sai até lá). Só se alguma empresa usa o reajuste.
            $schedule->command('rb:indices')
                ->monthlyOn(12, '04:10')
                ->timezone('America/Sao_Paulo')
                ->when(fn () => app(\Modules\RecurringBilling\Services\FuncoesDaMensalidade::class)->empresasCom('reajuste') !== [])
                ->withoutOverlapping()
                ->environments(['live']);

            // US-RB-072 — antes de gerar a fatura: teste que acabou, renovação, fim marcado, acordo, bloqueio e foto do
            // mês. Só passa pelas empresas com alguma função do contrato ligada.
            $schedule->command('rb:contratos-do-dia')
                ->dailyAt('02:30')
                ->timezone('America/Sao_Paulo')
                ->withoutOverlapping()
                ->environments(['live'])
                ->onFailure(function () {
                    \Illuminate\Support\Facades\Log::channel('single')->error('Schedule rb:contratos-do-dia FALHOU — renovação, teste grátis e bloqueio por atraso não rodaram hoje.');
                });

            // US-RECURRINGBILLING-003 — boleto da mensalidade a tempo do lembrete das 09:00. Desligado: só
            // emite nas empresas listadas em fiscal.boleto_fatura_recorrente_business_ids.
            $schedule->command('rb:emitir-boletos')
                ->dailyAt('05:00')
                ->timezone('America/Sao_Paulo')
                ->when(fn () => (bool) config('recurringbilling.boleto_da_fatura', false)
                    && config('fiscal.boleto_fatura_recorrente_business_ids', []) !== [])
                ->withoutOverlapping()
                ->environments(['live'])
                ->onFailure(function () {
                    \Illuminate\Support\Facades\Log::channel('single')->error(
                        'Schedule rb:emitir-boletos FALHOU — mensalidade pode estar sem boleto antes do lembrete das 09:00. Ver o log da rotina.'
                    );
                });

            // US-RB-021 — Pix Automático BCB (decisão [W] 2026-10-26): cobra as faturas das assinaturas
            // com recorrência aprovada na janela de 10 a 2 dias. Só roda com a flag ligada.
            $schedule->command('rb:cobrar-pix-automatico')
                ->dailyAt('06:00')
                ->timezone('America/Sao_Paulo')
                ->when(fn () => \Modules\RecurringBilling\Services\CobradorPixAutomatico::ligadoEmAlguma())
                ->withoutOverlapping()
                ->environments(['live']);
        });
    }

    /**
     * Register translations.
     */
    public function registerTranslations(): void
    {
        $langPath = resource_path('lang/modules/'.$this->moduleNameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->moduleNameLower);
            $this->loadJsonTranslationsFrom($langPath);
        } else {
            $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), $this->moduleNameLower);
            $this->loadJsonTranslationsFrom(module_path($this->moduleName, 'Resources/lang'));
        }
    }

    /**
     * Register config.
     */
    protected function registerConfig(): void
    {
        $this->publishes([module_path($this->moduleName, 'Config/config.php') => config_path($this->moduleNameLower.'.php')], 'config');
        $this->mergeConfigFrom(module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower);
    }

    /**
     * Register views.
     */
    public function registerViews(): void
    {
        $viewPath = resource_path('views/modules/'.$this->moduleNameLower);
        $sourcePath = module_path($this->moduleName, 'Resources/views');

        $this->publishes([$sourcePath => $viewPath], ['views', $this->moduleNameLower.'-module-views']);

        $this->loadViewsFrom(array_merge($this->getPublishableViewPaths(), [$sourcePath]), $this->moduleNameLower);

        $componentNamespace = str_replace('/', '\\', config('modules.namespace').'\\'.$this->moduleName.'\\'.config('modules.paths.generator.component-class.path'));
        Blade::componentNamespace($componentNamespace, $this->moduleNameLower);
    }

    /**
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (config('view.paths') as $path) {
            if (is_dir($path.'/modules/'.$this->moduleNameLower)) {
                $paths[] = $path.'/modules/'.$this->moduleNameLower;
            }
        }

        return $paths;
    }
}

<?php

namespace Modules\Superadmin\Providers;

use App\Business;
use App\System;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Factory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Events\CobrancaVencida;
use Modules\Superadmin\Console\SubscriptionExpiryAlert;
use Modules\Superadmin\Console\SuperadminHealthCommand;
use Modules\Superadmin\Entities\SuperadminFrontendPage;
use Modules\Superadmin\Listeners\OnCobrancaPagaUpdateSubscription;
use Modules\Superadmin\Listeners\OnCobrancaVencidaBloqueaSubscription;
use Modules\Superadmin\Notifications\SuperadminCommunicator;
use Modules\Superadmin\Observers\BusinessAutoSubscriptionObserver;

class SuperadminServiceProvider extends ServiceProvider
{
    /**
     * Guard contra duplicação do listener — nWidart pode rodar boot() 2x.
     * Pattern documentado em memory/reference/project-officeimpresso-modulo.md.
     */
    private static ?\WeakMap $paymentgatewayListenersRegisteredOn = null;

    /**
     * Guard contra duplicação do Business observer (mesmo motivo nWidart).
     */
    private static bool $businessObserverRegistered = false;

    /**
     * Guard contra duplicação do agendamento (mesmo motivo nWidart).
     *
     * Faltava: o arquivo já guardava listener e observer contra o boot() duplo, mas
     * não o schedule — e era ele que estava duplicado em prod (2026-09-09).
     */
    private static bool $scheduleRegistered = false;

    /**
     * Boot the application events.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerTranslations();
        $this->registerConfig();
        \Modules\Superadmin\Services\LicencaDaEmpresa::marcarAsNovas();
        $this->registerViews();
        $this->registerFactories();
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        $this->registerScheduleCommands();
        $this->registerPaymentGatewayListeners();
        $this->registerBusinessAutoSubscriptionObserver();

        // Wave 23 D9.c — registra o health-check command (espelha ConnectorServiceProvider).
        // Sem este registro o comando superadmin:health nunca aparece em Artisan::all().
        //
        // 2026-09-09 — SubscriptionExpiryAlert entrou aqui pelo MESMO motivo, 10 meses
        // depois. Ele já era agendado por `registerScheduleCommands()` logo abaixo, mas
        // nunca esteve neste array: em prod o cron das 00:00 morria em
        // CommandNotFoundException — 410 linhas no laravel.log, e o alerta de expiração
        // de assinatura nunca saiu. O registro do `superadmin:health` foi feito sem medir
        // o irmão que tinha o mesmo defeito no mesmo arquivo.
        $this->commands([
            SuperadminHealthCommand::class,
            SubscriptionExpiryAlert::class,
            \Modules\Superadmin\Console\AssinaturasEmDobroCommand::class,
        ]);

        view::composer('superadmin::layouts.partials.active_subscription', function ($view) {
            $business_id = session()->get('user.business_id');
            $module_util = new \App\Utils\ModuleUtil();
            $is_installed = $module_util->isSuperadminInstalled();
            if ($is_installed) {
                $__subscription = \Modules\Superadmin\Services\LicencaDaEmpresa::vigente($business_id);
            } else {
                $__subscription = null;
            }

            $view->with(compact('__subscription'));
        });

        view::composer(['layouts.partials.home_header'], function ($view) {
            $frontend_pages = SuperadminFrontendPage::where('is_shown', 1)
                                                ->orderBy('menu_order', 'asc')
                                                ->get();
            $view->with(compact('frontend_pages'));
        });

        //Set superadmin currency
        view::composer(['superadmin::layouts.partials.currency'], function ($view) {
            $__system_currency = System::getCurrency();
            $view->with(compact('__system_currency'));
        });

        // 2026-09-09 — havia um segundo `$this->registerScheduleCommands()` AQUI, além do
        // que abre o boot() junto dos outros register*. Como o método agenda de dentro de
        // `$this->app->booted()`, chamá-lo 2× criava 2 Events por comando: em prod o
        // `schedule:list` mostrava `pos:sendSubscriptionExpiryAlert` e
        // `paymentgateway:emit-trial-expired` DUPLICADOS, cada um rodando 2× por dia.
        // Sem dano de dinheiro medido no dia (o emit tem guarda de idempotência por
        // origem+mês, e a tabela `cobrancas` tinha 0 linhas de `subscription_license`),
        // mas é execução dobrada de um comando que emite cobrança — não fica.
    }

    public function registerScheduleCommands()
    {
        if (self::$scheduleRegistered) {
            return;
        }
        self::$scheduleRegistered = true;

        $env = config('app.env');
        //schedule command for sending subscription expiry alert
        if ($env === 'live') {
            $this->app->booted(function () {
                $this->agendar($this->app->make(Schedule::class));
            });
        }
    }

    /**
     * Os crons do Superadmin. Só é chamado em `live` (o gate de ambiente fica em
     * `registerScheduleCommands()`); separado em método para o teste exercitar o
     * agendamento real sem depender do ambiente — o gate de `live` é medido em produção
     * por `php artisan schedule:list`.
     */
    public function agendar(Schedule $schedule): void
    {
        $schedule->command('pos:sendSubscriptionExpiryAlert')->daily();
        // ADR 0170 Onda 5.B — emite cobrança PIX Automático pra Subscriptions
        // waiting com trial expirado (auto-onboarding).
        $schedule->command('paymentgateway:emit-trial-expired')->dailyAt('08:00');

        // Worker da fila `superadmin-mail`: drena as 7 notificações do Superadmin
        // (Comunicador, boas-vindas, nova assinatura, troca de senha, alerta de
        // expiração...), que saíram do request HTTP em 2026-11-16 (lote L4).
        //
        // POR QUE FILA PRÓPRIA, e não `default`: quem drena `default` em produção é
        // o worker de backlog do app/Console/Kernel.php, atrás de
        // `queue.backlog_worker_enabled` (default false). E-mail mandado pra `default`
        // ficaria parado na tabela `jobs`, em silêncio — mesmo motivo de `backups`,
        // `attendance-import` e `sales-import`. Não gated: a fila só recebe e-mail
        // recém-disparado por ação humana ou pelo cron do alerta de expiração.
        //
        // --tries=3: a fila tem um job por destinatário, então o retry de uma falha
        // de SMTP reenvia só para quem falhou. Hostinger é shared hosting sem
        // supervisor — cron everyMinute + --max-time=55 é o padrão dos outros workers.
        $schedule->command('queue:work database --queue='.SuperadminCommunicator::FILA.' --max-time=55 --tries=3')
            ->everyMinute()
            ->withoutOverlapping(1)
            ->runInBackground()
            ->onFailure(function () {
                \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule queue:work superadmin-mail FALHOU — e-mails do Superadmin podem ficar parados na jobs table'
                );
            });

        // Health-check do módulo (Wave 23 D9.c). Registrado desde a Wave 23 e nunca
        // agendado: em 2026-11-16 o `schedule:list` de produção (HEAD fd6cbaa2c4) não
        // o listava, embora o docblock dissesse "roda 06:20". O comando só LÊ (4
        // consultas + log ALERT com --notify), então é medidor e pode rodar sozinho.
        // 06:20 BRT, logo depois do connector:health das 06:15 — mesmo formato.
        $schedule->command('superadmin:health --notify')
            ->dailyAt('06:20')
            ->timezone('America/Sao_Paulo')
            ->name('superadmin:health daily')
            ->withoutOverlapping(10);
    }

    /**
     * ADR 0170 Onda 5.B SIMPLIFICADA — Business::created → Subscription waiting
     * automática. Cobre UI Superadmin + API Delphi simultaneamente.
     */
    protected function registerBusinessAutoSubscriptionObserver(): void
    {
        if (self::$businessObserverRegistered) {
            return;
        }

        Business::observe(BusinessAutoSubscriptionObserver::class);
        self::$businessObserverRegistered = true;
    }

    /**
     * ADR 0170 Onda 5 SIMPLIFICADA — escuta eventos canônicos do PaymentGateway
     * pra renovar/bloquear Superadmin::Subscription do tenant. Cross-tenant
     * intencional Wagner-only (pattern Subscription.php:30).
     *
     * Guard `$paymentgatewayListenersRegisteredOn` evita registro duplicado em
     * boot() chamado 2x (pegadinha nWidart catalogada). É por dispatcher, não
     * global: mesmo motivo e mesmo desenho do FinanceiroServiceProvider (lá
     * está explicado por que WeakMap e não spl_object_id).
     */
    protected function registerPaymentGatewayListeners(): void
    {
        $events = $this->app['events'];
        self::$paymentgatewayListenersRegisteredOn ??= new \WeakMap();
        if (isset(self::$paymentgatewayListenersRegisteredOn[$events])) {
            return;
        }

        $events->listen(CobrancaPaga::class, [OnCobrancaPagaUpdateSubscription::class, 'handle']);
        $events->listen(CobrancaVencida::class, [OnCobrancaVencidaBloqueaSubscription::class, 'handle']);

        self::$paymentgatewayListenersRegisteredOn[$events] = true;
    }

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->bind(\App\Contracts\Acesso\PlanoDaEmpresa::class, \Modules\Superadmin\Services\PlanoDaEmpresa::class);
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            __DIR__.'/../Config/config.php' => config_path('superadmin.php'),
        ], 'config');
        $this->mergeConfigFrom(
            __DIR__.'/../Config/config.php', 'superadmin'
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/superadmin');

        $sourcePath = __DIR__.'/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath,
        ], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path.'/modules/superadmin';
        }, config('view.paths')), [$sourcePath]), 'superadmin');
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/superadmin');

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, 'superadmin');
        } else {
            $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'superadmin');
        }
    }

    /**
     * Register an additional directory of factories.
     *
     * @return void
     */
    public function registerFactories()
    {
        if (! app()->environment('production') && $this->app->runningInConsole()) {
            app(Factory::class)->load(__DIR__.'/../Database/factories');
        }
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array
     */
    public function provides()
    {
        return [];
    }
}

<?php

namespace Modules\Woocommerce\Providers;

use Illuminate\Database\Eloquent\Factory;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\View;
use App\Business;
use App\Utils\ModuleUtil;
use Illuminate\Console\Scheduling\Schedule;

class WoocommerceServiceProvider extends ServiceProvider
{
    /**
     * Boot the application events.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->registerFactories();
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        $this->registerScheduleCommands();

        // US-WOO-007: estoque mudou no ERP → agenda o envio para a loja (o decrement da baixa de
        // venda dispara `updated`, não `saved`). Falha aqui nunca derruba venda/compra/ajuste.
        \App\VariationLocationDetails::created([\Modules\Woocommerce\Listeners\EstoqueMudouParaWoo::class, 'aoSalvar']);
        \App\VariationLocationDetails::updated([\Modules\Woocommerce\Listeners\EstoqueMudouParaWoo::class, 'aoSalvar']);
        // UC-VLOJ-435: reserva feita ou solta muda o que a loja virtual pode vender.
        \Illuminate\Support\Facades\Event::listen(\App\Events\SaldoLivreMudou::class, [\Modules\Woocommerce\Listeners\EstoqueMudouParaWoo::class, 'aoReservar']);

        //TODO: Need to be removed.
        view::composer('woocommerce::layouts.partials.sidebar', function ($view) {
            $module_util = new ModuleUtil();

            if (auth()->user()->can('superadmin')) {
                $__is_woo_enabled = $module_util->isModuleInstalled('Woocommerce');
            } else {
                $business_id = session()->get('user.business_id');
                $__is_woo_enabled = (bool) $module_util->hasThePermissionInSubscription($business_id, 'woocommerce_module', 'superadmin_package');
            }

            $view->with(compact('__is_woo_enabled'));
        });

        // 2026-09-09 — havia um segundo `$this->registerScheduleCommands()` AQUI, além do
        // que abre o boot(). Ver o comentário do método: em prod isso agendava cada sync
        // 2×, e a guarda estática agora cobre também o boot() duplo do nWidart.
    }

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->app->register(RouteServiceProvider::class);
        $this->registerCommands();
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('woocommerce.php'),
        ], 'config');
        $this->mergeConfigFrom(
            __DIR__ . '/../Config/config.php',
            'woocommerce'
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/woocommerce');

        $sourcePath = __DIR__ . '/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath,
        ], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path . '/modules/woocommerce';
        }, config('view.paths')), [$sourcePath]), 'woocommerce');
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/woocommerce');

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, 'woocommerce');
        } else {
            $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'woocommerce');
        }
    }

    /**
     * Register an additional directory of factories.
     *
     * @return void
     */
    public function registerFactories()
    {
        if (!app()->environment('production') && $this->app->runningInConsole()) {
            app(Factory::class)->load(__DIR__ . '/../Database/factories');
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

    /**
     * Register commands.
     *
     * @return void
     */
    protected function registerCommands()
    {
        $this->commands([
            \Modules\Woocommerce\Console\WooCommerceSyncOrder::class,
            \Modules\Woocommerce\Console\WoocommerceSyncProducts::class,
            // Wave 18 D9 — health check (DI/schema/creds/last-sync)
            \Modules\Woocommerce\Console\Commands\WoocommerceHealthCommand::class,
            \Modules\Woocommerce\Console\Commands\WoocommerceSyncAutomaticoCommand::class,
        ]);
    }

    /**
     * Guard contra duplicação do agendamento — nWidart pode rodar boot() 2x.
     * Mesmo pattern que o SuperadminServiceProvider já usa pra listener e observer.
     */
    private static bool $scheduleRegistered = false;

    /**
     * Agenda o sync WooCommerce por business com auto-sync ligado.
     *
     * ⚠️ IDEMPOTENTE POR CONTRATO (2026-09-09). Medido em prod (SHA a0db7b0177): o
     * `schedule:list` mostrava `pos:WoocommerceSyncProducts` e `pos:WooCommerceSyncOrder`
     * DUPLICADOS para os business 1, 41 e 43 — 6 pares — porque o boot() chamava este
     * método 2×. Cada sync rodava 4×/dia em vez das 2 que o `twiceDaily(1, 13)` declara.
     * Além do agendamento, a duplicação repetia a query `Business::whereNotNull(...)`.
     *
     * A chamada extra foi removida do boot(); a guarda abaixo cobre o caso em que o
     * próprio nWidart boota o provider 2× — cenário que o Superadmin já documentava e
     * guardava para outros registros, mas que ninguém tinha aplicado ao schedule.
     */
    public function registerScheduleCommands()
    {
        if (self::$scheduleRegistered) {
            return;
        }
        self::$scheduleRegistered = true;

        if (config('app.env') !== 'live') {
            return;
        }

        // Lote 2.3 da auditoria 2026-12-22: a consulta das empresas só roda no comando do
        // scheduler (schedule:run, schedule:list...). Antes ia no boot() de todo request web.
        // Não basta esperar o Schedule ser resolvido: em `live` os providers do Crm e do
        // Superadmin já o resolvem no boot de todo request (medido no CT 100 em 2026-12-28).
        if (! self::noScheduler($this->app->runningInConsole(), $_SERVER['argv'] ?? [])) {
            return;
        }
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $this->agendar($schedule);
        });
    }

    /**
     * O processo é o do scheduler: console e o comando é `schedule:*` (artisan schedule:run do cron,
     * schedule:list, schedule:work, schedule:test).
     *
     * @param  array<int, string>  $argv
     */
    public static function noScheduler(bool $console, array $argv): bool
    {
        return $console && str_starts_with((string) ($argv[1] ?? ''), 'schedule:');
    }

    /**
     * Os crons do Woocommerce, por empresa com sync automático ligado. Só é chamado em `live`
     * (o gate fica em registerScheduleCommands()); separado para o teste exercitar o agendamento.
     *
     * withoutOverlapping com validade curta, como os crons do app/Console/Kernel.php: o sync de
     * uma loja lenta não começa de novo em cima do anterior, e um processo morto não trava o
     * próximo por 24 h (o padrão do Laravel). Sem onOneServer: um único host roda o schedule:run.
     */
    public function agendar(Schedule $schedule): void
    {
        if (! app(ModuleUtil::class)->isModuleInstalled(config('woocommerce.name'))) {
            return;
        }

        $businesses = Business::whereNotNull('woocommerce_api_settings')->get(['id', 'woocommerce_api_settings']);

        foreach ($businesses as $business) {
            $api_settings = json_decode($business->woocommerce_api_settings);
            if (empty($api_settings->enable_auto_sync)) {
                continue;
            }
            $id = (int) $business->id;

            $schedule->command('pos:WoocommerceSyncProducts '.$id)->twiceDaily(1, 13)
                ->withoutOverlapping(120)
                ->onFailure(fn () => \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule pos:WoocommerceSyncProducts FALHOU', ['business_id' => $id]));
            $schedule->command('pos:WooCommerceSyncOrder '.$id)->twiceDaily(1, 13)
                ->withoutOverlapping(120)
                ->onFailure(fn () => \Illuminate\Support\Facades\Log::channel('single')->error(
                    'Schedule pos:WooCommerceSyncOrder FALHOU', ['business_id' => $id]));
            // Saúde da integração uma vez por dia, depois do sync das 01:00. O próprio comando grava
            // o resultado no log ([woocommerce.health]); sai 1 quando degradado e cai no onFailure.
            $schedule->command('woocommerce:health --business-id='.$id)
                ->dailyAt('06:45')
                ->timezone('America/Sao_Paulo')
                ->withoutOverlapping(30)
                ->onFailure(fn () => \Illuminate\Support\Facades\Log::channel('single')->warning(
                    'Schedule woocommerce:health com degradação — rodar `php artisan woocommerce:health --business-id='.$id.' --detail`',
                    ['business_id' => $id]));
        }
    }
}

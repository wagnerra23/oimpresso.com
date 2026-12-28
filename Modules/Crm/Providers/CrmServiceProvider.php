<?php

namespace Modules\Crm\Providers;

use Illuminate\Database\Eloquent\Factory;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Routing\Router;
use Modules\Crm\Entities\Campaign;
use Modules\Crm\Entities\Proposal;
use Modules\Crm\Policies\CampaignPolicy;
use Modules\Crm\Policies\ProposalPolicy;

class CrmServiceProvider extends ServiceProvider
{
    /**
     * The filters base class name.
     *
     * @var array
     */
    protected $middleware = [
        'Crm' => [
            'ContactSidebarMenu' => 'ContactSidebarMenu',
            'CheckContactLogin' => 'CheckContactLogin'
        ],
    ];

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
        $this->registerPolicies();

        $this->registerMiddleware($this->app['router']);

        View::composer(
            ['crm::layouts.nav'],
            function ($view) {
                $commonUtil = new Util();
                $is_admin = $commonUtil->is_admin(auth()->user(), auth()->user()->business_id);
                $view->with('__is_admin', $is_admin);
            }
        );
    }

    /**
     * Register the filters.
     *
     * @param  Router $router
     * @return void
     */
    public function registerMiddleware(Router $router)
    {
        foreach ($this->middleware as $module => $middlewares) {
            foreach ($middlewares as $name => $middleware) {
                $class = "Modules\\{$module}\\Http\\Middleware\\{$middleware}";

                $router->aliasMiddleware($name, $class);
            }
        }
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
        $this->registerContracts();
    }

    /**
     * Wave 23 D2 — bind contracts pra reuso cross-module.
     *
     * `CrmLeadRepositoryInterface` permite que Sells/Manufacturing/Jana resolvam
     * Lead via DI sem acoplamento concreto. Multi-tenant Tier 0 IRREVOGÁVEL.
     */
    protected function registerContracts(): void
    {
        $this->app->bind(
            \Modules\Crm\Contracts\CrmLeadRepositoryInterface::class,
            \Modules\Crm\Repositories\CrmLeadRepository::class,
        );

        // Implementa o contrato do núcleo da busca de CEP do app das lojas (sobrepõe o vazio).
        $this->app->bind(\App\Contracts\Enderecos\BuscaCep::class, \Modules\Crm\Services\BuscaCepDoApp::class);

        // US-FIN-071 · UC-FLX-29: a régua de cobrança do Financeiro cria a tarefa do vendedor por aqui.
        $this->app->bind(\App\Contracts\Crm\AgendaDeTarefas::class, \Modules\Crm\Services\AgendaDeTarefasDoCrm::class);

        // US-CRM-096: o contato do site do oimpresso entra no funil (desligado sem a chave do formulário).
        $this->app->bind(\App\Contracts\Crm\RecebeContatoDoSite::class, \Modules\Crm\Services\ContatoDoSiteNoFunil::class);

        // US-CRM-098: segmentação RFM para a campanha e a régua do WhatsApp.
        $this->app->bind(\App\Contracts\Crm\SegmentacaoRfm::class, \Modules\Crm\Services\Fidelidade\SegmentacaoRfmDoCrm::class);

        // Onda D do gerente (US-FORJA-014): o CRM conta ao motor da Forja os negócios parados no funil.
        $this->app->tag([\Modules\Crm\Services\Motor\NegocioParadoSinal::class], \App\Contracts\Motor\SinaisDoModulo::TAG);
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('crm.php'),
        ], 'config');
        $this->mergeConfigFrom(__DIR__.'/../Config/retention.php', 'crm.retention');
        $this->mergeConfigFrom(
            __DIR__ . '/../Config/config.php',
            'crm'
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/crm');

        $sourcePath = __DIR__ . '/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath,
        ], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path . '/modules/crm';
        }, config('view.paths')), [$sourcePath]), 'crm');
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/crm');

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, 'crm');
        } else {
            $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'crm');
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
            \Modules\Crm\Console\SendScheduleNotification::class,
            \Modules\Crm\Console\CreateRecursiveFollowup::class,
            \Modules\Crm\Console\Commands\CrmHealthCommand::class,
            \Modules\Crm\Console\Commands\RfmCalcularCommand::class,
            \Modules\Crm\Console\Commands\CriarFormularioCapturaCommand::class,
            \Modules\Crm\Console\Commands\VendasFuncoesCommand::class,
            \Modules\Crm\Console\Commands\CuidarDosClientesCommand::class,
            \Modules\Crm\Console\Commands\EsquecerContatosCommand::class,
        ]);
    }

    /**
     * Registra Policies do modulo Crm (Wave 15 D8 Security).
     *
     * Gate::policy mapeia Model -> Policy class. Usado por:
     *   - $user->can('view', $proposal)  em Controllers
     *   - @can('update', $campaign)      em views
     *   - authorize('delete', $campaign) em form requests
     *
     * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
     * @see Modules/Crm/Policies/ProposalPolicy.php
     * @see Modules/Crm/Policies/CampaignPolicy.php
     */
    protected function registerPolicies(): void
    {
        Gate::policy(Proposal::class, ProposalPolicy::class);
        Gate::policy(Campaign::class, CampaignPolicy::class);
    }

    public function registerScheduleCommands()
    {
        $env = config('app.env');
        $module_util = new ModuleUtil();
        $is_installed = $module_util->isModuleInstalled(config('crm.name'));

        if ($env === 'live' && $is_installed) {
            $this->app->booted(function () {
                $schedule = $this->app->make(Schedule::class);
                // Auditoria Crm 2026-12-22, I-03 — mesmo padrão dos crons do app/Console/Kernel.php:
                // withoutOverlapping com validade curta (o padrão é 24h: um processo morto travaria
                // o lembrete por um dia) e onFailure no log. Sem onOneServer: um único host roda o
                // schedule:run com APP_ENV=live, e o onOneServer depende do cache (file) e já foi
                // via de pulo silencioso (ver o comentário do mcp:tasks:unassigned no Kernel).
                // Heartbeat em banco para cron Laravel ainda não existe no projeto (decisão [W]).
                $schedule->command('pos:sendScheduleNotification')
                    ->everyMinute()
                    ->withoutOverlapping(5)
                    ->onFailure(function () {
                        \Illuminate\Support\Facades\Log::channel('single')->error(
                            'Schedule pos:sendScheduleNotification FALHOU — lembretes de acompanhamento do CRM podem não ter saído'
                        );
                    });
                $schedule->command('pos:createRecursiveFollowup')
                    ->daily()
                    ->withoutOverlapping(60)
                    ->onFailure(function () {
                        \Illuminate\Support\Facades\Log::channel('single')->error(
                            'Schedule pos:createRecursiveFollowup FALHOU — acompanhamentos recorrentes do CRM podem não ter sido criados'
                        );
                    });
                // US-CRM-111 — só faz algo com a função `primeiros_90_dias` ligada na operadora.
                $schedule->command('crm:cuidar-dos-clientes')->dailyAt('07:30')->withoutOverlapping(60)
                    ->onFailure(fn () => \Illuminate\Support\Facades\Log::channel('single')->error('Schedule crm:cuidar-dos-clientes FALHOU'));
                // US-CRM-113 — só mexe na empresa que ligou `esquecer_contatos` nos ajustes.
                $schedule->command('crm:esquecer-contatos --ligadas')->monthlyOn(1, '03:20')->withoutOverlapping(60)
                    ->onFailure(fn () => \Illuminate\Support\Facades\Log::channel('single')->error('Schedule crm:esquecer-contatos FALHOU'));
                if (config('crm.rfm.enabled', false)) {
                    $schedule->command('crm:rfm-calcular')->dailyAt('04:30')->withoutOverlapping();
                }
            });
        }
    }
}

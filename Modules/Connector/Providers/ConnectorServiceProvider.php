<?php

namespace Modules\Connector\Providers;

use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Eloquent\Factory;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Console\ClientCommand;
use Laravel\Passport\Console\InstallCommand;
use Laravel\Passport\Console\KeysCommand;
use Modules\Connector\Console\Commands\ConnectorHealthCommand;

class ConnectorServiceProvider extends ServiceProvider
{
    /**
     * The filters base class name.
     *
     * @var array
     */
    protected $middleware = [
        'Connector' => [
            'check-demo' => 'CheckDemo',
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
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        // US-CONN-021: venda finalizada avisa os destinos de webhook de saída da empresa. Sem
        // destino cadastrado, não faz nada; falha aqui nunca derruba a venda (try/catch no listener).
        \Illuminate\Support\Facades\Event::listen(
            \App\Events\SellCreatedOrModified::class,
            [\Modules\Connector\Listeners\VendaFinalizadaParaWebhookSaida::class, 'handle'],
        );
        \Illuminate\Support\Facades\Event::listen(
            \App\Events\ConversaMudouDeSituacao::class,
            [\Modules\Connector\Listeners\ConversaParaWebhookSaida::class, 'handle'],
        );

        // US-RB-076: contrato e fatura da mensalidade avisam os mesmos destinos, só para quem assinou o evento.
        \Illuminate\Support\Facades\Event::listen(
            ['eloquent.created: '.\Modules\RecurringBilling\Models\Subscription::class, 'eloquent.updated: '.\Modules\RecurringBilling\Models\Subscription::class,
                'eloquent.created: '.\Modules\RecurringBilling\Models\Invoice::class, 'eloquent.updated: '.\Modules\RecurringBilling\Models\Invoice::class, \Modules\RecurringBilling\Events\InvoicePaid::class],
            [\Modules\Connector\Listeners\MensalidadeParaWebhookSaida::class, 'handle'],
        );

        $this->registerMiddleware($this->app['router']);
        $this->registrarLimiteDeRequisicoes();

        /*ADD THIS LINES*/
        $this->commands([
            InstallCommand::class,
            ClientCommand::class,
            KeysCommand::class,
            ConnectorHealthCommand::class,
            \Modules\Connector\Console\Commands\AuditoriaEnviarCommand::class,
        ]);

        // D9.c — schedule daily 06:15 BRT (após jana:health-check 06:00).
        // Wave 16 governance v3.
        $this->app->booted(function () {
            $schedule = $this->app->make(Schedule::class);
            $schedule->command('connector:health --notify')
                ->dailyAt('06:15')
                ->timezone('America/Sao_Paulo')
                ->name('connector:health daily')
                ->withoutOverlapping(10);
        });
    }

    /**
     * Limite da API (`throttle:connector`), por minuto.
     *
     * 120 por usuário + IP: lojas atrás do mesmo IP não dividem limite (usuários diferentes), e
     * as empresas do desktop também não (mesmo usuário, IPs diferentes). O teto de 600 por
     * usuário existe porque o IP vem de cabeçalho de proxy e pode ser forjado. Medido em
     * produção em 30 dias: pico de 8/min por IP e 12/min no usuário compartilhado do desktop.
     */
    private function registrarLimiteDeRequisicoes(): void
    {
        RateLimiter::for('connector', function (Request $request) {
            $usuario = $request->user()?->getAuthIdentifier();

            if ($usuario === null) {
                return Limit::perMinute(120)->by('ip:'.$request->ip());
            }

            $limites = [
                Limit::perMinute(120)->by("usuario:{$usuario}|ip:{$request->ip()}"),
                Limit::perMinute(600)->by("usuario:{$usuario}"),
            ];
            // Com o limite por empresa das regras da plataforma, uma empresa com muitas integrações não toma a vez das outras. O usuário central do programa
            // de mesa atende todas e fica só com os limites acima.
            $porEmpresa = (int) app(\App\Services\Acesso\RegrasDaPlataforma::class)->valor('conector_por_minuto_empresa');
            if ($porEmpresa > 0 && ! in_array((int) $usuario, array_map('intval', (array) config('connector.delphi_master_user_ids', [])), true)) {
                $limites[] = Limit::perMinute(max(60, $porEmpresa))
                    ->by('empresa:'.(int) $request->user()->getAttribute('business_id'))
                    ->response(fn ($r, array $cabecalhos) => response()->json(['message' => 'A empresa passou do limite de chamadas por minuto. Espere '.($cabecalhos['Retry-After'] ?? 60).' segundos e tente de novo.'], 429, $cabecalhos));
            }

            return $limites;
        });
    }

    /**
     * Register the filters.
     *
     * @param  Router  $router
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
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            __DIR__.'/../Config/config.php' => config_path('connector.php'),
        ], 'config');
        $this->mergeConfigFrom(
            __DIR__.'/../Config/config.php', 'connector'
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/connector');

        $sourcePath = __DIR__.'/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath,
        ], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path.'/modules/connector';
        }, config('view.paths')), [$sourcePath]), 'connector');
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/connector');

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, 'connector');
        } else {
            $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'connector');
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

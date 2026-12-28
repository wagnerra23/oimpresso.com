<?php

namespace Modules\Officeimpresso\Providers;

use Illuminate\Database\Eloquent\Factory;
use Illuminate\Support\ServiceProvider;

class OfficeimpressoServiceProvider extends ServiceProvider
{
    /**
     * App para o qual o listener ja foi registrado. Evita registro duplo quando o
     * nwidart carrega o provider 2x no mesmo boot, sem impedir o registro numa app
     * nova no mesmo processo (testes, workers). Era um bool static: na 2a app do
     * processo o listener simplesmente nao existia.
     *
     * @var \WeakReference<\Illuminate\Contracts\Foundation\Application>|null
     */
    protected static ?\WeakReference $listenerRegistradoPara = null;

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

        if ($this->app->runningInConsole()) {
            $this->commands([
                \Modules\Officeimpresso\Console\ParseLicencaLogCommand::class,
                \Modules\Officeimpresso\Console\InspectDelphiApiCommand::class,
                \Modules\Officeimpresso\Console\Commands\OfficeimpressoHealthCommand::class,
                // W28-4 G1 vertical bucket — Firebird Delphi → oimpresso importer.
                \Modules\Officeimpresso\Console\Commands\ImportOfficeimpressoCommand::class,
                // Thread 08 (D3, [W] 2026-10-01): pacotes antes do redirect do QR.
                \Modules\Officeimpresso\Console\Commands\AlinharPacotesCatalogoCommand::class,
                // 2026-12-22 [W]: apaga as cópias antigas de licenca_log no activity_log.
                \Modules\Officeimpresso\Console\Commands\ActivityLogSemCopiaCommand::class,
            ]);
        }

        // Middlewares de log:
        // 'log.desktop' — API moderna /api/officeimpresso/* (flat `hd`)
        // 'log.delphi'  — API legada /connector/api/* (extrai HD de NOME_TABELA=LICENCIAMENTO)
        //
        // DEPENDÊNCIA: as rotas do Modules/Connector usam 'log.delphi', e só este provider o
        // registra. Desligado o Officeimpresso, toda requisicao autenticada em /connector/api/**
        // quebra com 500 (a sem login segue em 401: o auth:api roda antes). Declarado em
        // module.json (`provides`), que o nWidart não lê; o contrato é travado por
        // Tests/Feature/LogDelphiAliasDependenciaTest.php.
        $this->app['router']->aliasMiddleware(
            'log.desktop',
            \Modules\Officeimpresso\Http\Middleware\LogDesktopAccess::class
        );
        $this->app['router']->aliasMiddleware(
            'log.delphi',
            \Modules\Officeimpresso\Http\Middleware\LogDelphiAccess::class
        );
    }

    /**
     * Register the service provider.
     */
    public function register()
    {
        $this->app->register(RouteServiceProvider::class);
        $this->app->bind(\App\Contracts\Tarefas\ProgramaInstalado::class, \Modules\Officeimpresso\Services\VersoesInstaladas::class); // a Equipe sabe em que versão está cada cliente

        // Listener pra AccessTokenCreated — guarded por flag static pra
        // evitar double-registration (provider pode ser carregado 2x pelo
        // nwidart/modules em algumas condicoes de boot).
        if (self::$listenerRegistradoPara?->get() !== $this->app) {
            $this->app['events']->listen(
                \Laravel\Passport\Events\AccessTokenCreated::class,
                \Modules\Officeimpresso\Listeners\LogPassportAccessToken::class
            );
            self::$listenerRegistradoPara = \WeakReference::create($this->app);
        }
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            __DIR__.'/../Config/config.php' => config_path('officeimpresso.php'),
        ], 'config');
        $this->mergeConfigFrom(
            __DIR__.'/../Config/config.php', 'officeimpresso'
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/officeimpresso');

        $sourcePath = __DIR__.'/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath,
        ], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path.'/modules/officeimpresso';
        }, config('view.paths')), [$sourcePath]), 'officeimpresso');
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/officeimpresso');

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, 'officeimpresso');
        } else {
            $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'officeimpresso');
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

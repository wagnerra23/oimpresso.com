<?php

namespace Modules\AssetManagement\Providers;

use Illuminate\Database\Eloquent\Factory;
use Illuminate\Support\ServiceProvider;

class AssetManagementServiceProvider extends ServiceProvider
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
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        // Wave 25 D9.c — registra command de health (estava órfão pré-Wave 25).
        if ($this->app->runningInConsole()) {
            $this->commands([
                \Modules\AssetManagement\Console\Commands\AssetManagementHealthCommand::class,
                // 2026-09-30 — limpeza das garantias que o `remover()` antigo deixava órfãs.
                \Modules\AssetManagement\Console\Commands\GarantiasOrfasCommand::class,
            ]);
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
        // US-ASSET-013: empréstimo de bem a contato, usado pela gestão da associação.
        $this->app->bind(\App\Contracts\Patrimonio\EmprestimoDeBens::class, \Modules\AssetManagement\Services\EmprestimosDoPatrimonio::class);
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            __DIR__.'/../Config/config.php' => config_path('assetmanagement.php'),
        ], 'config');
        $this->mergeConfigFrom(
            __DIR__.'/../Config/config.php', 'assetmanagement'
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/assetmanagement');

        $sourcePath = __DIR__.'/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath,
        ], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path.'/modules/assetmanagement';
        }, config('view.paths')), [$sourcePath]), 'assetmanagement');
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/assetmanagement');

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, 'assetmanagement');
        } else {
            $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'assetmanagement');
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

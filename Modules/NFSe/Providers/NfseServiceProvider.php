<?php

namespace Modules\NFSe\Providers;

use App\Transaction;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;
use Modules\NFSe\Adapters\SnNfseAdapter;
use Modules\NFSe\Console\Commands\ImportarCertificadoCommand;
use Modules\NFSe\Console\Commands\NfseHealthCommand;
use Modules\NFSe\Contracts\NfseProviderInterface;
use Modules\NFSe\Observers\TransactionNfseObserver;

class NfseServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'NFSe';

    protected string $moduleNameLower = 'nfse';

    public function boot(): void
    {
        $this->registerCommands();
        $this->registerCommandSchedules();
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        Transaction::observe(TransactionNfseObserver::class);
        // US-FIN-091 CU-BJ-04 — NFS-e autorizada vai ao tomador (atrás de `nfse.email_ao_tomador`).
        \Modules\NFSe\Models\NfseEmissao::observe(\Modules\NFSe\Observers\NfseEmissaoEnvioObserver::class);

        $this->app->bind(NfseProviderInterface::class, function () {
            return new SnNfseAdapter(config('nfse.ambiente', 'homologacao'));
        });

        // US-SELL-072 — o núcleo pergunta "a venda tem NFS-e válida?" pela tag (trava de edição).
        $this->app->tag([\Modules\NFSe\Services\NotaDaVendaNfse::class], \App\Contracts\Fiscal\NotaDaVenda::TAG);
    }

    protected function registerCommands(): void
    {
        $this->commands([
            ImportarCertificadoCommand::class,
            NfseHealthCommand::class,
        ]);
    }

    protected function registerCommandSchedules(): void
    {
        // Sem agendamentos por enquanto
    }

    public function registerTranslations(): void
    {
        $langPath = resource_path('lang/modules/' . $this->moduleNameLower);

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, $this->moduleNameLower);
            $this->loadJsonTranslationsFrom($langPath);
        } else {
            $this->loadTranslationsFrom(module_path($this->moduleName, 'Resources/lang'), $this->moduleNameLower);
            $this->loadJsonTranslationsFrom(module_path($this->moduleName, 'Resources/lang'));
        }
    }

    protected function registerConfig(): void
    {
        $this->publishes([
            module_path($this->moduleName, 'Config/config.php') => config_path($this->moduleNameLower . '.php'),
        ], 'config');

        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'),
            $this->moduleNameLower
        );
    }

    public function registerViews(): void
    {
        $viewPath   = resource_path('views/modules/' . $this->moduleNameLower);
        $sourcePath = module_path($this->moduleName, 'Resources/views');

        $this->publishes([
            $sourcePath => $viewPath,
        ], ['views', $this->moduleNameLower . '-module-views']);

        $this->loadViewsFrom(
            array_merge($this->getPublishableViewPaths(), [$sourcePath]),
            $this->moduleNameLower
        );

        $componentNamespace = str_replace('/', '\\',
            config('modules.namespace') . '\\' . $this->moduleName . '\\' .
            config('modules.paths.generator.component-class.path')
        );
        Blade::componentNamespace($componentNamespace, $this->moduleNameLower);
    }

    public function provides(): array
    {
        return [];
    }

    private function getPublishableViewPaths(): array
    {
        $paths = [];
        foreach (config('view.paths') as $path) {
            if (is_dir($path . '/modules/' . $this->moduleNameLower)) {
                $paths[] = $path . '/modules/' . $this->moduleNameLower;
            }
        }
        return $paths;
    }
}

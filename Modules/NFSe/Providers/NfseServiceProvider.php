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

        // US-RECURRINGBILLING-004: fatura recorrente paga → NFS-e (flag por empresa, padrão desligada).
        if (class_exists(\Modules\RecurringBilling\Events\InvoicePaid::class)) {
            \Illuminate\Support\Facades\Event::listen(
                \Modules\RecurringBilling\Events\InvoicePaid::class,
                \Modules\NFSe\Listeners\EmitirNfseDaFaturaRecorrente::class,
            );
        }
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
        // UC-SH-35 — a lista "Pronto para faturar" da gaveta diz o mesmo que o botão Emitir NFS-e.
        $this->app->tag([\Modules\NFSe\Services\RecusasDoEmitirNfse::class], \App\Contracts\Fiscal\RecusasDoEmitir::TAG);
        // Venda com NFS-e emitida não cancela: a NFS-e é cancelada antes.
        $this->app->tag([\Modules\NFSe\Services\CancelamentoFiscalNfse::class], \App\Contracts\Fiscal\CancelamentoFiscalDaVenda::TAG);
    }

    protected function registerCommands(): void
    {
        $this->commands([
            ImportarCertificadoCommand::class,
            NfseHealthCommand::class,
            \Modules\NFSe\Console\Commands\FaturaRecorrentePendentesCommand::class,
        ]);
    }

    protected function registerCommandSchedules(): void
    {
        // US-RECURRINGBILLING-004: nova tentativa das NFS-e pendentes de fatura recorrente.
        // Com a flag vazia o comando não faz nada.
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function (\Illuminate\Console\Scheduling\Schedule $s) {
            $s->command('nfse:fatura-recorrente-pendentes')->dailyAt('02:45')->timezone('America/Sao_Paulo')->environments(['live'])->withoutOverlapping();
        });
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

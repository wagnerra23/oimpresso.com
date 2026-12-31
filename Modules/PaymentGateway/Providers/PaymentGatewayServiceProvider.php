<?php

namespace Modules\PaymentGateway\Providers;

use Illuminate\Support\ServiceProvider;

class PaymentGatewayServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'PaymentGateway';

    protected string $moduleNameLower = 'paymentgateway';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->registerCommands();
        $this->registerTranslations();
        $this->registerConfig();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));

        // Trocar arquivos com o banco (envio e retorno): a permissão própria ou a das configurações da empresa, que
        // já abria a tela. O nome da regra não é o de uma permissão, para o Spatie não responder por ela.
        \Illuminate\Support\Facades\Gate::define('trocar-arquivos-com-o-banco', fn ($user): bool => $user->can('paymentgateway.arquivos.trocar')
            || $user->can('business_settings.access'));

        // US-PCP-025: cobrança paga de venda vira pagamento na venda (desligado por config).
        \Illuminate\Support\Facades\Event::listen(
            \Modules\PaymentGateway\Events\CobrancaPaga::class,
            [\Modules\PaymentGateway\Listeners\LancarPagamentoDaCobrancaNaVenda::class, 'handle'],
        );
    }

    /**
     * Comandos artisan do módulo.
     */
    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                \Modules\PaymentGateway\Console\Commands\RegisterPermissionsCommand::class,
                \Modules\PaymentGateway\Console\Commands\EmitTrialExpiredCobrancasCommand::class,
                \Modules\PaymentGateway\Console\Commands\TesteEContratoCommand::class,
                \Modules\PaymentGateway\Console\Commands\RetryOrphanWebhookCommand::class,
                \Modules\PaymentGateway\Console\Commands\RewrapCredentialsCommand::class,
                \Modules\PaymentGateway\Console\Commands\RegisterInterWebhookCommand::class,
                \Modules\PaymentGateway\Console\Commands\RegisterC6WebhookCommand::class,
                \Modules\PaymentGateway\Console\Commands\RegisterCoraWebhookCommand::class,
                \Modules\PaymentGateway\Console\Commands\RegisterSicrediApiWebhookCommand::class,
                \Modules\PaymentGateway\Console\Commands\InterReconcilePixCommand::class,
                \Modules\PaymentGateway\Console\Commands\InterImportarRecebimentosCommand::class,
                \Modules\PaymentGateway\Console\Commands\InterConferirBoletosCommand::class,
                \Modules\PaymentGateway\Console\Commands\C6ConferirBoletosCommand::class,
                \Modules\PaymentGateway\Console\Commands\CorrigirStatusVazioCobrancasCommand::class,
            ]);
        }
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        $this->registerContracts();
    }

    /**
     * Binding container Onda 4a — PaymentGatewayContract resolve PaymentGatewayService.
     *
     * Drivers (InterDriver/C6Driver/AsaasDriver/BcbPixDriver) NÃO são bindados
     * por chave aqui — PaymentGatewayService::driverFor() resolve via mapa interno.
     */
    protected function registerContracts(): void
    {
        $this->app->bind(
            \Modules\PaymentGateway\Contracts\PaymentGatewayContract::class,
            \Modules\PaymentGateway\Services\PaymentGatewayService::class,
        );

        // Contrato do núcleo da tela 15 do app (gerar/consultar/cancelar cobrança) — a seta fica
        // módulo → núcleo (DependencyDirectionTest).
        $this->app->bind(
            \App\Contracts\Cobranca\CobrancaDoApp::class,
            \Modules\PaymentGateway\Services\CobrancaDoAppGateway::class,
        );
    }

    /**
     * Register config.
     */
    protected function registerConfig(): void
    {
        $this->publishes([
            module_path($this->moduleName, 'Config/config.php') => config_path($this->moduleNameLower.'.php'),
        ], 'config');

        $this->mergeConfigFrom(
            module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower
        );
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
     * Get the services provided by the provider.
     */
    public function provides(): array
    {
        return [];
    }
}

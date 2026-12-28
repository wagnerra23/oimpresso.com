<?php

namespace Modules\NfeBrasil\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\NfeBrasil\Events\FiscalRuleCreated;
use Modules\NfeBrasil\Events\FiscalRuleDeleted;
use Modules\NfeBrasil\Events\FiscalRuleUpdated;
use Modules\NfeBrasil\Events\NFCeAutorizada;
use Modules\NfeBrasil\Events\NFeAutorizada;
use Modules\NfeBrasil\Listeners\EmitirNFeAoReceberPagamento;
use Modules\NfeBrasil\Listeners\EmitirNfceAoFinalizarVenda;
use Modules\NfeBrasil\Listeners\EnviarDanfeNFCePorEmail;
use Modules\NfeBrasil\Listeners\EnviarDanfePorEmail;
use Modules\NfeBrasil\Listeners\SyncFiscalRuleToTaxRate;
use Modules\RecurringBilling\Events\InvoicePaid;

class NfeBrasilServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'NfeBrasil';

    protected string $moduleNameLower = 'nfebrasil';

    /**
     * Boot the application events.
     */
    public function boot(): void
    {
        $this->registerCommands();
        $this->registerCommandSchedules();
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(module_path($this->moduleName, 'Database/Migrations'));

        // US-RB-044: cobrança recorrente paga → emite NFe modelo 55.
        // Flag default false até business ter cert + ncm_default + contact configurados.
        Event::listen(InvoicePaid::class, EmitirNFeAoReceberPagamento::class);

        // US-NFE-002 fase 1: venda finalizada no POS → emite NFC-e modelo 65.
        // Flag default false (rollout gradual). Filtra type='sell' + status='final' +
        // payment_status in (paid|partial) — vendas due/draft não emitem.
        Event::listen(\App\Events\SellCreatedOrModified::class, EmitirNfceAoFinalizarVenda::class);

        // US-NFE-044: NFe autorizada → envia DANFE PDF + XML por e-mail ao destinatário.
        // Flag default true (recorrência sempre notifica cliente).
        Event::listen(NFeAutorizada::class, EnviarDanfePorEmail::class);

        // US-NFE-002 fase 2B: NFC-e autorizada → envia DANFE NFC-e por e-mail ao consumidor.
        // Flag default false (NFC-e B2C frequentemente é "consumidor anônimo" sem email;
        // cliente liga via UI quando quer envio automático). Resolve email via
        // Transaction.contact (venda POS) — diferente de NFe55 que usa Invoice.contact.
        Event::listen(NFCeAutorizada::class, EnviarDanfeNFCePorEmail::class);

        // ADR ARQ-0005: bridge nfe_fiscal_rules → tax_rates (core UPos compat).
        // 1 listener handles 3 events via método explícito (não confiável p/ Laravel
        // discovery automático — registra cada par event→method).
        Event::listen(FiscalRuleCreated::class, [SyncFiscalRuleToTaxRate::class, 'handleCreated']);
        Event::listen(FiscalRuleUpdated::class, [SyncFiscalRuleToTaxRate::class, 'handleUpdated']);
        Event::listen(FiscalRuleDeleted::class, [SyncFiscalRuleToTaxRate::class, 'handleDeleted']);
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);

        $this->registerNfseCancelDrivers();

        // US-SELL-072 — o núcleo pergunta "a venda tem nota válida?" pela tag (trava de edição).
        $this->app->tag([\Modules\NfeBrasil\Services\NotaDaVendaNfeBrasil::class], \App\Contracts\Fiscal\NotaDaVenda::TAG);

        // Cancelar a venda cancela a NF-e/NFC-e dela, e nota que não dá para cancelar recusa a venda.
        $this->app->tag([\Modules\NfeBrasil\Services\CancelamentoFiscalNfeBrasil::class], \App\Contracts\Fiscal\CancelamentoFiscalDaVenda::TAG);

        // UC-FLX-31 · UC-PIDX-31 — a consulta de produto (núcleo) mostra e filtra a natureza fiscal.
        $this->app->bind(\App\Contracts\Fiscal\NaturezaDoProduto::class, \Modules\NfeBrasil\Services\Tributacao\NaturezaDoProdutoConsulta::class);

        // O kit na nota (só o kit ou as peças), para o caixa e o cadastro do produto (R-NFE-052).
        $this->app->bind(\App\Contracts\Fiscal\KitsDaNota::class, \Modules\NfeBrasil\Services\Venda\KitsDaNotaNfeBrasil::class);

        // Etapa 5 da tela única da Jana: o sim do dono no cartão da nota rejeitada retransmite pelo
        // mesmo caminho do botão Retransmitir do Fiscal (chave por empresa `janaSimCorrigirNfe`).
        $this->app->bind(\App\Contracts\Fiscal\RetransmissaoDeNota::class, \Modules\NfeBrasil\Services\RetransmissaoNfeBrasil::class);

        // UC-VLOJ-650 a 669 — a loja prepara a nota da condicional e da transferência em rascunho. Só grava: quem
        // transmite é a pessoa, em Fiscal › Notas a transmitir.
        $this->app->bind(\App\Contracts\Fiscal\RascunhosDeNota::class, \Modules\NfeBrasil\Services\Rascunho\RascunhosNfeBrasil::class);

        // Onda D do gerente (US-FORJA-014): o motor da Forja lê as notas recebidas sem manifestação
        // por contrato do núcleo. Só leitura: nada manifesta nem fala com a SEFAZ por aqui.
        $this->app->tag([\Modules\NfeBrasil\Services\Motor\NotaRecebidaSemManifestacaoSinal::class], \App\Contracts\Motor\SinaisDoModulo::TAG);
    }

    /**
     * US-NFSE-CANCEL-001 — Registra Service Manager + drivers per-município.
     *
     * Pattern: tag drivers no container ('nfse.cancel.drivers') e injeta o
     * `iterable` resolvido em `NfseCancelService`. Drivers novos (GINFES, IPM,
     * Tiplan, nfse.gov.br/sefin) são adicionados em PRs separadas só
     * extendendo a lista de tags abaixo — sem mexer no service ou no Job.
     *
     * @see Modules\NfeBrasil\Services\NfseCancelService
     * @see Modules\NfeBrasil\Contracts\NfseCancelDriverInterface
     */
    private function registerNfseCancelDrivers(): void
    {
        // Drivers registrados como singletons + taggeados.
        $this->app->singleton(\Modules\NfeBrasil\Services\NfseDrivers\AbrasfV204CancelDriver::class);

        $this->app->tag([
            \Modules\NfeBrasil\Services\NfseDrivers\AbrasfV204CancelDriver::class,
            // TODO US-NFSE-CANCEL-003+: GinfesV1CancelDriver, IpmCancelDriver,
            // TiplanCancelDriver, NfseGovBrCancelDriver — quando integração real.
        ], 'nfse.cancel.drivers');

        // Service Manager recebe drivers taggeados como iterable.
        $this->app->singleton(
            \Modules\NfeBrasil\Services\NfseCancelService::class,
            function ($app) {
                return new \Modules\NfeBrasil\Services\NfseCancelService(
                    $app->tagged('nfse.cancel.drivers')
                );
            }
        );
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        $this->commands([
            \Modules\NfeBrasil\Console\Commands\MigrateCertFromBusiness::class,
            \Modules\NfeBrasil\Console\Commands\PuxarDfesRecebidosCommand::class,
            \Modules\NfeBrasil\Console\Commands\NfeHealthCommand::class,
            \Modules\NfeBrasil\Console\Commands\FuncoesDoFiscalCommand::class,
            \Modules\NfeBrasil\Console\Commands\ConferirCidadesCommand::class,
            \Modules\NfeBrasil\Console\Commands\AtualizarNcmCommand::class,
            \Modules\NfeBrasil\Console\Commands\RetentarContingenciaCommand::class,
            \Modules\NfeBrasil\Console\Commands\EnviarXmlContadorCommand::class,
            \Modules\NfeBrasil\Console\Commands\ImportarRegrasCsvCommand::class,
            \Modules\NfeBrasil\Console\Commands\ReceberCertificadoDoDelphiCommand::class,
            \Modules\NfeBrasil\Console\Commands\MoverArquivosFiscaisCommand::class,
            \Modules\NfeBrasil\Console\Commands\AcertarContadorNfceCommand::class,
        ]);
    }

    /**
     * Register command Schedules.
     *
     * Wave 16 D9 (ADR 0155 module-grade-v3) — health-check diário NfeBrasil.
     *
     * Registrado DENTRO do ServiceProvider do módulo (não em app/Console/Kernel.php)
     * pra manter encapsulamento — pattern Laravel oficial via $app->booted +
     * Schedule::class injection. Quando módulo é desabilitado via composer remove
     * ou nWidart toggle, schedule some junto (vs deixar entry stale no Kernel).
     *
     * Horário 06:07 BRT — gap entre jana:health-check (06:00) e module:grade-snapshot
     * (06:05) já preenchidos no Kernel global. 06:07 = livre + alinhado ao bloco
     * matinal de health checks.
     */
    protected function registerCommandSchedules(): void
    {
        $this->app->booted(function () {
            /** @var \Illuminate\Console\Scheduling\Schedule $schedule */
            $schedule = $this->app->make(\Illuminate\Console\Scheduling\Schedule::class);

            $schedule->command('nfe:health --notify')
                ->dailyAt('06:07')
                ->timezone('America/Sao_Paulo')
                ->withoutOverlapping()
                ->environments(['live'])
                ->onFailure(function () {
                    \Illuminate\Support\Facades\Log::channel('single')->error(
                        'Schedule nfe:health FALHOU — cert vencido ou SEFAZ down em algum business'
                    );
                });

            // US-NFE-070 · UC-FLX-32 — retransmite a contingência quando a SEFAZ volta.
            // O command só despacha o job (1 por business) se o ping daquele business deu 107.
            $schedule->command('nfe:retentar-contingencia')
                ->everyFiveMinutes()
                ->withoutOverlapping()
                ->environments(['live']);

            // US-NFE-073 — XML do mês anterior ao contador, dia 5 às 07:00. Só com a flag ligada;
            // o envio é idempotente por empresa × competência (nfe_envios_contador).
            $schedule->command('nfe:enviar-xml-contador')
                ->monthlyOn(5, '07:00')
                ->timezone('America/Sao_Paulo')
                ->withoutOverlapping()
                ->environments(['live'])
                ->when(fn () => (bool) config('fiscal.envio_xml_contador_enabled', false));

            // Tabela NCM pública do Siscomex, toda segunda, só depois que alguém carregou a primeira vez.
            $schedule->command('fiscal:ncm-atualizar')
                ->weeklyOn(1, '05:20')
                ->timezone('America/Sao_Paulo')
                ->withoutOverlapping()
                ->environments(['live'])
                ->when(fn () => \Modules\NfeBrasil\Services\Tributacao\NcmOficial::carregada());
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

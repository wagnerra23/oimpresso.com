<?php

namespace Modules\Financeiro\Providers;

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Financeiro\Events\CashRegisterClosed;
use Modules\Financeiro\Events\TituloCriado;
use Modules\Financeiro\Listeners\OnCashRegisterClosedCreateFinanceiroTitulo;
use Modules\Financeiro\Listeners\OnCobrancaPagaCreateFinanceiroTitulo;
use Modules\Financeiro\Listeners\OnTituloCriadoLog;
use Modules\PaymentGateway\Events\CobrancaEmitida;
use Modules\PaymentGateway\Events\CobrancaPaga;

class FinanceiroServiceProvider extends ServiceProvider
{
    /**
     * Guard contra duplicação do listener — nWidart pode rodar boot() 2x.
     *
     * Por DISPATCHER, não global: a chave é o objeto `events` em que o listener foi
     * registrado. Em produção há um dispatcher por request, então o 2º boot() acha a
     * chave e sai (igual à flag estática que existia aqui). Na suíte Pest cada teste
     * recria a app e o dispatcher; a flag estática sobrevivia entre testes e deixava
     * `CobrancaPaga` sem listener do 2º teste em diante.
     *
     * WeakMap e não `spl_object_id`: o id de um dispatcher já coletado pode ser
     * reaproveitado pelo próximo, e a guarda pularia o registro. A entrada do WeakMap
     * some junto com o dispatcher.
     *
     * @var \WeakMap<object, true>|null
     */
    private static ?\WeakMap $paymentgatewayListenersRegisteredOn = null;

    protected string $moduleName = 'Financeiro';

    protected string $moduleNameLower = 'financeiro';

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
        $this->registerObservers();
        $this->registerPaymentGatewayListeners();
    }

    /**
     * ADR 0170 Onda 5 SIMPLIFICADA — auto-baixa de Titulo a receber em
     * fin_titulos quando cobrança SaaS é paga. Apenas a empresa dona do SaaS
     * (`app.saas_owner_business_id`), gravando no business_id do evento.
     */
    protected function registerPaymentGatewayListeners(): void
    {
        $events = $this->app['events'];
        self::$paymentgatewayListenersRegisteredOn ??= new \WeakMap();
        if (isset(self::$paymentgatewayListenersRegisteredOn[$events])) {
            return;
        }

        $events->listen(CobrancaPaga::class, [OnCobrancaPagaCreateFinanceiroTitulo::class, 'handle']);
        // US-FIN-089: cobrança cancelada que recebeu pagamento → pendência, sem baixa.
        $events->listen(\Modules\PaymentGateway\Events\CobrancaCanceladaPaga::class, [\Modules\Financeiro\Listeners\OnCobrancaCanceladaPagaRegistraPendencia::class, 'handle']);
        // US-FIN-103: o banco devolveu ao cliente um pagamento já baixado → pendência, sem desfazer nada sozinho.
        $events->listen(\Modules\PaymentGateway\Events\CobrancaPagaDevolvida::class, [\Modules\Financeiro\Listeners\OnCobrancaPagaDevolvidaRegistraPendencia::class, 'handle']);

        // US-RB-058: fatura recorrente paga → baixa do título `recurring:{fatura}` (só existe com
        // RB_TITULO_NO_FINANCEIRO ligado). A ponte é do Financeiro (decisão b2).
        if (class_exists(\Modules\RecurringBilling\Events\InvoicePaid::class)) {
            $events->listen(\Modules\RecurringBilling\Events\InvoicePaid::class, [\Modules\Financeiro\Listeners\BaixarTituloDaFaturaRecorrente::class, 'handle']);
        }
        // US-RB-058: fatura recorrente cancelada → cancela o título dela (se não houver baixa ativa).
        if (class_exists(\Modules\RecurringBilling\Events\FaturaCancelada::class)) {
            $events->listen(\Modules\RecurringBilling\Events\FaturaCancelada::class, [\Modules\Financeiro\Listeners\CancelarTituloDaFaturaRecorrente::class, 'handle']);
        }

        // US-RB-072: o vencimento de uma fatura em aberto mudou → o título acompanha.
        if (class_exists(\Modules\RecurringBilling\Events\FaturaVencimentoMudou::class)) {
            $events->listen(\Modules\RecurringBilling\Events\FaturaVencimentoMudou::class, [\Modules\Financeiro\Listeners\MudarVencimentoDoTituloRecorrente::class, 'handle']);
        }

        // US-RB-060: cobrança emitida (boleto/Pix, qualquer origem) vai ao cliente — só com
        // "Enviar a cobrança ao emitir" ligado na empresa (desligado por padrão). Fila, afterCommit.
        $events->listen(CobrancaEmitida::class, [\Modules\Financeiro\Listeners\EnviarCobrancaEmitidaAoCliente::class, 'handle']);

        // Boleto por arquivo: o lembrete que esperava o retorno do dia sai quando ele é lido (só com a régua ligada).
        $events->listen(\Modules\PaymentGateway\Events\RetornoCnabAplicado::class, [\Modules\Financeiro\Listeners\RefazerReguaAposRetorno::class, 'handle']);

        // ADR 0183 — Ponte cash_registers → fin_titulos (multi-caixa canon)
        $events->listen(CashRegisterClosed::class, [OnCashRegisterClosedCreateFinanceiroTitulo::class, 'handle']);

        // PR F (2026-05-25) G9 — Event TituloCriado dispatched no store() manual
        // (UnificadoController). Listener stub log INFO + abre caminho extensão
        // (notify, cache, accounting). Não dispara em auto-criação observers.
        $events->listen(TituloCriado::class, [OnTituloCriadoLog::class, 'handle']);

        // UC-V436 — plano de parcelas da Venda V3 gravado → um título por parcela. Síncrono.
        $events->listen(\App\Events\PlanoDeParcelasGravado::class, [\Modules\Financeiro\Listeners\SincronizarTitulosDoPlanoDeParcelas::class, 'handle']);

        $events->listen(\Modules\PaymentGateway\Events\CobrancaPaga::class, [\Modules\Financeiro\Listeners\LancarParteDoParceiro::class, 'handle']); // US-FIN-102

        self::$paymentgatewayListenersRegisteredOn[$events] = true;
    }

    /**
     * Registra observers nas tabelas core do UltimatePOS.
     * Pattern explicado em ARCHITECTURE.md §5.2 e auto-memória reference_financeiro_integracao.md.
     *
     * Onda 2 (2026-04-25): + TransactionPaymentObserver pra baixa automática.
     */
    protected function registerObservers(): void
    {
        \Modules\Financeiro\Services\Recursos\MesFechado::vigiar(); // US-FIN-100: a trava vem antes de quem grava
        \Modules\Financeiro\Services\Recursos\AlcadaDePagamento::vigiar(); // US-FIN-101
        \Modules\Financeiro\Services\Recursos\MesDoRecebido::vigiar(); // UC-FUNI-46
        \Modules\Financeiro\Services\Recursos\Trilha::vigiar();
        \Modules\Financeiro\Services\Recursos\SaldoPelaBaixa::vigiar(); // US-FIN-104
        \Modules\Financeiro\Services\Recursos\GavetaDaBaixa::vigiar(); // US-FIN-117
        \Modules\Financeiro\Services\RateioService::vigiar(); // US-FIN-100: a divisão acompanha o valor
        \Modules\Financeiro\Services\Rotinas\Medicao::vigiar();
        \Modules\Financeiro\Services\Rotinas\Negativar::vigiar(); // US-FIN-107: paga a conta, sai a negativação
        \App\Transaction::observe(\Modules\Financeiro\Observers\TransactionObserver::class);
        \App\TransactionPayment::observe(\Modules\Financeiro\Observers\TransactionPaymentObserver::class);
        // ADR 0183 — observa cash_registers pra detectar fechamento e disparar event
        \App\CashRegister::observe(\Modules\Financeiro\Observers\CashRegisterObserver::class);
        // US-FIN-072 — NFS-e autorizada/cancelada lança/estorna a baixa de retenção (chave por negócio, default OFF)
        if (class_exists(\Modules\NFSe\Models\NfseEmissao::class)) {
            \Modules\NFSe\Models\NfseEmissao::observe(\Modules\Financeiro\Observers\NfseEmissaoRetencaoObserver::class);
        }
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);

        // US-FIN-102 — à regra do dono (Forja) soma-se a pausa com data e a promessa que não venceu.
        $this->app->bindIf(\App\Contracts\Financeiro\ClientesSemCobranca::class, \App\Contracts\Financeiro\Nulo\CobraTodosOsClientes::class);
        $this->app->extend(\App\Contracts\Financeiro\ClientesSemCobranca::class, fn ($regra, $app) => new \Modules\Financeiro\Services\Recursos\ClientesPausados($regra, $app->make(\Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::class)));
        $this->app->bind(\App\Contracts\Financeiro\ConferenciaDoCaixa::class, \Modules\Financeiro\Services\Recursos\MovimentoDoCaixa::class);
        $this->app->bind(\App\Contracts\Financeiro\RecebimentoDeFora::class, \Modules\Financeiro\Services\Recursos\DesfazerBaixa::class);
        $this->app->bind(\App\Contracts\Financeiro\TitulosDaPessoa::class, \Modules\Financeiro\Services\Recursos\ContasDaLoja::class);
        $this->app->bind(\App\Contracts\Financeiro\ContasDaPessoa::class, \Modules\Financeiro\Services\Recursos\ContasReservadas::class);

        $this->app->scoped(\Modules\Financeiro\Services\Recursos\GavetaDaBaixa::class); // US-FIN-117: guarda o aviso do pedido

        // US-FIN-079 — banco que paga título a pagar. Só é chamado por PagamentoBancoService,
        // atrás de FINANCEIRO_PAGAMENTO_BANCO_ENABLED e da aprovação do usuário.
        $this->app->bind(
            \Modules\Financeiro\Contracts\PagadorBanco::class,
            \Modules\Financeiro\Services\Banking\InterPagadorBanco::class
        );

        // Wave 18 D4 — Repositories como singleton (sem state, cache OTel friendly).
        // Consumers injetam via type-hint nos Controllers/Services.
        $this->app->singleton(\Modules\Financeiro\Repositories\TituloRepository::class);
        // US-FIN-085 — porta pública para outro módulo lançar conta a receber.
        $this->app->bind(
            \Modules\Financeiro\Contracts\CriaTituloAReceber::class,
            \Modules\Financeiro\Services\LancamentoDeTitulo::class
        );
        // Os meses que o cliente já tem cobrados no Delphi: a Jana não propõe cobrar o mesmo mês de novo (UC-JUNICA-83).
        $this->app->bind(
            \Modules\Financeiro\Contracts\MesesCobradosNoLegado::class,
            \Modules\Financeiro\Services\Legado\MesesDoLegadoDoCliente::class
        );
        // Wave 18 RETRY D4 saturação granular — BaixaRepository agrupa baixas (read-side).
        $this->app->singleton(\Modules\Financeiro\Repositories\BaixaRepository::class);

        // Aprovação de pagamento de título: a regra é do Financeiro; o cartão da Jana aprova por aqui
        // e nunca paga (etapa 5 da tela única).
        $this->app->bind(
            \App\Contracts\Financeiro\AprovacaoDePagamento::class,
            \Modules\Financeiro\Services\AprovacaoDePagamentoDoTitulo::class
        );
        // Situação da cobrança na folha da OS (oficina e reparo). Só leitura.
        $this->app->bind(\Modules\Financeiro\Contracts\CancelaTituloDaOrigem::class, \Modules\Financeiro\Services\CancelamentoDaOrigem::class);
        $this->app->bind(\Modules\Financeiro\Contracts\RecebeTituloDaOrigem::class, \Modules\Financeiro\Services\RecebimentoDaOrigem::class);
        $this->app->bind(\App\Contracts\Financeiro\CobrancaDasVendas::class, \Modules\Financeiro\Services\CobrancaDasVendas::class);
        // O sinal da OS aparece no dia em que entra, antes de existir venda (UC-CVSDO-14).
        $this->app->bind(\App\Contracts\Financeiro\RecebidoAntesDaVenda::class, \Modules\Financeiro\Services\RecebidoAntesDaVenda::class);
        // Dinheiro que vira receita sem venda: o sinal retido da reserva (UC-VLOJ-543).
        $this->app->bind(\App\Contracts\Financeiro\ReceitaAvulsa::class, \Modules\Financeiro\Services\ReceitaAvulsa::class);
        // Conta a receber sem venda, pela origem: os royalties do franqueado (UC-VLOJ-693).
        $this->app->bind(\App\Contracts\Financeiro\ContaAReceberDaOrigem::class, \Modules\Financeiro\Services\ContaAReceberDaOrigem::class);
        // Parcela do acordo recebida no balcão (UC-VLOJ-631): a mesma baixa do pagamento de venda.
        $this->app->bind(\App\Contracts\Financeiro\RecebeParcelaDoAcordo::class, \Modules\Financeiro\Services\TituloAutoService::class);

        // US-FIN-071 — a Recorrência gera a fatura a tempo do lembrete antes do vencimento.
        $this->app->bind(
            \App\Contracts\Financeiro\AntecedenciaDoLembrete::class,
            \Modules\Financeiro\Services\ReguaCobrancaConfig::class
        );

        // Onda D do gerente (US-FORJA-014): o Financeiro conta ao motor da Forja as contas a pagar sem
        // saldo e o extrato sem conciliar. Só leitura; a Forja não lê as tabelas fin_* destes sinais.
        $this->app->tag([
            \Modules\Financeiro\Services\Motor\ContasAPagarSemSaldoSinal::class,
            \Modules\Financeiro\Services\Motor\ExtratoSemConciliarSinal::class,
        ], \App\Contracts\Motor\SinaisDoModulo::TAG);

        // ADR 0501: o título e o caixa previsto abrem ao lado da conversa da Jana.
        $this->app->tag([\Modules\Financeiro\Services\Jana\TituloAoLado::class, \Modules\Financeiro\Services\Jana\CaixaAoLado::class], \App\Contracts\Jana\FichaAoLado::TAG);
        // UC-JUNICA-31: o título pedido na conversa da Jana abre ao lado (pelo número ou pelo cliente/fornecedor).
        $this->app->tag([\Modules\Financeiro\Services\Jana\TituloEncontradoAoLado::class], \App\Contracts\Jana\EncontraAoLado::TAG);
        // UC-JUNICA-31: o caixa previsto pedido na conversa da Jana abre ao lado ("o caixa da semana").
        $this->app->tag([\Modules\Financeiro\Services\Jana\CaixaEncontradoAoLado::class], \App\Contracts\Jana\EncontraAoLado::TAG);
        // UC-JUNICA-65: a foto de nota vira o rascunho da conta a pagar, que abre ao lado da conversa da Jana.
        $this->app->singleton(\Modules\Financeiro\Services\Jana\ContaPagarDaNota::class);
        $this->app->bind(\App\Contracts\Jana\NotaParaLancar::class, \Modules\Financeiro\Services\Jana\ContaPagarDaNota::class);
        $this->app->tag([\Modules\Financeiro\Services\Jana\ContaPagarDaNota::class], \App\Contracts\Jana\FichaAoLado::TAG);
    }

    /**
     * Register commands in the format of Command::class
     */
    protected function registerCommands(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([
                \Modules\Financeiro\Console\Commands\InstallCommand::class,
                // US-FIN-072 — prévia (só --dry-run) do ajuste por retenção da NFS-e.
                \Modules\Financeiro\Console\Commands\IssRetidoAjusteCommand::class,
                // ADR 0482 D-G6 — simulação (só --dry-run) das regras D4, D2 e D3 na DRE, por mês.
                \Modules\Financeiro\Console\Commands\SimularRegrasDreCommand::class,
                // 2026-12-10 — antes → depois (só leitura) do recebido/pago no período: cálculos atuais × regra única.
                \Modules\Financeiro\Console\Commands\SimularRegraRecebidoCommand::class,
                // ADR 0482 D2 — liga por empresa e regulariza (dry-run por padrão).
                \Modules\Financeiro\Console\Commands\AplicarRegraD2Command::class,
                // US-FIN-110 / ADR 0482 D9 — ICMS-ST fora da receita: prévia, e desligar/religar numa empresa (dry-run por padrão).
                \Modules\Financeiro\Console\Commands\AplicarRegraD9Command::class,
                // UC-FJV-06 — baixa os pagamentos de venda/compra a receber que ficaram sem baixa (simula por padrão).
                \Modules\Financeiro\Console\Commands\BaixarPagamentosSemBaixaCommand::class,
                // UC-FDC-01 — abate como desconto concedido a sobra de centavos do título de venda paga (simula por padrão).
                \Modules\Financeiro\Console\Commands\AbaterSobraComoDescontoCommand::class,
                // Wave 17 D9.c — Health check do módulo (governance v3 saturação 66→81).
                \Modules\Financeiro\Console\Commands\FinanceiroHealthCommand::class,
                // Conferência baixas × títulos × vendas × caixa (só leitura; o agendamento nasce desligado).
                \Modules\Financeiro\Console\Commands\ConferirDinheiroCommand::class,
                // US-FIN-109 — cada venda, compra e despesa chegou à DRE? (só leitura, sem agendamento).
                \Modules\Financeiro\Console\Commands\ConferirDreCommand::class,
                // US-FIN-099 — liga e desliga por empresa as funções novas.
                \Modules\Financeiro\Console\Commands\RecursosDoFinanceiroCommand::class,
                \Modules\Financeiro\Console\Commands\ConciliarSozinhoCommand::class,
                \Modules\Financeiro\Console\Commands\AvisoDoDiaCommand::class,
                // Backfill plano_conta_id em titulos NULL — DRE depende disso.
                // Wagner 2026-05-20: 18.054 titulos biz=4 com plano_conta_id NULL
                // (criados antes do schema fin_planos_conta). DRE renderiza vazia.
                \Modules\Financeiro\Console\Commands\BackfillPlanoContaCommand::class,
                // Wagner 2026-05-21 Fase 5 deprecação legacy — bridge transactions
                // tipo expense (core UltimatePOS) → fin_titulos AP (Financeiro).
                // Idempotente via UNIQUE(business_id, origem, origem_id, parcela_numero).
                \Modules\Financeiro\Console\Commands\BridgeExpenseToTitulosCommand::class,
                // Incidente num_uf #2279/#2280 — re-sincroniza fin_titulos inflados
                // com o final_total JÁ CORRIGIDO do core. O fix do core (#2280) foi
                // UPDATE direto (não dispara Observer), deixando o espelho fin_titulos
                // congelado no valor-lixo. DRY-RUN default, --business Tier 0, append-only.
                \Modules\Financeiro\Console\Commands\ResyncFromCoreCommand::class,
                // Fase 2 ADR 0236 — backfill OFX (fin_bank_statement_lines) →
                // fin_extrato_lancamentos (canônica). Idempotente, --business
                // obrigatório (Tier 0), --dry default-seguro. Unifica external_id.
                \Modules\Financeiro\Console\Commands\BackfillExtratoOfxCommand::class,
                // US-FIN-070 — custeio RKW do mês, só leitura (aplicar é ação na tela).
                \Modules\Financeiro\Console\Commands\CusteioRkwCommand::class,
                // US-FIN-078 — DDA → contas a pagar sugeridas (FINANCEIRO_DDA_ENABLED, default OFF).
                \Modules\Financeiro\Console\Commands\DdaSyncCommand::class,
                // US-FIN-071 · UC-FLX-29 — régua de cobrança D+1/D+5/D+15 (default OFF por business).
                \Modules\Financeiro\Console\Commands\ReguaCobrancaCommand::class,
                // Régua de atraso — % dos títulos ainda em aberto em D+10/D+30, só leitura.
                \Modules\Financeiro\Console\Commands\ReguaMedirCommand::class,
                // US-FIN-079 — confirma no banco os pagamentos de título aguardando e baixa os pagos.
                \Modules\Financeiro\Console\Commands\PagamentosBancoSyncCommand::class,
                // US-FIN-074 — extrato Pluggy (Open Finance) → fin_extrato_lancamentos.
                \Modules\Financeiro\Console\Commands\PluggySyncCommand::class,
                \Modules\Financeiro\Console\Commands\ImportarExtratoOfxCommand::class,
                // 2026-11-03 — devoluções antigas abatem o título da venda (dry-run por padrão).
                \Modules\Financeiro\Console\Commands\DevolucoesAbaterCommand::class,
                // 2026-11-13 — títulos RECEBIDA do Delphi gravados como pagar (dry-run por padrão).
                \Modules\Financeiro\Console\Commands\CorrigirTipoLegadoCommand::class,
                // US-FIN-092 — título importado deixa de contar como recebimento de venda alheia (simula por padrão).
                \Modules\Financeiro\Console\Commands\SoltarTituloImportadoCommand::class,
                // 2026-11-27 — remove os dados [TESTE] do FinanceiroDemoSeeder (dry-run por padrão).
                \Modules\Financeiro\Console\Commands\DemoLimparCommand::class,
                // US-FIN-058 — mensalidade importada deixa de apontar para a fatura de outro cliente (simula por padrão).
                \Modules\Financeiro\Console\Commands\CorrigirLigacaoMensalidadeCommand::class,
                // 2026-11-27 — dá/revoga financeiro.* direto a um usuário de teste (dry-run por padrão).
                \Modules\Financeiro\Console\Commands\DemoAcessoCommand::class,
            ]);
        }
    }

    /**
     * Register command Schedules.
     */
    protected function registerCommandSchedules(): void
    {
        // US-FIN-071 · UC-FLX-29 — régua de cobrança diária. O comando só enfileira job para
        // business com a régua LIGADA em common_settings (default OFF), então agendar não envia
        // nada a ninguém até o negócio ligar.
        $this->callAfterResolving(\Illuminate\Console\Scheduling\Schedule::class, function ($schedule): void {
            //
            // 2026-11-05 (auditoria lote 1.3): os 3 só rodam em produção (`APP_ENV=live`, o
            // padrão do app/Console/Kernel.php). Sem isso qualquer ambiente com cron (staging,
            // local) rodaria a régua e as consultas ao banco e à Pluggy.
            $schedule->command('financeiro:regua-cobranca')
                ->dailyAt('09:00')
                ->environments(['live'])
                ->withoutOverlapping()
                ->onOneServer();

            // US-FIN-074 — extrato Pluggy. Só roda com PLUGGY_ENABLED=true (default false); depois
            // do sync Inter das 07:00, para a conciliação abrir o dia com as duas fontes.
            $schedule->command('financeiro:pluggy-sync')
                ->dailyAt('07:15')
                ->environments(['live'])
                ->when(fn () => (bool) config('financeiro.pluggy.enabled', false))
                ->withoutOverlapping()
                ->onOneServer();

            // US-FIN-079 — confirmação dos pagamentos pelo banco. Só consulta (nunca envia) e só
            // com FINANCEIRO_PAGAMENTO_BANCO_ENABLED=true (default false).
            $schedule->command('financeiro:pagamentos-banco-sync')
                ->everyFifteenMinutes()
                ->environments(['live'])
                ->when(fn () => (bool) config('financeiro.pagamento_banco.enabled', false))
                ->withoutOverlapping()
                ->onOneServer();

            // US-FIN-102 — aviso da manhã no sino, só nas empresas que ligaram a função (nasce desligada).
            $schedule->command('financeiro:aviso-do-dia')
                ->dailyAt('07:00')
                ->environments(['live'])
                ->withoutOverlapping()
                ->onOneServer();

            // Conferência do dinheiro, só leitura, depois do backup das 01:30 e antes do expediente.
            // Ligada por padrão (2026-12-24 [W]); desliga com FINANCEIRO_CONFERENCIA_DIARIA_ENABLED=false.
            $schedule->command('financeiro:conferir-dinheiro --avisar')
                ->dailyAt('05:40')
                ->environments(['live'])
                ->when(fn () => (bool) config('financeiro.conferencia_diaria.enabled', false))
                ->withoutOverlapping()
                ->onOneServer();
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
        // 2026-11-05 (auditoria lote 1.3): sem `publishes` de config. O destino seria
        // config/financeiro.php, que já existe na raiz com outras chaves (pluggy, conciliacao,
        // extrato_bancos); um `vendor:publish --tag=config --force` o trocaria pelo do módulo.
        // As duas fontes convivem pelo merge: a raiz ganha nas chaves que ela define.
        $this->mergeConfigFrom(module_path($this->moduleName, 'Config/config.php'), $this->moduleNameLower);

        // Config/retention.php nunca era carregado: `config('financeiro.retention.*')` voltava
        // sempre o default, e o check 6 do FinanceiroHealthCommand lia uma chave inexistente.
        $this->mergeConfigFrom(module_path($this->moduleName, 'Config/retention.php'), $this->moduleNameLower.'.retention');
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

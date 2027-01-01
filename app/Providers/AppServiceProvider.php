<?php

namespace App\Providers;

use App\Domain\Fsm\Support\FsmAuthorizationFlag;
use App\Observers\ActivityCauserKindObserver;
use App\System;
use Illuminate\Support\Facades\Queue;
use App\Utils\ModuleUtil;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Spatie\Activitylog\Models\Activity;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Filesystem;
use Spatie\Dropbox\Client as DropboxClient;
use Spatie\FlysystemDropbox\DropboxAdapter;

use Laravel\Passport\Console\ClientCommand;
use Laravel\Passport\Console\InstallCommand;
use Laravel\Passport\Console\KeysCommand;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        ini_set('memory_limit', '-1');
        set_time_limit(0);

        // ADR 0453 — job com $businessId roda com essa empresa no ContextoEmpresa (fila e síncrono).
        \Illuminate\Support\Facades\Bus::pipeThrough([\App\Tenancy\DefinirContextoEmpresaDoJob::class]);

        // UC-SEGU-38 · quem não vê o documento, o limite ou o salário também não troca, por nenhum caminho.
        \App\Contact::updating(fn (\App\Contact $c) => \App\Services\Acesso\CamposSensiveis::segurar($c));
        \App\User::updating(fn (\App\User $u) => \App\Services\Acesso\CamposSensiveis::segurar($u));

        // UC-SITU-04 · com a regra da plataforma ligada, as empresas se revezam na fila do banco; desligada, é a fila de sempre.
        $this->callAfterResolving('queue', fn ($fila) => $fila->addConnector('database', fn () => new \App\Services\Fila\ConectorDaFila($this->app['db'])));
        \Illuminate\Queue\Queue::createPayloadUsing(fn ($conexao, $fila, array $pacote): array => \App\Services\Fila\FilaEmRodizio::marca($pacote['data']['command'] ?? null));

        /*
         * VISREG — congela o relógio do PHP DO PROCESSO QUE SERVE O REQUEST.
         *
         * As suítes de baseline chamam `Carbon::setTestNow('2026-06-11 12:00:00')` no
         * beforeEach, mas isso NÃO alcança quem renderiza a tela: o test process e o
         * servidor do Pest Browser são PROCESSOS SEPARADOS — o próprio
         * IsolatedStatesBaselineTest.php:59-61 registra isso ("o browser (subprocesso)
         * usa MySQL […] mas o test process usa sqlite :memory:"). Por isso a baseline
         * saía com um mês e o run com outro, e nenhum dos dois era Junho.
         *
         * Aqui a ponta do servidor é fechada: no boot, antes de qualquer controller,
         * o `now()`/`Carbon::now()` do processo que responde o request passa a devolver
         * o MESMO instante que o browser recebe via resources/visreg/freeze-clock.js.
         * Fecha casos server-side como o header de período do Financeiro
         * (Modules/Financeiro/Http/Controllers/UnificadoController.php:300 —
         * `$start->locale('pt_BR')->isoFormat('MMMM YYYY')` → "Agosto 2026").
         *
         * GUARDA dupla (igual VisregStateMiddleware + o Blade): nunca em produção e só
         * com a env VISREG_FREEZE_CLOCK, que só existe no .env do job visual-regression.
         *
         * ⚠️ ALCANCE: `setTestNow` governa `now()`, `Carbon::now()` e o facade `Date`.
         * NÃO governa `time()`, `date()`, `new DateTime()` nem `NOW()` do MySQL — se um
         * caso desses aparecer numa baseline, o sintoma volta e este comentário é o
         * ponteiro.
         */
        $visregFreeze = config('visreg.freeze_clock');

        if (! $this->app->isProduction() && is_string($visregFreeze) && $visregFreeze !== '') {
            \Illuminate\Support\Carbon::setTestNow($visregFreeze);
        }

        if (config('app.debug')) {
            error_reporting(E_ALL & ~E_USER_DEPRECATED);
        } else {
            error_reporting(0);
        }

        // Força root URL canônica — Ziggy/asset() leem do request context por padrão,
        // o que faz request acidental em /public/X gerar URLs com /public na base.
        // forceRootUrl trava na config app.url, eliminando hierarquia duplicada.
        // Ref: tighten/ziggy #110, #205, #410.
        if (! empty(config('app.url'))) {
            \URL::forceRootUrl(self::raizDaRequisicao((string) config('app.url'), request()->getHost()));
        }

        $url = parse_url(config('app.url'));

        if (! empty($url['scheme']) && $url['scheme'] == 'https') {
            \URL::forceScheme('https');
        }

        if (request()->has('lang')) {
            \App::setLocale(request()->get('lang'));
        }

        //In Laravel 5.6, Blade will double encode special characters by default. If you would like to maintain the previous behavior of preventing double encoding, you may add Blade::withoutDoubleEncoding() to your AppServiceProvider boot method.
        Blade::withoutDoubleEncoding();

        //Laravel 5.6 uses Bootstrap 4 by default. Shift did not update your front-end resources or dependencies as this could impact your UI. If you are using Bootstrap and wish to continue using Bootstrap 3, you should add Paginator::useBootstrapThree() to your AppServiceProvider boot method.
        Paginator::useBootstrapThree();

        \Illuminate\Pagination\Paginator::useBootstrap();

        // Dropbox service provider
        Storage::extend('dropbox', function ($app, $config) {
            $adapter = new DropboxAdapter(new DropboxClient(
                $config['authorization_token']
            ));
 
            return new FilesystemAdapter(
                new Filesystem($adapter, $config),
                $adapter,
                $config
            );
        });


        $asset_v = config('constants.asset_version', 1);
        View::share('asset_v', $asset_v);

        // Share the list of modules enabled in sidebar
        View::composer(
            ['*'],
            function ($view) {
                $enabled_modules = ! empty(session('business.enabled_modules')) ? session('business.enabled_modules') : [];

                $__is_pusher_enabled = isPusherEnabled();

                if (! Auth::check()) {
                    $__is_pusher_enabled = false;
                }

                $view->with('enabled_modules', $enabled_modules);
                $view->with('__is_pusher_enabled', $__is_pusher_enabled);
            }
        );

        View::composer(
            ['layouts.*'],
            function ($view) {
                if (isAppInstalled()) {
                    $keys = ['additional_js', 'additional_css'];
                    $__system_settings = System::getProperties($keys, true);

                    //Get js,css from modules
                    $moduleUtil = new ModuleUtil;
                    $module_additional_script = $moduleUtil->getModuleData('get_additional_script');
                    $additional_views = [];
                    $additional_html = '';
                    foreach ($module_additional_script as $key => $value) {
                        if (! empty($value['additional_js'])) {
                            if (isset($__system_settings['additional_js'])) {
                                $__system_settings['additional_js'] .= $value['additional_js'];
                            } else {
                                $__system_settings['additional_js'] = $value['additional_js'];
                            }
                        }
                        if (! empty($value['additional_css'])) {
                            if (isset($__system_settings['additional_css'])) {
                                $__system_settings['additional_css'] .= $value['additional_css'];
                            } else {
                                $__system_settings['additional_css'] = $value['additional_css'];
                            }
                        }
                        if (! empty($value['additional_html'])) {
                            $additional_html .= $value['additional_html'];
                        }
                        if (! empty($value['additional_views'])) {
                            $additional_views = array_merge($additional_views, $value['additional_views']);
                        }
                    }

                    $view->with('__additional_views', $additional_views);
                    $view->with('__additional_html', $additional_html);
                    $view->with('__system_settings', $__system_settings);
                }
            }
        );

        //This will fix "Specified key was too long; max key length is 767 bytes issue during migration"
        Schema::defaultStringLength(191);

        //Blade directive to format number into required format.
        Blade::directive('num_format', function ($expression) {
            return "number_format($expression, session('business.currency_precision', 2), session('currency')['decimal_separator'], session('currency')['thousand_separator'])";
        });

        //Blade directive to format quantity values into required format.
        Blade::directive('format_quantity', function ($expression) {
            return "number_format($expression, session('business.quantity_precision', 2), session('currency')['decimal_separator'], session('currency')['thousand_separator'])";
        });

        //Blade directive to return appropiate class according to transaction status
        Blade::directive('transaction_status', function ($status) {
            return "<?php if($status == 'ordered'){
                echo 'bg-aqua';
            }elseif($status == 'pending'){
                echo 'bg-red';
            }elseif ($status == 'received') {
                echo 'bg-light-green';
            }?>";
        });

        //Blade directive to return appropiate class according to transaction status
        Blade::directive('payment_status', function ($status) {
            return "<?php if($status == 'partial'){
                echo 'bg-aqua';
            }elseif($status == 'due'){
                echo 'bg-yellow';
            }elseif ($status == 'paid') {
                echo 'bg-light-green';
            }elseif ($status == 'overdue') {
                echo 'bg-red';
            }elseif ($status == 'partial-overdue') {
                echo 'bg-red';
            }?>";
        });

        //Blade directive to display help text.
        Blade::directive('show_tooltip', function ($message) {
            return "<?php
                if(session('business.enable_tooltip')){
                    echo '<i class=\"fa fa-info-circle text-info hover-q no-print \" aria-hidden=\"true\" 
                    data-container=\"body\" data-toggle=\"popover\" data-placement=\"auto bottom\" 
                    data-content=\"' . $message . '\" data-html=\"true\" data-trigger=\"hover\"></i>';
                }
                ?>";
        });

        // Diretivas de formato de data — usam date_format do business da sessão,
        // com fallback pra config('constants.default_date_format') quando session
        // está vazia (ex: /superadmin não passa pelo SetSessionData middleware →
        // session('business.date_format') === null → Carbon::format(null) TypeError).
        // Hotfix superadmin 500: 2026-05-21.
        // O formato é lido ao MOSTRAR, nunca aqui fora: a view compilada fica guardada e serve a todas as empresas.
        Blade::directive('format_date', function ($date) {
            if (! empty($date)) {
                return "\Carbon::createFromTimestamp(strtotime($date))->format(session('business.date_format', config('constants.default_date_format', 'd/m/Y')))";
            } else {
                return null;
            }
        });

        Blade::directive('format_time', function ($date) {
            if (! empty($date)) {
                return "\Carbon::createFromTimestamp(strtotime($date))->format((session('business.time_format') == 24 ? 'H:i' : 'h:i A'))";
            } else {
                return null;
            }
        });

        Blade::directive('format_datetime', function ($date) {
            if (! empty($date)) {
                return "\Carbon::createFromTimestamp(strtotime($date))->format(session('business.date_format', config('constants.default_date_format', 'd/m/Y')) . ' ' . (session('business.time_format') == 24 ? 'H:i' : 'h:i A'))";
            } else {
                return null;
            }
        });

        // Diretiva pra retornar "agora" SEM o shift +3h intencional do format_datetime.
        // Use em campos pre-preenchidos com NOW (ex: paid_on no payment_row_form).
        // Ver feedback_format_now_local_e_default_datetime na auto-memoria.
        Blade::directive('format_now_local', function () {
            return "\Carbon::now()->format(session('business.date_format', config('constants.default_date_format', 'd/m/Y')) . ' ' . (session('business.time_format') == 24 ? 'H:i' : 'h:i A'))";
        });

        //Blade directive to format currency.
        Blade::directive('format_currency', function ($number) {
            return '<?php 
            $formated_number = "";
            if (session("business.currency_symbol_placement") == "before") {
                $formated_number .= session("currency")["symbol"] . " ";
            } 
            $formated_number .= number_format((float) '.$number.', session("business.currency_precision", 2) , session("currency")["decimal_separator"], session("currency")["thousand_separator"]);

            if (session("business.currency_symbol_placement") == "after") {
                $formated_number .= " " . session("currency")["symbol"];
            }
            echo $formated_number; ?>';
        });

        $this->registerCommands();

        // US-AUDIT-006: resolve causer_kind + agent_run_id em activity_log
        // automaticamente baseado no contexto (web user / agent IA / system / api).
        // Ref: ADR 0127 §princípio 3 (causer dual)
        Activity::observe(ActivityCauserKindObserver::class);
        foreach (\App\Observers\ExclusaoNaTrilhaObserver::CADASTROS as $cadastro) {
            $cadastro::observe(\App\Observers\ExclusaoNaTrilhaObserver::class);
        }

        // UC-MODIF-17: antes da margem mínima, que mede o insumo que vai sair.
        \App\Transaction::observe(\App\Observers\InsumoDoRascunhoObserver::class);

        // UC-DRAFT-05: orçamento abaixo da margem mínima da empresa só vira venda com
        // `sell.aprovar_margem_baixa`. Sem margem configurada, não age.
        \App\Transaction::observe(\App\Observers\TransactionMargemMinimaObserver::class);

        // Decisão [W] 2026-11-26: a saída efetivada (ou o cancelamento) tira a quantidade do saldo
        // reservado da venda, sem baixar de novo. Ver ReservaDaVendaObserver.
        \App\Transaction::observe(\App\Observers\ReservaDaVendaObserver::class);
        // UC-VLOJ-427: trocar a vendedora na edição da venda desfaz a divisão entre vendedoras.
        \App\Transaction::updated(static fn (\App\Transaction $t) => \App\Services\Loja\VendaDividida::aoTrocarVendedora($t));

        // UC-VLOJ-212: venda cancelada ou excluída devolve o uso do cupom. Ver BeneficiosDaVendaObserver.
        \App\Transaction::observe(\App\Observers\BeneficiosDaVendaObserver::class);
        // US-ESTOQUE-012: trilha dos documentos de compra, só na empresa que ligou.
        \App\Transaction::observe(\App\Observers\TrilhaDeComprasObserver::class);
        // US-ESTOQUE-014: mês fechado pela empresa não muda, seja qual for a tela, a importação ou a API.
        $this->app->scoped(\App\Services\Suprimentos\PeriodoDoEstoque::class);
        // US-ESTOQUE-016: a regra da empresa é lida uma vez por pedido, não uma por linha da lista.
        $this->app->scoped(\App\Services\Suprimentos\DataDoDocumento::class);
        \App\Transaction::saving(static fn (\App\Transaction $t) => app(\App\Services\Suprimentos\PeriodoDoEstoque::class)->doDocumento($t));
        \App\Transaction::deleting(static fn (\App\Transaction $t) => app(\App\Services\Suprimentos\PeriodoDoEstoque::class)->doDocumento($t, true));
        // US-ESTOQUE-020: do local marcado como "não vende" não sai venda, seja qual for a tela, a importação ou a API.
        \App\Transaction::saving(static fn (\App\Transaction $t) => app(\App\Services\Suprimentos\LocalForaDaVenda::class)->daVenda($t));

        // FSM (parecer juiz 2026-07-21): zera o singleton FsmAuthorizationFlag
        // ANTES de cada job — impede que uma flag não-consumida (exceção antes
        // do save, self-transition não-dirty, Titulo sem guard) vaze autorização
        // de transição FSM pro job SEGUINTE do mesmo worker longevo (Horizon/
        // queue:work persistente). Par do listener Octane em config/octane.php.
        Queue::before(fn () => FsmAuthorizationFlag::reset());
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // Versões dos módulos: uma leitura por pedido, refeita depois de qualquer escrita em `system`.
        $this->app->scoped(\App\System::VERSOES, fn () => array_change_key_case(\App\System::query()->where('key', 'like', '%\\_version')->pluck('value', 'key')->all()));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\QueryExecuted::class, function ($q): void {
            if ($this->app->resolved(\App\System::VERSOES) && preg_match('/^\s*(insert|update|delete|replace|truncate)\b.{0,40}`?system`?\b/i', $q->sql) === 1) {
                $this->app->forgetInstance(\App\System::VERSOES);
            }
        });

        // Menu mais rápido: pastas dos módulos lidas uma vez e permissão achada pelo nome. O pacote dos módulos cria um
        // objeto novo a cada `app('modules')`; aqui é sempre o mesmo. `extend` vale mesmo que o pacote registre depois.
        $modulos = null;
        $this->app->extend(\Nwidart\Modules\Contracts\RepositoryInterface::class, function ($de, $app) use (&$modulos) {
            return $modulos ??= new \App\Support\Rapidez\ModulosUmaVez($app, $app['config']->get('modules.paths.modules'));
        });
        \Illuminate\Support\Facades\Facade::clearResolvedInstance('modules');
        $this->app->extend(\Spatie\Permission\PermissionRegistrar::class, fn ($de, $app) => new \App\Support\Rapidez\PermissoesPorNome($app->make('cache')));

        // O mapa de rotas que vai em toda página (`@routes`) fica guardado pronto até a próxima publicação.
        $this->app->bind(\Tighten\Ziggy\BladeRouteGenerator::class, \App\Support\Rapidez\MapaDeRotasPronto::class);

        // Um por pedido: quem substitui quem é lido uma vez só.
        $this->app->scoped(\App\Services\Acesso\Substituicao::class);

        // Why: Laravel auto-deteta `resources/lang/` se existir, senao `lang/`
        // (Foundation\Application::bindPathsInContainer). Como o servidor mantem
        // `resources/lang/` legado do UltimatePOS pre-Laravel 9 + tambem `lang/`,
        // o auto-detect cai sempre no legado e ignora as traducoes atualizadas.
        // Forcar o path canonico Laravel 9+ resolve definitivamente (sem precisar
        // deletar `resources/lang/` no servidor — fica como fallback historico).
        $this->app->useLangPath($this->app->basePath('lang'));

        // FeatureFlagService singleton — US-INFRA-001 (GrowthBook self-hosted).
        $this->app->singleton(\App\Services\FeatureFlagService::class);

        // Contratos da aba Tarefas do app das lojas: o Essentials e o Ponto registram a
        // implementação real no próprio ServiceProvider. `bindIf` deixa a vazia como padrão
        // sem sobrescrever a do módulo, qualquer que seja a ordem dos providers.
        $this->app->bindIf(\App\Contracts\Tarefas\TarefasEssentials::class, \App\Contracts\Tarefas\Nulo\SemTarefasEssentials::class);
        // US-PCP-037: a aba Tarefas da Produção lê e grava as tarefas do Essentials só por aqui.
        $this->app->bindIf(\App\Contracts\Tarefas\TarefasDaProducao::class, \App\Contracts\Tarefas\Nulo\SemTarefasDaProducao::class);
        $this->app->bindIf(\App\Contracts\Tarefas\JustificativasPonto::class, \App\Contracts\Tarefas\Nulo\SemJustificativasPonto::class);
        $this->app->bindIf(\App\Contracts\Tarefas\PedidosDoCliente::class, \App\Contracts\Tarefas\Nulo\SemPedidosDoCliente::class);
        $this->app->bindIf(\App\Contracts\Tarefas\AvisoDoSistema::class, \App\Contracts\Tarefas\Nulo\SemAvisoDoSistema::class);
        $this->app->bindIf(\App\Contracts\Tarefas\EsqueceQuemPediu::class, \App\Contracts\Tarefas\Nulo\NadaAEsquecer::class);
        $this->app->bindIf(\App\Contracts\Tarefas\LiberacaoPorEtapas::class, \App\Contracts\Tarefas\Nulo\NadaLiberado::class);
        $this->app->bindIf(\App\Contracts\Tarefas\FechaCiclo::class, \App\Contracts\Tarefas\Nulo\SemCiclos::class);
        $this->app->bindIf(\App\Contracts\Tarefas\PapeisDaEquipe::class, \App\Contracts\Tarefas\Nulo\TodosOsPapeis::class);
        $this->app->bindIf(\App\Contracts\Tarefas\ProgramaInstalado::class, \App\Contracts\Tarefas\Nulo\SemProgramaInstalado::class);
        // Busca de CEP do app das lojas: o Crm registra a implementação real; sem ele, nunca acha.
        $this->app->bindIf(\App\Contracts\Enderecos\BuscaCep::class, \App\Contracts\Enderecos\Nulo\SemBuscaCep::class);
        // Fila do gestor do REP-P (tela 39) e chat com a Jana (tela 25) do app: o Ponto e a Jana
        // registram a implementação real; sem o módulo, nada a ver.
        $this->app->bindIf(\App\Contracts\Ponto\FilaGestorPonto::class, \App\Contracts\Ponto\Nulo\SemFilaGestorPonto::class);
        $this->app->bindIf(\App\Contracts\Ponto\PessoasNoPonto::class, \App\Contracts\Ponto\Nulo\NinguemNoPonto::class);
        $this->app->bindIf(\App\Contracts\Rh\LicencasDaEquipe::class, \App\Contracts\Rh\Nulo\SemLicencas::class);
        // Tarefa ligada à OS (US-ESS-024): a Produção registra a implementação real; sem ela, a tarefa segue avulsa.
        $this->app->bindIf(\App\Contracts\Producao\OrdemDaTarefa::class, \App\Contracts\Producao\Nulo\SemOrdemDaTarefa::class);
        $this->app->bindIf(\App\Contracts\Chat\ChatAssistente::class, \App\Contracts\Chat\Nulo\SemChatAssistente::class);
        // Cobrança pelo app (tela 15): o PaymentGateway registra a implementação real; sem ele,
        // gerar/consultar/cancelar respondem 503 sem_configuracao.
        $this->app->bindIf(\App\Contracts\Cobranca\CobrancaDoApp::class, \App\Contracts\Cobranca\Nulo\SemCobrancaDoApp::class);
        // Avançar etapa da OS pelo app (tela 03): a OficinaAuto registra a implementação real;
        // sem ela, nenhuma OS é encontrada.
        $this->app->bindIf(\App\Contracts\Oficina\AcoesOs::class, \App\Contracts\Oficina\Nulo\SemAcoesOs::class);

        // Situação da cobrança na folha da OS: quem responde é o Financeiro.
        $this->app->bindIf(\App\Contracts\Financeiro\CobrancaDasVendas::class, \App\Contracts\Financeiro\Nulo\SemCobrancaDasVendas::class);
        $this->app->bindIf(\App\Contracts\Financeiro\RecebidoAntesDaVenda::class, \App\Contracts\Financeiro\Nulo\SemRecebidoAntesDaVenda::class);
        $this->app->bindIf(\App\Contracts\Financeiro\ReceitaAvulsa::class, \App\Contracts\Financeiro\Nulo\SemReceitaAvulsa::class);
        $this->app->bindIf(\App\Contracts\Financeiro\ContaAReceberDaOrigem::class, \App\Contracts\Financeiro\Nulo\SemContaAReceber::class);
        $this->app->bindIf(\App\Contracts\Financeiro\RecebeParcelaDoAcordo::class, \App\Contracts\Financeiro\Nulo\SemParcelaDeAcordo::class);
        // Anexos da OS pelo app (P2, tela 03): o módulo Arquivos registra a implementação real;
        // sem ele, o envio responde 503 sem_configuracao e o conteúdo, 404.
        $this->app->bindIf(\App\Contracts\Arquivos\AnexosDoApp::class, \App\Contracts\Arquivos\Nulo\SemAnexosDoApp::class);
        // Área `atendimento` do Início do app (tela 41): o Whatsapp registra a implementação real;
        // sem ele, a área não aparece.
        $this->app->bindIf(\App\Contracts\Atendimento\AtendimentoDoApp::class, \App\Contracts\Atendimento\Nulo\SemAtendimentoDoApp::class);
        // Nota em rascunho da condicional e da transferência (UC-VLOJ-650 a 669): o NfeBrasil registra a implementação
        // real; sem ele, a tela diz o que falta e nada é preparado.
        $this->app->bindIf(\App\Contracts\Fiscal\RascunhosDeNota::class, \App\Contracts\Fiscal\Nulo\SemRascunhosDeNota::class);
        // Etapa do laudo (E1 · ADR 0478): o Associacoes registra a implementação real; sem ele,
        // nada avança. Quem chama (Fisio, ServicoSocial) resolve sempre, sem `bound()`.
        $this->app->bindIf(\App\Contracts\Saude\EtapaDoLaudo::class, \App\Contracts\Saude\Nulo\SemEtapaDoLaudo::class);
        // Projetos e emendas da Captação vistos pela associação (D5 · ADR 0485): a Captação registra
        // a implementação real; sem ela, a associação não mostra projeto nem emenda.
        $this->app->bindIf(\App\Contracts\Rede\ProjetosDaCaptacao::class, \App\Contracts\Rede\Nulo\SemProjetosDaCaptacao::class);
        // Bens emprestados a associado (US-ASSOC-062): o Patrimônio registra a implementação real; sem ele,
        // a associação não oferece empréstimo.
        $this->app->bindIf(\App\Contracts\Patrimonio\EmprestimoDeBens::class, \App\Contracts\Patrimonio\Nulo\SemPatrimonio::class);
        // A Jana pergunta ao motor de decisão, só leitura (UC-MOTOR-179): a Forja registra a
        // implementação real; sem ela, ninguém tem o motor e a Jana nem oferece a pergunta.
        $this->app->bindIf(\App\Contracts\Motor\TelaDoDono::class, \App\Contracts\Motor\Nulo\SemTelaDoDono::class);
        // O que a Jana monta pela conversa entra em Artefatos (UC-JUNICA-66): sem a Forja, nada se guarda.
        $this->app->bindIf(\App\Contracts\Motor\ArtefatoDaConversa::class, \App\Contracts\Motor\Nulo\SemArtefatoDaConversa::class);
        // Trabalhos longos do mês para Ajustes › Plano da Jana (UC-JUNICA-49): sem a Forja, nenhum.
        $this->app->bindIf(\App\Contracts\Motor\TrabalhosLongosDoMes::class, \App\Contracts\Motor\Nulo\SemTrabalhosLongosDoMes::class);
        // Atendimento (US-WA-335): artigos vêm do módulo KB e chamados do VozDoCliente; sem eles, a caixa segue sem.
        $this->app->bindIf(\App\Contracts\Artigos\ArtigosDaBase::class, \App\Contracts\Artigos\Nulo\SemArtigos::class);
        $this->app->bindIf(\App\Contracts\Chamados\ChamadoDoAtendimento::class, \App\Contracts\Chamados\Nulo\SemChamados::class);
        $this->app->bindIf(\App\Contracts\Chamados\ConversaDoChamado::class, \App\Contracts\Chamados\Nulo\SemConversa::class);
        $this->app->bindIf(\App\Contracts\Chamados\PrazoDoChamado::class, \App\Contracts\Chamados\Nulo\SemPrazo::class);
        // Limite de IA da empresa (UC-IALIM-01): a Jana registra a implementação real; sem ela, a IA paga não roda.
        $this->app->bindIf(\App\Contracts\Ia\LimiteDeIa::class, \App\Contracts\Ia\Nulo\SemLimiteDeIa::class);
        $this->app->bindIf(\App\Contracts\Motor\ConversaDoMotor::class, \App\Contracts\Motor\Nulo\SemConversaDoMotor::class);
        // Orçamento pela conversa (RUNBOOK-tela-unica, etapa 7): a Forja monta o cartão; sem ela, ninguém pede.
        $this->app->bindIf(\App\Contracts\Motor\OrcamentoNaConversa::class, \App\Contracts\Motor\Nulo\SemOrcamentoNaConversa::class);
        // Instalações, visitas e pedidos na conversa (US-COMVIS-079): a Comunicação Visual responde; sem ela, ninguém pergunta.
        $this->app->bindIf(\App\Contracts\Motor\AtendenteDoCliente::class, \App\Contracts\Motor\Nulo\SemAtendenteDoCliente::class); // US-WA-333
        $this->app->bindIf(\App\Contracts\Motor\RuaNaConversa::class, \App\Contracts\Motor\Nulo\SemRuaNaConversa::class);
        // Memória única do dono (UC-MEM-11): a conversa da Jana lê o que ele disse e guarda como
        // palpite o que deduzir. Sem implementação, a Jana segue só com a memória dela.
        $this->app->bindIf(\App\Contracts\Motor\MemoriaDoDono::class, \App\Contracts\Motor\Nulo\SemMemoriaDoDono::class);
        // Um histórico só (UC-MOTOR-417): a Jana guarda o que o dono pergunta na tela do motor.
        $this->app->bindIf(\App\Contracts\Motor\HistoricoDaConversa::class, \App\Contracts\Motor\Nulo\SemHistoricoDaConversa::class);
        // ADR 0501: o cliente, a venda e o produto, que são do núcleo, abrem ao lado da conversa da Jana.
        $this->app->tag([\App\Services\Jana\ClienteAoLado::class, \App\Services\Jana\VendaAoLado::class, \App\Services\Jana\ProdutoAoLado::class], \App\Contracts\Jana\FichaAoLado::TAG);
        // US-FIN-105 (M43): provisão de férias e décimo terceiro no resultado do mês; vazio com a função desligada.
        $this->app->tag([\App\Services\Gestao\ProvisaoNoResultado::class], \App\Contracts\Financeiro\LinhasDoResultado::TAG);
        // UC-JUNICA-34/36: a Jana preenche a quantidade de um item da venda; a pessoa salva na edição ao lado.
        $this->app->tag([\App\Services\Jana\ItemDaVendaAoLado::class], \App\Contracts\Jana\PreencheAoLado::TAG);
        // UC-JUNICA-36 (estoque): a compra nova que a Jana preencheu abre ao lado; a pessoa confere e salva na tela de compra.
        $this->app->tag([\App\Services\Jana\CompraNovaAoLado::class], \App\Contracts\Jana\FichaAoLado::TAG);
        // UC-JUNICA-31: a venda pedida na conversa da Jana abre ao lado (a busca é a da lista de Pedidos).
        $this->app->tag([\App\Services\Jana\VendaEncontradaAoLado::class], \App\Contracts\Jana\EncontraAoLado::TAG);
        // UC-JUNICA-31: o cliente pedido na conversa da Jana abre ao lado (pelo nome, com "só os próprios").
        $this->app->tag([\App\Services\Jana\ClienteEncontradoAoLado::class], \App\Contracts\Jana\EncontraAoLado::TAG);
        // UC-JUNICA-31: o produto pedido na conversa da Jana abre ao lado (pelo código ou pelo nome).
        $this->app->tag([\App\Services\Jana\ProdutoEncontradoAoLado::class], \App\Contracts\Jana\EncontraAoLado::TAG);
        // Núcleo da gráfica V3 (US-SELL-083): a gaveta da venda mostra o painel da produção e o
        // cartão do gerente. A Produção e a Forja registram as implementações reais; sem elas, a
        // gaveta não mostra nem um nem outro.
        // US-SELL-087: preço da linha pelo cadastro da gráfica. Sem a Comunicação Visual, a linha segue como era.
        $this->app->bindIf(\App\Contracts\Grafica\PrecoPorMedida::class, \App\Contracts\Grafica\Nulo\SemPrecoPorMedida::class);
        $this->app->bindIf(\App\Contracts\Grafica\FuncoesDaGrafica::class, \App\Contracts\Grafica\Nulo\SemFuncoesDaGrafica::class);
        $this->app->bindIf(\App\Contracts\Producao\ProducaoDaVenda::class, \App\Contracts\Producao\Nulo\SemProducaoDaVenda::class);
        $this->app->bindIf(\App\Contracts\Producao\OrdensDaVendaEditada::class, \App\Contracts\Producao\Nulo\SemOrdensDaVendaEditada::class);
        $this->app->bindIf(\App\Contracts\Motor\CartoesDoTrabalho::class, \App\Contracts\Motor\Nulo\SemCartoesDoTrabalho::class);
        // Rascunhos do gerente para a tela dona (US-FORJA-014, onda D): proposta de preço do orçamento e
        // do produto, lista de ligação. Só leitura; a Forja registra a real, sem ela nenhum rascunho.
        $this->app->bindIf(\App\Contracts\Motor\RascunhosDoGerente::class, \App\Contracts\Motor\Nulo\SemRascunhosDoGerente::class);
        // Mensagem do motor a FUNCIONÁRIO, depois da aprovação do dono no cartão (US-FORJA-014, onda B):
        // o Whatsapp registra o canal de verdade; sem ele, só fica no log e nada sai.
        $this->app->bindIf(\App\Contracts\Atendimento\AvisaFuncionarioWhatsapp::class, \App\Contracts\Atendimento\Nulo\SoRegistraAvisoAoFuncionario::class);
    }

    /**
     * Register commands.
     *
     * @return void
     */
    protected function registerCommands()
    {
        $this->commands([
            InstallCommand::class,
            ClientCommand::class,
            KeysCommand::class,
        ]);
    }

    /**
     * Raiz das URLs (assets, redirect, route) de uma requisição. Nos sites da rede (config uniafibro.sites:
     * vivafibro.com.br, uniafibro.com.br, servidos por este app) a raiz é o próprio site: o app do paciente
     * abre lá (ADR 0488) e o navegador bloqueia o JavaScript em módulo vindo de outra origem sem CORS, o que
     * deixava a tela em branco (incidente 2026-12-05). O mesmo vale para o endereço do sistema com a marca
     * (config uniafibro.apps: app.vivafibro.com.br), senão todo link depois do login voltaria para
     * oimpresso.com. Fora deles, `app.url`.
     */
    public static function raizDaRequisicao(string $appUrl, string $host): string
    {
        $sites = array_map('strtolower', array_merge(
            array_keys((array) config('uniafibro.sites', [])),
            array_keys((array) config('uniafibro.apps', [])),
        ));
        $host = strtolower($host);

        return $host !== '' && in_array($host, $sites, true) ? 'https://'.$host : $appUrl;
    }
}

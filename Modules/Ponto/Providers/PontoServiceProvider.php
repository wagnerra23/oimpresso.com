<?php

namespace Modules\Ponto\Providers;

use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\ServiceProvider;

/**
 * ServiceProvider do módulo Ponto (ex-PontoWr2, renomeado em Fase 3.7 PR-2).
 *
 * Modelado conforme Modules/Jana/Providers/JanaServiceProvider.php (padrão
 * UltimatePOS). Não há RouteServiceProvider separado — as rotas são
 * carregadas via start.php (ver module.json "files").
 *
 * Note: config keys + URLs + permissions + lang dir mantêm prefixo `pontowr2.*`
 * por compatibilidade (rename PHP-only — ver plano §4 erratum).
 */
class PontoServiceProvider extends ServiceProvider
{
    /**
     * Middlewares aliasados pelo módulo.
     *
     * @var array
     */
    protected $middleware = [
        'Ponto' => [
            'ponto.access' => 'CheckPontoAccess',
        ],
    ];

    /**
     * @var bool
     */
    protected $defer = false;

    /**
     * Boot do módulo.
     */
    public function boot(Router $router): void
    {
        $this->registerTranslations();
        $this->registerConfig();
        $this->registerViews();
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');

        $this->registerMiddleware($this->app['router']);
        $this->registerBladeDirectives();
        $this->refazerDiasQuandoLicencaOuFeriadoMuda();
    }

    /**
     * Licença aprovada (ou cancelada) e feriado cadastrado depois mudam a conta de dias já
     * calculados. O HRM não conhece o Ponto: é o Ponto que escuta.
     */
    private function refazerDiasQuandoLicencaOuFeriadoMuda(): void
    {
        $dias = function ($m, ?int $userId): void {
            $datas = array_filter([$m->start_date, $m->end_date, $m->getOriginal('start_date'), $m->getOriginal('end_date')]);
            if (! $m->business_id || $datas === []) {
                return;
            }
            $datas = array_map(fn ($d) => \Carbon\Carbon::parse($d)->toDateString(), $datas);
            \Illuminate\Support\Facades\DB::afterCommit(fn () => app(\Modules\Ponto\Services\ApuracaoAutomatica::class)
                ->refazer((int) $m->business_id, $userId, min($datas), max($datas)));
        };

        \Modules\Essentials\Entities\EssentialsLeave::saved(function ($l) use ($dias) {
            if ($l->status === 'approved' || $l->getOriginal('status') === 'approved') {
                $dias($l, (int) $l->user_id);
            }
        });
        \Modules\Essentials\Entities\EssentialsLeave::deleted(fn ($l) => $l->status === 'approved' ? $dias($l, (int) $l->user_id) : null);
        \Modules\Essentials\Entities\EssentialsHoliday::saved(fn ($f) => $dias($f, null));
        \Modules\Essentials\Entities\EssentialsHoliday::deleted(fn ($f) => $dias($f, null));
    }

    /**
     * Register the service provider.
     */
    public function register(): void
    {
        // Implementa o contrato do núcleo da aba Tarefas do app das lojas (sobrepõe o vazio).
        $this->app->bind(\App\Contracts\Tarefas\JustificativasPonto::class, \Modules\Ponto\Services\JustificativasDoApp::class);
        // Fila do gestor do REP-P do app das lojas (tela 39).
        $this->app->bind(\App\Contracts\Ponto\FilaGestorPonto::class, \Modules\Ponto\Services\FilaGestorDoApp::class);
        // Férias e marcações para o painel do dono e o plano de férias.
        $this->app->bind(\App\Contracts\Ponto\PessoasNoPonto::class, \Modules\Ponto\Services\PessoasNoPontoService::class);

        $this->app->singleton(\Modules\Ponto\Services\ApuracaoService::class);
        // Parâmetros por empresa: `scoped` para o cache não sobreviver entre requests/jobs.
        $this->app->scoped(\Modules\Ponto\Services\ParametrosDaEmpresa::class);
        $this->app->singleton(\Modules\Ponto\Services\BancoHorasService::class);
        $this->app->singleton(\Modules\Ponto\Services\AfdParserService::class);
        $this->app->singleton(\Modules\Ponto\Services\IntercorrenciaService::class);
        $this->app->singleton(\Modules\Ponto\Services\NsrService::class);
        $this->app->singleton(\Modules\Ponto\Services\MarcacaoService::class);
        $this->app->singleton(\Modules\Ponto\Services\ReportService::class);

        // Onda D do gerente (US-FORJA-014): o motor da Forja lê o ponto com divergência e as férias
        // vencendo por contrato do núcleo (só nome e prazo; nada de documento do funcionário).
        $this->app->tag([
            \Modules\Ponto\Services\Motor\PontoComDivergenciaSinal::class,
            \Modules\Ponto\Services\Motor\FeriasVencendoSinal::class,
            // Pedidos esperando o gestor: o cartão só avisa, a decisão é em /ponto/aprovacoes.
            \Modules\Ponto\Services\Motor\IntercorrenciaPendenteSinal::class,
            \Modules\Ponto\Services\Motor\MarcacaoForaDoLocalSinal::class,
        ], \App\Contracts\Motor\SinaisDoModulo::TAG);

        if ($this->app->runningInConsole()) {
            $this->commands([
                \Modules\Ponto\Console\Commands\ImportAfdCommand::class,
                \Modules\Ponto\Console\Commands\AfdInspecionarCommand::class,
                \Modules\Ponto\Console\Commands\PontoHealthCommand::class,
                \Modules\Ponto\Console\Commands\AfdMoverPrivadoCommand::class,
                \Modules\Ponto\Console\Commands\AnuladasImpactoCommand::class,
                \Modules\Ponto\Console\Commands\ApurarDiasCommand::class,
                \Modules\Ponto\Console\Commands\VencerBancoHorasCommand::class,
                \Modules\Ponto\Console\Commands\LembretesPushCommand::class,
                \Modules\Ponto\Console\Commands\DemoRevisorCommand::class,
                \Modules\Ponto\Console\Commands\DemoDadosCommand::class,
                \Modules\Ponto\Console\Commands\DemoSmokeCommand::class,
            ]);
        }
    }

    /**
     * Publica e merge do arquivo de config.
     */
    protected function registerConfig(): void
    {
        $this->publishes([
            __DIR__ . '/../Config/config.php' => config_path('pontowr2.php'),
        ], 'config');

        $this->mergeConfigFrom(
            __DIR__ . '/../Config/config.php',
            'pontowr2'
        );
    }

    /**
     * Publica e registra as views.
     */
    public function registerViews(): void
    {
        $viewPath = resource_path('views/modules/pontowr2');
        $sourcePath = __DIR__ . '/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath,
        ], 'views');

        $this->loadViewsFrom(
            array_merge(array_map(function ($path) {
                return $path . '/modules/pontowr2';
            }, \Config::get('view.paths')), [$sourcePath]),
            'pontowr2'
        );
    }

    /**
     * Registra as traduções.
     */
    public function registerTranslations(): void
    {
        $langPath = resource_path('lang/modules/pontowr2');

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, 'pontowr2');
        } else {
            $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'pontowr2');
        }
    }

    /**
     * Registra os aliases de middleware do módulo.
     * Mesmo formato do Jana: array aninhado 'Modulo' => [alias => ClassName].
     */
    public function registerMiddleware(Router $router): void
    {
        foreach ($this->middleware as $module => $middlewares) {
            foreach ($middlewares as $alias => $middleware) {
                $class = "Modules\\{$module}\\Http\\Middleware\\{$middleware}";
                $router->aliasMiddleware($alias, $class);
            }
        }
    }

    /**
     * Diretivas Blade específicas do módulo.
     */
    protected function registerBladeDirectives(): void
    {
        Blade::directive('pontoCan', function ($expression) {
            return "<?php if (auth()->user()->can($expression, 'ponto')): ?>";
        });

        Blade::directive('endpontoCan', function () {
            return "<?php endif; ?>";
        });
    }

    /**
     * @return array
     */
    public function provides(): array
    {
        return [];
    }
}

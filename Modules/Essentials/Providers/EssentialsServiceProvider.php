<?php

namespace Modules\Essentials\Providers;

use Illuminate\Database\Eloquent\Factory;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\View;
use Modules\Essentials\Entities\Document;
use Modules\Essentials\Entities\KnowledgeBase;
use Modules\Essentials\Entities\ToDo;
use Modules\Essentials\Policies\DocumentPolicy;
use Modules\Essentials\Policies\KnowledgeBasePolicy;
use Modules\Essentials\Policies\ToDoPolicy;
use App\Utils\ModuleUtil;

class EssentialsServiceProvider extends ServiceProvider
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
        $this->registerPolicies();
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');

        view::composer(['essentials::layouts.partials.header_part',
            'report.profit_loss', ], function ($view) {
                $module_util = new ModuleUtil();

                if (auth()->user()->can('superadmin')) {
                    $__is_essentials_enabled = $module_util->isModuleInstalled('Essentials');
                } else {
                    $business_id = session()->get('user.business_id');
                    $__is_essentials_enabled = (bool) $module_util->hasThePermissionInSubscription($business_id, 'essentials_module');
                }

                $view->with(compact('__is_essentials_enabled'));
            });

            // O composer do botão de entrada/saída do cabeçalho saiu junto com o botão: a jornada
            // é do Ponto (D1 [W] 2026-09-05; ADR 0014 emenda). Ele fazia uma query em
            // essentials_attendances a cada página renderizada.

            view::composer(['essentials::attendance.clock_in_clock_out_modal',
            'essentials::attendance.create', ], function ($view) {
                $util = new \App\Utils\Util();
                $ip_address = $util->getUserIpAddr();

                $settings = session()->get('business.essentials_settings');
                $settings = ! empty($settings) ? json_decode($settings, true) : [];
                $is_location_required = ! empty($settings['is_location_required']) ? true : false;

                $view->with(compact('ip_address', 'is_location_required'));
            });

        $this->registerScheduleCommands();
    
    }

    /**
     * D8 Security Wave 15 — registra Policies multi-tenant (ADR 0093 defesa-em-profundidade).
     * Uso no Controller: `$this->authorize('update', $todo)` ou `Gate::allows('update', $todo)`.
     */
    protected function registerPolicies(): void
    {
        Gate::policy(ToDo::class, ToDoPolicy::class);
        Gate::policy(Document::class, DocumentPolicy::class);
        Gate::policy(KnowledgeBase::class, KnowledgeBasePolicy::class);
    }

    public function registerScheduleCommands()
    {
        // `pos:autoClockOutUser` DESAGENDADO (ADR 0014 emenda, D1 [W] 2026-09-05): a presença web
        // cedeu ao Ponto, e jornada congelada com o cron vivo fecharia marcação que ninguém mais
        // abre. O command continua registrado (roda sob demanda); só o agendamento saiu.
    }

    /**
     * Register the service provider.
     *
     * @return void
     */
    public function register()
    {
        $this->registerCommands();
        $this->app->register(RouteServiceProvider::class);

        // Implementa o contrato do núcleo da aba Tarefas do app das lojas (sobrepõe o vazio).
        $this->app->bind(\App\Contracts\Tarefas\TarefasEssentials::class, \Modules\Essentials\Services\TarefasDoApp::class);

        // Feriados e expediente do RH para quem conta dias úteis (prazo da produção, UC-FLX-06).
        $this->app->bind(\App\Contracts\Rh\CalendarioDaEmpresa::class, \Modules\Essentials\Services\CalendarioDaEmpresaService::class);

        // Férias da equipe para o plano de férias da Gestão.
        $this->app->bind(\App\Contracts\Rh\LicencasDaEquipe::class, \Modules\Essentials\Services\LicencasDaEquipeService::class);

        // Licença esperando decisão vira cartão da Jana (só avisa: nome e período, nunca o motivo).
        $this->app->tag([\Modules\Essentials\Services\Motor\LicencaPendenteSinal::class], \App\Contracts\Motor\SinaisDoModulo::TAG);
    }

    /**
     * Register config.
     *
     * @return void
     */
    protected function registerConfig()
    {
        $this->publishes([
            __DIR__.'/../Config/config.php' => config_path('essentials.php'),
        ], 'config');
        $this->mergeConfigFrom(
            __DIR__.'/../Config/config.php', 'essentials'
        );
    }

    /**
     * Register views.
     *
     * @return void
     */
    public function registerViews()
    {
        $viewPath = resource_path('views/modules/essential');

        $sourcePath = __DIR__.'/../Resources/views';

        $this->publishes([
            $sourcePath => $viewPath,
        ], 'views');

        $this->loadViewsFrom(array_merge(array_map(function ($path) {
            return $path.'/modules/essential';
        }, config('view.paths')), [$sourcePath]), 'essentials');
    }

    /**
     * Register translations.
     *
     * @return void
     */
    public function registerTranslations()
    {
        $langPath = resource_path('lang/modules/essential');

        if (is_dir($langPath)) {
            $this->loadTranslationsFrom($langPath, 'essentials');
        } else {
            $this->loadTranslationsFrom(__DIR__.'/../Resources/lang', 'essentials');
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

    /**
     * Register commands.
     *
     * @return void
     */
    protected function registerCommands()
    {
        $this->commands([
            \Modules\Essentials\Console\AutoClockOutUser::class,
        ]);
    }
}

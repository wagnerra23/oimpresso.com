<?php

namespace Modules\Clinica\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\Clinica\Contracts\RegistroProfissional;
use Modules\Clinica\Services\RegistroPeloConselho;

class ClinicaServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../Config/config.php', 'clinica');
        $this->loadViewsFrom(__DIR__.'/../Resources/views', 'clinica');
        $this->loadMigrationsFrom(__DIR__.'/../Database/Migrations');
        // Pelo kernel, que é quem monta o grupo: direto no roteador a lista dele passaria por cima.
        $this->callAfterResolving(\Illuminate\Contracts\Http\Kernel::class, static fn ($k) => $k->appendMiddlewareToGroup('web', \Modules\Clinica\Http\Middleware\RegistraAcessoAoProntuario::class));
        // ADR 0485 D4 (etapa 2): as consultas da recepção aparecem em "Minhas consultas" do app do paciente.
        $this->app->booted(static function () {
            $lista = (array) config('nucleopaciente.portal_agendas', []);
            if (! in_array(\Modules\Clinica\Services\AgendaDaClinicaNoApp::class, $lista, true)) {
                config(['nucleopaciente.portal_agendas' => array_merge($lista, [\Modules\Clinica\Services\AgendaDaClinicaNoApp::class])]);
            }
        });
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
        // Conselho conferido = serviço do C3 (ADR 0472). Sem o C3, ninguém escreve (falha fechada).
        $this->app->bindIf(RegistroProfissional::class, RegistroPeloConselho::class);
    }
}
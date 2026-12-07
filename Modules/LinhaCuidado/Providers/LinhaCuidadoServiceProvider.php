<?php

namespace Modules\LinhaCuidado\Providers;

use Illuminate\Support\ServiceProvider;
use Modules\LinhaCuidado\Contracts\AssinadorIcpBrasil;
use Modules\LinhaCuidado\Contracts\ConsultaDoConselho;
use Modules\LinhaCuidado\Http\Middleware\VinculoDoProfissionalVigente;
use Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis;

class LinhaCuidadoServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $this->mergeConfigFrom(__DIR__ . '/../Config/config.php', 'linhacuidado');
        $this->loadTranslationsFrom(__DIR__ . '/../Resources/lang', 'linhacuidado');
        // ADR 0461 lote 1: tabelas lc_* novas e vazias — sem efeito em empresa sem o pacote.
        $this->loadMigrationsFrom(__DIR__ . '/../Database/Migrations');
        // ADR 0472 (US-LC-016): vínculo removido corta o acesso do profissional no próximo request.
        // Só age em sessão que entrou pelo seletor de empresa; nas demais é uma leitura de sessão.
        // Pelo Kernel HTTP (e não só pelo router): o Kernel reescreve os grupos do router quando é
        // construído, e nos testes ele nasce depois do boot — o push direto no router se perderia.
        /** @var \App\Http\Kernel $kernel o singleton registrado em bootstrap/app.php */
        $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);
        $kernel->appendMiddlewareToGroup('web', VinculoDoProfissionalVigente::class);
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);

        // ADR 0466 item 5: a lista "Pacientes" do NucleoPaciente usa a regra de alcance do Dossiê.
        if (interface_exists(\Modules\NucleoPaciente\Contracts\AlcanceDosPacientes::class)) {
            $this->app->bind(\Modules\NucleoPaciente\Contracts\AlcanceDosPacientes::class, \Modules\LinhaCuidado\Services\AlcanceDaLinha::class);
        }

        // ADR 0472: um serviço de consulta do conselho e um assinador, escolhidos por config.
        $this->app->bind(ConsultaDoConselho::class, function ($app) {
            $drivers = (array) config('linhacuidado.conselho.drivers', []);

            return $app->make($drivers[(string) config('linhacuidado.conselho.driver', 'manual')] ?? $drivers['manual']);
        });
        $this->app->bind(AssinadorIcpBrasil::class, function ($app) {
            $drivers = (array) config('linhacuidado.assinatura.drivers', []);

            return $app->make($drivers[(string) config('linhacuidado.assinatura.driver', 'a1a3')] ?? $drivers['a1a3']);
        });
        $this->app->singleton(AlvosAssinaveis::class);
    }
}
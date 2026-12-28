<?php

namespace Modules\Juridico\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    // NÃO declarar `protected $namespace`: polui o root controller namespace GLOBAL do
    // UrlGenerator. Rotas usam FQCN [Controller::class, 'metodo'].

    public function map(): void
    {
        Route::middleware('web')->group(__DIR__ . '/../Routes/web.php');

        // Modo escritório (AdvPerícia, lote J2 · US-JURIDICO-013): um arquivo por onda, mesmo grupo.
        Route::middleware(['web', 'SetSessionData', 'auth', 'language', 'timezone', 'AdminSidebarMenu', 'CheckUserLogin', \Modules\Juridico\Http\Middleware\JuridicoLiberado::class.':escritorio'])
            ->prefix('juridico/escritorio')
            ->name('juridico.escritorio.')
            ->group(function () {
                foreach (['casos', 'recebimento', 'provas', 'quesitos', 'dossie', 'gestao', 'painel'] as $onda) {
                    require __DIR__.'/../Routes/escritorio/'.$onda.'.php';
                }
            });
    }
}

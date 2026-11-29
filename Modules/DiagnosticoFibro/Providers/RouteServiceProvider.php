<?php

namespace Modules\DiagnosticoFibro\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    // Sem `protected $namespace`: as rotas usam FQCN.
    public function map(): void
    {
        Route::middleware('web')->group(__DIR__.'/../Routes/web.php');
    }
}

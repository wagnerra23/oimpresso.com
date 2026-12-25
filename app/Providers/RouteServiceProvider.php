<?php

namespace App\Providers;

use App\Services\Acesso\EnderecoDeRede;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    /**
     * The path to the "home" route for your application.
     *
     * This is used by Laravel authentication to redirect users after login.
     *
     * @var string
     */
    public const HOME = '/home';

    /**
     * Define your route model bindings, pattern filters, etc.
     *
     * @return void
     */
    public function boot()
    {
        $this->configureRateLimiting();

        $this->routes(function () {
            Route::prefix('api')
                ->middleware('api')
                ->group(base_path('routes/api.php'));

            Route::middleware('web')
                ->group(base_path('routes/web.php'));
        });
    }

    /**
     * Configure the rate limiters for the application.
     *
     * @return void
     */
    protected function configureRateLimiting()
    {
        // Recuperação de senha: poucas por aparelho e um teto pelo endereço da conexão. Atrás de um
        // intermediário não informado em `acesso.proxies` o teto é de todos, por isso é folgado.
        foreach (['senha-pedir' => 6, 'senha-redefinir' => 10] as $nome => $vezes) {
            RateLimiter::for($nome, fn (Request $request) => [
                Limit::perMinutes(10, $vezes)->by($nome.'|'.$request->ip()),
                Limit::perMinutes(10, $vezes * 10)->by($nome.'|conexao|'.EnderecoDeRede::de($request)),
            ]);
        }

        RateLimiter::for('api', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });

        // D8.b Security — Wave 13 Superadmin rate limit (proteção brute-force admin actions).
        // 60 req/min por user_id autenticado OU por IP se não autenticado.
        // Aplicado no grupo de rotas em Modules/Superadmin/Routes/web.php via middleware('throttle:superadmin').
        // Cross-tenant intencional (ADR 0093) — limita só taxa, não escopo de acesso.
        RateLimiter::for('superadmin', function (Request $request) {
            return Limit::perMinute(60)->by($request->user()?->id ?: $request->ip());
        });
    }
}

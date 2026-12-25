<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Session\Middleware\AuthenticateSession;

/** `auth.session` do Laravel, só com `acesso.encerrar_outros_ao_trocar_senha` ligado. */
final class EncerraOutrosAcessos extends AuthenticateSession
{
    public function handle($request, Closure $next)
    {
        return config('acesso.encerrar_outros_ao_trocar_senha') ? parent::handle($request, $next) : $next($request);
    }

    /** @return string */
    protected function redirectTo(\Illuminate\Http\Request $request)
    {
        return route('login');
    }
}

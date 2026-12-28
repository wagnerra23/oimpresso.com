<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Closure;
use Illuminate\Session\Middleware\AuthenticateSession;

/** `auth.session` do Laravel, só com a regra `encerrar_outros_ao_trocar_senha` ligada. */
final class EncerraOutrosAcessos extends AuthenticateSession
{
    public function handle($request, Closure $next)
    {
        $pessoa = $request->user();
        $vale = $pessoa instanceof User && app(RegrasDaEmpresa::class)->vale('encerrar_outros_ao_trocar_senha', (int) $pessoa->business_id);

        return $vale ? parent::handle($request, $next) : $next($request);
    }

    /** @return string */
    protected function redirectTo(\Illuminate\Http\Request $request)
    {
        return route('login');
    }
}

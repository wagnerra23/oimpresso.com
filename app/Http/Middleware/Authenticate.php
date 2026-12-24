<?php

namespace App\Http\Middleware;

use App\Services\Acesso\SituacaoDoAcesso;
use App\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Support\Facades\Auth;

class Authenticate extends Middleware
{
    /**
     * Além de estar autenticada, a pessoa precisa seguir com o acesso em dia. Vale para toda rota
     * com `auth`, do sistema e dos módulos, na web e na API.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  array<int, string>  $guards
     */
    protected function authenticate($request, array $guards)
    {
        parent::authenticate($request, $guards);

        $pessoa = $request->user();
        if (! $pessoa instanceof User || $this->foraDaConferencia($request, $pessoa)) {
            return;
        }

        $motivo = app(SituacaoDoAcesso::class)->motivoDoBloqueio($pessoa);
        if ($motivo === null) {
            return;
        }

        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->flash('status', ['success' => 0, 'msg' => $motivo]);
        }

        throw new AuthenticationException($motivo, $guards, $request->expectsJson() ? null : $this->redirectTo($request));
    }

    /**
     * Fica de fora: a conta que a plataforma abriu pelo suporte (pode ser um cadastro sem login) e o
     * usuário central do programa de mesa, que atende todas as empresas.
     */
    private function foraDaConferencia($request, User $pessoa): bool
    {
        if ($request->hasSession()
            && ($request->session()->has('acesso_plataforma_por') || $request->session()->has('previous_user_id'))) {
            return true;
        }

        return in_array((int) $pessoa->id, array_map('intval', (array) config('connector.delphi_master_user_ids', [])), true);
    }

    /**
     * Get the path the user should be redirected to when they are not authenticated.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return string
     */
    protected function redirectTo($request)
    {
        if (! $request->expectsJson()) {
            return route('login');
        }
    }
}

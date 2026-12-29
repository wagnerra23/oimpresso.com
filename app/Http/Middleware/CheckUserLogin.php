<?php

namespace App\Http\Middleware;

use Closure;

class CheckUserLogin
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if (($request->user()->user_type != 'user' || $request->user()->allow_login != 1)
            && request()->segment(1) != 'home'
            && ! $this->voltandoParaContaDeOrigem($request)) {
            abort(403, 'Unauthorized action.');
        }

        return $next($request);
    }

    /**
     * Quem a plataforma abriu como um usuário SEM login (cadastro só para venda, comissão ou RH)
     * precisa poder voltar para a conta de origem: sem isto o "Voltar para …" caía em 403 e a
     * sessão ficava presa no usuário aberto. Só passa a volta para o `previous_user_id` guardado
     * na sessão, a mesma checagem que o `ManageUserController::signInAsUser` faz.
     */
    private function voltandoParaContaDeOrigem($request): bool
    {
        $origem = (int) session('previous_user_id');

        return $origem > 0
            && $request->segment(1) === 'sign-in-as-user'
            && (int) $request->segment(2) === $origem;
    }
}

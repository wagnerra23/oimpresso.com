<?php

namespace App\Http\Middleware;

use App\Services\Acesso\Aparelhos;
use App\Services\Acesso\LiberacaoDoSuporte;
use App\Services\Acesso\PassoPendente;
use App\Services\Acesso\RegrasDaCredencial;
use App\Services\Acesso\SituacaoDoAcesso;
use App\User;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Exceptions\HttpResponseException;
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
        if (! $pessoa instanceof User) {
            return;
        }
        if ($request->hasSession() && $request->session()->has('acesso_plataforma_por')) {
            $sair = app(LiberacaoDoSuporte::class)->motivoParaSair($pessoa, $request->session()->get('acesso_plataforma_desde'));
            // Voltar para a própria conta segue possível.
            if ($sair !== null && ! $request->is('sign-in-as-user/'.(int) $request->session()->get('previous_user_id'))) {
                $this->encerrarSessao($request, $sair, $guards);
            }
        }
        if ($sair = $this->agenteSemAcesso($request)) {
            $this->encerrarSessao($request, $sair, $guards);
        }
        if ($this->foraDaConferencia($request, $pessoa)) {
            return;
        }

        $motivo = app(SituacaoDoAcesso::class)->motivoDoBloqueio($pessoa, $request)
            ?? ($this->pelaSessao($request) && app(Aparelhos::class)->encerrada($request, $pessoa) ? 'Esta conexão foi encerrada. Entre de novo.' : null);
        if ($motivo === null) {
            $this->exigirPassoPendente($request, $pessoa);
            if (! $this->pelaSessao($request) && $recusa = app(RegrasDaCredencial::class)->resposta($request, $pessoa)) {
                throw new HttpResponseException($recusa);
            }

            return;
        }

        $this->encerrarSessao($request, $motivo, $guards);
    }

    /** @param  array<int, string>  $guards */
    private function encerrarSessao($request, string $motivo, array $guards): never
    {
        if ($request->hasSession()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
            $request->session()->flash('status', ['success' => 0, 'msg' => $motivo]);
        }

        throw new AuthenticationException($motivo, $guards, $request->expectsJson() ? null : $this->redirectTo($request));
    }

    /** Situação da conta que abriu a sessão de suporte. */
    private function agenteSemAcesso($request): ?string
    {
        $agente = $request->hasSession()
            ? (int) ($request->session()->get('acesso_plataforma_por') ?? $request->session()->get('previous_user_id'))
            : 0;
        if ($agente === 0) {
            return null;
        }
        $agente = User::query()->find($agente);

        return $agente === null ? 'Este acesso terminou.' : app(SituacaoDoAcesso::class)->motivoDoBloqueio($agente, $request);
    }

    private function pelaSessao($request): bool
    {
        return $request->hasSession() && ! in_array('api', (array) $request->route()?->gatherMiddleware(), true);
    }

    /** Segundo fator ou senha vencida: a sessão só abre as telas que resolvem isso. */
    private function exigirPassoPendente($request, User $pessoa): void
    {
        if (! $this->pelaSessao($request) || $request->routeIs('acesso.passo.*') || $request->is('logout')) {
            return;
        }
        if (app(PassoPendente::class)->qual($request, $pessoa) !== null) {
            throw new AuthenticationException('Confirme o seu acesso para continuar.', [], route('acesso.passo.ver'));
        }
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

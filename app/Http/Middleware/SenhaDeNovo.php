<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Com a regra `pedir_senha_de_novo`, mexer em usuário, função, segurança, credencial ou conta de cobrança
 * pede a senha outra vez. Vale por 15 minutos desde a última ação nessas telas.
 */
final class SenhaDeNovo
{
    public const MINUTOS = 15;

    public const CHAVE = 'acesso.senha_em';

    private const ONDE = ['seguranca', 'seguranca/*', 'users', 'users/*', 'usuarios', 'usuarios/*', 'roles', 'roles/*', 'business/settings', 'business/update',
        'connector/client', 'connector/client/*', 'settings/payment-gateways', 'settings/payment-gateways/*', 'backup', 'backup/*'];

    public function __construct(private readonly RegrasDaEmpresa $regras) {}

    public function handle(Request $request, Closure $next): Response
    {
        $u = $request->user();
        if (! $u instanceof User || ! $request->hasSession() || ! $request->is(self::ONDE) || $request->session()->has('acesso_plataforma_por')
            || $this->regras->vale('pedir_senha_de_novo', (int) $u->business_id) === false) {
            return $next($request);
        }
        if ((int) $request->session()->get(self::CHAVE, 0) >= now()->subMinutes(self::MINUTOS)->getTimestamp()) {
            $request->session()->put(self::CHAVE, now()->getTimestamp());

            return $next($request);
        }

        $volta = $request->isMethod('GET') && ! $request->ajax() || $request->header('X-Inertia') && $request->isMethod('GET')
            ? $request->fullUrl() : url()->previous('/home');
        $request->session()->put('acesso.volta', $volta);
        if ($request->header('X-Inertia')) {
            return Inertia::location('/confirmar-senha');
        }

        return $request->expectsJson() || $request->ajax()
            ? response()->json(['success' => false, 'msg' => 'Confirme a sua senha para continuar.', 'confirmar' => '/confirmar-senha'], 423)
            : redirect('/confirmar-senha');
    }
}

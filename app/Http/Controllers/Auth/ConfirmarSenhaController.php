<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SenhaDeNovo;
use App\Services\Acesso\TentativasDeSenha;
use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Senha de novo antes de uma tela sensível (App\Http\Middleware\SenhaDeNovo). */
final class ConfirmarSenhaController extends Controller
{
    public function ver(): Response
    {
        return Inertia::render('Site/PassoDeAcesso', ['passo' => 'confirmar', 'segredo' => null, 'endereco' => null, 'minimo' => 0]);
    }

    public function confirmar(Request $request): RedirectResponse
    {
        /** @var User $u */
        $u = $request->user();
        $senha = (string) $request->validate(['atual' => 'required|string'], ['atual.required' => 'Digite a sua senha.'])['atual'];
        if ($s = TentativasDeSenha::espera((string) $u->username, $request)) {
            throw ValidationException::withMessages(['atual' => 'Muitas tentativas. Tente de novo em '.(int) ceil($s / 60).' minutos.']);
        }
        if (! Hash::check($senha, (string) $u->password)) {
            TentativasDeSenha::errou((string) $u->username);
            throw ValidationException::withMessages(['atual' => 'A senha não confere.']);
        }
        TentativasDeSenha::acertou((string) $u->username);
        $request->session()->put(SenhaDeNovo::CHAVE, now()->getTimestamp());

        return redirect($this->daqui((string) $request->session()->pull('acesso.volta', '/home'), $request));
    }

    /** Só volta para um endereço do próprio sistema. */
    private function daqui(string $endereco, Request $request): string
    {
        $p = parse_url($endereco);
        $caminho = $p['path'] ?? '';
        if ($p === false || (isset($p['host']) && $p['host'] !== $request->getHost()) || ! str_starts_with($caminho, '/') || str_starts_with($caminho, '//')) {
            return '/home';
        }

        return $caminho.(isset($p['query']) ? '?'.$p['query'] : '');
    }
}

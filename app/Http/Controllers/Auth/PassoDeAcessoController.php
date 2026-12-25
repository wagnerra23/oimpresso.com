<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Acesso\HistoricoDeEntradas;
use App\Services\Acesso\PassoPendente;
use App\Services\Acesso\SegundoFator;
use App\Services\Acesso\TrocaDeSenha;
use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** Tela entre a senha e o sistema: código do aplicativo, primeira configuração ou senha vencida. */
final class PassoDeAcessoController extends Controller
{
    private const ERRADO = 'Código incorreto. Confira a hora do celular e tente o próximo.';

    public function __construct(
        private readonly PassoPendente $passo,
        private readonly SegundoFator $fator,
    ) {}

    public function ver(Request $request): Response|RedirectResponse
    {
        $u = $this->eu();
        $qual = $this->passo->qual($request, $u);
        if ($qual === null) {
            return redirect('/home');
        }

        $segredo = null;
        if ($qual === 'configurar') {
            $segredo = $request->session()->get('acesso.segredo') ?? $this->fator->preparar($u);
            $request->session()->put('acesso.segredo', $segredo);
        }

        return Inertia::render('Site/PassoDeAcesso', [
            'passo' => $qual,
            'segredo' => $segredo,
            'endereco' => $segredo ? $this->fator->endereco($u, $segredo) : null,
            'minimo' => app(TrocaDeSenha::class)->minimo($u),
        ]);
    }

    public function codigo(Request $request): RedirectResponse
    {
        $u = $this->eu();
        $codigo = (string) $request->validate(['codigo' => 'required|string|max:20'])['codigo'];
        if (! $this->comLimite($u, 'codigo', fn () => $this->fator->ligado($u) && $this->fator->confere($u, $codigo))) {
            app(HistoricoDeEntradas::class)->anotar($u, 'codigo_errado', $request);
            throw ValidationException::withMessages(['codigo' => self::ERRADO]);
        }
        $this->passo->confirmar($request, $u);

        return redirect()->intended('/home');
    }

    public function configurar(Request $request): RedirectResponse
    {
        $u = $this->eu();
        $codigo = (string) $request->validate(['codigo' => 'required|string|max:20'])['codigo'];
        $reserva = $this->comLimite($u, 'codigo', fn () => $this->fator->ligar($u, $codigo))
            ?: throw ValidationException::withMessages(['codigo' => self::ERRADO]);
        $request->session()->forget('acesso.segredo');
        $this->passo->confirmar($request, $u);

        return redirect()->route('perfil')->with('codigos_reserva', $reserva);
    }

    public function senha(Request $request): RedirectResponse
    {
        $u = $this->eu();
        // Um passo por vez: o código vem antes da senha.
        if ($this->passo->qual($request, $u) !== 'senha') {
            return redirect()->route('acesso.passo.ver');
        }
        $dados = $request->validate(['atual' => 'required|string', 'nova' => 'required|string|confirmed']);
        if (! $this->comLimite($u, 'atual', fn () => Hash::check($dados['atual'], (string) $u->password))) {
            throw ValidationException::withMessages(['atual' => 'A senha atual não confere.']);
        }
        if ($motivo = app(TrocaDeSenha::class)->recusaPara($u, $dados['nova'])) {
            throw ValidationException::withMessages(['nova' => $motivo]);
        }
        $u->password = Hash::make($dados['nova']);
        $u->save();
        app(TrocaDeSenha::class)->depois($u);

        return redirect()->intended('/home');
    }

    private function eu(): User
    {
        /** @var User $u */
        $u = Auth::user();

        return $u;
    }

    private function comLimite(User $u, string $campo, \Closure $conferir): mixed
    {
        if ($s = $this->fator->espera($u)) {
            throw ValidationException::withMessages([$campo => "Muitas tentativas. Tente de novo em {$s} segundos."]);
        }

        return $this->fator->conferirComLimite($u, $conferir);
    }
}

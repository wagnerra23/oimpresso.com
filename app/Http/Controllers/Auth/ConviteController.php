<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\Acesso\ConviteDeAcesso;
use App\Services\Acesso\RegistroDeAcesso;
use App\Services\Acesso\TrocaDeSenha;
use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/** A pessoa convidada abre o link e cria a própria senha. Não entra direto: passa pelo login. */
final class ConviteController extends Controller
{
    public function __construct(private readonly ConviteDeAcesso $convite) {}

    public function ver(Request $request, int $user): Response|RedirectResponse
    {
        $pessoa = $this->convidada($request, $user);
        if ($pessoa === null) {
            return $this->vencido();
        }

        return Inertia::render('Site/PassoDeAcesso', [
            'passo' => 'convite', 'segredo' => null, 'endereco' => null, 'usuario' => $pessoa->username,
            'enviar_para' => $request->getRequestUri(), 'minimo' => app(TrocaDeSenha::class)->minimo($pessoa),
        ]);
    }

    public function salvar(Request $request, int $user): RedirectResponse
    {
        $pessoa = $this->convidada($request, $user);
        if ($pessoa === null) {
            return $this->vencido();
        }
        $nova = $request->validate(['nova' => 'required|string|confirmed'], ['nova.required' => 'Escolha uma senha.', 'nova.confirmed' => 'As senhas não são iguais.'])['nova'];
        if ($motivo = app(TrocaDeSenha::class)->recusaPara($pessoa, $nova)) {
            throw ValidationException::withMessages(['nova' => $motivo]);
        }
        $pessoa->password = Hash::make($nova);
        $pessoa->save();
        app(TrocaDeSenha::class)->depois($pessoa);
        app(RegistroDeAcesso::class)->aconteceu($pessoa, 'senha_criada_pelo_convite', (int) $pessoa->business_id);

        return redirect()->route('login')->with('status', ['success' => 1, 'msg' => 'Senha criada. Entre com o usuário '.$pessoa->username.'.']);
    }

    private function convidada(Request $request, int $id): ?User
    {
        $pessoa = $request->hasValidSignature() ? User::find($id) : null;

        return $pessoa && $this->convite->vale($pessoa, $request->query('v')) ? $pessoa : null;
    }

    private function vencido(): RedirectResponse
    {
        return redirect()->route('login')->with('status', ['success' => 0, 'msg' => 'Este link venceu ou já foi usado. Peça outro a quem cuida dos usuários.']);
    }
}

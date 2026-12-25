<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Acesso\PassoPendente;
use App\Services\Acesso\RegistroDeAcesso;
use App\Services\Acesso\SegundoFator;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/** O segundo fator da própria pessoa, em Meu perfil › Segurança. Toda mudança pede a senha. */
final class MeuSegundoFatorController extends Controller
{
    public function __construct(private readonly SegundoFator $fator) {}

    public function preparar(Request $request): JsonResponse
    {
        $u = $this->comSenha($request);
        if (! $u instanceof User) {
            return $u;
        }
        if ($this->fator->ligado($u)) {
            return $this->nao('O segundo fator já está ligado.');
        }
        $segredo = $this->fator->preparar($u);

        return response()->json(['success' => true, 'segredo' => $segredo, 'endereco' => $this->fator->endereco($u, $segredo)]);
    }

    public function ligar(Request $request): JsonResponse
    {
        /** @var User $u */
        $u = $request->user();
        if (! RateLimiter::attempt('acesso.fator.'.$u->id, 5, fn () => true, 300)) {
            return $this->nao('Muitas tentativas. Tente de novo em alguns minutos.');
        }
        $codigo = $request->input('codigo');
        $codigos = is_string($codigo) ? $this->fator->ligar($u, $codigo) : null;
        if ($codigos === null) {
            return $this->nao('Código incorreto. Confira a hora do celular e tente o próximo.');
        }
        app(PassoPendente::class)->confirmar($request, $u);
        $this->anotar($u, false, true);

        return response()->json(['success' => true, 'codigos' => $codigos]);
    }

    public function novosCodigos(Request $request): JsonResponse
    {
        $u = $this->comSenha($request);
        if (! $u instanceof User) {
            return $u;
        }

        return $this->fator->ligado($u)
            ? response()->json(['success' => true, 'codigos' => $this->fator->novosCodigos($u)])
            : $this->nao('Ligue o segundo fator primeiro.');
    }

    public function desligar(Request $request): JsonResponse
    {
        $u = $this->comSenha($request);
        if (! $u instanceof User) {
            return $u;
        }
        if ($this->fator->exigido($u)) {
            return $this->nao('A sua empresa exige o segundo fator. Fale com o administrador.');
        }
        $this->fator->desligar($u);
        $this->anotar($u, true, false);

        return response()->json(['success' => true, 'msg' => 'Segundo fator desligado.']);
    }

    private function comSenha(Request $request): User|JsonResponse
    {
        /** @var User $u */
        $u = $request->user();
        if (! RateLimiter::attempt('acesso.senha.'.$u->id, 5, fn () => true, 300)) {
            return $this->nao('Muitas tentativas. Tente de novo em alguns minutos.');
        }

        $senha = $request->input('senha');

        return is_string($senha) && Hash::check($senha, (string) $u->password) ? $u : $this->nao('A senha não confere.');
    }

    private function anotar(User $u, bool $antes, bool $depois): void
    {
        app(RegistroDeAcesso::class)->mudou($u, 'acesso_alterado', ['segundo_fator' => $antes ? 'ligado' : 'desligado'],
            ['segundo_fator' => $depois ? 'ligado' : 'desligado'], (int) $u->business_id);
    }

    private function nao(string $msg): JsonResponse
    {
        return response()->json(['success' => false, 'msg' => $msg], 422);
    }
}

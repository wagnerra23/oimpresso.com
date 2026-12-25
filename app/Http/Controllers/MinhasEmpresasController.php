<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Acesso\MinhasEmpresas;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** Meu perfil › Minhas empresas: ligar outro login da própria pessoa, trocar e ver os números somados. */
final class MinhasEmpresasController extends Controller
{
    public function __construct(private readonly MinhasEmpresas $empresas) {}

    public function index(Request $request): JsonResponse
    {
        $eu = $this->eu($request);
        abort_unless($this->empresas->permitida((int) $eu->business_id), 404);

        return response()->json($this->situacao($eu, $request));
    }

    public function ligar(Request $request): JsonResponse
    {
        $d = $request->validate(['usuario' => 'required|string|max:255', 'senha' => 'required|string|max:255'], ['usuario.required' => 'Digite o usuário.', 'senha.required' => 'Digite a senha.']);
        $eu = $this->eu($request);
        $this->empresas->ligar($eu, $d['usuario'], $d['senha'], $request);

        return response()->json($this->situacao($eu, $request));
    }

    public function desligar(Request $request, int $vinculo): JsonResponse
    {
        $eu = $this->eu($request);
        $this->empresas->desligar($eu, $vinculo);

        return response()->json($this->situacao($eu, $request));
    }

    public function entrar(Request $request, int $empresa): RedirectResponse
    {
        $this->empresas->entrar($this->eu($request), $empresa, $request);

        return redirect('/home');
    }

    private function eu(Request $request): User
    {
        /** @var User */
        return $request->user();
    }

    /** @return array<string, mixed> */
    private function situacao(User $eu, Request $request): array
    {
        $outras = $this->empresas->outras($eu);

        return [
            'outras' => array_map(fn (array $e): array => ['id' => $e['id'], 'business_id' => $e['business_id'], 'empresa' => $e['empresa'], 'usuario' => (string) $e['usuario']->username], $outras),
            'somado' => $outras === [] ? null : $this->empresas->somado($eu, $request),
        ];
    }
}

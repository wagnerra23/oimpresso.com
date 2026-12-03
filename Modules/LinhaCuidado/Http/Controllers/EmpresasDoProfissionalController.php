<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;
use Modules\LinhaCuidado\Services\Profissional\EmpresasDoProfissional;

/**
 * Seletor de empresa do profissional (US-LC-016 · ADR 0472). O seletor da barra lateral (o
 * CompanyPicker do shell) lista as associações e chama `entrar`. A empresa ativa decide tudo.
 */
class EmpresasDoProfissionalController extends Controller
{
    public function __construct(private readonly EmpresasDoProfissional $empresas) {}

    public function index(Request $request): JsonResponse
    {
        return response()->json(['empresas' => $this->empresas->disponiveis($request)]);
    }

    public function entrar(Request $request, int $business): RedirectResponse|Response
    {
        $this->empresas->entrar($request, $business);
        session()->flash('status', ['success' => 1, 'msg' => 'Você trocou de associação.']);

        // Visita do Inertia (seletor da barra lateral): recarga completa, porque a empresa mudou.
        return $request->header('X-Inertia') ? Inertia::location('/home') : redirect('/home');
    }
}
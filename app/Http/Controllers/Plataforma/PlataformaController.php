<?php

declare(strict_types=1);

namespace App\Http\Controllers\Plataforma;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * Endereços antigos do hub da PLATAFORMA. Desde 2026-12-22 ([W]) os números dele estão na Visão geral
 * do Super Admin e as telas são abas do módulo. Os links guardados seguem funcionando para o superadmin;
 * quem não é recebe 403, também por URL.
 */
class PlataformaController extends Controller
{
    public function painel(Request $request): RedirectResponse
    {
        $this->exigir($request);

        return redirect('/superadmin');
    }

    /** A lista de clientes é uma só desde 2026-12-22 ([W]): a do Superadmin, com Office e online. Link antigo cai nela. */
    public function clientes(Request $request): RedirectResponse
    {
        $this->exigir($request);
        $busca = mb_substr(trim((string) $request->query('busca', '')), 0, 60);

        return redirect('/superadmin/business'.($busca === '' ? '' : '?'.http_build_query(['q' => $busca])));
    }

    private function exigir(Request $request): void
    {
        abort_unless((bool) $request->user()?->can('superadmin'), 403);
    }
}

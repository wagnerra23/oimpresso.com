<?php

declare(strict_types=1);

namespace App\Http\Controllers\Plataforma;

use App\Services\Plataforma\PainelDaPlataforma;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Hub da PLATAFORMA (PR U2): o Wagner, superadmin, no computador. Seis abas — Painel · Clientes ·
 * Indicações · Leis e mapa · Acessos · Suporte —, só agregados (ADR 0469). O Painel mora
 * aqui; as outras cinco já existem e são ligadas pelas abas. Quem não é superadmin: 403, também por URL.
 */
class PlataformaController extends Controller
{
    public function __construct(private readonly PainelDaPlataforma $painel) {}

    public function painel(Request $request): Response
    {
        $this->exigir($request);

        return Inertia::render('Plataforma/Painel', ['resumo' => $this->painel->resumo()]);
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

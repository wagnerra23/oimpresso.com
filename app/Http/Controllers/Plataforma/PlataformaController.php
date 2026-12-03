<?php

declare(strict_types=1);

namespace App\Http\Controllers\Plataforma;

use App\Services\Plataforma\PainelDaPlataforma;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Hub da PLATAFORMA (PR U2): o Wagner, superadmin, no computador. Seis abas — Painel · Clientes ·
 * Indicações · Leis e mapa · Acessos · Suporte —, só agregados (ADR 0469). Painel e Clientes moram
 * aqui; as outras quatro já existem e são ligadas pelas abas. Quem não é superadmin: 403, também por URL.
 */
class PlataformaController extends Controller
{
    public function __construct(private readonly PainelDaPlataforma $painel) {}

    public function painel(Request $request): Response
    {
        $this->exigir($request);

        return Inertia::render('Plataforma/Painel', ['resumo' => $this->painel->resumo()]);
    }

    public function clientes(Request $request): Response
    {
        $this->exigir($request);
        $busca = mb_substr(trim((string) $request->query('busca', '')), 0, 60);

        return Inertia::render('Plataforma/Clientes', ['busca' => $busca] + $this->painel->clientes($busca, (int) $request->query('pagina', 1)));
    }

    private function exigir(Request $request): void
    {
        abort_unless((bool) $request->user()?->can('superadmin'), 403);
    }
}

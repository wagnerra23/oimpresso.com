<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Clinica\Services\IndicacoesDaPlataforma;

/**
 * Painel "Indicações" da plataforma (PR C4 · ADR 0474 D9 · C4-13). Só o administrador do sistema
 * (`superadmin`); só números.
 */
class PlataformaController extends Controller
{
    public function indicacoes(Request $request, IndicacoesDaPlataforma $painel): Response
    {
        abort_unless((bool) $request->user()?->can('superadmin'), 403);

        return Inertia::render('Clinica/Plataforma/Indicacoes', ['resumo' => $painel->resumo()]);
    }
}
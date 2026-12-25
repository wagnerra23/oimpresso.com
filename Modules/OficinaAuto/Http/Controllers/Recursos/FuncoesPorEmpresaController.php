<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers\Recursos;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\OficinaAuto\Services\Recursos\AntesDeLigar;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;
use Modules\OficinaAuto\Services\ServiceOrderPipelineStarter;

/** Tela da plataforma (`superadmin`): liga e desliga as funções da oficina em cada empresa. */
class FuncoesPorEmpresaController extends Controller
{
    public function pagina(Request $r, AntesDeLigar $antes): Response
    {
        $busca = (string) ($r->validate(['busca' => ['nullable', 'string', 'max:80']])['busca'] ?? '');

        return Inertia::render('OficinaAuto/Funcoes', ['busca' => $busca, 'empresas' => $antes->empresas($busca)]);
    }

    public function mudar(Request $r, int $empresa, AntesDeLigar $antes): JsonResponse
    {
        abort_if(DB::table('business')->where('id', $empresa)->doesntExist(), 404);
        $d = $r->validate([
            'ligar' => ['array'], 'ligar.*' => ['string', Rule::in(array_keys(RecursosDaOficina::RECURSOS))],
            'desligar' => ['array'], 'desligar.*' => ['string', Rule::in(array_keys(RecursosDaOficina::RECURSOS))],
        ]);
        $antes->mudar($empresa, array_values($d['ligar'] ?? []), array_values($d['desligar'] ?? []));

        if (! empty($d['ligar'])) {
            app(ServiceOrderPipelineStarter::class)->garantirEtapas($empresa);
        }

        return response()->json(['ok' => true, 'empresa' => $antes->empresa($empresa)]);
    }
}

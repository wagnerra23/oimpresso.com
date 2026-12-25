<?php

declare(strict_types=1);

namespace App\Http\Controllers\Suprimentos;

use App\Http\Controllers\Controller;
use App\Services\Suprimentos\AntesDeLigarRegra;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use DomainException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Tela da plataforma (`superadmin`): liga e desliga as regras de compra, estoque e fabricação em cada empresa (US-ESTOQUE-015). */
class RegrasPorEmpresaController extends Controller
{
    public function __construct(private readonly AntesDeLigarRegra $antes) {}

    public function pagina(Request $request): Response
    {
        $busca = (string) ($request->validate(['busca' => ['nullable', 'string', 'max:80']])['busca'] ?? '');

        return Inertia::render('Suprimentos/RegrasPorEmpresa', ['busca' => $busca, 'empresas' => $this->antes->empresas($busca)]);
    }

    public function mudar(Request $request, int $empresa): JsonResponse
    {
        abort_if(DB::table('business')->where('id', $empresa)->doesntExist(), 404);
        $d = $request->validate([
            'regra' => ['required', 'string', Rule::in(array_keys(RegrasDeSuprimentos::REGRAS))],
            'ligar' => ['required', 'boolean'],
            'valor' => ['nullable', 'integer', 'min:0', 'max:99991231'],
        ]);
        try {
            $this->antes->mudar($empresa, (string) $d['regra'], $request->boolean('ligar') ? (isset($d['valor']) ? (int) $d['valor'] : true) : null, $request->user());
        } catch (DomainException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json(['empresa' => $this->antes->empresa($empresa)]);
    }
}

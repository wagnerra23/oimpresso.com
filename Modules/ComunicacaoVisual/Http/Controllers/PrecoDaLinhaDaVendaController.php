<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use App\Contracts\Grafica\PrecoPorMedida;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;

/**
 * POST /comunicacao-visual/api/venda/preco-da-linha → a conta da linha enquanto o vendedor digita na
 * Venda V3 (US-SELL-087 · UC-V443). Só calcula, não grava; ao gravar, o servidor refaz a conta
 * (MedidasDaLinhaV3).
 *
 * 200 = conta · 404 = o produto não tem material ligado nesta empresa · 422 = medida ou acabamento inválido.
 * Tier 0 (ADR 0093): a empresa é a da sessão; produto de outra empresa cai no 404.
 */
class PrecoDaLinhaDaVendaController extends Controller
{
    public function __invoke(Request $request, PrecoPorMedida $preco): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->can('superadmin') || $user->can('sell.create') || $user->can('direct_sell.access')
            || $user->can('direct_sell.update') || $user->can('so.update'), 403, 'Sem permissão para lançar venda.');

        $dados = $request->validate([
            'product_id' => ['required', 'integer', 'min:1'],
            'pecas' => ['required', 'integer', 'min:1', 'max:1000000'],
            'largura_m' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'altura_m' => ['required', 'numeric', 'gt:0', 'max:100000'],
            'preco_m2' => ['nullable', 'numeric', 'gt:0', 'max:9999999'],
            'acabamentos' => ['sometimes', 'array', 'max:30'],
            'acabamentos.*.acabamento_id' => ['required', 'integer', 'min:1'],
            'acabamentos.*.quantidade' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
            'acabamentos.*.metros' => ['nullable', 'numeric', 'gt:0', 'max:1000000'],
        ], [
            'pecas.*' => 'Informe quantas peças.',
            'largura_m.*' => 'Informe a largura em metros.',
            'altura_m.*' => 'Informe a altura em metros.',
            'preco_m2.*' => 'O preço por m² tem de ser maior que zero.',
            'acabamentos.*.quantidade.*' => 'A quantidade do acabamento tem de ser maior que zero.',
            'acabamentos.*.metros.*' => 'Os metros do acabamento têm de ser maiores que zero.',
        ]);

        try {
            $conta = $preco->calcular((int) (session('user.business_id') ?? session('business.id')), (int) $dados['product_id'], $dados);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        abort_if($conta === null, 404, 'Este produto não está ligado a um material.');

        return response()->json($conta);
    }
}

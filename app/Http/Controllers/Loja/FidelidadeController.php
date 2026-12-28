<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\FidelidadePorNivel;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Níveis da fidelidade e em qual cada cliente está (`/loja/fidelidade`, chave `fidelidade_por_nivel`). Ver FidelidadePorNivel. */
class FidelidadeController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly FidelidadePorNivel $fidelidade) {}

    public function index(Request $request): Response
    {
        $biz = $this->empresaCom($request, FidelidadePorNivel::REGRA, ['customer.view', 'customer.view_own']);
        $busca = trim((string) ($request->validate(['q' => ['nullable', 'string', 'max:60']])['q'] ?? ''));
        $empresa = DB::table('business')->where('id', $biz)->first(['enable_rp', 'rp_name', 'amount_for_unit_rp']);

        return Inertia::render('Loja/Fidelidade/Index', ['niveis' => $this->fidelidade->niveis($biz), 'meses' => $this->fidelidade->meses($biz), 'busca' => $busca,
            'pontos' => ['ligados' => (int) ($empresa->enable_rp ?? 0) === 1, 'por' => (float) ($empresa->amount_for_unit_rp ?? 0)],
            'podeMudar' => (bool) $request->user()?->can('business_settings.access')] + $this->fidelidade->clientes($biz, $request->user(), $busca));
    }

    public function salvar(Request $request): JsonResponse
    {
        $biz = $this->empresaCom($request, FidelidadePorNivel::REGRA, ['business_settings.access']);
        $d = $request->validate(['niveis' => ['present', 'array', 'max:8'], 'niveis.*.nome' => ['required', 'string', 'max:40'], 'niveis.*.minimo' => ['required', 'numeric', 'min:0', 'max:999999999'],
            'niveis.*.multiplicador' => ['required', 'numeric', 'min:1', 'max:10']], ['niveis.*.nome.*' => 'Dê um nome a cada nível.', 'niveis.*.multiplicador.*' => 'O multiplicador vai de 1 a 10.']);

        return $this->responder(function () use ($biz, $d, $request) {
            $this->fidelidade->salvar($biz, array_values(array_map(fn ($n) => ['nome' => trim($n['nome']), 'minimo' => round((float) $n['minimo'], 2), 'multiplicador' => round((float) $n['multiplicador'], 2)], $d['niveis'])), (int) $request->user()?->id);

            return ['ok' => true];
        });
    }
}

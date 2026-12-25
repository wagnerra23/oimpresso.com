<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\VendaDividida;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** Vendas divididas entre vendedoras e vendas em outra loja (`/loja/vendas-divididas`, chave `venda_dividida`). */
class VendaDivididaController extends Controller
{
    use TelaDaLoja;

    public function __construct(private readonly VendaDividida $divisao, private readonly LojaDoUsuario $lojas) {}

    public function index(Request $request): Response
    {
        $biz = $this->exigir($request);
        $f = $request->validate(['mes' => ['nullable', 'date_format:Y-m'], 'q' => ['nullable', 'string', 'max:40']]);
        $mes = $f['mes'] ?? Carbon::today()->format('Y-m');
        $busca = trim((string) ($f['q'] ?? ''));

        return Inertia::render('Loja/VendaDividida/Index', ['mes' => $mes, 'busca' => $busca, 'pessoas' => $this->divisao->pessoas($biz)]
            + $this->divisao->doMes($biz, $mes, $this->lojas->lojas($biz), $busca));
    }

    public function dividir(Request $request, int $venda): JsonResponse
    {
        $biz = $this->exigir($request);
        $d = $request->validate(['partes' => ['required', 'array', 'min:1', 'max:4'], 'partes.*.id' => ['required', 'integer', Rule::in(array_column($this->divisao->pessoas($biz), 'id'))],
            'partes.*.pct' => ['required', 'numeric', 'gt:0', 'max:100']], ['partes.*.id.required' => 'Escolha a vendedora.', 'partes.*.pct.gt' => 'A parte tem de ser maior que zero.']);

        return $this->responder(function () use ($biz, $venda, $d, $request) {
            $this->divisao->dividir($biz, $venda, array_map(fn (array $p) => ['id' => (int) $p['id'], 'pct' => round((float) $p['pct'], 2)], array_values($d['partes'])),
                $this->lojas->lojas($biz), $request->user());

            return ['ok' => true];
        });
    }

    private function exigir(Request $request): int
    {
        return $this->empresaCom($request, VendaDividida::CHAVE, ['commission_agent.manage', 'essentials.access_sales_target']);
    }
}

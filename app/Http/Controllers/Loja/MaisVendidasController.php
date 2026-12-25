<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\MaisVendidas;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Mais vendidas e encalhadas (`/loja/mais-vendidas`). Só lê. Tier 0: empresa da sessão e lojas da pessoa. */
class MaisVendidasController extends Controller
{
    use CampoDeTexto;

    public function __invoke(Request $request, RegrasDaLoja $regras, LojaDoUsuario $lojas, MaisVendidas $relatorio): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        $porTamanho = $regras->ligada($biz, MaisVendidas::REGRA);
        $veste = $regras->ligada($biz, MaisVendidas::VESTE);
        abort_unless($porTamanho || $veste, 404);
        abort_unless((bool) $request->user()?->can('stock_report.view'), 403);
        $this->semLista($request, ['de', 'ate']);
        $f = $request->validate(['de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de'], 'loja' => ['nullable', 'integer'], 'categoria' => ['nullable', 'integer']],
            ['ate.after_or_equal' => 'O fim tem de ser depois do começo.']);
        $todas = $lojas->lojas($biz, false);
        $loja = isset($f['loja'], $todas[(int) $f['loja']]) ? (int) $f['loja'] : null;
        $ids = $loja === null ? array_keys($todas) : [$loja];
        $ate = Carbon::parse($f['ate'] ?? 'today');
        $de = Carbon::parse($f['de'] ?? $ate->copy()->subDays(59)->toDateString());
        $categorias = $porTamanho ? $relatorio->categorias($biz) : [];
        $categoria = isset($f['categoria'], $categorias[(int) $f['categoria']]) ? (int) $f['categoria'] : null;

        return Inertia::render('Loja/MaisVendidas/Index', [
            'filtros' => ['de' => $de->toDateString(), 'ate' => $ate->toDateString(), 'loja' => $loja, 'categoria' => $categoria],
            'lojas' => (object) $todas, 'categorias' => (object) $categorias,
            'dados' => Inertia::defer(fn () => [
                'vendas' => $porTamanho ? $relatorio->montar($biz, $ids, $de, $ate, $categoria, (bool) $request->user()?->can('view_purchase_price')) : null,
                'veste' => $veste ? $relatorio->vesteDiferente($biz, $ids, $de, $ate) : null,
            ]),
        ]);
    }
}

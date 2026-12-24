<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Http\Controllers\Controller;
use App\Services\Loja\CompararLojas;
use App\Services\Loja\LojaDoUsuario;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Inertia\Inertia;
use Inertia\Response;

/** Comparar lojas na mesma base (`/loja/comparar`). Só lê. Tier 0: empresa da sessão e só as lojas da pessoa. */
class CompararController extends Controller
{
    use TelaDaLoja;

    public function __invoke(Request $request, CompararLojas $comparar, LojaDoUsuario $lojas): Response
    {
        $biz = $this->empresaCom($request, CompararLojas::REGRA, ['purchase_n_sell_report.view']);
        $this->semLista($request, ['de', 'ate']);
        $f = $request->validate(['de' => ['nullable', 'date_format:Y-m-d'], 'ate' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:de', 'before_or_equal:today']]);
        $ate = Carbon::parse($f['ate'] ?? 'today');
        $de = Carbon::parse($f['de'] ?? $ate->copy()->startOfMonth()->toDateString());
        $custo = (bool) $request->user()?->can('view_purchase_price');

        return Inertia::render('Loja/Comparar/Index', ['filtros' => ['de' => $de->toDateString(), 'ate' => $ate->toDateString()], 'verMargem' => $custo,
            'dados' => Inertia::defer(fn () => $comparar->montar($biz, $lojas->lojas($biz, false), $de, $ate, $custo))]);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers\Gestao;

use App\Http\Controllers\Controller;
use App\Services\Gestao\FuncoesDaGestao;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Liga e desliga as funções da gestão na empresa da sessão. Só quem configura a empresa. */
class FuncoesController extends Controller
{
    public function index(Request $request, FuncoesDaGestao $funcoes): Response
    {
        abort_unless($request->user()->can('business_settings.access'), 403);
        $ligadas = $funcoes->todas((int) session('user.business_id'));

        return Inertia::render('Gestao/Funcoes/Index', [
            'funcoes' => collect(FuncoesDaGestao::FUNCOES)->map(fn ($f, $chave) => ['chave' => $chave, 'nome' => $f[0], 'ajuda' => $f[1], 'ligada' => $ligadas[$chave]])->values(),
        ]);
    }

    public function update(Request $request, FuncoesDaGestao $funcoes): RedirectResponse
    {
        abort_unless($request->user()->can('business_settings.access'), 403);
        $dados = $request->validate([
            'chave' => ['required', 'in:' . implode(',', array_keys(FuncoesDaGestao::FUNCOES))],
            'ligada' => ['required', 'boolean'],
        ]);
        $funcoes->mudar((int) session('user.business_id'), [$dados['chave'] => (bool) $dados['ligada']]);

        return back()->with('success', FuncoesDaGestao::FUNCOES[$dados['chave']][0] . ($dados['ligada'] ? ' ligada.' : ' desligada.'));
    }
}

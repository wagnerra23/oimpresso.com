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
    public function index(Request $request, FuncoesDaGestao $funcoes, \App\Services\Gestao\Pessoas $pessoas): Response
    {
        abort_unless($request->user()->can('business_settings.access'), 403);
        $ligadas = $funcoes->todas((int) session('user.business_id'));

        return Inertia::render('Gestao/Funcoes', [
            'acessos' => $ligadas['dados'] ? app(\App\Services\Gestao\DadosParaFora::class)->acessos((int) session('user.business_id')) : null,
            'conjuntos' => \App\Services\Gestao\DadosParaFora::CONJUNTOS,
            'chave_nova' => session('gestao_chave'),
            'limite' => $ligadas['pessoas'] ? $pessoas->limiteGravado((int) session('user.business_id')) : null,
            'tem_pessoas' => $ligadas['pessoas'],
            'funcoes' => collect(FuncoesDaGestao::FUNCOES)->map(fn ($f, $chave) => ['chave' => $chave, 'nome' => $f[0], 'ajuda' => $f[1], 'ligada' => $ligadas[$chave]])->values(),
        ]);
    }

    /** Até quanto o primeiro aprovador resolve sozinho; em branco, ele resolve qualquer valor. */
    public function limite(Request $request, \App\Services\Gestao\Pessoas $pessoas): RedirectResponse
    {
        abort_unless($request->user()->can('business_settings.access'), 403);
        $d = $request->validate(['limite' => ['nullable', 'numeric', 'min:0', 'max:99999999']]);
        $pessoas->mudarLimite((int) session('user.business_id'), isset($d['limite']) ? (float) $d['limite'] : null);

        return back()->with('success', 'Limite do primeiro aprovador salvo.');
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

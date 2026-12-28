<?php

declare(strict_types=1);

namespace App\Http\Controllers\Loja;

use App\Business;
use App\Http\Controllers\Controller;
use App\Services\Loja\PainelDasRegras;
use App\Services\Loja\PecaVendeOndeChegou;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Regras da loja (`/loja/regras`): liga, desliga e desfaz as chaves por empresa. Ver App\Services\Loja\PainelDasRegras.
 *
 * Tier 0: a empresa é a da sessão. Só o superadmin escolhe outra, pelo parâmetro `empresa`; de qualquer outra pessoa o
 * parâmetro é recusado, e não ignorado, para ninguém achar que mexeu numa empresa e ter mexido na própria.
 */
class RegrasController extends Controller
{
    public function __construct(private readonly PainelDasRegras $painel) {}

    public function index(Request $request): Response
    {
        $empresa = $this->empresa($request);
        $super = (bool) $request->user()?->can('superadmin');

        return Inertia::render('Loja/Regras/Index', [
            'empresa' => ['id' => (int) $empresa->id, 'nome' => (string) $empresa->name],
            'empresas' => $super ? Business::query()->orderBy('name')->get(['id', 'name'])->map(fn ($b) => ['id' => (int) $b->id, 'nome' => (string) $b->name])->all() : null,
            'grupos' => $this->painel->grupos((int) $empresa->id),
            'historico' => $this->painel->historico((int) $empresa->id),
        ]);
    }

    public function definir(Request $request): JsonResponse
    {
        $empresa = $this->empresa($request);
        $d = $request->validate(['regra' => ['required', 'string', Rule::in(array_keys(RegrasDaLoja::REGRAS))], 'ligar' => ['required', 'boolean'],
            'numero' => ['nullable', 'numeric']]);
        $this->painel->definir((int) $empresa->id, $d['regra'], (bool) $d['ligar'], isset($d['numero']) ? (float) $d['numero'] : null);

        return response()->json(['ok' => true]);
    }

    public function desfazer(Request $request): JsonResponse
    {
        $empresa = $this->empresa($request);
        $d = $request->validate(['id' => ['required', 'integer']]);
        $this->painel->desfazer((int) $empresa->id, (int) $d['id']);

        return response()->json(['ok' => true]);
    }

    /** Liga às lojas as peças que já têm saldo lá e não aparecem na venda (UC-VLOJ-752). */
    public function ligarPecas(Request $request, PecaVendeOndeChegou $chegada, RegrasDaLoja $regras): JsonResponse
    {
        $empresa = $this->empresa($request);
        abort_unless($regras->ligada((int) $empresa->id, PecaVendeOndeChegou::CHAVE), 404);
        $n = $chegada->ligarParadas((int) $empresa->id);
        activity(RegrasDaLoja::GRUPO.'_pecas')->performedOn($empresa)->withProperties(['ligadas' => $n])->log('ligou peças com saldo às lojas');

        return response()->json(['ligadas' => $n]);
    }

    private function empresa(Request $request): Business
    {
        $user = $request->user();
        $super = (bool) $user?->can('superadmin');
        abort_unless($super || (bool) $user?->can('business_settings.access'), 403);
        $minha = (int) $request->session()->get('user.business_id');
        $pedida = (int) ($request->validate(['empresa' => ['nullable', 'integer']])['empresa'] ?? $minha);
        abort_unless($super || $pedida === $minha, 403);

        return Business::query()->findOrFail($pedida);
    }
}

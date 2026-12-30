<?php

namespace Modules\Financeiro\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Financeiro\Models\PlanoConta;
use Modules\Financeiro\Services\DreService;

/**
 * Plano de Contas — tela dedicada (Onda 18 #48, 2026-05-19).
 *
 * Antes: botão "Plano de contas" no header de /financeiro/unificado apontava
 * pra /financeiro/categorias (workaround Onda 16). Agora tela real lista o
 * plano contábil BR seedado em árvore hierárquica (47 entries Receita Federal).
 *
 * Persona: Eliana [E] (financeiro escritório) — quer ver estrutura contábil
 * pra classificar lançamentos corretamente.
 */
class PlanoContaController extends Controller
{
    /**
     * Gate de permissão (Camada 3 Spatie). Até 2026-09-23 este controller não
     * verificava permissão nenhuma — rota e FormRequest só exigiam login.
     * O escopo por business_id segue no corpo dos métodos; isto fecha o acesso
     * DENTRO da empresa. Admin#{biz} passa pelo Gate::before (AuthServiceProvider).
     */
    public function __construct()
    {
        $this->middleware('can:financeiro.dashboard.view');
    }

    public function index(Request $request): Response
    {
        $businessId = (int) session('user.business_id');

        // Lista hierárquica ordenada por código (canonical BR Receita Federal).
        // Onda 18 — não usa tree DB recursive; ordenação por codigo já reflete
        // hierarquia (1, 1.1, 1.1.01, 1.1.01.001).
        $planos = PlanoConta::query()
            ->where('business_id', $businessId)
            ->where('ativo', true)
            ->orderBy('codigo')
            ->get([
                'id', 'codigo', 'nome', 'tipo', 'nivel', 'parent_id',
                'natureza', 'classe_custo', 'aceita_lancamento', 'protegido',
            ]);

        // Stats por tipo pra cards canônicos.
        $stats = [
            'total'      => $planos->count(),
            'receita'    => $planos->where('tipo', 'receita')->count(),
            'despesa'    => $planos->where('tipo', 'despesa')->count(),
            'ativo'      => $planos->where('tipo', 'ativo')->count(),
            'passivo'    => $planos->where('tipo', 'passivo')->count(),
            'patrimonio' => $planos->where('tipo', 'patrimonio')->count(),
            'custo'      => $planos->where('tipo', 'custo')->count(),
        ];

        return Inertia::render('Financeiro/PlanoContas/Index', [
            'planos' => $planos,
            'stats' => $stats,
            // US-FIN-070: quem vê o custeio (financeiro.relatorios.view) classifica as contas dele.
            'pode_classificar_custo' => $request->user()->can('financeiro.relatorios.view'),
            // FIN-6b — "Lanç. mês" e "Saldo mês" (protótipo TelaPContas). Deferido: é
            // agregado sobre fin_titulos, e a lista não deve esperar por ele. Mesma base
            // de competência do DRE/balancete (DreService::movimentoMesPorConta).
            'movimento' => Inertia::defer(fn () => app(DreService::class)->movimentoMesPorConta($businessId, null, $request->user())),
        ]);
    }

    /**
     * Classe de custo da conta para o custeio RKW (US-FIN-070 · UC-FLX-20): `fixa` (rateada
     * pelas horas dos postos), `variavel` (entra na margem de contribuição) ou vazio (fora do
     * custeio). Só conta de despesa ou custo: é dali que saem os títulos a pagar do custeio.
     *
     * Permissão: a mesma do custeio (`financeiro.relatorios.view`). Tier 0: conta de outra
     * empresa → 404.
     */
    public function classeCusto(Request $request, int $id): RedirectResponse
    {
        abort_unless($request->user()->can('financeiro.relatorios.view'), 403);
        $businessId = (int) session('user.business_id');
        $dados = $request->validate([
            'classe_custo' => ['nullable', Rule::in(['fixa', 'variavel'])],
        ]);

        $conta = PlanoConta::query()->where('business_id', $businessId)->findOrFail($id);
        if (! in_array($conta->tipo, ['despesa', 'custo'], true)) {
            return back()->withErrors(['classe_custo' => 'Só conta de despesa ou custo entra no custeio.']);
        }
        $conta->update(['classe_custo' => $dados['classe_custo'] ?? null]);

        return back()->with('status', ['success' => 1, 'msg' => 'Classe de custo salva.']);
    }
}

<?php

namespace Modules\Financeiro\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Financeiro\Http\Requests\UpsertCategoriaRequest;
use Modules\Financeiro\Models\Categoria;
use Modules\Financeiro\Models\PlanoConta;

/**
 * CRUD livre de fin_categorias.
 *
 * Categorias complementam o plano de contas (que é fixo/contábil) com tags
 * livres e cores customizadas pra UI/relatórios. Ex: "Aluguel Loja A",
 * "Marketing Digital Q4", "Comissão Vendedor Z".
 *
 * Multi-tenant: BusinessScope (Concerns\BusinessScope) filtra por
 * session('user.business_id') automaticamente em todas as queries.
 *
 * Pattern: ADR 0029 (Inertia + React + UPos).
 */
class CategoriaController extends Controller
{
    /**
     * Gate de permissão (Camada 3 Spatie). Até 2026-09-23 este controller não
     * verificava permissão nenhuma — rota e FormRequest só exigiam login.
     * O escopo por business_id segue no corpo dos métodos; isto fecha o acesso
     * DENTRO da empresa. Admin#{biz} passa pelo Gate::before (AuthServiceProvider).
     */
    public function __construct()
    {
        $this->middleware('can:financeiro.dashboard.view')->only('index');
        // Não existe permission própria de categoria: criar/editar categoria é
        // parte de lançar título, então segue a permission de lançamento.
        $this->middleware('can:financeiro.lancamentos.create')->except('index');
    }


    public function index(Request $request): Response|\Illuminate\Http\Response
    {
        // Lista e planos vêm adiados (Inertia::defer — regra do projeto para prop com consulta): a tela
        // pinta cabeçalho, busca e esqueleto na hora; o BusinessScope dos dois models segue valendo.
        return Inertia::render('Financeiro/Categorias/Index', [
            'categorias' => Inertia::defer(fn () => Categoria::query()
                ->orderBy('ativo', 'desc')
                ->orderBy('nome')
                ->get([
                    'id', 'nome', 'cor', 'plano_conta_id', 'tipo', 'ativo',
                ])),
            'planos_conta' => Inertia::defer(fn () => PlanoConta::query()
                ->where('ativo', true)
                ->where('aceita_lancamento', true)
                ->orderBy('codigo')
                ->get(['id', 'codigo', 'nome', 'natureza'])),
        ]);
    }

    public function store(UpsertCategoriaRequest $request): RedirectResponse
    {
        Categoria::create($request->validated() + [
            'ativo' => $request->boolean('ativo', true),
        ]);

        return back()->with('success', 'Categoria criada com sucesso.');
    }

    public function update(UpsertCategoriaRequest $request, int $id): RedirectResponse
    {
        // BusinessScope garante 404 se categoria for de outro business.
        $categoria = Categoria::findOrFail($id);

        $categoria->update($request->validated());

        return back()->with('success', 'Categoria atualizada com sucesso.');
    }

    public function destroy(Request $request, int $id): RedirectResponse
    {
        $categoria = Categoria::findOrFail($id);
        $categoria->delete();

        return back()->with('success', 'Categoria removida.');
    }

    public function toggleAtivo(Request $request, int $id): RedirectResponse
    {
        $categoria = Categoria::findOrFail($id);
        $categoria->ativo = ! $categoria->ativo;
        $categoria->save();

        return back()->with('success', $categoria->ativo ? 'Categoria ativada.' : 'Categoria inativada.');
    }
}

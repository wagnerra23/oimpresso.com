<?php

namespace Modules\KB\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\KB\Entities\KbCategory;
use Modules\KB\Entities\KbDecisionTree;
use Modules\KB\Entities\KbPath;
use Modules\KB\Entities\KbSubcategory;
use Modules\KB\Http\Middleware\LeituraDaKb;
use Modules\KB\Services\AcessoDaKb;
use Modules\KB\Services\KbArticleService;

/**
 * KbController — Knowledge Base browser dos documentos servidos via MCP server.
 *
 * Tela /kb mostra os docs de mcp_memory_documents (sincronizados de
 * memory/decisions/, memory/sessions/, memory/research/comparativos/, etc via webhook
 * git → POST /api/mcp/sync-memory).
 *
 * Histórico (Etapa 2 modularização — 2026-05-03):
 *   - Antes: Modules\Jana\Http\Controllers\Admin\MemoriaKbController @ /copiloto/admin/memoria
 *   - Agora: Modules\KB\Http\Controllers\KbController @ /kb
 *
 * Diferente de:
 *   - /copiloto/memoria (runtime facts, LGPD opt-out usuário-final, fica no Copiloto)
 *   - /memcofre/memoria (Cofre de Memórias / DocVault — workflow ingest→inbox)
 *
 * Abre a quem gerencia e, na empresa com os níveis ligados, a quem só lê ({@see LeituraDaKb}).
 *
 * Permissão Spatie atual: `jana.mcp.memory.manage` (mantida pra evitar
 * migration de rename — dívida técnica registrada pra rename em PR separado
 * pra `kb.manage` ou `kb.softdelete`).
 *
 * O contrato de permissions novo (`Modules/KB/Resources/permissions.php`)
 * declara as chaves `kb.view`, `kb.softdelete`, `kb.restore`,
 * `kb.history.view` apenas pra agregação visual no PermissionRegistry.
 */
class KbController extends Controller
{
    /** Teto de nós no payload da /kb. Acima dele a tela avisa que a lista está incompleta (US-KB-008). */
    private const LISTA_MAX = 10000;

    public function __construct()
    {
        $this->middleware('auth');
        $this->middleware(LeituraDaKb::class);
    }

    /**
     * /kb/v2 e /sops: 302 para /kb, que serve a v2 desde 2026-12-17 (decisão [W]).
     * Preserva a query string, para filtros e links antigos continuarem valendo.
     */
    public function redirecionarParaKb(Request $request): \Illuminate\Http\RedirectResponse
    {
        $query = $request->getQueryString();

        return redirect()->to('/kb'.($query ? '?'.$query : ''), 302);
    }

    /**
     * indexV2 — a tela tri-pane /kb/v2 (+ alias /sops) servindo DADO REAL de kb_nodes.
     *
     * Substitui as closures `Inertia::render('kb/Index.v2')` sem props (que deixavam
     * a tela em MOCK — charter §8-bis passo 2). Agora passa `nodes` + `categories` +
     * `subcategories` + `business`, e a tela sai do mock (`usingMock = !props.nodes`).
     *
     * Tier 0 (ADR 0093): web request → o global scope de KbNode/KbCategory/KbSubcategory
     * resolve o business_id da SESSÃO. Nenhuma query cruza tenant; sem withoutGlobalScopes.
     *
     * NOVO-A (charter §2-bis, [W] 2026-07-17): `business.name` alimenta o rótulo
     * "Buscando em: «empresa ativa»" ao lado da busca — leitura, não seletor.
     *
     * LIMITES HONESTOS (follow-ups, não bloqueiam a lista):
     *  - Carrega TODOS os nós do business em 1 payload: filtro, ⌘K, contagens e saúde são
     *    calculados no cliente, então nó que não vem simplesmente não existe para a tela
     *    (com o teto antigo de 2000, 782 documentos da empresa sumiram sem aviso — US-KB-008).
     *    O corpo não vem junto (vive na fonte). Passando de LISTA_MAX, a tela avisa que a
     *    lista está incompleta (`nodes.total` > linhas recebidas); aí é hora de filtrar no servidor.
     *  - O LEITOR (pane direito) mostra título+excerpt mas não o corpo completo dos docs
     *    bridgeados (o `KbBridgeFromMcpJob` copia metadata, não `body_blocks`). Bridge do
     *    corpo OU fetch-on-click = próximo passo.
     */
    public function indexV2(Request $request, KbArticleService $articles): Response
    {
        $user = $request->user();
        // Quem só lê não recebe trilha, árvore nem botão que a rota recusaria.
        $gere = app(AcessoDaKb::class)->gere($user);

        // buildListQuery já é scopado pelo global scope + aplica os filtros da query.
        // 1 página com todos os nós do business (a tela filtra no cliente).
        $nodes = $articles->buildListQuery($request)
            ->orderByDesc('pinned')
            ->orderByDesc('updated_at')
            ->paginate(self::LISTA_MAX)
            ->withQueryString();

        return Inertia::render('kb/Index.v2', [
            'filters' => [
                'q'           => $request->string('q')->toString() ?: null,
                'category'    => $request->string('category')->toString() ?: null,
                'subcategory' => $request->string('subcategory')->toString() ?: null,
                'type'        => $request->string('type')->toString() ?: null,
            ],
            // NOVO-A: rótulo da empresa ativa (a troca de empresa vive na Sidebar; aqui é leitura).
            'business' => [
                'id'   => (int) (session('user.business_id') ?? $user?->business_id ?? 0),
                'name' => (string) (session('business.name') ?? ''),
            ],
            // Coluna real é `sort_order` (migration 100001 + KbCategory model + seeder
            // que mapeia `'sort'` do array → `sort_order`). `orderBy('sort')` era bug
            // introduzido no #4500 → SQLSTATE 42S22 "Unknown column 'sort'" → 500 em
            // /kb/v2 + /sops desde 2026-07-17. Fix segue o schema canônico.
            'categories'    => KbCategory::query()->orderBy('sort_order')->orderBy('label')->get(),
            'subcategories' => KbSubcategory::query()->get(),
            'nodes'         => $nodes,
            // Trilhas e árvores de decisão da empresa (charter Index.v2 §1, US-KB-004/005).
            // Só abrem num diálogo, então vão adiadas: a primeira pintura não espera por elas.
            // Escopo de empresa vem do BelongsToBusinessTrait dos models (ADR 0093).
            'paths'          => Inertia::defer(fn () => $gere ? $this->buildPathsPayload() : []),
            'decision_trees' => Inertia::defer(fn () => $gere ? $this->buildDecisionTreesPayload() : []),
            'can' => [
                'write'                => $gere && (bool) $user?->can('kb.write'),
                'favorite'             => $gere,
                'paths'                => $gere,
                'comment'              => $gere && (bool) $user?->can('kb.comment'),
                // `kb.ai.ask` — o nome DECLARADO no registry (Resources/permissions.php)
                // e o mesmo que o endpoint exige (`KbAiController`: can:kb.ai.ask|jana.mcp.memory.manage).
                // Era `kb.ai`, que não existe em lugar nenhum: o flag caía sempre em false
                // pra quem não é admin, escondendo o botão de uma feature que o endpoint
                // teria liberado. Achado pelo permission-drift (US-GOV-059).
                'ai_ask'               => (bool) ($user?->can('kb.ai.ask') ?? false),
                'graph_view'           => true,
                'publish_path'         => $gere && (bool) $user?->can('kb.write'),
                'publish_troubleshoot' => $gere && (bool) $user?->can('kb.write'),
            ],
        ]);
    }

    /** Trilhas publicadas, com os passos em ordem e o nó de cada passo (só os campos que a lista usa). */
    private function buildPathsPayload(): array
    {
        return KbPath::query()
            ->where('status', 'published')
            ->with(['steps.node:id,slug,title,type,excerpt,read_time_min'])
            ->orderBy('title')
            ->get()
            ->toArray();
    }

    /** Árvores de decisão publicadas, com os passos em ordem (o diálogo monta o caminho sim/não). */
    private function buildDecisionTreesPayload(): array
    {
        return KbDecisionTree::query()
            ->where('status', 'published')
            ->with('steps')
            ->orderBy('title')
            ->get()
            ->toArray();
    }
}

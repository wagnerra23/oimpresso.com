<?php

namespace Modules\Compras\Http\Controllers;

use App\Contracts\Motor\CartoesDoTrabalho;
use App\Contracts\Producao\OrdensDoMaterial;
use App\Services\Purchase\PedidosAtrasados;
use App\Support\Motor\CartoesDoTrabalhoJuntos;
use App\Utils\ModuleUtil;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Modules\Compras\Http\Requests\ListarComprasRequest;
use Modules\Compras\Services\ComprasService;

/**
 * ComprasController — Wave 3 backend wrapper (US-COM-001).
 *
 * F6 Soft wrapper Inertia leve sobre tabela `transactions` polimórfica
 * (type='purchase'/'purchase_order'/'purchase_return'). Reusa TransactionUtil
 * + TransactionObserver Financeiro já existentes — NÃO duplica.
 *
 * Props caras (`rows` paginação + `kpis` agregados) servidas via Inertia::defer
 * conforme [pattern obrigatório](resources/css/cowork-compras-bundle.css).
 *
 * Tier 0 multi-tenant ADR 0093 — toda query deriva de session('user.business_id')
 * passado explicitamente pro ComprasService.
 *
 * @see memory/requisitos/Compras/SPEC.md
 * @see memory/sessions/2026-05-21-como-integrar-compras.md
 */
class ComprasController extends Controller
{
    public function __construct(
        protected ModuleUtil $moduleUtil,
        protected ComprasService $comprasService,
    ) {}

    /**
     * Cockpit Compras — lista paginada + 4 KPIs FSM (aberto/transito/mes/fornec).
     *
     * Tier 0 defense-in-depth (audit sênior 2026-05-25 Gap #2):
     *  - business_id vem de `auth()->user()->business_id` (não session — defesa
     *    contra session spoofing). Layer 1 do pattern Laravel SaaS 2026.
     *  - `abort_if($businessId <= 0)` guard explícito — `(int) null = 0` não
     *    passa silencioso.
     *  - Cross-check session === auth pra detectar drift.
     *
     * Validação inline substituída por `ListarComprasRequest` (Gap #4) —
     * whitelist allow-only de filters/sort/dir/per_page anti-SQLi.
     */
    public function index(ListarComprasRequest $request)
    {
        $user = auth()->user();
        $businessId = (int) ($user->business_id ?? 0);

        abort_if($businessId <= 0, 403, 'Business inválido — usuário sem business associado');

        // Cross-check defense-in-depth (layer 2)
        $sessionBiz = (int) session('user.business_id', 0);
        if ($sessionBiz > 0 && $sessionBiz !== $businessId) {
            abort(403, "Business drift detectado (auth={$businessId}, session={$sessionBiz})");
        }

        $filters = $request->filtros();
        $compraId = $request->compraId();

        // C1 convergência (ADR compras-purchase-convergencia-c1) — botão "+ Nova
        // compra" e AcoesDropdown "Editar/Excluir" delegam /purchases/* Inertia
        // via router.visit. Permissions vêm do trilho A (Purchase MWART Wave 2
        // B5), não compras.* — alias só em V2 se Wagner mantiver módulo como
        // conceito separado.

        return Inertia::render('Compras/Index', [
            'filters' => $filters,

            'selected_id' => $compraId ?: null,

            'permissions' => [
                'create' => $user->can('purchase.create'),
                'update' => $user->can('purchase.update'),
                'delete' => $user->can('purchase.delete'),
            ],

            'kpis' => Inertia::defer(
                fn () => $this->comprasService->calcularKpis($businessId)
            ),

            'rows' => Inertia::defer(
                fn () => $this->buildRowsPayload($businessId, $filters)
            ),

            'summary' => Inertia::defer(
                fn () => $this->comprasService->calcularSummary($businessId, $filters)
            ),

            // Por empresa, não muda com filtro: fica fora do `only` da tela.
            'opcoes' => Inertia::defer(
                fn () => $this->comprasService->opcoesDosFiltros($businessId)
            ),

            'compra_detalhe' => Inertia::defer(
                fn () => $compraId ? $this->detalheComOrdens($compraId, $businessId) : null
            ),
        ]);
    }

    /**
     * Detalhe da compra com as OS de produção que usam o material comprado (`ordens`, UC-CMP-15), para a gaveta
     * levar da compra à OS que espera por ela. Lista só com o pacote de Produção ligado e `producao.access`
     * (sem isso o link daria 403); compra de outra empresa segue nula.
     *
     * @return array<string, mixed>|null
     */
    private function detalheComOrdens(int $compraId, int $businessId): ?array
    {
        $detalhe = $this->comprasService->buscarDetalhe($compraId, $businessId);
        if ($detalhe === null) {
            return null;
        }
        $user = auth()->user();
        $super = $user->can('superadmin');
        $ve = $detalhe['type'] === 'purchase' && $detalhe['location'] !== null
            && app()->bound(OrdensDoMaterial::class)
            && ($super || $user->can('producao.access'))
            && ($super || $this->moduleUtil->hasThePermissionInSubscription($businessId, 'producao_module'));

        return $detalhe + ['ordens' => $ve
            ? app(OrdensDoMaterial::class)->abertas($businessId, (int) $detalhe['location']['id'],
                $this->comprasService->materiaisDaCompra($compraId, $businessId))
            : []];
    }

    /**
     * Detalhe single — Wave 5 endpoint pra DrawerView 5 tabs.
     *
     * Partial reload via `router.get('/compras', { compra_id: X }, { only: ['compra_detalhe'] })`
     * mantém a tabela em cache cliente-side; só `compra_detalhe` chega da rede.
     *
     * Tier 0 ADR 0093 — business_id scope no Service ANTES de qualquer fetch.
     */
    public function show(Request $request, int $id)
    {
        if (! auth()->user()->can('compras.view')) {
            abort(403);
        }

        // Tier 0 defense-in-depth (audit sênior 2026-05-25 Gap #2)
        $businessId = (int) (auth()->user()->business_id ?? 0);
        abort_if($businessId <= 0, 403, 'Business inválido');

        $detalhe = $this->comprasService->buscarDetalhe($id, $businessId);

        // Defense-in-depth: 404 (não 403) — não revelar existência de compra
        // de outro business (pattern Tier 0 audit sênior §3.1.4)
        if (! $detalhe) {
            abort(404);
        }

        return response()->json($detalhe);
    }

    /**
     * O que o gerente aponta no cockpit (onda E parte 3): `GET /compras/cartoes-do-gerente`.
     *
     * Junta, pelo contrato do núcleo `CartoesDoTrabalho`, o cartão "repor estoque" dos itens abaixo do
     * mínimo (origem `estoque_minimo`) e os cartões "cobrar o fornecedor" dos pedidos de compra
     * atrasados (origem `pedido_compra`, a régua de `PedidosAtrasados`). O Compras não conhece o motor.
     * Portões: o pacote e `compras.view` (middleware da rota); a empresa vem da sessão (ADR 0093). Só o
     * dono vê os cartões (regra do contrato): os outros recebem lista vazia.
     */
    public function cartoesDoGerente(Request $request, CartoesDoTrabalho $motor, PedidosAtrasados $atrasados): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null || ! $user->can('compras.view'), 403);
        $businessId = (int) $request->session()->get('user.business_id');
        abort_if($businessId <= 0, 403);

        $trabalhos = [['estoque_minimo', $businessId]];
        foreach ($atrasados->ids($businessId, Carbon::today()) as $pedido) {
            $trabalhos[] = ['pedido_compra', $pedido];
        }

        return response()->json(
            ['cartoes' => CartoesDoTrabalhoJuntos::juntar($motor, $businessId, $user, $trabalhos)],
            200,
            ['Cache-Control' => 'no-store'],
        );
    }

    /**
     * Paginação canônica — 25 linhas/página.
     *
     * Retorna {data:[], links:[...], meta:{current_page,total,...}} compatível
     * com `<Pagination>` Inertia helper.
     */
    private function buildRowsPayload(int $businessId, array $filters): array
    {
        $perPage = (int) ($filters['per_page'] ?? 25);
        $paginator = $this->comprasService
            ->listarCompras($businessId, $filters)
            ->paginate($perPage);
        app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->completarPago($businessId, collect($paginator->items()), 'amount_paid');
        $this->comprasService->comMotivoDoBloqueio($paginator->items(), (int) session('business.transaction_edit_days'));

        return [
            'data' => $paginator->items(),
            'meta' => [
                'current_page' => $paginator->currentPage(),
                'last_page' => $paginator->lastPage(),
                'per_page' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ];
    }
}

<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Http\Requests\StoreServiceOrderItemRequest;
use Modules\OficinaAuto\Http\Requests\UpdateServiceOrderItemRequest;
use Modules\OficinaAuto\Services\AprovacaoDosItens;
use Modules\OficinaAuto\Services\ServiceOrderItemService;

/**
 * Wave 1.3 US-OFICINA-027 — HTTP layer pra `oficina_service_order_items`.
 *
 * Domain (Model + Service + 10 Pest) entregue em Wave 27 G1 (2026-05-17) + Wave 28 polish.
 * Esta Controller só wirea HTTP CRUD pra UI consumir — drawer Cowork seção "PEÇAS &
 * MÃO DE OBRA" (Wave 2) chama estes endpoints.
 *
 * Multi-tenant Tier 0 [ADR 0093]: business_id derivado de `auth()->user()` (NUNCA
 * request). Service `addItem` faz double-check cross-tenant (OS pertence ao biz)
 * via `withoutGlobalScopes()->where('business_id', ...)`.
 *
 * Rotas registradas em `Modules/OficinaAuto/Routes/web.php`:
 *   POST   /oficina-auto/ordens-servico/{order}/items         → store
 *   PUT    /oficina-auto/ordens-servico/{order}/items/{item}  → update
 *   DELETE /oficina-auto/ordens-servico/{order}/items/{item}  → destroy
 *
 * Throttle 60/1 nas mutações (padrão módulo, ServiceOrderController).
 *
 * @see Modules\OficinaAuto\Services\ServiceOrderItemService
 * @see memory/requisitos/OficinaAuto/SPEC.md US-OFICINA-027
 */
class ServiceOrderItemController extends Controller
{
    private const MSG_FECHADA = 'Esta OS já foi concluída ou cancelada: a venda e o estoque dela já foram lançados. Abra outra OS para o serviço a mais.';

    public function __construct(
        private readonly ServiceOrderItemService $service,
        private readonly AprovacaoDosItens $aprovacao,
    ) {}

    /**
     * Cria item na OS (peça / mão-de-obra / serviço terceiro).
     *
     * Multi-tenant: Service::addItem rejeita cross-tenant via `InvalidArgumentException`
     * "OS não pertence ao business" — convertido em HTTP 422 aqui.
     */
    public function store(StoreServiceOrderItemRequest $request, ServiceOrder $order): JsonResponse
    {
        // Policy sameTenant — defesa em profundidade (Service ainda rechecará).
        $this->authorize('update', $order);
        abort_if($order->itensFechados(), 422, self::MSG_FECHADA);

        $businessId = (int) ($request->user()->business_id ?? 0);
        $this->aprovacao->antesDeMudar($order);

        try {
            $item = $this->service->addItem($businessId, $order->id, $this->semPrecoDeQuemNaoVe($request->validated()));
        } catch (InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }
        // UC-OBD-17: item novo depois do sim do cliente pede outro sim. O envio segue no botão da tela.
        $novoSim = $this->aprovacao->depoisDeMudar($order);

        return response()->json([
            'precisa_nova_aprovacao' => $novoSim,
            'id'             => $item->id,
            'tipo'           => $item->tipo,
            'descricao'      => $item->descricao,
            'quantidade'     => (float) $item->quantidade,
            'valor_unitario' => $this->valores()->podeVer() ? (float) $item->valor_unitario : null,
            'valor_total'    => $this->valores()->podeVer() ? (float) $item->valor_total : null,
            'product_id'     => $item->product_id,
            'notes'          => $item->notes,
            'created_at'     => $item->created_at?->toIso8601String(),
        ], 201);
    }

    /**
     * Atualiza item existente. Policy via parent OS — operador da OS edita os items dela.
     * Auto-recalc `valor_total` acontece no Model `updating` hook (ServiceOrderItem.php).
     */
    public function update(
        UpdateServiceOrderItemRequest $request,
        ServiceOrder $order,
        ServiceOrderItem $item,
    ): JsonResponse {
        $this->authorize('update', $order);
        abort_if($order->itensFechados(), 422, self::MSG_FECHADA);

        // Tier 0 hardening: garante que o item pertence à OS da URL (não só ao biz).
        // Sem isso, biz=164 poderia editar item da OS #1 passando como /ordens-servico/2/items/1.
        abort_unless($item->service_order_id === $order->id, 404);
        if ($request->filled('versao') && app(\Modules\OficinaAuto\Services\Recursos\RecursosDaOficina::class)->ligado((int) $order->business_id, 'controle')) {
            app(\Modules\OficinaAuto\Services\Recursos\CicloDaOs::class)->conferirVersao($order, (string) $request->input('versao'));
        }

        $this->aprovacao->antesDeMudar($order);
        $item->fill($this->semPrecoDeQuemNaoVe($request->validated()))->save();
        $novoSim = $this->aprovacao->depoisDeMudar($order);

        return response()->json([
            'precisa_nova_aprovacao' => $novoSim,
            'id'             => $item->id,
            'tipo'           => $item->tipo,
            'descricao'      => $item->descricao,
            'quantidade'     => (float) $item->quantidade,
            'valor_unitario' => $this->valores()->podeVer() ? (float) $item->valor_unitario : null,
            'valor_total'    => $this->valores()->podeVer() ? (float) $item->valor_total : null,
            'product_id'     => $item->product_id,
            'notes'          => $item->notes,
            'updated_at'     => $item->updated_at?->toIso8601String(),
        ]);
    }

    /**
     * Remove item (soft delete — preserva audit append-only LGPD D7.b).
     */
    public function destroy(Request $request, ServiceOrder $order, ServiceOrderItem $item): JsonResponse
    {
        $this->authorize('update', $order);
        abort_if($order->itensFechados(), 422, self::MSG_FECHADA);

        abort_unless($item->service_order_id === $order->id, 404);

        $this->aprovacao->antesDeMudar($order);
        $item->delete();
        $novoSim = $this->aprovacao->depoisDeMudar($order);

        return response()->json(['deleted' => true, 'id' => $item->id, 'precisa_nova_aprovacao' => $novoSim]);
    }

    /**
     * Quem não vê valores (função `equipe`) não os grava: sem isto, o formulário sem preço zeraria o do item.
     *
     * @param array<string,mixed> $dados @return array<string,mixed>
     */
    private function semPrecoDeQuemNaoVe(array $dados): array
    {
        return $this->valores()->podeVer() ? $dados : array_diff_key($dados, ['valor_unitario' => 1, 'valor_total' => 1]);
    }

    private function valores(): \Modules\OficinaAuto\Services\Recursos\ValoresDaOs
    {
        return app(\Modules\OficinaAuto\Services\Recursos\ValoresDaOs::class);
    }
}

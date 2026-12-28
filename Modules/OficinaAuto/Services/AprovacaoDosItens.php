<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services;

use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;

/**
 * O que o cliente aprovou, item a item (UC-OBD-17, regra do Wagner em 2026-12-24).
 *
 * Antes, item incluído depois do sim do cliente entrava na cobrança sem ninguém perguntar. Agora a aprovação guarda a lista
 * aprovada (`service_orders.approval_items`); item novo, trocado ou mais caro derruba a aprovação e a OS só conclui com o
 * novo sim (ou liberação do gerente, como nas outras travas da etapa). Tirar item ou baixar preço não pede nada, e tirar o
 * que entrou a mais devolve a aprovação que já existia.
 *
 * NADA é enviado ao cliente aqui: a aprovação volta a "não enviada" e quem manda o link é a pessoa, pelo botão de sempre. Por
 * isso `saveQuietly`: o ServiceOrderObserver dispara o WhatsApp quando o status vira `orcamento`.
 */
final class AprovacaoDosItens
{
    private const EPS = 0.005;

    /** Guarda a lista atual como a aprovada. Quem chama salva a OS. */
    public function fotografar(ServiceOrder $order): void
    {
        $order->forceFill(['approval_items' => $this->atuais($order)]);
    }

    /** Antes de mexer no orçamento: OS aprovada antes desta regra ainda não tem a lista. */
    public function antesDeMudar(ServiceOrder $order): void
    {
        if ($order->approval_items === null && $order->approval_state === 'approved') {
            $this->fotografar($order);
            $order->saveQuietly();
        }
    }

    /** Depois de mexer: derruba ou devolve a aprovação. Devolve true quando falta o novo sim. */
    public function depoisDeMudar(ServiceOrder $order): bool
    {
        if ($order->approval_items === null || $order->itensFechados()) {
            return false;
        }
        $falta = $this->foraDoAprovado($order);
        $aprovada = $order->approval_state === 'approved';

        if ($falta && $aprovada) {
            $this->gravar($order, ['status' => 'orcamento', 'approval_requested_at' => null, 'approval_decided_at' => null, 'approval_decision' => null],
                'Orçamento mudou depois da aprovação: precisa de novo sim do cliente');
        } elseif (! $falta && ! $aprovada && $order->status === 'orcamento') {
            $this->gravar($order, ['status' => 'aprovada', 'approval_decision' => 'approved', 'approval_decided_at' => $order->approval_decided_at ?? now()],
                'Orçamento voltou ao que o cliente já tinha aprovado');
        }

        return $falta;
    }

    /** O cliente já aprovou uma vez, entrou coisa a mais e ainda não veio o novo sim. */
    public function faltaNovoSim(ServiceOrder $order): bool
    {
        return $order->approval_items !== null && $order->approval_state !== 'approved' && $this->foraDoAprovado($order);
    }

    private function foraDoAprovado(ServiceOrder $order): bool
    {
        $aprovados = (array) $order->approval_items;
        foreach ($this->atuais($order) as $id => $item) {
            $antes = $aprovados[$id] ?? null;
            if ($antes === null || $antes['product_id'] !== $item['product_id'] || $item['total'] > $antes['total'] + self::EPS) {
                return true;
            }
        }

        return false;
    }

    /** @return array<int, array{product_id: int|null, total: float}> */
    private function atuais(ServiceOrder $order): array
    {
        // SUPERADMIN: a aprovação pública roda sem sessão — filtro explícito pela empresa da OS (ADR 0093).
        return ServiceOrderItem::withoutGlobalScopes()
            ->where('business_id', $order->business_id)
            ->where('service_order_id', $order->id)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id', 'product_id', 'valor_total'])
            ->mapWithKeys(fn (ServiceOrderItem $i) => [(int) $i->id => [
                'product_id' => $i->product_id === null ? null : (int) $i->product_id,
                'total' => round((float) $i->valor_total, 2),
            ]])->all();
    }

    /** @param  array<string, mixed>  $campos */
    private function gravar(ServiceOrder $order, array $campos, string $motivo): void
    {
        $antes = ['status' => $order->status, 'approval_decision' => $order->approval_decision];
        $order->forceFill($campos)->saveQuietly();
        // O log automático do model não roda no saveQuietly; a trilha da decisão do cliente não pode ter buraco.
        activity()->performedOn($order)->withProperties(['old' => $antes, 'attributes' => array_intersect_key($campos, $antes)])->log($motivo);
    }
}

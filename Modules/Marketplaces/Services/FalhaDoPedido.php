<?php

declare(strict_types=1);

namespace Modules\Marketplaces\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Marketplaces\Entities\PedidoMarketplace;

/**
 * Grava no pedido (`mkt_orders.falha_etapa/falha_motivo/falha_em`) a falha definitiva de uma etapa
 * — virar venda, emitir a NF-e ou desfazer a venda do pedido cancelado — para a tela mostrar, e deixa um log estruturado com a empresa.
 * O motivo nunca leva dado pessoal: quem chama passa texto do próprio módulo ou o nome da exceção. Ele pode levar valor
 * em dinheiro (recebido, total do pedido), então fica só no pedido: o log leva a empresa, o pedido e a etapa.
 * A empresa vem sempre de quem chama (job com `business_id` no construtor) e entra na consulta.
 */
class FalhaDoPedido
{
    public const ETAPA_VENDA = 'venda';

    public const ETAPA_NFE = 'nfe';

    public const ETAPA_CANCELAMENTO = 'cancelamento';

    public function registrar(int $businessId, int $pedidoId, string $etapa, string $motivo): void
    {
        $motivo = mb_substr($motivo, 0, 255);
        Log::warning('marketplaces: falha definitiva no pedido', [
            'business_id' => $businessId,
            'pedido_id' => $pedidoId,
            'etapa' => $etapa,
        ]);

        if (! Schema::hasColumn('mkt_orders', 'falha_motivo')) {
            return;
        }
        // SUPERADMIN: chamado de job sem sessão; a empresa vem do construtor e entra explícita na consulta.
        PedidoMarketplace::withoutGlobalScopes()->where('business_id', $businessId)->where('id', $pedidoId)
            ->update(['falha_etapa' => $etapa, 'falha_motivo' => $motivo, 'falha_em' => now()]);
    }

    /** Mesma coisa, achando o pedido pela venda que ele gerou (a NF-e conhece só a venda). */
    public function registrarPorVenda(int $businessId, int $transactionId, string $etapa, string $motivo): void
    {
        // SUPERADMIN: chamado de job sem sessão; a empresa vem do construtor e entra explícita na consulta.
        $pedidoId = PedidoMarketplace::withoutGlobalScopes()->where('business_id', $businessId)
            ->where('transaction_id', $transactionId)->value('id');
        if ($pedidoId !== null) {
            $this->registrar($businessId, (int) $pedidoId, $etapa, $motivo);
        }
    }

    /** Etapa deu certo: apaga a falha dela (a de outra etapa fica). */
    public function limpar(int $businessId, int $pedidoId, string $etapa): void
    {
        if (! Schema::hasColumn('mkt_orders', 'falha_motivo')) {
            return;
        }
        // SUPERADMIN: chamado de job sem sessão; a empresa vem do construtor e entra explícita na consulta.
        PedidoMarketplace::withoutGlobalScopes()->where('business_id', $businessId)->where('id', $pedidoId)
            ->where('falha_etapa', $etapa)
            ->update(['falha_etapa' => null, 'falha_motivo' => null, 'falha_em' => null]);
    }

    public function limparPorVenda(int $businessId, int $transactionId, string $etapa): void
    {
        // SUPERADMIN: chamado de job sem sessão; a empresa vem do construtor e entra explícita na consulta.
        $pedidoId = PedidoMarketplace::withoutGlobalScopes()->where('business_id', $businessId)
            ->where('transaction_id', $transactionId)->value('id');
        if ($pedidoId !== null) {
            $this->limpar($businessId, (int) $pedidoId, $etapa);
        }
    }
}

<?php

declare(strict_types=1);

namespace Modules\Marketplaces\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\Marketplaces\Entities\PedidoMarketplace;
use Modules\Marketplaces\Services\FalhaDoPedido;
use Modules\Marketplaces\Services\PedidoParaVenda;
use Throwable;

/**
 * Tenta transformar UM pedido do marketplace em venda (US-MKT-007). `business_id` no construtor
 * e na consulta. Quando não dá (sem local, item sem vínculo, total que não bate), grava o motivo
 * no pedido (`mkt_orders.falha_*`, a tela mostra) e para: o pedido fica sem `transaction_id` e
 * entra de novo na próxima notificação. Sem reprocesso automático (decisão B3 do [W] pendente).
 */
class VirarVendaJob implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    /**
     * Respostas do conversor que não são falha: o pedido já é venda, ou espera o pagamento.
     * TODO L3: promover a constantes do PedidoParaVenda (o texto é o contrato até lá).
     */
    private const SEM_FALHA = ['pedido já virou venda', 'pedido ainda não está pago no Mercado Livre'];

    public function __construct(public int $businessId, public int $pedidoId)
    {
    }

    public function uniqueId(): string
    {
        return $this->businessId.':'.$this->pedidoId;
    }

    public function handle(PedidoParaVenda $conversor): void
    {
        // SUPERADMIN: job em fila sem sessão; a empresa vem do construtor e entra explícita na consulta.
        $pedido = PedidoMarketplace::withoutGlobalScopes()
            ->where('business_id', $this->businessId)
            ->where('id', $this->pedidoId)
            ->first();
        if ($pedido === null) {
            return;
        }

        $falhas = app(FalhaDoPedido::class);
        $resultado = $conversor->converter($pedido);
        if ($resultado === PedidoParaVenda::OK) {
            $falhas->limpar($this->businessId, $this->pedidoId, FalhaDoPedido::ETAPA_VENDA);

            return;
        }
        if (in_array($resultado, self::SEM_FALHA, true)) {
            Log::info('marketplaces: pedido não virou venda', [
                'business_id' => $this->businessId,
                'pedido_id' => $this->pedidoId,
                'motivo' => $resultado,
            ]);

            return;
        }

        $falhas->registrar($this->businessId, $this->pedidoId, FalhaDoPedido::ETAPA_VENDA, $resultado);
    }

    /** Exceção fora do conversor (que já captura as dele): o pedido guarda o motivo, sem a mensagem. */
    public function failed(Throwable $e): void
    {
        app(FalhaDoPedido::class)->registrar(
            $this->businessId, $this->pedidoId, FalhaDoPedido::ETAPA_VENDA,
            'falha inesperada ao criar a venda: '.class_basename($e),
        );
    }
}

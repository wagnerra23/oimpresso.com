<?php

declare(strict_types=1);

namespace Modules\Marketplaces\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\Marketplace;
use Modules\Marketplaces\Entities\PedidoMarketplace;
use Modules\Marketplaces\Entities\WebhookRecebido;
use Modules\Marketplaces\Services\CancelarVendaDoPedido;
use Modules\Marketplaces\Services\ContasVendedor;
use Modules\Marketplaces\Services\MercadoLivre\DestinatarioMercadoLivre;
use RuntimeException;
use Throwable;

/**
 * Processa UMA notificação do Mercado Livre (US-MKT-006): busca o recurso na API com o token da
 * conta e grava/atualiza o pedido em `mkt_orders`. Pedido pago dispara o `VirarVendaJob` (US-MKT-007);
 * pedido cancelado desfaz a venda que ele gerou, se ainda der (`CancelarVendaDoPedido`).
 *
 * `business_id` no construtor e em toda consulta. O log de webhook é append-only: o resultado
 * entra como linha nova apontando `superseded_id` para a notificação recebida.
 *
 * Respostas da API que não são falha do pedido:
 *  - 401: o ML recusou o token (app revogado pelo vendedor). A conta vira `token_expired`, a
 *    empresa precisa conectar de novo, e o job para — tentar de novo não muda nada.
 *  - 429: limite de chamadas. O job volta para a fila (`release`) depois do `Retry-After` ou do
 *    passo de {@see self::ESPERA_LIMITE}. Isso não é exceção, então não conta no `maxExceptions`:
 *    só falha de verdade gasta as 3 chances; o `tries` maior deixa espaço para as esperas.
 */
class ProcessarNotificacaoMercadoLivreJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public const TOPICOS_PEDIDO = ['orders_v2'];

    /** Total de execuções, contando as voltas por limite de chamadas (429). */
    public int $tries = 8;

    /** Falhas de verdade (exceção) antes de desistir. */
    public int $maxExceptions = 3;

    /** @var list<int> segundos de espera por 429 quando o ML não manda `Retry-After` */
    public const ESPERA_LIMITE = [30, 120, 300];

    public function __construct(public int $businessId, public int $contaId, public int $logId)
    {
    }

    /** @return array<int, int> */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(ContasVendedor $contas): void
    {
        // SUPERADMIN: job em fila sem sessão; a empresa vem do construtor e entra explícita na consulta.
        $log = WebhookRecebido::withoutGlobalScopes()->where('business_id', $this->businessId)->where('id', $this->logId)->first();
        $conta = ContaVendedor::withoutGlobalScopes()->where('business_id', $this->businessId)->where('id', $this->contaId)->first();
        if ($log === null || $conta === null) {
            return;
        }

        if (! in_array($log->topic, self::TOPICOS_PEDIDO, true) || ! preg_match('#^/orders/(\d+)$#', (string) $log->resource_external, $m)) {
            $this->registrar($log, WebhookRecebido::IGNORADO, 'tópico ou recurso ainda não tratado');

            return;
        }

        try {
            $base = (string) Marketplace::query()->where('id', $conta->marketplace_id)->value('api_base_url');
            $resposta = Http::withToken($contas->tokenValido($conta))->acceptJson()->timeout(15)->get($base.'/orders/'.$m[1]);
            if ($resposta->status() === 401) {
                $conta->forceFill(['status' => ContaVendedor::STATUS_TOKEN_EXPIRADO])->save();
                $this->registrar($log, WebhookRecebido::FALHOU, 'Mercado Livre recusou o token da conta (HTTP 401: app revogado ou token inválido). Conta marcada como token_expired: conecte de novo.');

                return;
            }
            if ($resposta->status() === 429) {
                $espera = $this->esperaDoLimite($resposta->header('Retry-After'));
                $this->registrar($log, WebhookRecebido::PENDENTE, "Limite de chamadas do Mercado Livre (HTTP 429). Nova tentativa em {$espera} s.");
                $this->release($espera);

                return;
            }
            if (! $resposta->successful()) {
                throw new RuntimeException('Mercado Livre devolveu HTTP '.$resposta->status().' para o pedido.');
            }
            $pedido = $resposta->json();
            if ((string) ($pedido['seller']['id'] ?? '') !== (string) $conta->seller_id_external) {
                throw new RuntimeException('Pedido de outro vendedor — ignorado.');
            }

            $this->gravarPedido($conta, $pedido, $base);
            $this->registrar($log, WebhookRecebido::PROCESSADO, null);
        } catch (Throwable $e) {
            $this->registrar($log, WebhookRecebido::FALHOU, $e->getMessage());
            if ($this->attempts() < $this->tries) {
                throw $e;
            }
        }
    }

    /** `Retry-After` em segundos (1 a 600) ou, sem ele, o passo da tentativa atual. */
    private function esperaDoLimite(?string $retryAfter): int
    {
        if ($retryAfter !== null && ctype_digit(trim($retryAfter))) {
            return max(1, min(600, (int) trim($retryAfter)));
        }

        return self::ESPERA_LIMITE[min(max($this->attempts(), 1), count(self::ESPERA_LIMITE)) - 1];
    }

    /** @param  array<string, mixed>  $p */
    private function gravarPedido(ContaVendedor $conta, array $p, string $apiBase): void
    {
        // firstOrNew com a empresa explícita: a chave única do banco (empresa, marketplace, id)
        // SUPERADMIN: garante que notificação repetida atualiza em vez de duplicar.
        $pedido = PedidoMarketplace::withoutGlobalScopes()->firstOrNew([
            'business_id' => $this->businessId,
            'marketplace_id' => (int) $conta->marketplace_id,
            'order_id_external' => (string) $p['id'],
        ]);

        $pedido->fill([
            'account_id' => (int) $conta->id,
            'status_external' => isset($p['status']) ? (string) $p['status'] : null,
            'buyer_external' => $this->comprador($conta, $p, $apiBase, (array) ($pedido->buyer_external ?? [])),
            'total_amount' => $p['total_amount'] ?? null,
            'shipping_type' => $p['shipping']['logistic_type'] ?? null,
            'date_created_external' => isset($p['date_created']) ? Carbon::parse($p['date_created']) : null,
            'date_closed_external' => isset($p['date_closed']) ? Carbon::parse($p['date_closed']) : null,
            'raw_payload' => $p,
            'processed_at' => now(),
        ])->save();

        // US-MKT-007: pedido pago e ainda sem venda → tenta virar venda (estoque baixa no pago, decisão [W]).
        if ($pedido->status_external === 'paid' && $pedido->transaction_id === null) {
            VirarVendaJob::dispatch($this->businessId, (int) $pedido->id);
        }
        // UC-PEDIDO-07: sem olhar `transaction_id` aqui, porque a venda pode ter nascido depois da leitura acima.
        if ($pedido->status_external === CancelarVendaDoPedido::CANCELADO) {
            app(CancelarVendaDoPedido::class)->cancelar($this->businessId, (int) $pedido->id);
        }
    }

    /**
     * Comprador do pedido. Com o pedido pago e ainda sem destinatário, busca os dados de
     * faturamento no ML (US-MKT-009) e guarda CPF/CNPJ e UF para a NF-e. Fica só no banco, na
     * linha da empresa — nunca em log. Falha na busca não impede gravar o pedido.
     *
     * @param  array<string, mixed>  $p
     * @param  array<string, mixed>  $atual
     * @return array<string, mixed>
     */
    private function comprador(ContaVendedor $conta, array $p, string $apiBase, array $atual): array
    {
        $comprador = ['id' => $p['buyer']['id'] ?? null, 'nickname' => $p['buyer']['nickname'] ?? null];
        if (isset($atual['destinatario'])) {
            return $comprador + array_intersect_key($atual, array_flip(['documento', 'uf', 'destinatario']));
        }
        if (($p['status'] ?? null) !== 'paid') {
            return $comprador;
        }

        try {
            $destinatario = app(DestinatarioMercadoLivre::class)->buscar($conta, $p, $apiBase);
        } catch (Throwable) {
            $destinatario = null;
        }
        if ($destinatario === null) {
            return $comprador;
        }

        return $comprador + ['documento' => $destinatario['tax_number'], 'uf' => $destinatario['state'], 'destinatario' => $destinatario];
    }

    private function registrar(WebhookRecebido $recebido, string $status, ?string $erro): void
    {
        // SUPERADMIN: job em fila sem sessão; a empresa vem do construtor e entra explícita na consulta.
        WebhookRecebido::withoutGlobalScopes()->create([
            'business_id' => $this->businessId,
            'marketplace_id' => (int) $recebido->marketplace_id,
            'topic' => $recebido->topic,
            'resource_external' => $recebido->resource_external,
            'payload' => null,
            'signature_valid' => (bool) $recebido->signature_valid,
            'processing_status' => $status,
            'error_message' => $erro !== null ? mb_substr($erro, 0, 1000) : null,
            'superseded_id' => (int) $recebido->id,
            'received_at' => now(),
        ]);
    }
}

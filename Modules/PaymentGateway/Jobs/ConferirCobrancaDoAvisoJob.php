<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\GatewayWebhookEvent;
use Modules\PaymentGateway\Services\CobrancaDoAppGateway;
use Modules\PaymentGateway\Services\PagamentoDevolvido;

/**
 * UC-COB-13 — o aviso do banco dá baixa sozinho, com o valor que o BANCO diz.
 *
 * Antes (levantamento 2026-12-11): o webhook só gravava o evento; a cobrança só virava `paga` pelo
 * RetryOrphanWebhookJob (flag desligada), que dependia do NOME do evento (o Inter manda `cobranca.paga`,
 * que não casava) e marcava paga com o valor ORIGINAL da cobrança, não o recebido.
 *
 * Agora: todo aviso NOVO, com assinatura válida e cobrança resolvida, dispara esta conferência. Ela
 * pergunta ao banco (`CobrancaDoAppGateway::consultar`, o mesmo "consultar" do app) e, se o banco diz
 * paga, `ReconciliarCobrancaService::marcarPaga` grava valor pago, data e forma DO BANCO (lock + não
 * redispara CobrancaPaga se já paga). O nome do evento não decide nada — aviso forjado só causa uma
 * consulta.
 *
 * Sem cobrança resolvida: o evento fica sem `processed_at` (o RetryOrphanWebhookJob re-resolve).
 * Banco fora do ar: re-tenta (3×); o evento segue sem `processed_at`.
 *
 * Tier 0 (ADR 0093): fila sem sessão — `business_id` explícito em toda consulta.
 */
class ConferirCobrancaDoAvisoJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    /** Cancelada entra (2026-12-23): o cliente pode ter pago o boleto que cancelamos aqui. */
    private const PAGAVEL = ['pending', 'emitida', 'vencida', 'cancelada'];

    public int $tries = 3;

    public int $backoff = 120;

    public function __construct(
        public readonly int $businessId,
        public readonly int $webhookRowId,
    ) {
        $this->onQueue('paymentgateway');
    }

    public function handle(CobrancaDoAppGateway $banco): void
    {
        // SUPERADMIN: fila sem sessão; a empresa é o business_id explícito.
        $aviso = GatewayWebhookEvent::query()->withoutGlobalScopes()
            ->where('business_id', $this->businessId)
            ->whereKey($this->webhookRowId)
            ->first();

        if ($aviso === null || $aviso->processed_at !== null || ! $aviso->cobranca_id) {
            return;
        }

        // SUPERADMIN: idem — cobrança da mesma empresa do aviso.
        $cobranca = Cobranca::query()->withoutGlobalScopes()
            ->where('business_id', $this->businessId)
            ->whereKey($aviso->cobranca_id)
            ->first();

        if ($cobranca === null) {
            return;
        }

        // O pedido do cartão tinha ficado sem resposta: o banco confirma, pela nossa referência, que esta é a cobrança.
        $gateway = app(\Modules\PaymentGateway\Services\PaymentGatewayService::class);
        if ($cobranca->tipo === 'card' && ! $cobranca->gateway_external_id) {
            $gateway->conferirCartaoSemResposta($cobranca);
            $cobranca->refresh();
        }

        $antes = (string) $cobranca->status;
        // Já paga: o aviso pode ser do estorno ou da contestação. Banco fora do ar sobe, e a fila tenta de novo.
        if ($antes === 'paga' && app(PagamentoDevolvido::class)->conferir($this->businessId, $cobranca)) {
            $aviso->update(['processed_at' => now(), 'error_message' => 'banco_devolveu_ao_cliente']);

            return;
        }
        if (! in_array($antes, self::PAGAVEL, true)) {
            $aviso->update(['processed_at' => now(), 'error_message' => 'cobranca_ja_' . substr($antes, 0, 30)]);

            return;
        }

        // Exceção (banco fora do ar) sobe: a fila re-tenta e o aviso segue sem processed_at.
        $banco->consultar($this->businessId, (int) $cobranca->id, incluirCancelada: true);

        $depois = (string) $cobranca->fresh()->status;
        if ($depois === 'paga' && ! empty($cobranca->payload_gateway['parcelas'])) { // aprovada e já devolvida em parte
            app(PagamentoDevolvido::class)->conferir($this->businessId, $cobranca);
        }
        $aviso->update([
            'processed_at'  => now(),
            'error_message' => $depois === 'paga' ? null : 'banco_diz_' . substr($depois, 0, 30),
        ]);

        Log::info('paymentgateway.aviso.conferido', [
            'business_id'    => $this->businessId,
            'webhook_row_id' => $aviso->id,
            'cobranca_id'    => $cobranca->id,
            'antes'          => $antes,
            'depois'         => $depois,
        ]);
    }
}

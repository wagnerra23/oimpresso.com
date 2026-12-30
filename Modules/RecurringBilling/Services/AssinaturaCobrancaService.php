<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use App\Util\OtelHelper;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Modules\PaymentGateway\Exceptions\CobrancaJaPagaException;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Services\CobrancaVivaDaDivida;
use Modules\RecurringBilling\Events\AssinaturaAtualizada;
use Modules\RecurringBilling\Events\FaturaCancelada;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Support\CicloDaAssinatura;

/**
 * Service thin de orquestração de cobrança de assinatura (US-RB-042 extraído).
 *
 * Extrai lógica de cancelamento de invoice antes inline no InvoiceController.
 * SoC brutal (Constituição v2 princípio §5) — controller fica thin HTTP-only;
 * service orquestra gateway + persistência + audit.
 *
 * Multi-tenant Tier 0 (ADR 0093): toda operação recebe businessId explícito.
 * Tests biz=1 (ADR 0101): nunca biz=4 (cliente ROTA LIVRE).
 */
class AssinaturaCobrancaService
{
    /** Coluna `payment_method` → forma do formulário (`UpdateAssinaturaRequest`). US-RB-064. */
    private const FORMA_DO_METODO = ['boleto' => 'boleto', 'pix' => 'pix', 'card' => 'cartao'];

    /** Cancelar a cobrança no banco sai pelo driver do PaymentGateway (decisão b1, 2026-11-23). */
    public function __construct(
        private readonly CobrancaNoGateway $gateway,
    ) {}

    /**
     * Cancela invoice no gateway + marca status=canceled idempotente.
     *
     * Retorno:
     *   ['ok' => true,  'gateway_call' => bool, 'skipped' => 'already_canceled'?]
     *   ['ok' => false, 'error' => string, 'http_status' => int, 'ja_paga' => ?bool] ja_paga: o cliente pagou e o aviso não chegou
     *
     * Idempotência: se já canceled, retorna ok sem repetir.
     * Guard: invoice paga retorna 422 (use estorno em vez de cancelamento).
     * Fallback: sem gateway_ref, cancela só local.
     */
    public function cancelInvoice(
        int $businessId,
        int $invoiceId,
        string $motivo = 'ACERTOS',
    ): array {
        return OtelHelper::spanBiz('rb.invoice.cancel', function () use ($businessId, $invoiceId, $motivo) {
            return $this->cancelInvoiceInternal($businessId, $invoiceId, $motivo);
        }, [
            'module'      => 'RecurringBilling',
            'op'          => 'invoice.cancel',
            'business_id' => $businessId,
            'invoice_id'  => $invoiceId,
        ]);
    }

    /**
     * UC-RBSUB-24 — as faturas em aberto de um contrato que acabou de ser cancelado.
     *
     * A que já venceu é dívida e nunca é mexida. A que ainda vai vencer só é cancelada se quem cancelou pediu: pelo
     * mesmo caminho do botão Cancelar da fatura, que cancela também no banco e na conta a receber.
     *
     * @return list<array{id: int, numero: string, vencimento: string, valor: float, situacao: string, motivo: ?string}>
     *         situacao: vencida | mantida | cancelada | falhou
     */
    public function faturasDoContratoCancelado(int $businessId, int $subscriptionId, bool $cancelarAVencer): array
    {
        $hoje = now()->toDateString();
        $saida = [];
        $abertas = Invoice::where('business_id', $businessId)->where('subscription_id', $subscriptionId)
            ->whereIn('status', ['open', 'overdue'])->orderBy('vencimento')->orderBy('id')->get();
        foreach ($abertas as $f) {
            $vencimento = (string) $f->vencimento?->toDateString();
            $situacao = $f->status === 'overdue' || $vencimento < $hoje ? 'vencida' : 'mantida';
            $motivo = null;
            if ($situacao === 'mantida' && $cancelarAVencer) {
                $r = $this->cancelInvoice($businessId, (int) $f->id, 'ACERTOS');
                $situacao = $r['ok'] ? 'cancelada' : 'falhou';
                $motivo = $r['ok'] ? null : (string) ($r['error'] ?? 'O banco não respondeu.');
            }
            $saida[] = ['id' => (int) $f->id, 'numero' => (string) $f->numero_documento, 'vencimento' => $vencimento,
                'valor' => (float) $f->valor, 'situacao' => $situacao, 'motivo' => $motivo];
        }

        return $saida;
    }

    /** @param  list<array{situacao: string}>  $faturas */
    public static function resumoDasFaturas(array $faturas): string
    {
        $n = array_count_values(array_column($faturas, 'situacao'));
        $frase = fn (string $s, string $uma, string $varias) => ($n[$s] ?? 0) === 0 ? ''
            : ' '.$n[$s].' '.($n[$s] === 1 ? $uma : $varias);

        return $frase('cancelada', 'fatura a vencer foi cancelada.', 'faturas a vencer foram canceladas.')
            .$frase('mantida', 'fatura ainda vai vencer e segue em cobrança.', 'faturas ainda vão vencer e seguem em cobrança.')
            .$frase('vencida', 'fatura vencida segue em aberto.', 'faturas vencidas seguem em aberto.')
            .$frase('falhou', 'fatura não foi cancelada no banco: cancele pela tela Faturas.', 'faturas não foram canceladas no banco: cancele pela tela Faturas.');
    }

    private function cancelInvoiceInternal(
        int $businessId,
        int $invoiceId,
        string $motivo,
    ): array {
        $invoice = Invoice::where('business_id', $businessId)
            ->whereKey($invoiceId)
            ->firstOrFail();

        if ($invoice->status === 'canceled') {
            return [
                'ok' => true,
                'gateway_call' => false,
                'skipped' => 'already_canceled',
                'invoice' => $invoice,
            ];
        }

        if ($invoice->status === 'paid') {
            return [
                'ok' => false,
                'error' => 'Invoice já paga. Use estorno em vez de cancelamento.',
                'http_status' => 422,
                'invoice' => $invoice,
            ];
        }

        if ($invoice->gateway === 'c6' && $invoice->gateway_ref) {
            // C6: cancelamento manual no portal do banco (CNAB de baixa) — o mesmo contrato de antes,
            // sem chamar API nenhuma. Não muda com a troca de driver.
            return [
                'ok' => false,
                'gateway_call' => false,
                'error' => "Cancele '{$invoice->gateway_ref}' manualmente no portal C6 (Empresarial → Cobrança → Boletos).",
                'requires_manual_action' => true,
                'http_status' => 501,
                'invoice' => $invoice,
            ];
        }

        // US-FIN-103: tudo o que o cliente ainda pode pagar desta fatura cai antes dela, também o boleto que saiu pela
        // conta no Financeiro. Se o banco não cancelar, a fatura fica como está: cancelada aqui e pagável lá, o dinheiro
        // entraria sem dono. Uma a uma e fora de transação: a que já caiu no banco fica gravada como cancelada.
        $caiuADaFatura = false;
        $canceladas = 0;
        try {
            foreach (app(CobrancaVivaDaDivida::class)->pagaveis((int) $invoice->business_id, 'invoice', (int) $invoice->id) as $cobranca) {
                $this->gateway->cancelarCobranca($cobranca, $motivo);
                $caiuADaFatura = $caiuADaFatura || (string) $cobranca->getAttribute('gateway_external_id') === (string) $invoice->gateway_ref;
                $canceladas++;
            }
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'gateway' => $invoice->gateway,
                'error' => $e->getMessage(),
                'ja_paga' => $e instanceof CobrancaJaPagaException,
                'http_status' => $e instanceof CobrancaJaPagaException ? 422 : 502,
                'invoice' => $invoice,
            ];
        }

        if (! $invoice->gateway || ! $invoice->gateway_ref || $caiuADaFatura) {
            // Nada mais no gateway: ou nunca houve cobrança, ou a que havia acabou de cair.
            $invoice->update(['status' => 'canceled']);
            event(new FaturaCancelada((int) $invoice->business_id, (int) $invoice->id, $motivo));

            return [
                'ok' => true,
                'gateway_call' => $canceladas > 0,
                'gateway_used' => $canceladas > 0 ? $invoice->gateway : null,
                'invoice' => $invoice->refresh(),
            ];
        }

        try {
            DB::transaction(function () use ($invoice, $motivo) {
                $this->gateway->cancelar(
                    (int) $invoice->business_id,
                    (string) $invoice->gateway,
                    (string) $invoice->gateway_ref,
                    $motivo,
                );
                $invoice->update(['status' => 'canceled']);
            });
            // Depois do commit: o título do Financeiro só cai se a fatura caiu de fato.
            event(new FaturaCancelada((int) $invoice->business_id, (int) $invoice->id, $motivo));
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'gateway' => $invoice->gateway,
                'error' => $e->getMessage(),
                'ja_paga' => $e instanceof CobrancaJaPagaException,
                'http_status' => $e instanceof CobrancaJaPagaException ? 422 : 502,
                'invoice' => $invoice,
            ];
        }

        return [
            'ok' => true,
            'gateway_call' => true,
            'gateway_used' => $invoice->gateway,
            'invoice' => $invoice->refresh(),
        ];
    }

    /**
     * FIN-004 — Atualiza cobranca de uma assinatura recorrente (valor / ciclo /
     * forma_pagamento) refletindo no gateway externo + persistencia local.
     *
     * Caller (Controller) JA validou auth/permission. Service:
     *  1. Carrega Subscription scoped por businessId (multi-tenant Tier 0)
     *  2. Idempotencia: se nada mudou efetivamente, retorna ok skipped
     *  3. Tenta refletir no gateway (Asaas / Inter) — best-effort, falha nao-fatal
     *     volta no payload com `gateway_call=false` pro caller decidir UI
     *  4. Atualiza tabela local rb_subscriptions; o próximo vencimento fica onde está
     *  5. Dispara evento AssinaturaAtualizada (audit + listeners)
     *
     * Retorno:
     *   ['ok' => true,  'gateway_call' => bool, 'subscription' => Subscription, 'skipped' => string?]
     *   ['ok' => false, 'error' => string, 'http_status' => int]
     *
     * Payload aceito:
     *   ['valor' => float?, 'ciclo' => string?, 'forma_pagamento' => string?]
     *   Pelo menos UM campo deve estar presente — caso contrario, retorna 422.
     *
     * Multi-tenant Tier 0 (ADR 0093): subscription escopada por businessId.
     * Tests biz=1 (ADR 0101): NUNCA biz=4 (ROTA LIVRE PROD).
     * Logger: ZERO valor real, ZERO CPF — apenas IDs e flags.
     */
    public function atualizarCobrancaAssinatura(
        int $businessId,
        int $assinaturaId,
        array $payload,
    ): array {
        return OtelHelper::spanBiz('rb.subscription.update', function () use ($businessId, $assinaturaId, $payload) {
            return $this->atualizarCobrancaAssinaturaInternal($businessId, $assinaturaId, $payload);
        }, [
            'module'        => 'RecurringBilling',
            'op'            => 'subscription.update',
            'business_id'   => $businessId,
            'assinatura_id' => $assinaturaId,
            'mudou_valor'   => isset($payload['valor']),
            'mudou_ciclo'   => isset($payload['ciclo']),
            'mudou_forma'   => isset($payload['forma_pagamento']),
        ]);
    }

    private function atualizarCobrancaAssinaturaInternal(
        int $businessId,
        int $assinaturaId,
        array $payload,
    ): array {
        $subscription = Subscription::where('business_id', $businessId)
            ->whereKey($assinaturaId)
            ->first();

        if (! $subscription) {
            return [
                'ok' => false,
                'error' => 'Assinatura nao encontrada no business.',
                'http_status' => 404,
            ];
        }

        if (! in_array($subscription->status, ['active', 'trialing', 'past_due', 'paused'], true)) {
            return [
                'ok' => false,
                'error' => 'Assinatura cancelada nao pode ser atualizada. Crie uma nova.',
                'http_status' => 422,
                'subscription' => $subscription,
            ];
        }

        $valor = isset($payload['valor']) ? (float) $payload['valor'] : null;
        $ciclo = $payload['ciclo'] ?? null;
        $formaPagamento = $payload['forma_pagamento'] ?? null;

        if ($valor === null && $ciclo === null && $formaPagamento === null) {
            return [
                'ok' => false,
                'error' => 'Pelo menos um campo (valor / ciclo / forma_pagamento) deve ser enviado.',
                'http_status' => 422,
                'subscription' => $subscription,
            ];
        }

        $metadata = $subscription->metadata ?? [];
        $valorAtual = (float) ($metadata['valor'] ?? $subscription->plan?->valor ?? 0);
        // No mesmo nome dos dois lados: o plano diz "monthly" e a tela "mensal".
        $cicloAtual = CicloDaAssinatura::de($subscription);
        // US-RB-064: a criação grava a forma só na coluna `payment_method` (que a lista lê); a edição
        // gravava só em `metadata`. Sem a coluna aqui, uma assinatura em Pix ou cartão lia "boleto" e
        // a troca para boleto saía como "nada mudou".
        $formaAtual = $metadata['forma_pagamento'] ?? self::FORMA_DO_METODO[$subscription->payment_method ?? ''] ?? 'boleto';

        $mudouValor = $valor !== null && abs($valor - $valorAtual) > 0.001;
        $mudouCiclo = $ciclo !== null && CicloDaAssinatura::daTela((string) $ciclo) !== $cicloAtual;
        $mudouForma = $formaPagamento !== null && $formaPagamento !== $formaAtual;

        if ($mudouValor || $mudouCiclo) {
            try {
                $contratos = app(ContratoDaMensalidade::class);
                // Cobrar o mesmo valor em mais meses também é baixar: compara no prazo novo.
                $vezes = $mudouCiclo ? CicloDaAssinatura::meses((string) $ciclo) / CicloDaAssinatura::meses($cicloAtual) : 1;
                $contratos->conferirBaixa($subscription, $contratos->mensalidade($subscription), (int) round(($valor ?? $valorAtual) * 100), $vezes);
                $metadata = $subscription->metadata ?? [];
            } catch (\DomainException $e) {
                return ['ok' => false, 'error' => $e->getMessage(), 'http_status' => 422, 'subscription' => $subscription];
            }
        }

        if (! $mudouValor && ! $mudouCiclo && ! $mudouForma) {
            return [
                'ok' => true,
                'gateway_call' => false,
                'skipped' => 'no_changes',
                'subscription' => $subscription,
            ];
        }

        $gatewayCall = false;
        $gatewayError = null;
        $gateway = $metadata['gateway'] ?? null;

        if ($gateway && ! empty($metadata['gateway_subscription_ref'])) {
            try {
                $this->refletirNoGateway(
                    $gateway,
                    $businessId,
                    (string) $metadata['gateway_subscription_ref'],
                    array_filter([
                        'valor' => $mudouValor ? $valor : null,
                        'ciclo' => $mudouCiclo ? $ciclo : null,
                    ], fn ($v) => $v !== null),
                );
                $gatewayCall = true;
            } catch (\Throwable $e) {
                $gatewayError = $e->getMessage();
            }
        }

        try {
            DB::transaction(function () use (
                $subscription,
                $mudouValor,
                $mudouCiclo,
                $mudouForma,
                $valor,
                $ciclo,
                $formaPagamento,
                $metadata,
                $cicloAtual,
            ) {
                $novoMetadata = $metadata;
                if ($mudouValor) {
                    $novoMetadata['valor'] = $valor;
                    // A fatura só usa o valor combinado quando o ciclo está gravado junto: sem ele, sairia pelo preço do plano.
                    $novoMetadata['ciclo'] = $novoMetadata['ciclo'] ?? $cicloAtual;
                }
                if ($mudouCiclo) {
                    $novoMetadata['ciclo'] = $ciclo;
                }
                if ($mudouForma) {
                    $novoMetadata['forma_pagamento'] = $formaPagamento;
                }

                $update = ['metadata' => $novoMetadata];
                if ($mudouForma) {
                    // A coluna é o que a lista mostra e o que o activitylog registra (de → para).
                    $update['payment_method'] = array_search($formaPagamento, self::FORMA_DO_METODO, true) ?: null;
                }

                // Trocar o ciclo não mexe no próximo vencimento: ele já é a próxima cobrança, e o ciclo
                // novo conta a partir dela. Somar um ciclo aqui pulava essa cobrança.

                $subscription->update($update);
            });
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'error' => 'Falha persistindo atualizacao local: ' . $e->getMessage(),
                'http_status' => 500,
                'subscription' => $subscription,
            ];
        }

        Event::dispatch(new AssinaturaAtualizada(
            businessId: $businessId,
            subscriptionId: $subscription->id,
            mudouValor: $mudouValor,
            mudouCiclo: $mudouCiclo,
            mudouForma: $mudouForma,
            gatewayCall: $gatewayCall,
        ));

        // D9.b log estruturado update assinatura — útil pra US-RB-044
        // (NFe-de-boleto pago emite quando subscription muda valor/ciclo).
        Log::info('rb.subscription.atualizada', [
            'business_id'    => $businessId,
            'subscription_id' => $subscription->id,
            'mudou_valor'    => $mudouValor,
            'mudou_ciclo'    => $mudouCiclo,
            'mudou_forma'    => $mudouForma,
            'gateway_call'   => $gatewayCall,
            'gateway_warning' => $gatewayError,
        ]);

        return array_filter([
            'ok' => true,
            'gateway_call' => $gatewayCall,
            'gateway_warning' => $gatewayError,
            'subscription' => $subscription->refresh(),
        ], fn ($v) => $v !== null);
    }

    /**
     * Reflete update no gateway externo (Asaas / Inter). Best-effort —
     * lanca em erro pro caller decidir tratamento.
     *
     * Asaas: PUT /v3/subscriptions/{id}  (body: value, cycle)
     * Inter: Inter PJ nao tem API de subscription — Wagner cancela manual + nova
     *        Aqui logamos warning e seguimos com update local apenas.
     */
    private function refletirNoGateway(
        string $gateway,
        int $businessId,
        string $gatewayRef,
        array $changes,
    ): void {
        if ($gateway === 'asaas') {
            // Credencial do PaymentGateway (decisão b1; onda 1 da saída de rb_boleto_credentials,
            // 2026-11-24). O cast `encrypted:array` entrega o `api_key` em claro. Antes lia
            // `rb_boleto_credentials`, onde o `api_key` fica cifrado campo a campo e era mandado
            // assim no header — o PUT só funcionava com credencial gravada em claro.
            try {
                $cred = $this->gateway->credencial($businessId, 'asaas');
            } catch (CredentialMisconfiguredException) {
                throw new \DomainException('Sem credencial Asaas configurada para o business.');
            }

            $config = $cred->config_json ?? [];
            $apiKey = $config['api_key'] ?? null;
            $ambiente = $cred->ambiente ?? 'production';

            if (! $apiKey) {
                throw new \DomainException('Credencial Asaas sem api_key.');
            }

            $baseUrl = $ambiente === 'sandbox'
                ? 'https://sandbox.asaas.com/api/v3'
                : 'https://api.asaas.com/v3';

            $body = array_filter([
                'value' => $changes['valor'] ?? null,
                'cycle' => isset($changes['ciclo']) ? $this->mapCicloAsaas($changes['ciclo']) : null,
            ], fn ($v) => $v !== null);

            if (empty($body)) {
                return;
            }

            Http::withHeaders([
                'access_token' => $apiKey,
                'Content-Type' => 'application/json',
            ])
                ->put("{$baseUrl}/subscriptions/{$gatewayRef}", $body)
                ->throw();

            return;
        }

        if ($gateway === 'inter') {
            // Inter PJ nao expoe API de subscription update — cancelamento + novo contrato manual
            throw new \DomainException(
                'Inter PJ nao expoe API de subscription update. '
                . 'Cancele a assinatura atual e cadastre uma nova com os novos valores.'
            );
        }

        throw new \DomainException("Gateway nao suportado: {$gateway}");
    }

    private function mapCicloAsaas(string $ciclo): string
    {
        return match ($ciclo) {
            'mensal' => 'MONTHLY',
            'trimestral' => 'QUARTERLY',
            'semestral' => 'SEMIANNUALLY',
            'anual' => 'YEARLY',
            default => 'MONTHLY',
        };
    }
}

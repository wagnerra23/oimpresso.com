<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services;

use Illuminate\Support\Facades\DB;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Events\CobrancaPagaDevolvida;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;

/**
 * Chegou aviso de uma cobrança que já está paga aqui: o dinheiro continua lá, ou o banco o devolveu? (US-FIN-103)
 *
 * Pergunta ao banco, como na baixa: o nome do aviso não decide nada. Só nos bancos em que a consulta diz que houve
 * devolução; pedido de estorno ainda em análise não conta, porque o dinheiro não saiu. Só no
 * cartão pela página a cobrança guarda o que já foi avisado, parcela por parcela.
 */
final class PagamentoDevolvido
{
    /** Situação que o banco devolve => o dinheiro saiu. */
    private const DEVOLVIDO = [
        'asaas' => ['REFUNDED', 'CHARGEBACK_REQUESTED', 'CHARGEBACK_DISPUTE'],
        'pagarme' => ['REFUNDED', 'CANCELED', 'CHARGEDBACK', 'PARTIAL_CANCELED'],
    ];

    public function __construct(private readonly PaymentGatewayContract $gateway)
    {
    }

    /** true quando o banco confirma que devolveu. Banco fora do ar sobe como exceção: o aviso é tentado de novo. */
    public function conferir(int $businessId, Cobranca $cobranca): bool
    {
        // SUPERADMIN: fila sem sessão; a credencial é lida na empresa da cobrança.
        $banco = (string) PaymentGatewayCredential::withoutGlobalScopes()->where('business_id', $businessId)
            ->whereKey($cobranca->getAttribute('payment_gateway_credential_id'))->value('gateway_key');
        if (! isset(self::DEVOLVIDO[$banco])) {
            return false;
        }

        $resposta = $this->gateway->consultar($cobranca);
        $dados = $resposta->payloadGateway;
        if (isset($dados['devolvido_por_parcela'])) {
            return $this->porParcela($businessId, (int) $cobranca->getKey(), (array) $dados['devolvido_por_parcela']);
        }
        if (! in_array(strtoupper((string) ($dados['status'] ?? '')), self::DEVOLVIDO[$banco], true)) {
            return false;
        }

        $pago = (int) ($cobranca->getAttribute('valor_pago_centavos') ?? $cobranca->getAttribute('valor_centavos'));
        $devolvido = (int) ($dados['canceled_amount'] ?? 0); // só o Pagar.me diz quanto, no estorno de uma parte
        event(new CobrancaPagaDevolvida(
            cobrancaId: (int) $cobranca->getKey(),
            businessId: $businessId,
            valorCentavos: $devolvido > 0 ? min($devolvido, $pago) : $pago,
            devolvidaEm: new \DateTimeImmutable(now()->toDateTimeString()),
        ));

        return true;
    }

    /**
     * Cartão em várias vezes: cada parcela volta por conta própria, em dias diferentes. O que já foi avisado fica escrito na
     * cobrança, por parcela, e só a diferença vira aviso novo.
     *
     * @param  array<string, int>  $agora  código da parcela => centavos devolvidos até aqui
     */
    private function porParcela(int $businessId, int $cobrancaId, array $agora): bool
    {
        if ($agora === []) {
            return false;
        }
        DB::transaction(function () use ($businessId, $cobrancaId, $agora): void {
            // SUPERADMIN: fila sem sessão; a mesma empresa da cobrança.
            $c = Cobranca::withoutGlobalScopes()->where('business_id', $businessId)->lockForUpdate()->findOrFail($cobrancaId);
            $payload = (array) $c->getAttribute('payload_gateway');
            $antes = (array) ($payload['devolvidas'] ?? []);
            $novo = 0;
            foreach ($agora as $parcela => $centavos) {
                $novo += max(0, $centavos - (int) ($antes[$parcela] ?? 0));
                $antes[$parcela] = max($centavos, (int) ($antes[$parcela] ?? 0));
            }
            if ($novo === 0) {
                return;
            }
            $c->update(['payload_gateway' => ['devolvidas' => $antes] + $payload]);
            event(new CobrancaPagaDevolvida(cobrancaId: $cobrancaId, businessId: $businessId, valorCentavos: $novo,
                devolvidaEm: new \DateTimeImmutable(now()->toDateTimeString()), emPartes: true));
        });

        return true;
    }
}

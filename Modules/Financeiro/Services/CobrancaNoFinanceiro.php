<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use Modules\Financeiro\Models\ContaBancaria;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;

/**
 * Como uma cobrança do PaymentGateway aparece no Financeiro: em que conta bancária o dinheiro
 * caiu e com que forma de pagamento a baixa é gravada.
 *
 * Extraído do OnCobrancaPagaCreateFinanceiroTitulo (US-FIN-089 PR 3) para a baixa automática e a
 * resolução manual do pagamento sem título usarem a MESMA regra.
 */
final class CobrancaNoFinanceiro
{
    /**
     * Conta (fin_contas_bancarias.id) da empresa $biz onde o dinheiro da cobrança caiu, ou null.
     * Tier 0: a conta devolvida é sempre de $biz.
     */
    public function contaBancaria(Cobranca $cobranca, int $biz): ?int
    {
        if ($cobranca->payment_gateway_credential_id !== null) {
            // 1. Canon: credencial → conta_bancaria_id (Account UPOS) → fin_contas_bancarias
            // SUPERADMIN: credencial do gateway pertence a biz=1 (dono SaaS); lookup cross-tenant pra mapear a conta bancária da cobrança
            $accountId = PaymentGatewayCredential::query()
                ->withoutGlobalScopes()
                ->where('id', $cobranca->payment_gateway_credential_id)
                ->value('conta_bancaria_id');

            if ($accountId !== null) {
                $conta = ContaBancaria::where('business_id', $biz)
                    ->where('account_id', $accountId)
                    ->first();
                if ($conta) {
                    return (int) $conta->id;
                }
            }

            // 2. Legacy: FK reverso
            $conta = ContaBancaria::where('business_id', $biz)
                ->where('payment_gateway_credential_id', $cobranca->payment_gateway_credential_id)
                ->first();
            if ($conta) {
                return (int) $conta->id;
            }
        }

        // 3. Fallback
        $conta = ContaBancaria::where('business_id', $biz)
            ->where('ativo_para_boleto', true)
            ->first();

        return $conta ? (int) $conta->id : null;
    }

    public function meioPagamento(?string $cobrancaTipo, ?string $formaPagamento): string
    {
        if ($formaPagamento === 'pix' || in_array($cobrancaTipo, ['pix_cob', 'pix_cobv', 'pix_recv'], true)) {
            return 'pix';
        }
        if ($formaPagamento === 'boleto' || $cobrancaTipo === 'boleto') {
            return 'boleto';
        }
        if ($formaPagamento === 'cartao' || $cobrancaTipo === 'card') {
            return 'cartao_credito';
        }

        return 'outro';
    }
}

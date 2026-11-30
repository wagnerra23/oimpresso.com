<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use Modules\Financeiro\Contracts\CriaTituloAReceber;
use Modules\Financeiro\Dto\NovoTituloAReceber;
use Modules\RecurringBilling\Models\Invoice;

/**
 * US-RB-058 · A fatura recorrente da empresa cliente vira conta a receber no Financeiro.
 *
 * Pede o título pela porta pública do Financeiro (CriaTituloAReceber, US-FIN-085) com origem
 * `recurring:{fatura}`: a mesma fatura nunca gera dois títulos. Não escreve em `fin_titulos`.
 *
 * Fica de fora (devolve null):
 *  - `recurringbilling.titulo_no_financeiro` desligado (default OFF — ligar é decisão [W]);
 *  - a empresa dona do SaaS: lá a cobrança paga já vira título PG- (OnCobrancaPagaCreateFinanceiroTitulo)
 *    e lançar a fatura também contaria o recebível em dobro;
 *  - Financeiro ausente (porta não registrada).
 */
final class TituloDaFatura
{
    public function habilitado(int $businessId): bool
    {
        return (bool) config('recurringbilling.titulo_no_financeiro', false)
            && $businessId !== (int) config('app.saas_owner_business_id')
            && app()->bound(CriaTituloAReceber::class);
    }

    /** @return int|null id do título (novo ou o que já existia), ou null quando fica de fora */
    public function lancar(Invoice $fatura, string $descricaoPlano): ?int
    {
        $businessId = (int) $fatura->getAttribute('business_id');
        if (! $this->habilitado($businessId)) {
            return null;
        }

        $vencimento = \Illuminate\Support\Carbon::parse($fatura->getAttribute('vencimento'));
        $numero = (string) $fatura->getAttribute('numero_documento');
        $contato = $fatura->getAttribute('contact_id');

        $titulo = app(CriaTituloAReceber::class)->criarAReceber(new NovoTituloAReceber(
            businessId: $businessId,
            contatoId: $contato !== null ? (int) $contato : null,
            valor: (string) $fatura->getAttribute('valor'),
            vencimento: $vencimento,
            descricao: trim("{$descricaoPlano} · {$numero}"),
            origemTipo: 'recurring',
            origemId: (int) $fatura->getKey(),
            competenciaMes: $vencimento->format('Y-m'),
            observacoes: "Fatura recorrente {$numero} (RecurringBilling)",
            metadata: [
                'source' => 'recurring_billing',
                'rb_invoice_id' => (int) $fatura->getKey(),
                'rb_subscription_id' => (int) $fatura->getAttribute('subscription_id'),
                'numero_documento' => $numero,
            ],
        ));

        return (int) $titulo->getKey();
    }
}

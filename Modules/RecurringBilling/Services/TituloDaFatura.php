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
        $cliente = self::nomeDoCliente($businessId, $contato !== null ? (int) $contato : null);

        $titulo = app(CriaTituloAReceber::class)->criarAReceber(new NovoTituloAReceber(
            businessId: $businessId,
            contatoId: $contato !== null ? (int) $contato : null,
            valor: (string) $fatura->getAttribute('valor'),
            vencimento: $vencimento,
            // O nome do cliente na descrição: a lista do Financeiro mostra e busca por ela (Contraparte),
            // como a mensalidade da associada já faz (MensalidadesDaAssociada).
            descricao: \Illuminate\Support\Str::limit(implode(' · ', array_filter([$cliente, trim($descricaoPlano), $numero], static fn (string $parte): bool => $parte !== '')), 250, ''),
            origemTipo: 'recurring',
            origemId: (int) $fatura->getKey(),
            competenciaMes: $vencimento->format('Y-m'),
            observacoes: "Fatura recorrente {$numero} (RecurringBilling)",
            metadata: [
                'source' => 'recurring_billing',
                'rb_invoice_id' => (int) $fatura->getKey(),
                'rb_subscription_id' => (int) $fatura->getAttribute('subscription_id'),
                'numero_documento' => $numero,
            ] + self::registroDaRetencao($fatura),
        ));

        return (int) $titulo->getKey();
    }

    /** Nome do contato da fatura, só dentro da empresa dela (Tier 0); vazio quando não há. */
    private static function nomeDoCliente(int $businessId, ?int $contatoId): string
    {
        if ($contatoId === null) {
            return '';
        }

        $c = \Illuminate\Support\Facades\DB::table('contacts')
            ->where('business_id', $businessId)
            ->where('id', $contatoId)
            ->first(['name', 'supplier_business_name']);

        return trim((string) ($c->supplier_business_name ?? '') ?: (string) ($c->name ?? ''));
    }

    /**
     * Fatura com retenção (decisão [W] 2026-12-18): o título nasce no BRUTO e leva o registro
     * `retencao_nfse` no formato que o Financeiro já lê para bruto / retido / líquido
     * (RetencaoNfseTituloService::valoresDoTitulo). Estado `pendente` = retido conhecido, baixa
     * ainda não feita; a baixa `retencao` sai quando a fatura é paga (BaixarTituloDaFaturaRecorrente).
     *
     * @return array<string, mixed>
     */
    private static function registroDaRetencao(Invoice $fatura): array
    {
        $r = ((array) ($fatura->getAttribute('metadata') ?? []))['retencao'] ?? null;
        if (! is_array($r) || ! is_int($r['total'] ?? null) || $r['total'] <= 0) {
            return [];
        }

        return ['retencao_nfse' => [
            'origem' => 'fatura_recorrente',
            'nfse_id' => null,
            'estado' => 'pendente',
            'retencoes' => [
                'ir' => $r['ir'] / 100, 'pis' => $r['pis'] / 100, 'cofins' => $r['cofins'] / 100, 'csll' => $r['csll'] / 100,
            ],
            'retido_total' => $r['total'] / 100,
            'retido_centavos' => $r['total'],
            'baixado' => 0,
            'pendente' => $r['total'] / 100,
            'em' => now()->toDateTimeString(),
        ]];
    }
}

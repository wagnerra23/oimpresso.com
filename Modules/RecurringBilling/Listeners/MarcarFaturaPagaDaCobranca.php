<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\PagamentoSemDestino;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\DinheiroDaMensalidadeSemDono;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\RecurringBilling\Events\InvoicePaid;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Services\RetencaoDaFatura;

/**
 * Cobrança paga pelo PaymentGateway → fatura da assinatura paga (US-RB-057).
 *
 * O `CobrancaPaga` declara `RecurringBilling\Listeners\MarkInvoicePaid` como 1º listener (ADR
 * 0170 CONTRACTS §3), e ele nunca existiu: a cobrança `origem_type = 'invoice'` paga no banco
 * deixava a `rb_invoices` em aberto e o `InvoicePaid` (que a NF-e ao receber escuta) não saía.
 *
 * VALOR (regra mestre) — o que ele grava e o que ele recusa:
 * - Só marca `paid` se o valor pago (`valor_pago_centavos`, senão `valor_centavos`) cobre a
 *   fatura. A comparação é em centavos inteiros, sem float. Pagou menos → não marca, só loga.
 * - Não cria lançamento, título nem saldo: muda o status da fatura e grava `pago_em`.
 * - Idempotente: fatura já `paid` não muda e não dispara o evento de novo.
 * - Desligado por padrão (`recurringbilling.marcar_fatura_paga_por_cobranca`). Ligar é decisão
 *   [W] — com o `nfebrasil.auto_emission_on_invoice_paid` ligado, ele passa a emitir NF-e.
 *
 * - Fatura já paga por outro caminho (dinheiro, Pix direto, outro boleto): o segundo dinheiro vira
 *   pendência no Financeiro. O aviso repetido da mesma cobrança não vira nada (US-FIN-103).
 *
 * Tier 0 (ADR 0093): cobrança e fatura são lidas com o `business_id` do evento.
 *
 * Falha (US-FIN-103): quem marca a cobrança paga avisa DENTRO da transação dela. A falha sobe, a
 * marcação volta junto e o aviso ou o arquivo lido de novo completa. Engolida, a cobrança ficava paga e
 * a mensalidade em aberto, sem ninguém saber. Fora de transação não há o que desfazer: só o log.
 */
final class MarcarFaturaPagaDaCobranca
{
    /** Em `rb_invoices.metadata`: a cobrança que pagou a fatura. Separa o aviso repetido do segundo pagamento. */
    public const PAGA_PELA = 'paga_pela_cobranca';

    public function handle(CobrancaPaga $event): void
    {
        if (! (bool) config('recurringbilling.marcar_fatura_paga_por_cobranca', false)) {
            return;
        }

        try {
            $this->marcar($event);
        } catch (\Throwable $e) {
            Log::error('recurringbilling.fatura: falha ao marcar a fatura paga pela cobrança', [
                'cobranca_id' => $event->cobrancaId, 'business_id' => $event->businessId, 'erro' => $e->getMessage(),
            ]);
            if (DB::transactionLevel() > 0) {
                throw $e;
            }
        }
    }

    /** @return string o que aconteceu: paga | ja_paga | pago_em_dobro | valor_insuficiente | fatura_cancelada | ignorado */
    public function marcar(CobrancaPaga $event): string
    {
        $biz = $event->businessId;
        // SUPERADMIN: roda no webhook, sem sessão; o business vem do evento e filtra a busca.
        $cob = Cobranca::withoutGlobalScopes()->where('business_id', $biz)->find($event->cobrancaId);
        if ($cob === null || $cob->origem_type !== 'invoice' || ! $cob->origem_id || $cob->status !== 'paga') {
            return 'ignorado';
        }
        $pagoCentavos = (int) ($cob->valor_pago_centavos ?? $cob->valor_centavos);

        $resultado = DB::transaction(function () use ($biz, $cob, $pagoCentavos, $event) {
            // SUPERADMIN: idem — a fatura é lida no business do evento.
            $fatura = Invoice::withoutGlobalScopes()->where('business_id', $biz)
                ->lockForUpdate()->find((int) $cob->origem_id);
            if ($fatura === null) {
                return ['ignorado', null];
            }
            if ($fatura->status === 'paid') {
                return [(int) ($fatura->metadata[self::PAGA_PELA] ?? 0) === (int) $cob->id ? 'ja_paga' : 'paga_por_outro', null];
            }
            if (in_array($fatura->status, ['canceled', 'refunded'], true)) {
                return ['fatura_cancelada', null]; // US-FIN-103: não volta como paga; o dinheiro espera uma pessoa
            }
            // `valor` é decimal(…,2) e chega como texto "123.45": centavos sem passar por float.
            // Cliente que retém paga o líquido: compara com bruto menos a retenção da fatura.
            $faturaCentavos = RetencaoDaFatura::aCobrarCentavos((string) $fatura->getRawOriginal('valor'), $fatura->getRawOriginal('metadata'));
            if ($pagoCentavos < $faturaCentavos) {
                return ['valor_insuficiente', null];
            }

            $fatura->forceFill([
                'status' => 'paid',
                'pago_em' => $event->pagaEm->format('Y-m-d H:i:s'),
                'metadata' => [self::PAGA_PELA => (int) $cob->id] + (array) $fatura->metadata,
            ])->save();

            return ['paga', $fatura];
        });

        [$status, $fatura] = $resultado;
        // Na empresa dona do sistema o dinheiro já ganhou destino: o Financeiro cria a conta PG- quitada.
        if ($status === 'paga_por_outro') {
            if ($biz !== (int) config('app.saas_owner_business_id') && app(DinheiroDaMensalidadeSemDono::class)->registrar($cob, $event->pagaEm)) {
                Log::warning('recurringbilling.fatura: boleto pago de fatura que já estava paga', [
                    'cobranca_id' => $cob->id, 'business_id' => $biz, 'fatura_id' => $cob->origem_id,
                ]);

                return 'pago_em_dobro';
            }

            return 'ja_paga';
        }
        if ($status === 'valor_insuficiente') {
            Log::warning('recurringbilling.fatura: pagamento menor que a fatura — não marcada paga', [
                'cobranca_id' => $cob->id, 'business_id' => $biz, 'fatura_id' => $cob->origem_id,
            ]);
            $this->registrarPendencia($biz, $cob, $pagoCentavos, $event->pagaEm, PagamentoSemDestino::MOTIVO_PAGO_A_MENOS);
        }
        // Na empresa dona do sistema, idem.
        if ($status === 'fatura_cancelada' && $biz !== (int) config('app.saas_owner_business_id')) {
            Log::warning('recurringbilling.fatura: boleto pago de fatura cancelada', [
                'cobranca_id' => $cob->id, 'business_id' => $biz, 'fatura_id' => $cob->origem_id,
            ]);
            $this->registrarPendencia($biz, $cob, $pagoCentavos, $event->pagaEm, PagamentoSemDestino::MOTIVO_TITULO_CANCELADO);
        }
        if ($status === 'paga' && $fatura !== null) {
            event(new InvoicePaid(
                businessId: $biz,
                invoiceRef: (string) $fatura->numero_documento,
                valor: $pagoCentavos / 100,
                paidAt: $event->pagaEm->format('Y-m-d'),
            ));
            if ($biz !== (int) config('app.saas_owner_business_id')) {
                app(DinheiroDaMensalidadeSemDono::class)->registrarSeContaFechada($cob, $event->pagaEm);
            }
        }

        return $status;
    }

    /**
     * O dinheiro entrou e não fecha a fatura (pago a menos, com desconto de pontualidade, ou de fatura já cancelada): vai para
     * "Pagamentos sem destino" do Financeiro, onde uma pessoa resolve. Uma pendência por cobrança.
     */
    private function registrarPendencia(int $biz, Cobranca $cob, int $pagoCentavos, \DateTimeImmutable $pagaEm, string $motivo): void
    {
        if (! Schema::hasTable('fin_pagamentos_sem_destino')) {
            return;
        }
        // SUPERADMIN: roda no webhook, sem sessão; o business vem do evento e filtra as duas buscas.
        $titulo = Titulo::withoutGlobalScopes()->where('business_id', $biz)->where('tipo', 'receber')
            ->where('origem', 'recurring')->where('origem_id', (int) $cob->origem_id)->whereNull('deleted_at')->value('id');
        // SUPERADMIN: idem.
        PagamentoSemDestino::withoutGlobalScopes()->firstOrCreate(
            ['business_id' => $biz, 'cobranca_id' => (int) $cob->id],
            [
                'titulo_id' => $titulo !== null ? (int) $titulo : null,
                'motivo' => $motivo,
                'valor_pago' => $pagoCentavos / 100,
                'paga_em' => $pagaEm->format('Y-m-d'),
                'status' => PagamentoSemDestino::STATUS_PENDENTE,
            ],
        );
    }
}

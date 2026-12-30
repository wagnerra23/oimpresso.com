<?php

declare(strict_types=1);

namespace Modules\Financeiro\Listeners;

use Illuminate\Support\Facades\Log;
use Modules\Financeiro\Models\PagamentoSemDestino;
use Modules\Financeiro\Models\Titulo;
use Modules\PaymentGateway\Events\CobrancaCanceladaPaga;
use Modules\PaymentGateway\Jobs\CancelarCobrancasDaVendaJob;
use Modules\PaymentGateway\Models\Cobranca;

/**
 * US-FIN-089 — cobrança cancelada que recebeu pagamento vira pendência para o financeiro decidir.
 *
 * VALOR (regra mestre): só registra o dinheiro recebido. Não baixa título, não muda o aberto, não
 * paga venda. Vale para toda empresa e toda origem (título, venda, fatura, licença, avulsa).
 *
 * Idempotente: uma pendência por cobrança. Falha SOBE de propósito: o evento sai dentro da transação
 * que marca a cobrança, e engolir o erro deixaria o dinheiro registrado como pago sem ninguém ver.
 */
final class OnCobrancaCanceladaPagaRegistraPendencia
{
    public function handle(CobrancaCanceladaPaga $event): void
    {
        $biz = $event->businessId;
        // SUPERADMIN: webhook/fila sem sessão; a cobrança é lida pelo id E pelo business_id do evento.
        $cobranca = Cobranca::withoutGlobalScopes()->where('business_id', $biz)->find($event->cobrancaId);
        if ($cobranca === null) {
            return;
        }

        $tituloId = $this->tituloDaCobranca($cobranca, $biz);

        // SUPERADMIN: idem — o business_id vem explícito do evento.
        PagamentoSemDestino::withoutGlobalScopes()->firstOrCreate(
            ['business_id' => $biz, 'cobranca_id' => $event->cobrancaId],
            [
                'titulo_id'  => $tituloId,
                'motivo'     => PagamentoSemDestino::MOTIVO_COBRANCA_CANCELADA,
                'valor_pago' => $event->valorPagoCentavos / 100,
                'paga_em'    => $event->pagaEm->format('Y-m-d'),
                'status'     => PagamentoSemDestino::STATUS_PENDENTE,
            ],
        );
        CancelarCobrancasDaVendaJob::avisarPagamento($cobranca); // US-FIN-116: só se é de venda cancelada
        Log::warning('[financeiro] cobrança cancelada recebeu pagamento: pendência registrada', [
            'cobranca_id' => $event->cobrancaId,
            'business_id' => $biz,
            'titulo_id'   => $tituloId,
        ]);
    }

    /** O título ligado à cobrança, só para a pessoa conferir. Título de outra empresa nunca entra. */
    private function tituloDaCobranca(Cobranca $cobranca, int $biz): ?int
    {
        // SUPERADMIN: listener sem sessão; filtra pelo business_id do evento.
        $titulos = Titulo::withoutGlobalScopes()->where('business_id', $biz);
        $origemId = $cobranca->getAttribute('origem_id');

        $id = $cobranca->getAttribute('origem_type') === 'fin_titulo' && $origemId
            ? $titulos->whereKey((int) $origemId)->value('id')
            : $titulos->where('origem', 'manual')->where('origem_id', (int) $cobranca->getKey())->value('id');

        return $id !== null ? (int) $id : null;
    }
}

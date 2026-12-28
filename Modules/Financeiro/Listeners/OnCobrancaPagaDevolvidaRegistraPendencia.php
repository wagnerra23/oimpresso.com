<?php

declare(strict_types=1);

namespace Modules\Financeiro\Listeners;

use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\PagamentoSemDestino;
use Modules\PaymentGateway\Events\CobrancaPagaDevolvida;
use Modules\PaymentGateway\Models\Cobranca;

/**
 * US-FIN-103: o banco devolveu ao cliente um pagamento que já tinha baixado a conta. Vira pendência para o financeiro.
 *
 * VALOR (regra mestre): só registra. A baixa, a conta e a venda ficam como estão até alguém decidir. Aviso repetido não
 * duplica nem reabre o que já foi decidido.
 */
final class OnCobrancaPagaDevolvidaRegistraPendencia
{
    public function handle(CobrancaPagaDevolvida $event): void
    {
        $biz = $event->businessId;
        DB::transaction(function () use ($event, $biz): void {
            // SUPERADMIN: fila sem sessão; cobrança e pendência só da empresa do evento.
            $cobranca = Cobranca::withoutGlobalScopes()->where('business_id', $biz)->lockForUpdate()->find($event->cobrancaId);
            if ($cobranca === null) {
                return;
            }
            // SUPERADMIN: a mesma empresa, na chave do firstOrNew.
            $pendencia = PagamentoSemDestino::withoutGlobalScopes()->lockForUpdate()
                ->firstOrNew(['business_id' => $biz, 'cobranca_id' => $event->cobrancaId]);
            $valor = $event->valorCentavos;
            $daAntes = $pendencia->motivo === PagamentoSemDestino::MOTIVO_DEVOLVIDO_PELO_BANCO;
            if ($daAntes && ! $event->emPartes) {
                return;
            }
            $pendente = $pendencia->exists && $pendencia->status === PagamentoSemDestino::STATUS_PENDENTE;
            if ($event->emPartes && $pendente && $daAntes) {
                $valor += $pendencia->restanteCentavos(); // outra parcela, antes de alguém decidir: uma pendência com a soma
            } elseif ($event->emPartes && $pendente && $valor < $pendencia->restanteCentavos()) {
                // Voltou só uma parte do que esperava destino: o resto continua esperando.
                $pendencia->fill(['valor_restante' => number_format(($pendencia->restanteCentavos() - $valor) / 100, 2, '.', '')])->save();

                return;
            } elseif ($event->emPartes && $pendente) {
                $valor -= $pendencia->restanteCentavos(); // sai primeiro da sobra que ninguém usou
            }
            $baixado = DB::table('fin_titulo_baixas')->where('business_id', $biz)->where('cobranca_id', $event->cobrancaId)->exists();
            // O dinheiro ainda esperava destino, e o banco o levou de volta: não há mais o que decidir.
            if ($pendente && ! $daAntes && (! $baixado || $valor === 0)) {
                $pendencia->fill(['status' => PagamentoSemDestino::STATUS_RESOLVIDO, 'resolucao' => PagamentoSemDestino::RESOLUCAO_SO_DEVOLVIDO,
                    'valor_restante' => '0.00', 'resolvido_em' => now()])->save();

                return;
            }
            $pendencia->fill(['motivo' => PagamentoSemDestino::MOTIVO_DEVOLVIDO_PELO_BANCO, 'titulo_id' => $this->conta($cobranca, $biz) ?? $pendencia->titulo_id,
                'valor_pago' => number_format($valor / 100, 2, '.', ''), 'valor_restante' => null,
                'paga_em' => $event->devolvidaEm->format('Y-m-d'), 'status' => PagamentoSemDestino::STATUS_PENDENTE, 'resolucao' => null,
                'destino_titulo_id' => null, 'destino_baixa_id' => null, 'resolvido_por' => null, 'resolvido_em' => null])->save();
        });
    }

    /** A conta que o pagamento quitou, para a pessoa conferir. */
    private function conta(Cobranca $cobranca, int $biz): ?int
    {
        $origem = (int) $cobranca->getAttribute('origem_id');
        $titulos = DB::table('fin_titulos')->where('business_id', $biz);
        $id = DB::table('fin_titulo_baixas')->where('business_id', $biz)->where('cobranca_id', $cobranca->getKey())->orderBy('id')->value('titulo_id')
            ?? match ($cobranca->getAttribute('origem_type')) {
                'fin_titulo' => $titulos->where('id', $origem)->value('id'),
                'sale' => $titulos->where('origem', 'venda')->where('origem_id', $origem)->whereNull('parcela_numero')->value('id'),
                default => null,
            };

        return $id === null ? null : (int) $id;
    }
}

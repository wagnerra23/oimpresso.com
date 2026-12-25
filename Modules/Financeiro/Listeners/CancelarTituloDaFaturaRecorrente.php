<?php

declare(strict_types=1);

namespace Modules\Financeiro\Listeners;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\TituloDaMensalidade;
use Modules\RecurringBilling\Events\FaturaCancelada;

/**
 * US-RB-058 (item aberto) · fatura recorrente cancelada → cancela o título a receber dela.
 *
 * Par do `BaixarTituloDaFaturaRecorrente`: sem isto, a fatura cancelada deixava o título
 * `recurring:{fatura}` aberto no contas a receber. A ponte é do Financeiro (decisão b2).
 *
 * Não cancela (só registra no título e no log):
 *  - título com baixa ativa — decisão [W] 2026-12-10 (`Titulo::MSG_CANCELAR_COM_BAIXA`): o dinheiro
 *    que entrou não fica num título cancelado; estorna primeiro;
 *  - título já quitado ou cancelado.
 * Fatura dada como perda (US-RB-079): o título fecha com baixa `perda`, e não cancelado.
 * Fatura sem título (flag desligada, empresa dona do SaaS) é ignorada.
 *
 * Não mexe em valor: só o status. Tier 0: título lido no business_id do evento.
 */
final class CancelarTituloDaFaturaRecorrente
{
    public function handle(FaturaCancelada $event): void
    {
        try {
            $this->cancelar($event);
        } catch (\Throwable $e) {
            Log::error('[rb-fatura][financeiro] falha ao cancelar o título da fatura cancelada', [
                'business_id' => $event->businessId, 'fatura_id' => $event->faturaId, 'erro' => $e->getMessage(),
            ]);
        }
    }

    /** @return string perdido | cancelado | sem_titulo | ja_fechado | com_baixa */
    public function cancelar(FaturaCancelada $event): string
    {
        $biz = $event->businessId;

        return DB::transaction(function () use ($biz, $event): string {
            // SUPERADMIN: roda sem sessão garantida (job/webhook); o business_id vem do evento e filtra.
            $titulo = Titulo::withoutGlobalScopes()->where('business_id', $biz)->where('tipo', 'receber')
                ->where('origem', 'recurring')->where('origem_id', $event->faturaId)->lockForUpdate()->first();
            if ($titulo === null) {
                return 'sem_titulo';
            }
            if (in_array($titulo->status, ['quitado', 'cancelado'], true)) {
                return 'ja_fechado';
            }

            // US-RB-079: a fatura dada como perda não é cancelamento comum. A conta fecha como perda, também a que já teve baixa.
            // SUPERADMIN: idem, o business_id do evento filtra.
            $fatura = \Modules\RecurringBilling\Models\Invoice::withoutGlobalScopes()->where('business_id', $biz)->find($event->faturaId);
            $perda = $fatura?->metadata['perda'] ?? null;
            if ($perda !== null) {
                app(TituloDaMensalidade::class)->perder($biz, $event->faturaId, (string) ($perda['motivo'] ?? ''), (int) ($perda['por'] ?? 0));

                return 'perdido';
            }

            $meta = (array) ($titulo->metadata ?? []);
            if (Titulo::idsComBaixaAtiva($biz, [(int) $titulo->id]) !== []) {
                $meta['fatura_cancelada'] = ['fatura_id' => $event->faturaId, 'bloqueio' => Titulo::MSG_CANCELAR_COM_BAIXA];
                $titulo->fill(['metadata' => $meta])->save();
                Log::warning('[rb-fatura][financeiro] fatura cancelada com título que tem baixa — título não cancelado', [
                    'business_id' => $biz, 'titulo_id' => $titulo->id, 'fatura_id' => $event->faturaId,
                ]);

                return 'com_baixa';
            }

            $meta['motivo_cancelamento'] = 'Fatura recorrente cancelada: '.$event->motivo;
            $meta['fatura_cancelada'] = ['fatura_id' => $event->faturaId];
            $titulo->fill(['status' => 'cancelado', 'metadata' => $meta])->save();

            return 'cancelado';
        });
    }
}

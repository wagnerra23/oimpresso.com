<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Observers;

use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\OficinaAuto\Services\Recursos\PecasDaOs;
use Modules\OficinaAuto\Services\Recursos\RecursosDaOficina;

/**
 * Compra ligada a uma OS que passa a recebida, por qualquer tela: a peça fica separada para a OS (função `pecas`).
 * Roda depois do commit, porque o saldo só sobe depois que a situação da compra é gravada. Nunca derruba a compra:
 * o erro vai para o log e a pessoa ainda pode usar "Separar peças".
 */
final class CompraDaOsObserver
{
    public function updated(Transaction $tx): void
    {
        if ($tx->type !== 'purchase' || $tx->status !== 'received' || ! $tx->wasChanged('status')) {
            return;
        }
        $empresa = (int) $tx->business_id;
        $compra = (int) $tx->id;
        if (! app(RecursosDaOficina::class)->ligado($empresa, 'pecas')) {
            return;
        }

        DB::afterCommit(static function () use ($empresa, $compra): void {
            try {
                app(PecasDaOs::class)->compraChegou($empresa, $compra);
            } catch (\Throwable $e) {
                Log::warning('OficinaAuto: compra recebida não separou a peça da OS', ['business_id' => $empresa, 'transaction_id' => $compra, 'erro' => $e->getMessage()]);
            }
        });
    }
}

<?php

declare(strict_types=1);

namespace App\Observers;

use App\Services\Sells\CupomDaVenda;
use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Venda cancelada ou excluída devolve o que ela gastou de cupom (UC-VLOJ-212).
 *
 * Fica no modelo porque a venda sai por várias portas (tela, PDV, API, etapas, importação). O dinheiro do vale-presente não
 * passa por aqui: ele volta quando o pagamento é removido, que é condição para cancelar.
 *
 * Empresa que nunca usou cupom não paga nada além de uma consulta por chave única.
 */
final class BeneficiosDaVendaObserver
{
    public function updated(Transaction $tx): void
    {
        // `getAttribute`: o Larastan tipa `status` pelo enum da migration original, sem 'cancelled'.
        if ($tx->type === 'sell' && $tx->wasChanged('status') && (string) $tx->getAttribute('status') === 'cancelled') {
            $this->devolver($tx);
        }
    }

    public function deleted(Transaction $tx): void
    {
        if ($tx->type === 'sell') {
            $this->devolver($tx);
        }
    }

    private function devolver(Transaction $tx): void
    {
        if (! Schema::hasTable('sell_coupon_usos')
            || ! DB::table('sell_coupon_usos')->where('transaction_id', (int) $tx->id)->where('business_id', (int) $tx->business_id)->exists()) {
            return;
        }
        app(CupomDaVenda::class)->devolverDaVenda((int) $tx->business_id, (int) $tx->id);
    }
}

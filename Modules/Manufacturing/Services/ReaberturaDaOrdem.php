<?php

declare(strict_types=1);

namespace Modules\Manufacturing\Services;

use App\PurchaseLine;
use App\Services\Estoque\ReservaDoInsumoDaOrdem;
use App\Transaction;
use App\TransactionSellLine;
use App\TransactionSellLinesPurchaseLines;
use App\Utils\ProductUtil;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Reabre a ordem de fabricação finalizada (US-ESTOQUE-007, UC-EST-45): o produto pronto sai do saldo, cada insumo
 * volta ao saldo e ao lote de onde saiu, e a ordem volta a rascunho, para corrigir ou excluir pela tela.
 *
 * Só reabre se nada do produto pronto saiu (venda, ajuste, devolução ou outra ordem). O preço do cadastro que a
 * ordem tenha atualizado não volta. Tier 0: ordem, vendas e lotes sempre pela empresa do argumento.
 */
final class ReaberturaDaOrdem
{
    public function __construct(private readonly ProductUtil $productUtil, private readonly ReservaDoInsumoDaOrdem $reserva) {}

    public function reabrir(int $businessId, int $ordemId): Transaction
    {
        return DB::transaction(function () use ($businessId, $ordemId): Transaction {
            $ordem = Transaction::where('business_id', $businessId)->where('type', 'production_purchase')
                ->where('mfg_is_final', 1)->lockForUpdate()->findOrFail($ordemId);

            if (DB::table('mfg_sobras')->where('business_id', $businessId)->where('transaction_id', $ordem->id)->exists()) {
                throw new InvalidArgumentException('Esta ordem tem sobra guardada no estoque, com valor tirado do custo dela. Não dá para reabrir.');
            }
            $prontos = PurchaseLine::where('transaction_id', $ordem->id)->lockForUpdate()->get();
            foreach ($prontos as $linha) {
                if ($linha->quantity_used > 0) {
                    throw new InvalidArgumentException('Parte do que esta ordem produziu já saiu do estoque. Desfaça a saída antes de reabrir a ordem.');
                }
            }
            foreach ($prontos as $linha) {
                $this->productUtil->decreaseProductQuantity($linha->product_id, $linha->variation_id, $ordem->location_id, (float) $linha->quantity);
            }

            app(\App\Services\Estoque\ValidadeDoPreparo::class)->desfazer($businessId, (int) $ordem->id); // a data calculada vale só para aquele preparo

            $consumos = Transaction::where('business_id', $businessId)->where('type', 'production_sell')
                ->where('mfg_parent_production_purchase_id', $ordem->id)->get();
            foreach ($consumos as $consumo) {
                foreach (TransactionSellLine::where('transaction_id', $consumo->id)->get() as $linha) {
                    foreach (TransactionSellLinesPurchaseLines::where('sell_line_id', $linha->id)->get() as $lote) {
                        PurchaseLine::whereKey($lote->purchase_line_id)->decrement('mfg_quantity_used', $lote->quantity);
                        $lote->delete();
                    }
                    $this->productUtil->updateProductQuantity($consumo->location_id, $linha->product_id, $linha->variation_id, (float) $linha->quantity, 0, null, false);
                }
                $consumo->update(['status' => 'draft']);
            }
            $ordem->update(['status' => 'pending', 'mfg_is_final' => 0]);
            $this->reserva->acertar($businessId, (int) $ordem->id); // de volta a rascunho, guarda o insumo de novo

            return $ordem;
        });
    }
}

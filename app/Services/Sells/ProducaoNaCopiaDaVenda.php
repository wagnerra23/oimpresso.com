<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Repetir a venda leva junto os dados de produção de cada item (UC-SDUP-13): medida, peças, tipo de
 * impressão, local de aplicação, acabamento, composição, arte e observação de produção.
 *
 * Ficam de fora, porque são da venda de origem e não do pedido novo: quem faz, posto, prioridade, local de
 * estoque e os prazos. Preço, total e estoque não são lidos nem gravados aqui.
 *
 * Tier 0 (ADR 0093): lê e grava só linhas do `business_id` da cópia.
 */
final class ProducaoNaCopiaDaVenda
{
    /** O que descreve a peça e vale para o pedido repetido. */
    private const COPIA = ['pecas', 'altura', 'largura', 'area', 'tipo_impressao', 'local_aplicacao', 'composicao',
        'acabamento', 'obs_producao', 'arquivo_arte'];

    /** @param array<int, int> $linhas id da linha de origem => id da linha nova */
    public function copiar(Transaction $copia, array $linhas): void
    {
        if ($linhas === [] || ! Schema::hasTable('sell_line_producao')) {
            return;
        }
        $biz = (int) $copia->business_id;
        $origem = DB::table('sell_line_producao')->where('business_id', $biz)
            ->whereIn('transaction_sell_line_id', array_keys($linhas))->get();

        foreach ($origem as $dados) {
            DB::table('sell_line_producao')->insert(array_intersect_key((array) $dados, array_flip(self::COPIA)) + [
                'business_id' => $biz,
                'transaction_id' => $copia->id,
                'transaction_sell_line_id' => $linhas[(int) $dados->transaction_sell_line_id],
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }
    }
}

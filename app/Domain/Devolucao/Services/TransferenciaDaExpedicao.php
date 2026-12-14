<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\Domain\Devolucao\Exceptions\DevolucaoCompraRecusada;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Events\StockTransferCreatedOrModified;
use App\Exceptions\PurchaseSellMismatch;
use App\Product;
use App\PurchaseLine;
use App\Transaction;
use App\TransactionSellLinesPurchaseLines;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * A mercadoria da devolução ao fornecedor sai de um local que não é o da compra (onda 7).
 *
 * O devolvido é sempre descontado do lote da COMPRA (purchase_lines.quantity_returned), que está no
 * local da compra. Se só o saldo físico do outro local (G) baixasse, o local da compra (L) ficaria
 * com saldo físico sem lote — a venda seguinte em L seria recusada (PurchaseSellMismatch) — e G, com
 * lote sem saldo físico. Por isso a saída por G é uma transferência de estoque G → L (a mesma da tela
 * de Transferência: `sell_transfer` + `purchase_transfer`, com o casamento dos lotes), seguida da
 * saída em L. Saldo físico e lote andam juntos nos dois locais, e o movimento aparece no histórico.
 *
 * Sem sessão: todo acesso filtra `business_id` à mão (Tier 0, ADR 0093). Roda dentro da transação de
 * quem chama.
 *
 * @phpstan-type Linha array{product_id:int, variation_id:int, quantidade:float}
 */
final class TransferenciaDaExpedicao
{
    /** Tolerância de quantidade (unidade base, 4 casas). */
    private const EPS = 0.00001;

    public function __construct(
        private readonly TransactionUtil $transactionUtil,
        private readonly ProductUtil $productUtil,
    ) {
    }

    /** O produto tem saldo próprio (controla estoque e não é kit)? Os outros não se transferem. */
    public function controlaEstoque(int $businessId, int $productId): bool
    {
        $produto = Product::where('business_id', $businessId)->find($productId);

        return $produto !== null && $this->productUtil->temSaldoProprio($produto);
    }

    /**
     * Recusa quando o local não tem a mercadoria: no saldo físico e, se a empresa não vende sem
     * estoque, nos lotes. `$ignorar` é a ocorrência que está saindo; com `$contarReservas`, o que
     * outras devoluções já separaram do mesmo local e ainda vai sair com a NF-e não conta como livre.
     *
     * @param  list<Linha>  $linhas
     */
    public function conferirSaldo(int $businessId, int $localId, array $linhas, int $ignorar, bool $contarReservas): void
    {
        $pedido = [];
        foreach ($linhas as $l) {
            $pedido[$l['variation_id']] = ($pedido[$l['variation_id']] ?? 0.0) + $l['quantidade'];
        }
        foreach ($pedido as $variationId => $quantidade) {
            $fisico = (float) DB::table('variation_location_details')
                ->where('location_id', $localId)
                ->where('variation_id', $variationId)
                ->lockForUpdate()
                ->sum('qty_available');
            $livre = $this->vendeSemEstoque($businessId) ? $fisico : min($fisico, $this->saldoDosLotes($businessId, $localId, $variationId));
            if ($contarReservas) {
                $livre -= $this->reservado($businessId, $localId, $variationId, $ignorar);
            }
            if ($quantidade > $livre + self::EPS) {
                $local = (string) DB::table('business_locations')->where('business_id', $businessId)->where('id', $localId)->value('name');
                $produto = (string) DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
                    ->where('p.business_id', $businessId)->where('v.id', $variationId)->value('p.name');
                throw new DevolucaoCompraRecusada(
                    "O local {$local} tem {$this->legivel(max($livre, 0.0))} de {$produto} para sair e a devolução pede {$this->legivel($quantidade)}. "
                    .'Transfira a mercadoria para lá ou escolha outro local de saída.'
                );
            }
        }
    }

    /**
     * Transfere as linhas de `$origem` para `$destino`, já recebidas. Devolve o id do `sell_transfer`.
     *
     * @param  list<Linha>  $linhas
     */
    public function transferir(int $businessId, int $origem, int $destino, array $linhas, int $userId, string $nota): int
    {
        $empresa = DB::table('business')->where('id', $businessId)->first(['accounting_method', 'pos_settings']);
        if ($empresa === null) {
            throw new DevolucaoCompraRecusada('Empresa não encontrada.');
        }

        $total = 0.0;
        $linhasSaida = [];
        $linhasEntrada = [];
        foreach ($linhas as $l) {
            $custo = round((float) (DB::table('variations')->where('id', $l['variation_id'])->value('default_purchase_price') ?? 0), 4);
            $total += round($l['quantidade'] * $custo, 2);
            $base = ['product_id' => $l['product_id'], 'variation_id' => $l['variation_id'], 'quantity' => $l['quantidade'], 'item_tax' => 0, 'tax_id' => null];
            $linhasSaida[] = $base + [
                'unit_price_before_discount' => $custo, 'unit_price' => $custo, 'unit_price_inc_tax' => $custo,
                'line_discount_type' => null, 'line_discount_amount' => 0,
            ];
            $linhasEntrada[] = $base + ['purchase_price' => $custo, 'purchase_price_inc_tax' => $custo];
        }

        $contagem = $this->transactionUtil->setAndGetReferenceCount('stock_transfer', $businessId);
        $cabecalho = [
            'business_id' => $businessId,
            'ref_no' => $this->transactionUtil->generateReferenceNumber('stock_transfer', $contagem, $businessId),
            'transaction_date' => Carbon::now(),
            'total_before_tax' => $total,
            'final_total' => $total,
            'shipping_charges' => 0,
            'payment_status' => 'paid',
            'additional_notes' => $nota,
            'created_by' => $userId,
        ];
        $saida = Transaction::create($cabecalho + ['type' => 'sell_transfer', 'location_id' => $origem, 'status' => 'final']);
        $entrada = Transaction::create($cabecalho + [
            'type' => 'purchase_transfer', 'location_id' => $destino, 'status' => 'received', 'transfer_parent_id' => $saida->id,
        ]);
        $saida->sell_lines()->createMany($linhasSaida);
        $entrada->purchase_lines()->createMany($linhasEntrada);

        foreach ($linhas as $l) {
            $this->productUtil->decreaseProductQuantity($l['product_id'], $l['variation_id'], $origem, $l['quantidade']);
            $this->productUtil->updateProductQuantity($destino, $l['product_id'], $l['variation_id'], $l['quantidade'], 0, null, false);
        }
        try {
            // O docblock do ProductUtil declara o tipo `obj`, que não existe; a chamada é a mesma da tela.
            // @phpstan-ignore argument.type
            $this->productUtil->adjustStockOverSelling($entrada);
            $this->transactionUtil->mapPurchaseSell(
                ['id' => $businessId, 'accounting_method' => $empresa->accounting_method, 'location_id' => $origem, 'pos_settings' => $empresa->pos_settings],
                $saida->sell_lines()->get(),
                'purchase',
                false
            );
        } catch (PurchaseSellMismatch $e) {
            throw new DevolucaoCompraRecusada('A mercadoria não tem entrada suficiente no local de saída: '.$e->getMessage());
        }

        $this->transactionUtil->activityLog($saida, 'added', null, [], true, $businessId);
        event(new StockTransferCreatedOrModified($saida, 'added'));

        return (int) $saida->id;
    }

    /**
     * Desfaz a transferência da saída, depois que a mercadoria já voltou ao local da compra. Se o que
     * entrou lá já foi usado (vendido, ajustado), os registros ficam e uma transferência de volta leva
     * a mesma quantidade ao local de saída.
     */
    public function desfazer(int $businessId, int $saidaId, int $userId, string $nota): void
    {
        $saida = Transaction::where('business_id', $businessId)->where('type', 'sell_transfer')->lockForUpdate()->find($saidaId);
        if ($saida === null) {
            // Excluída pela tela de Transferência: a exclusão de lá já devolveu a mercadoria.
            return;
        }
        $entrada = Transaction::where('business_id', $businessId)->where('type', 'purchase_transfer')
            ->where('transfer_parent_id', $saida->id)->lockForUpdate()->first();
        if ($entrada === null) {
            throw new DevolucaoCompraRecusada('A transferência desta devolução está incompleta. Fale com o suporte.');
        }
        $linhasSaida = $saida->sell_lines()->get();
        $origem = (int) $saida->location_id;
        $destino = (int) $entrada->location_id;

        $usada = PurchaseLine::where('transaction_id', $entrada->id)
            ->whereRaw('(quantity_sold + quantity_adjusted + quantity_returned + mfg_quantity_used) > 0')
            ->exists();
        if ($usada) {
            $linhas = [];
            foreach ($linhasSaida as $l) {
                $linhas[] = ['product_id' => (int) $l->product_id, 'variation_id' => (int) $l->variation_id, 'quantidade' => (float) $l->quantity];
            }
            $this->transferir($businessId, $destino, $origem, $linhas, $userId, $nota);

            return;
        }

        $mapas = TransactionSellLinesPurchaseLines::whereIn('sell_line_id', $linhasSaida->pluck('id'))->get();
        foreach ($mapas as $mapa) {
            if ((int) $mapa->purchase_line_id !== 0) {
                PurchaseLine::where('id', $mapa->purchase_line_id)->decrement('quantity_sold', (float) $mapa->quantity);
            }
        }
        TransactionSellLinesPurchaseLines::whereIn('id', $mapas->pluck('id'))->delete();
        foreach ($linhasSaida as $l) {
            $this->productUtil->decreaseProductQuantity($l->product_id, $l->variation_id, $destino, (float) $l->quantity);
            $this->productUtil->updateProductQuantity($origem, $l->product_id, $l->variation_id, (float) $l->quantity, 0, null, false);
        }
        $saida->delete();
        $entrada->delete();
        event(new StockTransferCreatedOrModified($saida, 'deleted'));
    }

    private function vendeSemEstoque(int $businessId): bool
    {
        $pos = json_decode((string) DB::table('business')->where('id', $businessId)->value('pos_settings'), true);

        return is_array($pos) && ! empty($pos['allow_overselling']);
    }

    /** O que ainda sobra nos lotes do local (a mesma conta de mapPurchaseSell). */
    private function saldoDosLotes(int $businessId, int $localId, int $variationId): float
    {
        return (float) DB::table('purchase_lines as pl')
            ->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $businessId)
            ->where('t.location_id', $localId)
            ->whereIn('t.type', ['purchase', 'purchase_transfer', 'opening_stock', 'production_purchase'])
            ->where('t.status', 'received')
            ->where('pl.variation_id', $variationId)
            ->sum(DB::raw('GREATEST(pl.quantity - (pl.quantity_sold + pl.quantity_adjusted + pl.quantity_returned + pl.mfg_quantity_used), 0)'));
    }

    /** Separado por outras devoluções concluídas que ainda vão sair deste local com a NF-e. */
    private function reservado(int $businessId, int $localId, int $variationId, int $ignorar): float
    {
        return (float) DB::table('devolucao_ocorrencia_itens as i')
            ->join('devolucao_ocorrencias as o', 'o.id', '=', 'i.ocorrencia_id')
            ->join('purchase_lines as pl', 'pl.id', '=', 'i.purchase_line_id')
            ->where('i.business_id', $businessId)
            ->where('o.business_id', $businessId)
            ->where('o.area', DevolucaoOcorrencia::AREA_COMPRA)
            ->where('o.id', '<>', $ignorar)
            ->where('o.expedicao', DevolucaoOcorrencia::EXPEDICAO_NOTA)
            ->whereNotNull('o.efetivada_em')
            ->whereNull('o.cancelada_em')
            ->whereNull('o.expedida_em')
            ->where('i.destino_location_id', $localId)
            ->where('pl.variation_id', $variationId)
            ->sum('i.quantidade');
    }

    private function legivel(float $n): string
    {
        return rtrim(rtrim(number_format($n, 4, ',', '.'), '0'), ',');
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\BusinessLocation;
use App\Domain\Devolucao\Models\DevolucaoMotivoDestino;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Models\DevolucaoOcorrenciaItem;
use App\Events\StockAdjustmentCreatedOrModified;
use App\Events\StockTransferCreatedOrModified;
use App\Exceptions\SellReturnExceedsSold;
use App\Product;
use App\PurchaseLine;
use App\Scopes\ScopeByBusiness;
use App\Transaction;
use App\TransactionSellLinesPurchaseLines;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Destino da mercadoria devolvida (ADR 0465 decisão 6, onda 1 passo 2b).
 *
 * A mercadoria SEMPRE entra no local da venda (OcorrenciaDevolucaoVenda::moverAcumulado), o que
 * mantém certo o vínculo com os lotes de compra. Depois, conforme o destino do item:
 *
 *   - estoque no local da venda → nada mais acontece (é o caso de hoje);
 *   - estoque em OUTRO local     → uma transferência de estoque (`sell_transfer` +
 *                                  `purchase_transfer`, já recebida) leva o item até lá;
 *   - perda                      → um ajuste de estoque ANORMAL no local da venda tira o item em
 *                                  seguida: o estoque vendável não muda, o custo volta certo e a
 *                                  perda aparece no relatório de ajustes.
 *
 * Os registros são os mesmos que as telas de Transferência e de Ajuste criam (mesmas tabelas,
 * mesmas funções de estoque e o mesmo casamento com os lotes de compra), então aparecem e se
 * contam como qualquer outro. O custo de cada linha é o custo de compra cadastrado na variação
 * (`default_purchase_price`), como a contagem de inventário já faz.
 *
 * Cancelar a ocorrência desfaz exatamente esses movimentos, como a exclusão das telas de
 * Transferência e de Ajuste faz. Se a mercadoria transferida já foi usada no destino (vendida,
 * ajustada ou devolvida ao fornecedor), o cancelamento é recusado, como na tela de Transferência.
 *
 * Sem sessão (API e jobs): todo acesso filtra `business_id` à mão, e a empresa vem do banco.
 */
final class DestinoDaDevolucao
{
    public function __construct(
        private readonly TransactionUtil $transactionUtil,
        private readonly ProductUtil $productUtil,
    ) {
    }

    /**
     * Destino de um item: o que veio no pedido vale; sem nada, vale o "motivo → depósito" da
     * empresa; sem isso, o padrão do motivo (perda para "personalizado", senão o estoque do local
     * da venda).
     *
     * @return array{destino_tipo:string, destino_location_id:int}
     */
    public function resolver(int $businessId, Transaction $venda, ?string $motivo, ?string $tipo, ?int $localId): array
    {
        $localDaVenda = (int) $venda->location_id;

        if ($motivo !== null && ! array_key_exists($motivo, DevolucaoOcorrenciaItem::MOTIVOS)) {
            throw new SellReturnExceedsSold("Motivo de devolução desconhecido: {$motivo}.");
        }

        if ($tipo === null && $localId === null && $motivo !== null) {
            $regra = DevolucaoMotivoDestino::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->where('motivo', $motivo)
                ->first();
            $tipo = $regra !== null ? $regra->destino_tipo : DevolucaoOcorrenciaItem::MOTIVOS[$motivo]['destino_tipo'];
            $localId = $regra?->destino_location_id;
        }

        $tipo ??= DevolucaoOcorrenciaItem::DESTINO_ESTOQUE;
        if (! in_array($tipo, [DevolucaoOcorrenciaItem::DESTINO_ESTOQUE, DevolucaoOcorrenciaItem::DESTINO_PERDA], true)) {
            throw new SellReturnExceedsSold('O destino do item devolvido tem de ser estoque ou perda.');
        }

        if ($tipo === DevolucaoOcorrenciaItem::DESTINO_PERDA) {
            // A perda é baixada no local da venda, onde a mercadoria acabou de entrar.
            if ($localId !== null && $localId !== $localDaVenda) {
                throw new SellReturnExceedsSold('A perda é baixada no local da venda. Não informe outro local para um item que vai para perdas.');
            }

            return ['destino_tipo' => $tipo, 'destino_location_id' => $localDaVenda];
        }

        $localId ??= $localDaVenda;
        if ($localId !== $localDaVenda) {
            $this->conferirLocal($businessId, $localId);
        }

        return ['destino_tipo' => $tipo, 'destino_location_id' => $localId];
    }

    /**
     * Grava o "motivo → depósito" da empresa (a tela de configuração chega no passo 3).
     * `$localId` nulo = o local da venda.
     */
    public function definirPadrao(int $businessId, string $motivo, string $tipo, ?int $localId): DevolucaoMotivoDestino
    {
        if (! array_key_exists($motivo, DevolucaoOcorrenciaItem::MOTIVOS)) {
            throw new SellReturnExceedsSold("Motivo de devolução desconhecido: {$motivo}.");
        }
        if (! in_array($tipo, [DevolucaoOcorrenciaItem::DESTINO_ESTOQUE, DevolucaoOcorrenciaItem::DESTINO_PERDA], true)) {
            throw new SellReturnExceedsSold('O destino do item devolvido tem de ser estoque ou perda.');
        }
        if ($tipo === DevolucaoOcorrenciaItem::DESTINO_PERDA && $localId !== null) {
            throw new SellReturnExceedsSold('A perda é baixada no local da venda. Não informe outro local para perdas.');
        }
        if ($localId !== null) {
            $this->conferirLocal($businessId, $localId);
        }

        return DevolucaoMotivoDestino::withoutGlobalScope(ScopeByBusiness::class)->updateOrCreate(
            ['business_id' => $businessId, 'motivo' => $motivo],
            ['destino_tipo' => $tipo, 'destino_location_id' => $localId]
        );
    }

    /**
     * Efetivação: leva cada item ao destino. Uma transferência por local de destino e um ajuste
     * de perda por ocorrência. Grava em cada item o movimento que o levou.
     *
     * @param  Collection<int, DevolucaoOcorrenciaItem>  $itens
     */
    public function aplicar(int $businessId, Transaction $venda, DevolucaoOcorrencia $ocorrencia, Collection $itens, Carbon $data, int $userId): void
    {
        $localDaVenda = (int) $venda->location_id;
        $perdas = [];
        $transferencias = [];

        foreach ($itens as $item) {
            if ($item->resolucao !== DevolucaoOcorrenciaItem::RESOLUCAO_DEVOLVER || $item->transaction_sell_line_id === null) {
                continue;
            }
            if ($item->destino_tipo === DevolucaoOcorrenciaItem::DESTINO_PERDA) {
                $perdas[] = $item;
            } elseif ((int) $item->destino_location_id !== $localDaVenda) {
                $transferencias[(int) $item->destino_location_id][] = $item;
            }
        }
        if ($perdas === [] && $transferencias === []) {
            return;
        }

        $empresa = DB::table('business')->where('id', $businessId)->first(['accounting_method', 'pos_settings']);
        if ($empresa === null) {
            throw new SellReturnExceedsSold('Empresa não encontrada.');
        }
        $nota = "Devolução {$ocorrencia->numero} da venda " . ($venda->invoice_no ?? $venda->id);

        foreach ($transferencias as $localDestino => $doLocal) {
            $this->conferirLocal($businessId, $localDestino);
            $linhas = $this->linhasDoMovimento($businessId, $doLocal);
            if ($linhas === []) {
                continue;
            }
            $id = $this->transferir($businessId, $venda, $localDestino, $linhas, $data, $userId, $nota, $empresa);
            $this->marcar($businessId, array_column($linhas, 'item_id'), $id);
        }

        if ($perdas !== []) {
            $linhas = $this->linhasDoMovimento($businessId, $perdas);
            if ($linhas !== []) {
                $id = $this->baixarPerda($businessId, $venda, $linhas, $data, $userId, $nota, $empresa);
                $this->marcar($businessId, array_column($linhas, 'item_id'), $id);
            }
        }
    }

    /**
     * Cancelamento: desfaz os movimentos que a ocorrência gerou, antes de a mercadoria sair do
     * local da venda. Recusa se a mercadoria transferida já foi usada no destino.
     *
     * @param  Collection<int, DevolucaoOcorrenciaItem>  $itens
     */
    public function desfazer(int $businessId, Transaction $venda, DevolucaoOcorrencia $ocorrencia, Collection $itens): void
    {
        $movimentos = $itens->pluck('movimento_transaction_id')->filter()->unique()->values();
        if ($movimentos->isEmpty()) {
            return;
        }

        foreach ($movimentos as $movimentoId) {
            $movimento = Transaction::where('business_id', $businessId)
                ->whereIn('type', ['sell_transfer', 'stock_adjustment'])
                ->lockForUpdate()
                ->find((int) $movimentoId);
            if ($movimento === null) {
                // Excluído pela tela de Transferência ou de Ajuste: a exclusão de lá já devolveu o
                // estoque ao local da venda. Não há o que desfazer aqui.
                Log::warning('Devolução: movimento de destino já excluído fora da ocorrência.', [
                    'business_id' => $businessId, 'ocorrencia_id' => $ocorrencia->id, 'movimento_id' => (int) $movimentoId,
                ]);
            } elseif ($movimento->type === 'sell_transfer') {
                $this->desfazerTransferencia($businessId, $venda, $ocorrencia, $movimento);
            } else {
                $this->desfazerPerda($businessId, $movimento);
            }
        }

        DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $ocorrencia->id)
            ->update(['movimento_transaction_id' => null]);
    }

    // ── Peças internas ───────────────────────────────────────────────────────────────────────

    /**
     * Linhas do movimento (unidade base), só dos produtos que controlam estoque: os outros não
     * têm o que mover (o mesmo critério das funções de estoque, Util::temSaldoProprio).
     *
     * @param  array<int, DevolucaoOcorrenciaItem>  $itens
     * @return list<array{item_id:int, product_id:int, variation_id:int, quantidade:float, custo:float}>
     */
    private function linhasDoMovimento(int $businessId, array $itens): array
    {
        $linhas = [];
        foreach ($itens as $item) {
            $linhaVenda = DB::table('transaction_sell_lines as tsl')
                ->join('transactions as t', 't.id', '=', 'tsl.transaction_id')
                ->where('t.business_id', $businessId)
                ->where('tsl.id', $item->transaction_sell_line_id)
                ->first(['tsl.id', 'tsl.product_id', 'tsl.variation_id', 'tsl.quantity']);
            if ($linhaVenda === null) {
                throw new SellReturnExceedsSold('Um item da devolução aponta para uma linha que não é desta empresa.');
            }
            // UC-EST-21: do kit, quem vai ao destino são as peças, na proporção do que voltou.
            $mover = [[(int) $linhaVenda->product_id, (int) $linhaVenda->variation_id, (float) $item->quantidade]];
            if ((float) $linhaVenda->quantity > 0) {
                $pecas = DB::table('transaction_sell_lines')
                    ->where('parent_sell_line_id', $linhaVenda->id)
                    ->where('children_type', 'combo')
                    ->orderBy('id')
                    ->get(['product_id', 'variation_id', 'quantity']);
                foreach ($pecas as $peca) {
                    $mover[] = [(int) $peca->product_id, (int) $peca->variation_id, (float) $item->quantidade * (float) $peca->quantity / (float) $linhaVenda->quantity];
                }
            }
            foreach ($mover as [$produtoId, $variacaoId, $quantidade]) {
                $produto = Product::where('business_id', $businessId)->find($produtoId);
                if ($produto === null || ! $this->productUtil->temSaldoProprio($produto)) {
                    continue;
                }
                $custo = (float) (DB::table('variations')->where('id', $variacaoId)->value('default_purchase_price') ?? 0);
                $linhas[] = [
                    'item_id' => (int) $item->id,
                    'product_id' => $produtoId,
                    'variation_id' => $variacaoId,
                    'quantidade' => round($quantidade, 4),
                    'custo' => round($custo, 4),
                ];
            }
        }

        return $linhas;
    }

    /**
     * Transferência do local da venda para `$localDestino`, já concluída — o que a tela de
     * Transferência grava com o status "concluída" (StockTransferController@store).
     *
     * @param  list<array{item_id:int, product_id:int, variation_id:int, quantidade:float, custo:float}>  $linhas
     */
    private function transferir(int $businessId, Transaction $venda, int $localDestino, array $linhas, Carbon $data, int $userId, string $nota, object $empresa): int
    {
        $total = 0.0;
        $linhasSaida = [];
        $linhasEntrada = [];
        foreach ($linhas as $l) {
            $total += round($l['quantidade'] * $l['custo'], 2);
            $linhasSaida[] = [
                'product_id' => $l['product_id'],
                'variation_id' => $l['variation_id'],
                'quantity' => $l['quantidade'],
                'unit_price_before_discount' => $l['custo'],
                'unit_price' => $l['custo'],
                'line_discount_type' => null,
                'line_discount_amount' => 0,
                'item_tax' => 0,
                'tax_id' => null,
                'unit_price_inc_tax' => $l['custo'],
            ];
            $linhasEntrada[] = [
                'product_id' => $l['product_id'],
                'variation_id' => $l['variation_id'],
                'quantity' => $l['quantidade'],
                'item_tax' => 0,
                'tax_id' => null,
                'purchase_price' => $l['custo'],
                'purchase_price_inc_tax' => $l['custo'],
            ];
        }

        $contagem = $this->transactionUtil->setAndGetReferenceCount('stock_transfer', $businessId);
        $cabecalho = [
            'business_id' => $businessId,
            'ref_no' => $this->transactionUtil->generateReferenceNumber('stock_transfer', $contagem, $businessId),
            'transaction_date' => $data,
            'total_before_tax' => $total,
            'final_total' => $total,
            'shipping_charges' => 0,
            'payment_status' => 'paid',
            'additional_notes' => $nota,
            'created_by' => $userId,
        ];
        $saida = Transaction::create($cabecalho + [
            'type' => 'sell_transfer',
            'location_id' => $venda->location_id,
            'status' => 'final',
        ]);
        $entrada = Transaction::create($cabecalho + [
            'type' => 'purchase_transfer',
            'location_id' => $localDestino,
            'status' => 'received',
            'transfer_parent_id' => $saida->id,
        ]);

        // As mesmas colunas que createOrUpdateSellLines grava numa linha nova de transferência (sem
        // desconto, imposto, sub-unidade nem lote): a quantidade já está na unidade base.
        $saida->sell_lines()->createMany($linhasSaida);
        $entrada->purchase_lines()->createMany($linhasEntrada);

        foreach ($linhas as $l) {
            $this->productUtil->decreaseProductQuantity($l['product_id'], $l['variation_id'], $venda->location_id, $l['quantidade']);
            $this->productUtil->updateProductQuantity($localDestino, $l['product_id'], $l['variation_id'], $l['quantidade'], 0, null, false);
        }

        // O docblock do ProductUtil declara o tipo `obj`, que não existe; a chamada é a mesma da tela.
        // @phpstan-ignore argument.type
        $this->productUtil->adjustStockOverSelling($entrada);
        // Devolução não é venda: a trava "não vender vencido" (check_expiry) não se aplica aqui.
        $this->transactionUtil->mapPurchaseSell(
            ['id' => $businessId, 'accounting_method' => $empresa->accounting_method, 'location_id' => (int) $venda->location_id, 'pos_settings' => $empresa->pos_settings],
            $saida->sell_lines()->get(),
            'purchase',
            false
        );

        $this->transactionUtil->activityLog($saida, 'added', null, [], true, $businessId);
        event(new StockTransferCreatedOrModified($saida, 'added'));

        return (int) $saida->id;
    }

    /**
     * Ajuste de estoque ANORMAL (perda) no local da venda — o que a tela de Ajuste grava
     * (StockAdjustmentController@store), sem valor recuperado.
     *
     * @param  list<array{item_id:int, product_id:int, variation_id:int, quantidade:float, custo:float}>  $linhas
     */
    private function baixarPerda(int $businessId, Transaction $venda, array $linhas, Carbon $data, int $userId, string $nota, object $empresa): int
    {
        return $this->ajusteAnormal($businessId, (int) $venda->location_id, $linhas, $data, $userId, $nota . ' — perda', $empresa);
    }

    /**
     * Ajuste de estoque ANORMAL (saída) em `$localId`, com a nota exatamente como veio — o mesmo
     * ajuste da perda, para quem tira mercadoria devolvida de um local (onda 5: o envio do RMA ao
     * fabricante). Só produtos que controlam estoque devem vir em `$linhas`. Devolve o id do ajuste.
     *
     * @param  list<array{item_id:int, product_id:int, variation_id:int, quantidade:float, custo:float}>  $linhas
     */
    public function baixarAjuste(int $businessId, int $localId, array $linhas, Carbon $data, int $userId, string $nota): int
    {
        $this->conferirLocal($businessId, $localId);
        $empresa = DB::table('business')->where('id', $businessId)->first(['accounting_method', 'pos_settings']);
        if ($empresa === null) {
            throw new SellReturnExceedsSold('Empresa não encontrada.');
        }

        return $this->ajusteAnormal($businessId, $localId, $linhas, $data, $userId, $nota, $empresa);
    }

    /** @return bool o produto tem saldo próprio (controla estoque)? Mesmo critério das linhas do movimento. */
    public function controlaEstoque(int $businessId, int $produtoId): bool
    {
        $produto = Product::where('business_id', $businessId)->find($produtoId);

        return $produto !== null && $this->productUtil->temSaldoProprio($produto);
    }

    /**
     * O ajuste anormal em si (StockAdjustmentController@store, sem valor recuperado).
     *
     * @param  list<array{item_id:int, product_id:int, variation_id:int, quantidade:float, custo:float}>  $linhas
     */
    private function ajusteAnormal(int $businessId, int $localId, array $linhas, Carbon $data, int $userId, string $notaCompleta, object $empresa): int
    {
        $total = 0.0;
        $linhasAjuste = [];
        foreach ($linhas as $l) {
            $total += round($l['quantidade'] * $l['custo'], 2);
            $linhasAjuste[] = [
                'product_id' => $l['product_id'],
                'variation_id' => $l['variation_id'],
                'quantity' => $l['quantidade'],
                'unit_price' => $l['custo'],
            ];
            $this->productUtil->decreaseProductQuantity($l['product_id'], $l['variation_id'], $localId, $l['quantidade']);
        }

        $contagem = $this->transactionUtil->setAndGetReferenceCount('stock_adjustment', $businessId);
        $ajuste = Transaction::create([
            'business_id' => $businessId,
            'location_id' => $localId,
            'type' => 'stock_adjustment',
            'adjustment_type' => 'abnormal',
            'transaction_date' => $data,
            'ref_no' => $this->transactionUtil->generateReferenceNumber('stock_adjustment', $contagem, $businessId),
            'final_total' => $total,
            'total_amount_recovered' => 0,
            'additional_notes' => $notaCompleta,
            'created_by' => $userId,
        ]);
        $ajuste->stock_adjustment_lines()->createMany($linhasAjuste);

        $this->transactionUtil->mapPurchaseSell(
            ['id' => $businessId, 'accounting_method' => $empresa->accounting_method, 'location_id' => $localId, 'pos_settings' => $empresa->pos_settings],
            $ajuste->stock_adjustment_lines()->get(),
            'stock_adjustment',
            // A trava de vencido só vale para 'purchase'; sem ela o ajuste não depende da sessão (RMA, fila).
            false
        );

        $this->transactionUtil->activityLog($ajuste, 'added', null, [], false, $businessId);
        event(new StockAdjustmentCreatedOrModified($ajuste, 'added'));

        return (int) $ajuste->id;
    }

    /**
     * Desfaz a transferência gerada pela ocorrência: o que a exclusão da tela de Transferência
     * faz (StockTransferController@destroy), devolvendo ao lote de compra TODA a quantidade
     * casada com cada linha.
     */
    private function desfazerTransferencia(int $businessId, Transaction $venda, DevolucaoOcorrencia $ocorrencia, Transaction $saida): void
    {
        $entrada = Transaction::where('business_id', $businessId)
            ->where('type', 'purchase_transfer')
            ->where('transfer_parent_id', $saida->id)
            ->lockForUpdate()
            ->first();
        if ($entrada === null) {
            throw new SellReturnExceedsSold("A transferência da ocorrência {$ocorrencia->numero} está incompleta. Fale com o suporte.");
        }

        $usada = PurchaseLine::where('transaction_id', $entrada->id)
            ->where(function ($q) {
                $q->where('quantity_sold', '>', 0)
                    ->orWhere('quantity_adjusted', '>', 0)
                    ->orWhere('quantity_returned', '>', 0)
                    ->orWhere('mfg_quantity_used', '>', 0);
            })
            ->exists();
        if ($usada) {
            $local = (string) BusinessLocation::where('business_id', $businessId)->where('id', $entrada->location_id)->value('name');
            throw new SellReturnExceedsSold(
                "A ocorrência {$ocorrencia->numero} não pode ser cancelada: a mercadoria transferida para {$local} já foi usada lá "
                . '(vendida, ajustada ou devolvida). Desfaça isso antes.'
            );
        }

        $linhasSaida = $saida->sell_lines()->get();
        $mapas = TransactionSellLinesPurchaseLines::whereIn('sell_line_id', $linhasSaida->pluck('id'))->get();
        foreach ($mapas as $mapa) {
            if ((int) $mapa->purchase_line_id !== 0) {
                PurchaseLine::where('id', $mapa->purchase_line_id)->decrement('quantity_sold', (float) $mapa->quantity);
            }
        }
        TransactionSellLinesPurchaseLines::whereIn('id', $mapas->pluck('id'))->delete();

        foreach ($linhasSaida as $linha) {
            $this->productUtil->decreaseProductQuantity($linha->product_id, $linha->variation_id, $entrada->location_id, (float) $linha->quantity);
            $this->productUtil->updateProductQuantity($venda->location_id, $linha->product_id, $linha->variation_id, (float) $linha->quantity, 0, null, false);
        }

        $saida->delete();
        $entrada->delete();
        event(new StockTransferCreatedOrModified($saida, 'deleted'));
    }

    /** Desfaz o ajuste de perda: o que a exclusão da tela de Ajuste faz (StockAdjustmentController@destroy). */
    private function desfazerPerda(int $businessId, Transaction $ajuste): void
    {
        $this->desfazerAjuste($businessId, $ajuste, 'Devolução: ajuste de perda desfeito pelo cancelamento da ocorrência.');
    }

    /**
     * Desfaz um ajuste de estoque desta empresa como a exclusão da tela de Ajuste faz
     * (StockAdjustmentController@destroy): o estoque volta ao local do ajuste, o casamento com os
     * lotes de compra é desfeito e o ajuste some. `$registro` vai ao log (onda 5: o RMA usa para
     * "substituído" e "cancelado").
     */
    public function desfazerAjuste(int $businessId, Transaction $ajuste, string $registro): void
    {
        // `getAttribute`: o @property de Transaction só lista 'purchase'|'sell' e o PHPStan acharia o teste sempre verdadeiro.
        if ((int) $ajuste->business_id !== $businessId || $ajuste->getAttribute('type') !== 'stock_adjustment') {
            throw new SellReturnExceedsSold('O ajuste de estoque não é desta empresa.');
        }
        $linhas = $ajuste->stock_adjustment_lines()->get();
        foreach ($linhas as $linha) {
            $this->productUtil->updateProductQuantity($ajuste->location_id, $linha->product_id, $linha->variation_id, (float) $linha->quantity, 0, null, false);
        }
        $this->transactionUtil->mapPurchaseQuantityForDeleteStockAdjustment($linhas->pluck('id')->all());

        Log::info($registro, [
            'business_id' => $businessId, 'ajuste_id' => $ajuste->id,
        ]);
        $ajuste->delete();
        event(new StockAdjustmentCreatedOrModified($ajuste, 'deleted'));
    }

    /** @param  list<int>  $itemIds */
    private function marcar(int $businessId, array $itemIds, int $movimentoId): void
    {
        DevolucaoOcorrenciaItem::withoutGlobalScope(ScopeByBusiness::class)
            ->where('business_id', $businessId)
            ->whereIn('id', $itemIds)
            ->update(['movimento_transaction_id' => $movimentoId]);
    }

    /** O local tem de ser desta empresa (Tier 0). */
    private function conferirLocal(int $businessId, int $localId): void
    {
        if (! BusinessLocation::where('business_id', $businessId)->where('id', $localId)->exists()) {
            throw new SellReturnExceedsSold('O local de destino não é desta empresa.');
        }
    }
}

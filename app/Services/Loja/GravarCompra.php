<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Business;
use App\Contracts\Compras\CustoDoRecebimento;
use App\Events\PurchaseCreatedOrModified;
use App\Transaction;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;

/**
 * Grava uma compra montada pelo servidor (nota do fornecedor, consignado), na mesma ordem do PurchaseController::store:
 * cabeçalho, linhas com estoque, regra de custo da empresa, situação do pagamento e conta a pagar (pelos observadores).
 * Quem chama abre a transação do banco e já conferiu empresa, loja, fornecedor e peças.
 */
final class GravarCompra
{
    public function __construct(private readonly TransactionUtil $transacoes, private readonly ProductUtil $produtos) {}

    /**
     * @param  array<string, mixed>  $cabecalho  colunas de `transactions`
     * @param  list<array{product_id: int, variation_id: int, quantidade: float, custo: float, imposto?: float}>  $linhas  custo por peça, já com o imposto por fora (IPI, ST)
     */
    public function gravar(int $businessId, int $userId, array $cabecalho, array $linhas): Transaction
    {
        $regraDeCusto = app()->bound(CustoDoRecebimento::class) ? app(CustoDoRecebimento::class) : null;
        $regraDeCusto = $regraDeCusto?->assume($businessId) ? $regraDeCusto : null;
        $mudaCadastro = $regraDeCusto === null && (int) Business::query()->whereKey($businessId)->value('enable_editing_product_from_purchase') === 1;

        $compra = Transaction::create($cabecalho + [
            'business_id' => $businessId, 'created_by' => $userId, 'type' => 'purchase', 'payment_status' => 'due', 'transaction_date' => now()->toDateTimeString(),
            'discount_type' => 'fixed', 'discount_amount' => 0, 'tax_amount' => 0, 'shipping_charges' => 0, 'exchange_rate' => 1, 'essentials_duration' => 0,
            'ref_no' => $this->produtos->generateReferenceNumber('purchase', $this->produtos->setAndGetReferenceCount('purchase', $businessId), $businessId),
        ]);
        $this->produtos->createOrUpdatePurchaseLines($compra, array_map(fn (array $l) => [
            'product_id' => $l['product_id'], 'variation_id' => $l['variation_id'], 'quantity' => $l['quantidade'], 'pp_without_discount' => $l['custo'] - ($l['imposto'] ?? 0),
            'discount_percent' => 0, 'purchase_price' => $l['custo'] - ($l['imposto'] ?? 0), 'purchase_price_inc_tax' => $l['custo'], 'item_tax' => $l['imposto'] ?? 0, 'custo_do_cadastro' => $l['custo'], 'purchase_line_tax_id' => null,
        ], $linhas), $this->transacoes->purchaseCurrencyDetails($businessId), $mudaCadastro); // @phpstan-ignore argument.type (a moeda vem como objeto; o docblock do Util diz array)
        $regraDeCusto?->aoReceber($compra);
        $this->transacoes->updatePaymentStatus($compra->id, $compra->final_total);
        $this->produtos->adjustStockOverSelling($compra); // @phpstan-ignore argument.type
        $this->transacoes->activityLog($compra, 'added');
        PurchaseCreatedOrModified::dispatch($compra);

        return $compra;
    }
}

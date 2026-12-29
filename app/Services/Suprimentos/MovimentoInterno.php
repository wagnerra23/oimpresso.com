<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Events\StockAdjustmentCreatedOrModified;
use App\PurchaseLine;
use App\Transaction;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Os documentos que os controles de suprimentos criam sozinhos: saída, entrada, transferência pendente, pedido e
 * requisição de compra. Os mesmos caminhos das telas (saldo, lote, referência e evento), num lugar só.
 *
 * Item é ['variation_id', 'quantidade', 'custo' (por unidade; sem ele, o do cadastro)]. Na entrada cabem 'lote' e 'validade';
 * na saída, 'lote_id' (a linha de compra) tira daquele lote e de nenhum outro. Quem chama abre a transação e já conferiu a filial. Tier 0: a empresa é explícita e o item de outra empresa é recusado.
 */
final class MovimentoInterno
{
    public function __construct(private readonly ProductUtil $produtos, private readonly TransactionUtil $documentos) {}

    /** Tira do estoque como ajuste. Sem saldo, recusa. @param list<array<string, mixed>> $itens */
    public function sair(int $empresa, int $local, array $itens, string $motivo, int $usuario): Transaction
    {
        $itens = $this->itens($empresa, $itens);
        $pedido = [];
        foreach ($itens as $i) {
            // O mesmo produto em dois lotes é conferido pela soma, não linha a linha.
            $pedido[$i['variation_id']] = ($pedido[$i['variation_id']] ?? 0) + $i['quantidade'];
            $saldo = (float) DB::table('variation_location_details')->where('location_id', $local)->where('variation_id', $i['variation_id'])->lockForUpdate()->sum('qty_available');
            if ($saldo + 0.00005 < $pedido[$i['variation_id']]) {
                throw new DomainException("Só há {$this->br($saldo)} de {$i['nome']} nesta filial.");
            }
        }
        $total = $this->total($itens);
        $ajuste = Transaction::create([
            'business_id' => $empresa, 'location_id' => $local, 'type' => 'stock_adjustment', 'adjustment_type' => 'normal', 'transaction_date' => now(),
            'ref_no' => $this->referencia('stock_adjustment', $empresa), 'total_before_tax' => $total, 'final_total' => $total,
            'total_amount_recovered' => 0, 'additional_notes' => $motivo, 'created_by' => $usuario,
        ]);
        $ajuste->stock_adjustment_lines()->createMany(array_map(fn ($i) => [
            'product_id' => $i['product_id'], 'variation_id' => $i['variation_id'], 'quantity' => $i['quantidade'], 'unit_price' => $i['custo'], 'lot_no_line_id' => $i['lote_id'] ?? null,
        ], $itens));
        foreach ($itens as $i) {
            $this->produtos->decreaseProductQuantity($i['product_id'], $i['variation_id'], $local, $i['quantidade']);
        }
        $negocio = DB::table('business')->where('id', $empresa)->first(['accounting_method', 'pos_settings']);
        $this->documentos->mapPurchaseSell(['id' => $empresa, 'accounting_method' => $negocio->accounting_method, 'location_id' => $local, 'pos_settings' => $negocio->pos_settings],
            $ajuste->stock_adjustment_lines()->get(), 'stock_adjustment');
        event(new StockAdjustmentCreatedOrModified($ajuste, 'added'));

        return $ajuste;
    }

    /** Desfaz a saída: o saldo e cada lote voltam ao que eram. Quem já foi desfeito não volta de novo. @return bool falso se a saída não existe mais: quem chama decide se segue ou recusa */
    public function desfazerSaida(int $empresa, int $ajusteId): bool
    {
        $ajuste = Transaction::where('business_id', $empresa)->where('type', 'stock_adjustment')->lockForUpdate()->find($ajusteId);
        if ($ajuste === null) {
            return false;
        }
        $linhas = $ajuste->stock_adjustment_lines()->get();
        foreach ($linhas as $l) {
            $this->produtos->updateProductQuantity($ajuste->location_id, $l->product_id, $l->variation_id, (float) $l->quantity, 0, null, false);
        }
        $this->documentos->mapPurchaseQuantityForDeleteStockAdjustment($linhas->pluck('id')->all());
        $ajuste->delete();
        event(new StockAdjustmentCreatedOrModified($ajuste, 'deleted'));

        return true;
    }

    /** Põe no estoque com o custo dado, sem compra nem conta a pagar. @param list<array<string, mixed>> $itens */
    public function entrar(int $empresa, int $local, array $itens, string $motivo, int $usuario): Transaction
    {
        $itens = $this->itens($empresa, $itens);
        $total = $this->total($itens);
        $entrada = Transaction::create([
            'business_id' => $empresa, 'location_id' => $local, 'type' => 'opening_stock', 'opening_stock_product_id' => null, 'status' => 'received',
            'payment_status' => 'paid', 'transaction_date' => now(), 'total_before_tax' => $total, 'final_total' => $total,
            'additional_notes' => $motivo, 'created_by' => $usuario,
        ]);
        $entrada->purchase_lines()->saveMany(array_map(fn ($i) => new PurchaseLine([
            'product_id' => $i['product_id'], 'variation_id' => $i['variation_id'], 'quantity' => $i['quantidade'], 'pp_without_discount' => $i['custo'],
            'purchase_price' => $i['custo'], 'purchase_price_inc_tax' => $i['custo'], 'item_tax' => 0, 'lot_number' => $i['lote'] ?? null, 'exp_date' => $i['validade'] ?? null,
        ]), $itens));
        foreach ($itens as $i) {
            $this->produtos->updateProductQuantity($local, $i['product_id'], $i['variation_id'], $i['quantidade'], 0, null, false);
        }

        return $entrada;
    }

    /** O que os lotes da saída custaram de verdade; o que saiu sem lote vale o cadastro. O ajuste passa a ter esse valor. */
    public function custoDaSaida(Transaction $ajuste): float
    {
        $lotes = DB::table('transaction_sell_lines_purchase_lines as m')->join('stock_adjustment_lines as a', 'a.id', '=', 'm.stock_adjustment_line_id')->join('purchase_lines as l', 'l.id', '=', 'm.purchase_line_id')
            ->where('a.transaction_id', $ajuste->id)->groupBy('a.id')->selectRaw('a.id, SUM(m.quantity) as q, SUM(m.quantity * l.purchase_price_inc_tax) as v')->get()->keyBy('id');
        $custo = 0.0;
        foreach (DB::table('stock_adjustment_lines')->where('transaction_id', $ajuste->id)->get(['id', 'quantity', 'unit_price']) as $linha) {
            $lote = $lotes->get($linha->id);
            $custo += (float) ($lote->v ?? 0) + max(0.0, round($linha->quantity - (float) ($lote->q ?? 0), 4)) * $linha->unit_price;
        }
        $custo = round($custo, 2);
        DB::table('transactions')->where('id', $ajuste->id)->update(['total_before_tax' => $custo, 'final_total' => $custo]);

        return $custo;
    }

    /** Desfaz uma entrada de `entrar`. Recusa se algo dela já saiu, está preso ou não está mais no saldo. */
    public function desfazerEntrada(int $empresa, int $entradaId): void
    {
        $entrada = Transaction::where('business_id', $empresa)->where('type', 'opening_stock')->lockForUpdate()->find($entradaId)
            ?? throw new DomainException('A entrada no estoque já tinha sido excluída. Confira o saldo.');
        $quantos = DB::table('purchase_lines')->where('transaction_id', $entrada->id)->groupBy('product_id', 'variation_id')->orderBy('variation_id')->selectRaw('product_id, variation_id, SUM(quantity) as q')->get();
        // O saldo antes do lote, como na venda e no ajuste.
        DB::table('variation_location_details')->where('location_id', $entrada->location_id)->whereIn('variation_id', $quantos->pluck('variation_id'))->orderBy('variation_id')->lockForUpdate()->pluck('id');
        $saiu = PurchaseLine::where('transaction_id', $entrada->id)->orderBy('id')->lockForUpdate()->get()->first(fn (PurchaseLine $l) => $l->quantity_used > 0.00005);
        $presa = app(MercadoriaPresa::class);
        $falta = $saiu->variation_id ?? $quantos->first(fn ($l) => $presa->livre($empresa, (int) $entrada->location_id, (int) $l->variation_id) + 0.00005 < (float) $l->q)?->variation_id;
        if ($falta !== null) {
            $nome = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $empresa)->where('v.id', $falta)->value('p.name');
            throw new DomainException("{$nome} já saiu do estoque, ou está fora. Desfaça essa saída antes.");
        }
        foreach ($quantos as $l) {
            $this->produtos->decreaseProductQuantity($l->product_id, $l->variation_id, $entrada->location_id, (float) $l->q);
        }
        PurchaseLine::where('transaction_id', $entrada->id)->delete();
        $entrada->delete();
    }

    /** Transferência pendente: não mexe no saldo até alguém concluir na tela de transferências. @param list<array<string, mixed>> $itens */
    public function transferir(int $empresa, int $de, int $para, array $itens, string $nota, int $usuario): Transaction
    {
        if ($de === $para) {
            throw new DomainException('A origem e o destino precisam ser filiais diferentes.');
        }
        $itens = $this->itens($empresa, $itens);
        $total = $this->total($itens);
        $dados = [
            'business_id' => $empresa, 'transaction_date' => now(), 'status' => 'pending', 'payment_status' => 'paid', 'shipping_charges' => 0,
            'ref_no' => $this->referencia('stock_transfer', $empresa), 'total_before_tax' => $total, 'final_total' => $total, 'additional_notes' => $nota, 'created_by' => $usuario,
        ];
        $saida = Transaction::create(['type' => 'sell_transfer', 'location_id' => $de] + $dados);
        $entrada = Transaction::create(['type' => 'purchase_transfer', 'location_id' => $para, 'transfer_parent_id' => $saida->id] + $dados);
        $saida->sell_lines()->createMany(array_map(fn ($i) => [
            'product_id' => $i['product_id'], 'variation_id' => $i['variation_id'], 'quantity' => $i['quantidade'], 'item_tax' => 0,
            'unit_price_before_discount' => $i['custo'], 'unit_price' => $i['custo'], 'unit_price_inc_tax' => $i['custo'],
        ], $itens));
        $entrada->purchase_lines()->createMany(array_map(fn ($i) => [
            'product_id' => $i['product_id'], 'variation_id' => $i['variation_id'], 'quantity' => $i['quantidade'], 'item_tax' => 0,
            'purchase_price' => $i['custo'], 'purchase_price_inc_tax' => $i['custo'],
        ], $itens));

        return $saida;
    }

    /** Pedido de compra aberto. O valor vem do item; não move estoque nem cria conta a pagar. @param list<array<string, mixed>> $itens */
    public function pedido(int $empresa, int $local, int $fornecedor, array $itens, string $nota, int $usuario, ?string $entrega = null): Transaction
    {
        $itens = $this->itens($empresa, $itens);
        $total = $this->total($itens);
        $pedido = Transaction::create([
            'business_id' => $empresa, 'location_id' => $local, 'contact_id' => $fornecedor, 'type' => 'purchase_order', 'status' => 'ordered',
            'ref_no' => $this->referencia('purchase_order', $empresa), 'transaction_date' => now(), 'delivery_date' => $entrega,
            'total_before_tax' => $total, 'final_total' => $total, 'tax_amount' => 0, 'discount_amount' => 0, 'additional_notes' => $nota, 'created_by' => $usuario,
        ]);
        $pedido->purchase_lines()->createMany(array_map(fn ($i) => $this->linhaDeCompra($i, $i['custo']), $itens));

        return $pedido;
    }

    /** Requisição de compra aberta, sem preço. @param list<array<string, mixed>> $itens */
    public function requisicao(int $empresa, int $local, array $itens, string $nota, int $usuario): Transaction
    {
        $requisicao = Transaction::create([
            'business_id' => $empresa, 'location_id' => $local, 'type' => 'purchase_requisition', 'status' => 'ordered',
            'ref_no' => $this->referencia('purchase_requisition', $empresa), 'transaction_date' => now(), 'additional_notes' => $nota, 'created_by' => $usuario,
        ]);
        $requisicao->purchase_lines()->createMany(array_map(fn ($i) => $this->linhaDeCompra($i, 0), $this->itens($empresa, $itens)));

        return $requisicao;
    }

    private function linhaDeCompra(array $i, float|int $preco): array
    {
        return ['product_id' => $i['product_id'], 'variation_id' => $i['variation_id'], 'quantity' => $i['quantidade'], 'pp_without_discount' => $preco,
            'discount_percent' => 0, 'purchase_price' => $preco, 'purchase_price_inc_tax' => $preco, 'item_tax' => 0];
    }

    /** Junta o repetido, completa produto, nome e custo do cadastro, e recusa o que não é da empresa. */
    private function itens(int $empresa, array $itens): array
    {
        if ($itens === []) {
            throw new DomainException('Escolha ao menos um produto.');
        }
        $cadastro = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $empresa)->where('p.enable_stock', 1)
            ->whereIn('v.id', array_column($itens, 'variation_id'))->get(['v.id', 'v.product_id', 'p.name', 'v.default_purchase_price as custo'])->keyBy('id');
        $saida = [];
        foreach ($itens as $i) {
            $v = $cadastro[$i['variation_id']] ?? throw new DomainException('Um dos produtos não é desta empresa ou não controla estoque.');
            $qtd = round((float) $i['quantidade'], 4);
            if ($qtd <= 0) {
                throw new DomainException("Diga a quantidade de {$v->name}.");
            }
            $chave = $i['variation_id'].'|'.($i['lote'] ?? '').'|'.($i['custo'] ?? '').'|'.($i['lote_id'] ?? '').'|'.($i['validade'] ?? '');
            $saida[$chave] = ['product_id' => (int) $v->product_id, 'nome' => $v->name, 'custo' => round((float) ($i['custo'] ?? $v->custo), 4),
                'quantidade' => $qtd + ($saida[$chave]['quantidade'] ?? 0)] + $i;
        }

        return array_values($saida);
    }

    private function total(array $itens): float
    {
        return round(array_sum(array_map(fn ($i) => round($i['quantidade'] * $i['custo'], 4), $itens)), 2);
    }

    private function referencia(string $tipo, int $empresa): string
    {
        return (string) $this->documentos->generateReferenceNumber($tipo, $this->documentos->setAndGetReferenceCount($tipo, $empresa), $empresa);
    }

    private function br(float $n): string
    {
        return rtrim(rtrim(number_format($n, 4, ',', '.'), '0'), ',');
    }
}

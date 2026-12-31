<?php

declare(strict_types=1);

use App\Services\Estoque\CompromissosDoEstoque;
use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Suprimentos\PedidoAEntregar;
use App\Utils\TransactionUtil;
use Tests\Support\PainelDeSuprimentos as Painel;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture as S;
use Tests\Support\VendaPelaTela as V;

/**
 * Pedido de venda faturado em partes (US-ESTOQUE-092, UC-SUPRI-240 a 243 e 259). Empresa 98, vizinha 99 (ADR 0358).
 *
 * CONTA À MÃO: pedido de 100, há 60. Sai 60 → saldo 0, faltam 40. Chegam 50, saem 40 → saldo 10, falta 0.
 * Cancelar a segunda nota → saldo 50, faltam 40.
 *
 * @covers-us US-ESTOQUE-092
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    V::preparar($this);
    $this->peca = S::produtoComSaldo($this->loja, 60);
    $this->pedido = V::vender($this, $this->peca, 100, [], ['type' => 'sales_order', 'status' => 'ordered']);
    expect($this->pedido)->toBeGreaterThan(0, V::falhou());
    $this->item = (int) DB::table('transaction_sell_lines')->where('transaction_id', $this->pedido)->value('id');
});

/** Nota que fatura parte do pedido. */
function pfpFaturar(object $t, float $qtd): int
{
    $id = V::vender($t, $t->peca, $qtd, ['so_line_id' => $t->item], ['sales_order_ids' => [$t->pedido]]);
    expect($id)->toBeGreaterThan(0, V::falhou());

    return $id;
}

/** [saldo, falta pelo item do pedido, falta pela consulta de estoque, situação do pedido] @return list<mixed> */
function pfpRetrato(object $t): array
{
    $item = DB::table('transaction_sell_lines')->where('id', $t->item)->first();
    $prometido = app(CompromissosDoEstoque::class)->prometido(S::BIZ, [$t->loja])->get()->firstWhere('variation_id', $t->peca->variationId());

    return [S::saldo($t->peca, $t->loja), round((float) $item->quantity - (float) $item->so_quantity_invoiced, 4), round((float) ($prometido->qtd ?? 0), 4),
        DB::table('transactions')->where('id', $t->pedido)->value('status')];
}

it('UC-SUPRI-240 · pedido de 100: saem 60, faltam 40; chegam 50, saem 40, sobram 10; cancelar a segunda nota devolve 40 ao pedido, uma vez só', function () {
    expect(pfpRetrato($this))->toBe([60.0, 100.0, 100.0, 'ordered']);

    pfpFaturar($this, 60);
    expect(pfpRetrato($this))->toBe([0.0, 40.0, 40.0, 'partial']);

    S::comprar($this, $this->loja, S::fornecedor(), [S::item($this->peca, '50')], '500');
    expect(pfpRetrato($this))->toBe([50.0, 40.0, 40.0, 'partial']);

    $segunda = pfpFaturar($this, 40);
    expect(pfpRetrato($this))->toBe([10.0, 0.0, 0.0, 'completed']);

    app(CancelamentoDaVenda::class)->aplicar(S::BIZ, $segunda, 'cliente desistiu da segunda entrega');
    expect(pfpRetrato($this))->toBe([50.0, 40.0, 40.0, 'partial']);
    try {
        app(CancelamentoDaVenda::class)->aplicar(S::BIZ, $segunda, 'de novo');
    } catch (\Throwable) {
        // recusar a segunda vez também serve; o que importa é a conta
    }
    expect(pfpRetrato($this))->toBe([50.0, 40.0, 40.0, 'partial']);

    // O que voltou pode ser faturado de novo, e o lote fecha com o saldo: 60 + 50 comprados − 100 vendidos = 10.
    pfpFaturar($this, 40);
    $lotes = DB::table('purchase_lines')->where('variation_id', $this->peca->variationId())->selectRaw('SUM(quantity - quantity_sold) as q')->value('q');
    expect(pfpRetrato($this))->toBe([10.0, 0.0, 0.0, 'completed'])->and((float) $lotes)->toBe(10.0);
});

it('UC-SUPRI-241 · excluir a nota ou mudar a quantidade dela também acerta o pedido', function () {
    $nota = pfpFaturar($this, 60);
    expect(V::editar($this, $nota, 45))->toBe(1, V::falhou())->and(pfpRetrato($this))->toBe([15.0, 55.0, 55.0, 'partial']);

    expect(app(TransactionUtil::class)->deleteSale(S::BIZ, $nota)['success'])->toBeTrue()
        ->and(pfpRetrato($this))->toBe([60.0, 100.0, 100.0, 'ordered']);
});

it('UC-SUPRI-242 · copiar a nota não mexe no pedido, nem ao excluir a cópia', function () {
    $nota = pfpFaturar($this, 60);
    $this->get("/sells/duplicate/{$nota}")->assertRedirect();
    $copia = (int) DB::table('transactions')->where('business_id', S::BIZ)->where('duplicated_from_id', $nota)->value('id');
    expect($copia)->toBeGreaterThan(0, V::falhou())
        ->and(DB::table('transaction_sell_lines')->where('transaction_id', $copia)->value('so_line_id'))->toBeNull()
        ->and(DB::table('transactions')->where('id', $copia)->value('sales_order_ids'))->toBeNull()
        ->and(pfpRetrato($this))->toBe([0.0, 40.0, 40.0, 'partial']);
    app(TransactionUtil::class)->deleteSale(S::BIZ, $copia);
    expect(pfpRetrato($this))->toBe([0.0, 40.0, 40.0, 'partial']);
});

it('UC-SUPRI-243 · pedido cancelado não reabre, pedido com kit conclui, e a nota de uma empresa não toca o pedido da outra', function () {
    $nota = pfpFaturar($this, 60);
    DB::table('transactions')->where('id', $this->pedido)->update(['status' => 'cancelled']);
    app(CancelamentoDaVenda::class)->aplicar(S::BIZ, $nota, 'cliente desistiu');
    expect(DB::table('transactions')->where('id', $this->pedido)->value('status'))->toBe('cancelled');

    // Kit: a peça de dentro não é faturada em separado. 100 do item, 200 da peça; faturar os 100 conclui.
    DB::table('transactions')->where('id', $this->pedido)->update(['status' => 'ordered']);
    DB::table('transaction_sell_lines')->where('id', $this->item)->update(['so_quantity_invoiced' => 100]);
    DB::table('transaction_sell_lines')->insert(['transaction_id' => $this->pedido, 'product_id' => $this->peca->productId, 'variation_id' => $this->peca->variationId(), 'quantity' => 200, 'quantity_returned' => 0,
        'unit_price_before_discount' => 0, 'unit_price' => 0, 'unit_price_inc_tax' => 0, 'item_tax' => 0, 'parent_sell_line_id' => $this->item, 'children_type' => 'combo', 'created_at' => now(), 'updated_at' => now()]);
    app(TransactionUtil::class)->updateSalesOrderStatus([$this->pedido]);
    expect(DB::table('transactions')->where('id', $this->pedido)->value('status'))->toBe('completed');

    // Pedido da vizinha: o número dele no formulário não passa, e nada muda lá.
    $alheio = (int) DB::table('transactions')->insertGetId(['business_id' => S::VIZINHA, 'location_id' => S::local(S::VIZINHA), 'type' => 'sales_order', 'status' => 'ordered', 'transaction_date' => now(),
        'total_before_tax' => 0, 'final_total' => 0, 'created_by' => EstoqueFixture::userId(S::VIZINHA), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    expect(V::vender($this, $this->peca, 1, [], ['sales_order_ids' => [$alheio]]))->toBe(0)
        ->and(DB::table('transactions')->where('id', $alheio)->value('status'))->toBe('ordered');
});

it('UC-SUPRI-259 · com a regra desligada, entregar além do pedido continua entrando', function () {
    S::lote($this->peca, $this->loja, 140);
    EstoqueFixture::setStock($this->peca, 0, $this->loja, 200);
    pfpFaturar($this, 60);
    pfpFaturar($this, 50);

    // 200 − 60 − 50 = 90; o pedido de 100 fica concluído.
    expect(S::saldo($this->peca, $this->loja))->toBe(90.0)->and(DB::table('transactions')->where('id', $this->pedido)->value('status'))->toBe('completed');
});

it('UC-SUPRI-259 · duas notas que juntas passam do pedido: a segunda é recusada com o que falta, e nada muda', function () {
    Painel::ligar(PedidoAEntregar::REGRA);
    S::lote($this->peca, $this->loja, 140);
    EstoqueFixture::setStock($this->peca, 0, $this->loja, 200);
    $nota = pfpFaturar($this, 60);
    $vender = fn (float $q) => V::vender($this, $this->peca, $q, ['so_line_id' => $this->item], ['sales_order_ids' => [$this->pedido]]);

    // 60 + 50 = 110, dez a mais que o pedido de 100.
    expect($vender(50))->toBe(0)->and(V::motivo())->toContain('só falta entregar 40, e esta venda leva 50. Use até 40.')->and(pfpRetrato($this))->toBe([140.0, 40.0, 40.0, 'partial']);
    expect(V::editar($this, $nota, 101))->toBe(0)->and(V::motivo())->toContain('Use até 100.')->and(V::quantidade($nota))->toBe(60.0)->and(pfpRetrato($this))->toBe([140.0, 40.0, 40.0, 'partial']);

    expect($vender(40))->toBeGreaterThan(0, V::falhou())->and(pfpRetrato($this))->toBe([100.0, 0.0, 0.0, 'completed'])
        ->and($vender(1))->toBe(0)->and(V::motivo())->toContain('não falta entregar mais nada')
        // Sem ligação com o pedido, vende como sempre.
        ->and(V::vender($this, $this->peca, 50))->toBeGreaterThan(0, V::falhou())->and(S::saldo($this->peca, $this->loja))->toBe(50.0);
});

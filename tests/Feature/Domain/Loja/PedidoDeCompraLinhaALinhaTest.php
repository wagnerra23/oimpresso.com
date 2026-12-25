<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Situação do pedido de compra pela grade: concluído só quando cada tamanho recebeu pelo menos o que foi pedido.
 *
 * CONTA À MÃO: pedido de 5 P + 5 M = 10 peças. Chega 7 P + 3 M = 10 peças: a soma bate, mas faltam 2 M → parcial.
 * Chegam os 2 M (7 P + 5 M = 12 peças de 10) → concluído, com 2 P a mais. Estoque: 7 P e 5 M.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-PEDI-'.uniqid());
    $this->gerente = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.view', 'purchase.update'], $empresa);
    $this->fornecedor = Lojas::contato($this->biz, (int) $this->gerente->id, 'supplier');
    $this->grade = EstoqueFixture::variableProduct($this->biz, 2);
    $this->pedido = (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->biz, 'location_id' => $this->loja, 'contact_id' => $this->fornecedor, 'type' => 'purchase_order', 'status' => 'ordered',
        'ref_no' => 'PED-'.uniqid(), 'transaction_date' => now(), 'created_by' => $this->gerente->id, 'essentials_duration' => 0, 'final_total' => 100,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->linha = [];
    foreach ([0, 1] as $v) {
        $this->linha[$v] = (int) DB::table('purchase_lines')->insertGetId([
            'transaction_id' => $this->pedido, 'product_id' => $this->grade->productId, 'variation_id' => $this->grade->variations[$v]['variation_id'],
            'quantity' => 5, 'po_quantity_purchased' => 0, 'pp_without_discount' => 10, 'purchase_price' => 10, 'purchase_price_inc_tax' => 10,
            'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Recebe pela tela de compra, ligada ao pedido. @param array<int, int> $qtd índice da variação => quantidade */
    $this->receber = function (array $qtd): string {
        Lojas::entrar($this, $this->gerente);
        $corpo = ['purchases' => [], 'purchase_order_ids' => [$this->pedido]];
        foreach ($qtd as $v => $q) {
            $linha = Lojas::compra($this->grade, $v, $this->loja, $this->fornecedor, $q)['purchases'][0];
            $corpo['purchases'][] = $linha + ['purchase_order_line_id' => $this->linha[$v]];
        }
        $total = (string) (array_sum($qtd) * 10);
        $this->post('/purchases', Lojas::compra($this->grade, 0, $this->loja, $this->fornecedor, 1, $corpo + ['total_before_tax' => $total, 'final_total' => $total]));
        expect(session('status.success'))->toBe(1, json_encode(session('status'), JSON_UNESCAPED_UNICODE));

        return (string) DB::table('transactions')->where('id', $this->pedido)->value('status');
    };
});

it('UC-VLOJ-30 · 5 P + 5 M pedidos e 7 P + 3 M recebidos: parcial, faltam 2 M; com os 2 M, concluído', function () {
    expect(($this->receber)([0 => 7, 1 => 3]))->toBe('partial');
    expect(($this->receber)([1 => 2]))->toBe('completed');

    expect(EstoqueFixture::currentStock($this->grade, 0, $this->loja))->toBe(7.0)->and(EstoqueFixture::currentStock($this->grade, 1, $this->loja))->toBe(5.0);
    $recebido = DB::table('purchase_lines')->where('transaction_id', $this->pedido)->orderBy('id')->pluck('po_quantity_purchased')->map(fn ($q) => (float) $q)->all();
    expect($recebido)->toBe([7.0, 5.0]);
});

it('UC-VLOJ-31 · chegou mais do que o pedido (12 de 10): concluído, e não parcial para sempre', function () {
    expect(($this->receber)([0 => 6, 1 => 6]))->toBe('completed');
});

it('UC-VLOJ-31 · chegou só um tamanho: parcial', function () {
    expect(($this->receber)([0 => 5]))->toBe('partial');
});

<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture as S;
use Tests\Support\VendaPelaTela as V;

/**
 * UC-S17: o que a tela de venda manda quando é aberta como pedido (`camposDePedidoDeVenda`) grava pedido, sem baixar
 * estoque nem cobrar. Empresa fictícia 98 (ADR 0358). O lado da tela é tests/js/sells-subtipo-venda.test.ts.
 *
 * @covers-us US-ESTOQUE-094
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL.');
    }
    V::preparar($this);
    $this->peca = S::produtoComSaldo($this->loja, 60);
    $this->rastro = fn (int $id): array => [
        'saldo' => S::saldo($this->peca, $this->loja),
        'pagamentos' => DB::table('transaction_payments')->where('transaction_id', $id)->count(),
        'titulos' => Schema::hasTable('fin_titulos') ? DB::table('fin_titulos')->where('business_id', S::BIZ)->where('origem_id', $id)->count() : 0,
    ];
});

it('UC-S17 · a tela aberta pela lista de pedidos sabe que é pedido, e a venda comum não', function () {
    $tipo = fn (string $url) => $this->get($url)->assertOk()->viewData('page')['props']['subType'];
    expect($tipo('/sells/create?sale_type=sales_order'))->toBe('sales_order')->and($tipo('/sells/create'))->toBeNull();
});

it('UC-S17 · o pedido grava como pedido: não baixa estoque, não paga e não cobra; a venda igual baixa', function () {
    $envio = ['is_credit_sale' => 0];
    $pedido = V::vender($this, $this->peca, 7, [], ['type' => 'sales_order', 'status' => 'ordered', 'payment' => []] + $envio);
    expect($pedido)->toBeGreaterThan(0, V::falhou());
    $t = DB::table('transactions')->where('id', $pedido)->first(['type', 'status', 'business_id', 'final_total']);
    // CONTA À MÃO: 7 × 20,00 = 140,00.
    expect([$t->type, $t->status, (int) $t->business_id, (float) $t->final_total])->toBe(['sales_order', 'ordered', S::BIZ, 140.0])
        ->and(($this->rastro)($pedido))->toBe(['saldo' => 60.0, 'pagamentos' => 0, 'titulos' => 0]);

    $venda = V::vender($this, $this->peca, 7);
    expect($venda)->toBeGreaterThan(0, V::falhou())
        ->and(DB::table('transactions')->where('id', $venda)->value('type'))->toBe('sell')
        ->and(($this->rastro)($venda)['saldo'])->toBe(53.0);
});

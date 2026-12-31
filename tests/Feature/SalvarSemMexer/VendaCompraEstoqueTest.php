<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\RegistroCheio;
use Tests\Support\SalvaSemMexer;

uses(DatabaseTransactions::class, RegistroCheio::class, SalvaSemMexer::class);

beforeEach(fn () => $this->prepararEmpresa());

it('salvar sem mexer não muda nada', function (string $caso) {
    $this->provar($caso, match ($caso) {
        'venda' => (fn ($v) => ['rota' => 'pos/{po}', 'url' => "/pos/{$v['id']}", 'tela' => "/sells/{$v['id']}/edit", 'roteiro' => 'salvar'])($this->venda()),
        'compra na tela antiga' => (fn ($v) => ['rota' => 'purchases/{purchase}', 'url' => "/purchases/{$v['id']}", 'tela' => "/purchases/{$v['id']}/edit"])($this->compra()),
        'produto na tela antiga' => (fn ($id) => ['rota' => 'products/{product}', 'url' => "/products/{$id}", 'tela' => "/products/{$id}/edit?classico=1"])($this->compra()['p']->productId),
        'compra' => (fn ($v) => ['rota' => 'purchases/{purchase}', 'url' => "/purchases/{$v['id']}", 'tela' => "/purchases/{$v['id']}/edit", 'roteiro' => 'salvar'])($this->compra()),
        'transferência' => (fn ($id) => ['rota' => 'stock-transfers/{stock_transfer}', 'url' => "/stock-transfers/{$id}", 'tela' => "/stock-transfers/{$id}/edit", 'roteiro' => 'salvar'])($this->transferencia()),
        'produto' => (fn ($id) => ['rota' => 'products/{product}', 'url' => "/products/{$id}", 'tela' => "/products/{$id}/edit", 'roteiro' => 'salvar'])($this->compra()['p']->productId),
        'orçamento na venda nova' => (fn ($v) => ['rota' => 'pos/{po}', 'url' => "/pos/{$v['id']}", 'tela' => "/sells/{$v['id']}/edit-v3", 'roteiro' => 'salvar'])($this->venda(
            // Sem imposto por item: 60,00 menos 5,00; imposto de 10% do pedido 5,50; frete 9,90; embalagem 5,00; montagem 12,50; acerto 0,01: 87,91.
            ['status' => 'draft', 'is_quotation' => 1, 'sub_status' => 'quotation', 'payment_status' => null, 'recur_interval' => 1, 'recur_repetitions' => 0, 'total_before_tax' => 60, 'tax_amount' => 5.5, 'final_total' => 87.91],
            ['item_tax' => 0, 'tax_id' => null, 'unit_price_inc_tax' => 20])),
        'entrega da venda' => (fn ($v) => ['rota' => 'sells/update-shipping/{id}', 'url' => "/sells/update-shipping/{$v['id']}", 'tela' => "/sells/edit-shipping/{$v['id']}"])($this->venda()),
        'pedido de compra' => (fn ($v) => ['rota' => 'purchase-order/{purchase_order}', 'url' => "/purchase-order/{$v['id']}", 'tela' => "/purchase-order/{$v['id']}/edit"])(
            $this->compra(['type' => 'purchase_order', 'status' => 'ordered', 'delivery_date' => now()->addDays(5)->setTime(10, 30), 'shipping_status' => 'ordered', 'shipping_address' => 'Rua A', 'delivered_to' => 'Portaria'], ['lot_number' => null, 'mfg_date' => null, 'exp_date' => null])),
        'despesa' => (fn ($id) => ['rota' => 'expenses/{expense}', 'url' => "/expenses/{$id}", 'tela' => "/expenses/{$id}/edit"])($this->despesa()),
        'despesa de contato inativo' => (function ($id) {
            DB::table('contacts')->where('id', DB::table('transactions')->where('id', $id)->value('contact_id'))->update(['contact_status' => 'inactive']);

            return ['rota' => 'expenses/{expense}', 'url' => "/expenses/{$id}", 'tela' => "/expenses/{$id}/edit"];
        })($this->despesa()),
        'despesa de contato excluído' => (function ($id) {
            DB::table('contacts')->where('id', DB::table('transactions')->where('id', $id)->value('contact_id'))->update(['deleted_at' => now()]);

            return ['rota' => 'expenses/{expense}', 'url' => "/expenses/{$id}", 'tela' => "/expenses/{$id}/edit"];
        })($this->despesa()),
        'pagamento em dinheiro' => (fn ($id) => ['rota' => 'payments/{payment}', 'url' => "/payments/{$id}", 'tela' => "/payments/v2/{$id}/edit", 'roteiro' => 'salvar'])($this->pagamento($this->venda()['id'], '30,25', 'cash')),
        'pagamento em cartão' => (fn ($id) => ['rota' => 'payments/{payment}', 'url' => "/payments/{$id}", 'tela' => "/payments/v2/{$id}/edit", 'roteiro' => 'salvar'])($this->pagamento($this->venda()['id'], '30,25', 'card')),
        'pagamento na janela antiga' => (fn ($id) => ['rota' => 'payments/{payment}', 'url' => "/payments/{$id}", 'tela' => "/payments/{$id}/edit"])($this->pagamento($this->venda()['id'], '30,25', 'cheque')),
    });
})->with(['venda', 'compra', 'compra na tela antiga', 'transferência', 'produto', 'produto na tela antiga', 'orçamento na venda nova', 'entrega da venda', 'pedido de compra', 'despesa', 'despesa de contato inativo', 'despesa de contato excluído', 'pagamento em dinheiro', 'pagamento em cartão', 'pagamento na janela antiga']);

it('integração: despesa com um campo só muda só aquele campo; vazio de propósito apaga', function () {
    // Sem tela: ['rota' => 'connector/api/expense/{expense}']
    $id = $this->despesa();
    Laravel\Passport\Passport::actingAs($this->eu, [], 'api');
    foreach (['nova observação', ''] as $texto) {
        $antes = Tests\Support\FotoDoBanco::tirar();
        $this->putJson("/connector/api/expense/{$id}", ['additional_notes' => $texto])->assertOk();
        $mudou = $antes->mudancas(Tests\Support\FotoDoBanco::tirar(), ['transactions.additional_notes']);
        expect($mudou === [])->toBeTrue("com \"{$texto}\", mudou também: ".implode('; ', $mudou));
        expect((string) DB::table('transactions')->where('id', $id)->value('additional_notes'))->toBe($texto);
    }
});

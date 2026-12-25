<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Alçada do pedido de compra pela tela (chave `alcada_na_compra`): define os limites, o pedido passa do limite, o gerente
 * aprova e só então a mercadoria entra. Limites: quem compra até 100,00; gerente até 500,00. Pedido de 15 peças a 10,00 = 150,00.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-ALCL');
    $todas = ['access_all_locations'];
    $this->dona = $this->usuarioComPermissoes([...$todas, 'business_settings.access', 'compras.alcada.diretoria'], $this->empresa);
    $this->gerente = $this->usuarioComPermissoes([...$todas, 'compras.alcada.gerente'], $this->empresa);
    $this->compradora = $this->usuarioComPermissoes([...$todas, 'purchase.create', 'purchase_order.create', 'purchase_order.view_all'], $this->empresa);
    Colecao::ligar($this->biz, ['alcada_na_compra']);
    $this->peca = EstoqueFixture::singleProduct($this->biz);
    $this->fornecedor = Lojas::contato($this->biz, (int) $this->dona->id, 'supplier');
    $this->limites = fn (float $a, float $b, bool $ativo = true) => $this->postJson('/loja/alcada-da-compra', ['ativo' => $ativo, 'comprador_ate' => $a, 'gerente_ate' => $b]);
    $this->fila = fn () => collect(Colecao::props($this, '/loja/alcada-da-compra', 'Loja/AlcadaDaCompra/Index')['pedidos']);
    $this->pedir = function (float $qtd): int {
        $this->post('/purchase-order', Lojas::compra($this->peca, 0, $this->loja, $this->fornecedor, $qtd, ['status' => 'ordered', 'transaction_date' => now()->format('d/m/Y H:i'), 'delivery_date' => '', 'shipping_status' => '', 'shipping_address' => '', 'shipping_details' => '', 'delivered_to' => '']))->assertSessionHas('status.success', 1);

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'purchase_order')->max('id');
    };
    $this->receber = fn (int $pedido, float $qtd) => $this->post('/purchases', Lojas::compra($this->peca, 0, $this->loja, $this->fornecedor, $qtd, ['purchase_order_ids' => [$pedido]]));
});

it('UC-VLOJ-320 · define os limites pela tela, e o pedido acima deles só é recebido depois que o gerente aprova', function () {
    Lojas::entrar($this, $this->dona);
    ($this->limites)(100, 500)->assertOk();
    expect(Colecao::props($this, '/loja/alcada-da-compra')['limites'])->toEqual(['ativo' => true, 'comprador_ate' => 100, 'gerente_ate' => 500]);

    Lojas::entrar($this, $this->compradora);
    $pequeno = ($this->pedir)(10); // 100,00: no limite, passa
    $grande = ($this->pedir)(15);
    ($this->receber)($grande, 15)->assertStatus(422);
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(0.0);

    Lojas::entrar($this, $this->gerente);
    $fila = ($this->fila)();
    expect($fila->pluck('id')->all())->toContain($grande)->not->toContain($pequeno)
        ->and(collect($fila->firstWhere('id', $grande))->only(['valor', 'nivel', 'meu'])->all())->toEqual(['valor' => 150, 'nivel' => 'gerente', 'meu' => true]);
    $this->postJson("/loja/alcada-da-compra/{$grande}", ['aprovar' => true])->assertOk();
    expect(($this->fila)()->pluck('id')->all())->not->toContain($grande);

    Lojas::entrar($this, $this->compradora);
    ($this->receber)($grande, 15)->assertSessionHas('status.success', 1);
    expect(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(15.0);
});

it('UC-VLOJ-321 · acima do limite do gerente só a diretoria; recusar pede motivo e o pedido fica travado', function () {
    Lojas::entrar($this, $this->dona);
    ($this->limites)(100, 500)->assertOk();
    Lojas::entrar($this, $this->compradora);
    $pedido = ($this->pedir)(60); // 600,00

    Lojas::entrar($this, $this->gerente);
    expect(($this->fila)()->firstWhere('id', $pedido)['meu'])->toBeFalse();
    $this->postJson("/loja/alcada-da-compra/{$pedido}", ['aprovar' => true])->assertStatus(422);
    Lojas::entrar($this, $this->dona);
    $this->postJson("/loja/alcada-da-compra/{$pedido}", ['aprovar' => false])->assertStatus(422);
    $this->postJson("/loja/alcada-da-compra/{$pedido}", ['aprovar' => false, 'motivo' => 'caro demais'])->assertOk();
    Lojas::entrar($this, $this->compradora);
    ($this->receber)($pedido, 60)->assertStatus(422);
});

it('UC-VLOJ-322 · limite trocado é recusado, só quem configura define, e a vizinha não decide pedido daqui; desligada, 404', function () {
    Lojas::entrar($this, $this->dona);
    ($this->limites)(500, 100)->assertStatus(422);
    ($this->limites)(100, 500)->assertOk();
    Lojas::entrar($this, $this->compradora);
    $pedido = ($this->pedir)(15);
    $this->get('/loja/alcada-da-compra')->assertForbidden();
    Lojas::entrar($this, $this->gerente);
    ($this->limites)(1, 2)->assertForbidden();

    $vizinha = $this->seededSupportClientTenant();
    Colecao::ligar((int) $vizinha->id, ['alcada_na_compra']);
    Lojas::entrar($this, $this->usuarioComPermissoes(['access_all_locations', 'compras.alcada.diretoria', 'business_settings.access'], $vizinha));
    expect(($this->fila)()->pluck('id')->all())->not->toContain($pedido);
    $this->postJson("/loja/alcada-da-compra/{$pedido}", ['aprovar' => true])->assertNotFound();

    Colecao::ligar($this->biz, ['alcada_na_compra'], false);
    Lojas::entrar($this, $this->dona);
    $this->get('/loja/alcada-da-compra')->assertNotFound();
    ($this->limites)(1, 2)->assertNotFound();
});

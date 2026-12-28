<?php

declare(strict_types=1);
// Cobre UC-VLOJ-640 e UC-VLOJ-641 (pagamento e exclusão de conta de outra loja).

use App\Services\Loja\LojaDoUsuario;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * M26: com `conferir_loja_ao_gravar` ligada, a venda da loja B já não se editava, mas o pagamento dela sim. Quem só tem a loja A
 * apagava ou mudava o dinheiro da B.
 *
 * CONTA À MÃO: venda de 2 × 20,00 = 40,00 em cada loja, com 25,00 recebidos; faltam 15,00.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! file_exists(storage_path('oauth-public.key'))) {
        \Illuminate\Support\Facades\Artisan::call('passport:keys', ['--force' => true]);
    }
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->a = EstoqueFixture::locationId($this->biz, '-VLOJ-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-VLOJ-B-'.uniqid());
    $this->papel = ['sell.create', 'sell.view', 'direct_sell.view', 'direct_sell.access', 'sell.update', 'sell.delete', 'direct_sell.delete', 'sell.payments', 'edit_sell_payment', 'delete_sell_payment',
        'purchase.payments', 'edit_purchase_payment', 'delete_purchase_payment', 'access_shipping', 'access_sell_return'];
    $this->daA = Lojas::daLoja($this->usuarioComPermissoes($this->papel, $this->empresa), [$this->a]);
    $this->dona = $this->usuarioComPermissoes([...$this->papel, 'access_all_locations'], $this->empresa);
    $this->cliente = Lojas::contato($this->biz, (int) $this->dona->id, 'customer');
    $this->peca = EstoqueFixture::singleProduct($this->biz);
    foreach ([$this->a, $this->b] as $loja) {
        Lojas::abastecer($this->peca, 0, $loja, 20);
    }
    /** Venda de 40,00 na loja, com 25,00 recebidos. @return array{int, int} venda e pagamento */
    $this->vender = function (int $loja): array {
        Lojas::entrar($this, $this->dona);
        $antes = (int) DB::table('transactions')->max('id');
        $this->post('/pos', Lojas::venda($this->peca, 0, $loja, $this->cliente, 2, ['payment' => [['method' => 'cash', 'amount' => 25, 'paid_on' => '', 'account_id' => null, 'note' => '']]]));
        $venda = (int) DB::table('transactions')->where('id', '>', $antes)->where('type', 'sell')->value('id');

        return [$venda, (int) DB::table('transaction_payments')->where('transaction_id', $venda)->value('id')];
    };
    $this->ligar = fn (bool $sim = true) => app(RegrasDaLoja::class)->definir($this->biz, 'conferir_loja_ao_gravar', $sim);
    $this->ajax = ['X-Requested-With' => 'XMLHttpRequest'];
    $this->pagos = fn (int $venda): array => DB::table('transaction_payments')->where('transaction_id', $venda)->orderBy('id')->pluck('amount')->map(fn ($v) => (float) $v)->all();
    $this->mudar = fn (int $pagamento) => $this->put("/payments/{$pagamento}", ['amount' => '20,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i'), 'note' => 'x']);
    $this->receber = fn (int $venda) => $this->post('/payments', ['transaction_id' => $venda, 'amount' => '5,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i'), 'note' => '']);
});

it('UC-VLOJ-640 · chave ligada: quem só tem a loja A não recebe, edita nem apaga pagamento da venda da loja B; na A, segue; desligada, como antes', function () {
    [$vendaA, $pagA] = ($this->vender)($this->a);
    [$vendaB, $pagB] = ($this->vender)($this->b);
    expect([$vendaA > 0, $vendaB > 0, ($this->pagos)($vendaB)])->toBe([true, true, [25.0]]);
    ($this->ligar)();
    Lojas::entrar($this, $this->daA);

    ($this->mudar)($pagB)->assertForbidden();
    $this->delete("/payments/{$pagB}", [], $this->ajax)->assertForbidden();
    ($this->receber)($vendaB)->assertForbidden();
    $this->get("/payments/{$pagB}/edit", $this->ajax)->assertForbidden();
    $this->get("/payments/v2/{$pagB}/edit")->assertForbidden();
    $this->get("/payments/add_payment/{$vendaB}", $this->ajax)->assertForbidden();
    $this->postJson("/sells/{$vendaB}/quick-payment", ['amount' => 5, 'method' => 'cash'])->assertForbidden()->assertJsonPath('msg', LojaDoUsuario::MENSAGEM);
    expect(($this->pagos)($vendaB))->toBe([25.0])->and(DB::table('transactions')->where('id', $vendaB)->value('payment_status'))->toBe('partial');

    // Na loja dela, tudo segue: 25 → 20, mais 5, mais 5 = 30; apagado o primeiro, 10.
    ($this->mudar)($pagA)->assertSessionHas('status.success', true);
    ($this->receber)($vendaA)->assertSessionHas('status.success', true);
    $this->postJson("/sells/{$vendaA}/quick-payment", ['amount' => 5, 'method' => 'cash'])->assertOk();
    expect(($this->pagos)($vendaA))->toBe([20.0, 5.0, 5.0]);
    $this->delete("/payments/{$pagA}", [], $this->ajax)->assertOk()->assertJson(['success' => true]);
    expect(($this->pagos)($vendaA))->toBe([5.0, 5.0]);

    // Quem tem todas as lojas não muda; e com a chave desligada a de A grava na B como sempre gravou.
    Lojas::entrar($this, $this->dona);
    ($this->receber)($vendaB)->assertSessionHas('status.success', true);
    ($this->ligar)(false);
    Lojas::entrar($this, $this->daA);
    ($this->mudar)($pagB)->assertSessionHas('status.success', true);
    $this->delete("/payments/{$pagB}", [], $this->ajax)->assertOk()->assertJson(['success' => true]);
    expect(($this->pagos)($vendaB))->toBe([5.0]);
});

it('UC-VLOJ-640 · o recebimento da ficha que pagou venda da loja B não se apaga pela loja A; pagamento de outra empresa segue 404', function () {
    [$vendaA] = ($this->vender)($this->a);
    [$vendaB] = ($this->vender)($this->b);
    // 30,00 na ficha: 15,00 de cada venda.
    $this->post('/payments/pay-contact-due', ['contact_id' => $this->cliente, 'due_payment_type' => 'sell', 'amount' => '30,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);
    $pai = (int) DB::table('transaction_payments')->where('payment_for', $this->cliente)->whereNull('transaction_id')->max('id');
    expect(($this->pagos)($vendaA))->toBe([25.0, 15.0])->and(($this->pagos)($vendaB))->toBe([25.0, 15.0]);
    ($this->ligar)();
    Lojas::entrar($this, $this->daA);
    $this->delete("/payments/{$pai}", [], $this->ajax)->assertForbidden();
    expect(($this->pagos)($vendaA))->toBe([25.0, 15.0])->and(($this->pagos)($vendaB))->toBe([25.0, 15.0]);

    $vizinha = $this->seededSupportClientTenant();
    [, $pagB] = ($this->vender)($this->b);
    Lojas::entrar($this, $this->usuarioComPermissoes([...$this->papel, 'access_all_locations'], $vizinha));
    ($this->mudar)($pagB)->assertNotFound();
    $this->delete("/payments/{$pagB}", [], $this->ajax)->assertNotFound();
    $this->get("/payments/{$pagB}/edit", $this->ajax)->assertNotFound(); // antes quebrava com erro 500
    expect((float) DB::table('transaction_payments')->where('id', $pagB)->value('amount'))->toBe(25.0);
});

it('UC-VLOJ-641 · nem exclui a venda da loja B, nem muda a entrega dela, na tela e pela integração; desligada, como antes', function () {
    [$vendaB, $pagB] = ($this->vender)($this->b);
    [$outraB, $pagOutra] = ($this->vender)($this->b);
    [$vendaA, $pagA] = ($this->vender)($this->a);
    // Venda com pagamento não se exclui em loja nenhuma: nas duas que serão excluídas, o pagamento sai antes.
    foreach ([$pagOutra, $pagA] as $p) {
        $this->delete("/payments/{$p}", [], $this->ajax)->assertJson(['success' => true]);
    }
    $saldo = fn (int $loja) => EstoqueFixture::currentStock($this->peca, 0, $loja);
    expect([$saldo($this->a), $saldo($this->b)])->toBe([18.0, 16.0]);
    ($this->ligar)();
    Lojas::entrar($this, $this->daA);
    foreach (["/pos/{$vendaB}", "/sells/{$vendaB}"] as $url) {
        $this->delete($url, [], $this->ajax)->assertOk()->assertJson(['success' => false, 'msg' => LojaDoUsuario::MENSAGEM]);
    }
    $this->put("/sells/update-shipping/{$vendaB}", ['shipping_status' => 'delivered'])->assertOk()->assertJson(['success' => 0, 'msg' => LojaDoUsuario::MENSAGEM]);
    Passport::actingAs($this->daA, [], 'api');
    $this->deleteJson("/connector/api/sell/{$vendaB}")->assertJson(['success' => false, 'msg' => LojaDoUsuario::MENSAGEM]);
    expect($saldo($this->b))->toBe(16.0)->and(($this->pagos)($vendaB))->toBe([25.0])->and(DB::table('transactions')->where('id', $vendaB)->value('shipping_status'))->toBeEmpty();

    auth()->shouldUse('web'); // o Passport trocou a guarda padrão
    Lojas::entrar($this, $this->daA);
    $this->delete("/pos/{$vendaA}", [], $this->ajax)->assertOk()->assertJson(['success' => true]);
    expect($saldo($this->a))->toBe(20.0)->and(DB::table('transactions')->where('id', $vendaA)->exists())->toBeFalse();
    ($this->ligar)(false);
    $this->delete("/pos/{$outraB}", [], $this->ajax)->assertOk();
    expect($saldo($this->b))->toBe(18.0);
});

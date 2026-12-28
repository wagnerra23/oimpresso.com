<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Rede de lojas: quem só tem a loja A não grava na loja B mandando o local no pedido (chave `conferir_loja_ao_gravar`).
 *
 * CONTA À MÃO: cada loja começa com 10 peças. Venda de 1, compra de 5 ou transferência de 4 feitas na loja errada
 * deixariam B em 9, 15 ou 6; recusadas, B fica em 10. Segundo caminho: nenhuma `transactions` nova na empresa.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->a = EstoqueFixture::locationId($this->biz, '-VLOJ-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-VLOJ-B-'.uniqid());
    $this->daA = Lojas::daLoja($this->usuarioComPermissoes(['sell.create', 'direct_sell.access', 'sell.update', 'sell.payments', 'purchase.create', 'purchase.update',
        'purchase.view', 'purchase.delete'], $empresa), [$this->a]);
    $this->cliente = Lojas::contato($this->biz, (int) $this->daA->id, 'customer');
    $this->fornecedor = Lojas::contato($this->biz, (int) $this->daA->id, 'supplier');
    $this->peca = EstoqueFixture::singleProduct($this->biz);
    foreach ([$this->a, $this->b] as $loja) {
        Lojas::abastecer($this->peca, 0, $loja, 10);
    }
    $this->saldo = fn (int $loja): float => EstoqueFixture::currentStock($this->peca, 0, $loja);
    $this->lancamentos = fn (): int => DB::table('transactions')->where('business_id', $this->biz)->count();
    $this->ligar = fn (bool $sim = true) => app(RegrasDaLoja::class)->definir($this->biz, 'conferir_loja_ao_gravar', $sim);

    /** Manda o pedido na loja pedida, pela rota da tela. */
    $this->gravar = function (string $oque, int $loja) {
        Lojas::entrar($this, $this->daA);

        return match ($oque) {
            'venda' => $this->post('/pos', Lojas::venda($this->peca, 0, $loja, $this->cliente)),
            'compra' => $this->post('/purchases', Lojas::compra($this->peca, 0, $loja, $this->fornecedor, 5)),
            'transferência' => $this->post('/stock-transfers', Lojas::transferencia($this->peca, [0 => 4], $loja, $loja === $this->a ? $this->b : $this->a, 'completed')),
            'ajuste' => $this->post('/stock-adjustments', [
                'location_id' => $loja, 'transaction_date' => now()->format('Y-m-d H:i'), 'adjustment_type' => 'normal', 'additional_notes' => '',
                'total_amount_recovered' => '0', 'final_total' => '20', 'ref_no' => '',
                'products' => [['product_id' => $this->peca->productId, 'variation_id' => $this->peca->variationId(), 'quantity' => '2', 'unit_price' => '10']],
            ]),
        };
    };
});

/** Loja B depois do lançamento aceito, à mão: 10 − 1, 10 + 5, 10 − 4, 10 − 2. */
const VLOJ_GRAVOU_EM_B = ['venda' => 9.0, 'compra' => 15.0, 'transferência' => 6.0, 'ajuste' => 8.0];

it('UC-VLOJ-20 · chave ligada: quem só tem a loja A não grava venda, compra, transferência nem ajuste na loja B', function (string $oque) {
    ($this->ligar)();
    $antes = ($this->lancamentos)();

    $resposta = ($this->gravar)($oque, $this->b);

    expect(($this->saldo)($this->b))->toBe(10.0, 'nada saiu nem entrou na loja B')
        ->and(($this->lancamentos)())->toBe($antes, 'nenhum lançamento novo');
    if ($oque === 'venda') {
        $resposta->assertRedirect()->assertSessionHasErrors('venda');   // a tela da venda mostra o motivo e mantém o carrinho
    } else {
        $resposta->assertRedirect()->assertSessionHasErrors('location_id');   // a tela de estoque e compra mostra o motivo no campo
    }

    // Na loja dela, grava.
    ($this->gravar)($oque, $this->a);
    expect(($this->saldo)($this->a))->toBe(VLOJ_GRAVOU_EM_B[$oque])->and(($this->lancamentos)())->toBeGreaterThan($antes);
})->with(array_keys(VLOJ_GRAVOU_EM_B));

it('UC-VLOJ-21 · chave desligada: grava na loja B como antes e deixa aviso no registro, sem dado pessoal', function (string $oque) {
    Log::spy();

    ($this->gravar)($oque, $this->b);

    expect(($this->saldo)($this->b))->toBe(VLOJ_GRAVOU_EM_B[$oque]);
    Log::shouldHaveReceived('warning')->withArgs(fn ($msg, $dados = []) => preg_match('/(loja|filial) sem permissão/', (string) $msg) === 1
        && array_diff_key($dados, ['operacao' => 1]) == ['business_id' => $this->biz, 'user_id' => (int) $this->daA->id, 'location_id' => $this->b])->once();
})->with(array_keys(VLOJ_GRAVOU_EM_B));

it('UC-VLOJ-22 · chave ligada: não edita nem devolve lançamento da loja B; na loja A, segue', function () {
    $dona = $this->usuarioComPermissoes(['access_all_locations', 'sell.create', 'direct_sell.access', 'purchase.create'], $this->seededTenant());
    $feitos = [];
    foreach ([$this->a, $this->b] as $loja) {
        Lojas::entrar($this, $dona);
        $this->post('/pos', Lojas::venda($this->peca, 0, $loja, $this->cliente, 2));
        $this->post('/purchases', Lojas::compra($this->peca, 0, $loja, $this->fornecedor, 5));
        foreach (['sell', 'purchase'] as $tipo) {
            $feitos[$loja][$tipo] = (int) DB::table('transactions')->where('business_id', $this->biz)->where('location_id', $loja)->where('type', $tipo)->max('id');
        }
    }
    expect([($this->saldo)($this->a), ($this->saldo)($this->b)])->toBe([13.0, 13.0]);   // 10 − 2 + 5
    ($this->ligar)();
    \Spatie\Permission\Models\Permission::findOrCreate('access_sell_return', 'web');
    $this->daA->givePermissionTo('access_sell_return');

    $linha = fn (int $id, string $tabela): int => (int) DB::table($tabela)->where('transaction_id', $id)->value('id');
    $editarVenda = fn (int $id, int $loja) => $this->put("/pos/{$id}", array_replace_recursive(Lojas::venda($this->peca, 0, $loja, $this->cliente, 2),
        ['staff_note' => 'conferida', 'products' => [0 => ['transaction_sell_lines_id' => $linha($id, 'transaction_sell_lines')]]]));
    $devolverVenda = fn (int $id) => $this->post('/sell-return', ['transaction_id' => $id, 'discount_type' => 'fixed', 'discount_amount' => 0, 'tax_id' => null, 'tax_amount' => 0,
        'tax_percent' => 0, 'transaction_date' => now()->format('d/m/Y H:i'), 'products' => [['sell_line_id' => $linha($id, 'transaction_sell_lines'), 'quantity' => '1', 'unit_price_inc_tax' => '20']]]);
    $devolverCompra = fn (int $id) => $this->post('/purchase-return', ['transaction_id' => $id, 'returns' => [$linha($id, 'purchase_lines') => '1']]);

    // Loja B: recusa em todas, e nada muda.
    Lojas::entrar($this, $this->daA);
    $antes = ($this->lancamentos)();
    $editarVenda($feitos[$this->b]['sell'], $this->b);
    expect(session('status.success'))->toBe(0)->and(session('status.msg'))->toBe(\App\Services\Loja\LojaDoUsuario::MENSAGEM);
    // A venda é da B, mas o pedido diz A: é da loja do pedido que o estoque sairia. Também recusa.
    $editarVenda($feitos[$this->b]['sell'], $this->a);
    expect(session('status.msg'))->toBe(\App\Services\Loja\LojaDoUsuario::MENSAGEM);
    $editarVenda($feitos[$this->a]['sell'], $this->b);
    expect(session('status.msg'))->toBe(\App\Services\Loja\LojaDoUsuario::MENSAGEM);
    $this->put('/purchases/'.$feitos[$this->b]['purchase'], Lojas::compra($this->peca, 0, $this->b, $this->fornecedor, 9))->assertRedirect()->assertSessionHasErrors('location_id');
    $devolverVenda($feitos[$this->b]['sell'])->assertForbidden();
    $devolverCompra($feitos[$this->b]['purchase'])->assertForbidden();
    expect(($this->saldo)($this->b))->toBe(13.0)->and(($this->lancamentos)())->toBe($antes);

    // Loja A: devolve 1 vendida (volta) e 1 comprada (sai) = 13.
    $devolverVenda($feitos[$this->a]['sell'])->assertOk()->assertJson(['success' => 1]);
    expect(($this->saldo)($this->a))->toBe(14.0);
    $devolverCompra($feitos[$this->a]['purchase']);
    expect(($this->saldo)($this->a))->toBe(13.0)->and(($this->saldo)($this->b))->toBe(13.0);
});

it('UC-VLOJ-23 · transferência: a origem é que tem de ser minha; o destino pode ser outra loja da empresa', function () {
    ($this->ligar)();
    $daB = Lojas::daLoja($this->usuarioComPermissoes(['purchase.create', 'purchase.update', 'purchase.view', 'purchase.delete'], $this->seededTenant()), [$this->b]);
    $situacao = function ($user, int $id, string $status) {
        Lojas::entrar($this, $user);

        return $this->postJson("/stock-transfers/update-status/{$id}", ['status' => $status])->assertOk()->json('success');
    };
    $nova = function (string $status) {
        Lojas::entrar($this, $this->daA);
        $this->post('/stock-transfers', Lojas::transferencia($this->peca, [0 => 4], $this->a, $this->b, $status));
        expect(session('status.success'))->toBe(1);

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell_transfer')->max('id');
    };

    // A da loja B não puxa mercadoria da A que nem saiu, nem mexe na situação, nem exclui.
    $id = $nova('pending');
    expect($situacao($daB, $id, 'completed'))->toBe(0)->and($situacao($daB, $id, 'in_transit'))->toBe(0);
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/stock-transfers/{$id}")->assertForbidden();
    expect([($this->saldo)($this->a), ($this->saldo)($this->b)])->toBe([10.0, 10.0]);

    // Mas recebe o que a A mandou.
    expect($situacao($this->daA, $id, 'in_transit'))->toBe(1)->and($situacao($daB, $id, 'completed'))->toBe(1);
    expect([($this->saldo)($this->a), ($this->saldo)($this->b)])->toBe([6.0, 14.0]);
});

it('UC-VLOJ-24 · [T0] nenhum lançamento cai em loja de outra empresa, com a chave desligada também', function () {
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $alheia = EstoqueFixture::locationId($vizinha, '-VLOJ-X');
    $dona = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.update', 'purchase.view'], $this->seededTenant());
    Lojas::entrar($this, $dona);
    $antes = [($this->lancamentos)(), DB::table('transactions')->where('location_id', $alheia)->count()];

    $this->post('/purchases', Lojas::compra($this->peca, 0, $alheia, $this->fornecedor, 5))->assertRedirect()->assertSessionHasErrors('location_id');
    $this->post('/stock-transfers', Lojas::transferencia($this->peca, [0 => 4], $this->a, $alheia, 'completed'))->assertRedirect()->assertSessionHasErrors('transfer_location_id');
    $this->post('/stock-transfers', Lojas::transferencia($this->peca, [0 => 4], $alheia, $this->a, 'pending'))->assertRedirect()->assertSessionHasErrors('location_id');

    expect([($this->lancamentos)(), DB::table('transactions')->where('location_id', $alheia)->count()])->toBe($antes)
        ->and(($this->saldo)($this->a))->toBe(10.0)->and(($this->saldo)($alheia))->toBe(0.0);
});

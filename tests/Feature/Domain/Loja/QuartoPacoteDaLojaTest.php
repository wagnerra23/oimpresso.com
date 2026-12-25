<?php

declare(strict_types=1);
// Cobre UC-VLOJ-790 a UC-VLOJ-794 (o que a terceira volta na empresa de demonstração mostrou).

use App\Services\Loja\MenuDaLoja;
use App\Services\Loja\RegrasDaLoja;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $this->loja = new ClienteDaLojaFixture($this);
    $this->biz = $this->loja->biz;
    $this->travelTo(now()->startOfMonth()->addDays(9)->setTime(10, 0));
    $this->papel = ['sell.create', 'sell.view', 'sell.update', 'sell.delete', 'direct_sell.view', 'direct_sell.access', 'direct_sell.delete', 'sell.payments', 'access_default_selling_price', 'access_all_locations', 'view_cash_register', 'close_cash_register'];
    $this->gerente = $this->usuarioComPermissoes([...$this->papel, 'delete_sell_payment'], $this->loja->empresa);
    $this->vendedora = $this->usuarioComPermissoes($this->papel, $this->loja->empresa);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P/Preto', 'M/Preto'], 100.0, [$this->loja->loc => 20.0]);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Quarto Pacote');
    $this->ajax = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];
    $this->vender = function (array $pago): int {
        $this->loja->como($this->gerente);
        $id = CaixaDaLoja::vender($this, $this->loja->loc, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 100)], 100, $pago, ['pay_term_number' => 30]);
        expect($id)->toBeGreaterThan(0, CaixaDaLoja::recusa());

        return $id;
    };
    $this->abrir = function (): int {
        $this->loja->como($this->gerente);
        $this->post('/cash-register', ['amount' => '0,00', 'location_id' => $this->loja->loc])->assertRedirect();

        return (int) DB::table('cash_registers')->where('user_id', $this->gerente->id)->where('status', 'open')->value('id');
    };
    $this->naGaveta = fn (int $turno): float => round((float) DB::table('cash_register_transactions')->where('cash_register_id', $turno)->whereNotNull('transaction_id')
        ->sum(DB::raw("IF(type = 'credit', amount, -1 * amount)")), 2);
});

it('UC-VLOJ-790 · a gaveta da venda oferece excluir o recebimento a quem pode, e a venda volta a dever', function () {
    $turno = ($this->abrir)();
    $venda = ($this->vender)(['cash' => 40]);
    $gaveta = $this->getJson("/sells/{$venda}/sheet-data")->assertOk()->json();
    expect($gaveta['excluir_pagamentos'])->toBe([$gaveta['payments'][0]['id']])->and($gaveta['payments'])->toHaveCount(1)->and(($this->naGaveta)($turno))->toBe(40.0);

    // Quem não pode não vê o botão, e a rota recusa.
    $this->loja->como($this->vendedora);
    expect($this->getJson("/sells/{$venda}/sheet-data")->assertOk()->json('excluir_pagamentos'))->toBe([]);
    $this->delete('/payments/'.$gaveta['payments'][0]['id'], [], $this->ajax)->assertForbidden();

    $this->loja->como($this->gerente);
    $this->delete('/payments/'.$gaveta['payments'][0]['id'], [], $this->ajax)->assertOk()->assertJson(['success' => true]);
    $depois = $this->getJson("/sells/{$venda}/sheet-data")->assertOk()->json();
    expect($depois['payments'])->toBe([])->and($depois['payment_status'])->toBe('due')->and(($this->naGaveta)($turno))->toBe(0.0);

    DB::table('transactions')->where('id', $venda)->update(['status' => 'cancelled']);
    expect($this->getJson("/sells/{$venda}/sheet-data")->json('excluir_pagamentos'))->toBe([]);
});

it('UC-VLOJ-791 · a gaveta da venda diz o tamanho e a cor da peça, e o código daquele tamanho', function () {
    $venda = ($this->vender)([]);
    $linha = $this->getJson("/sells/{$venda}/sheet-data")->assertOk()->json('lines.0');
    $variacao = DB::table('transaction_sell_lines as l')->join('variations as v', 'v.id', '=', 'l.variation_id')->where('l.transaction_id', $venda)->first(['v.id', 'v.name', 'v.sub_sku']);
    expect($linha['variacao'])->toBe($variacao->name)->and($linha['product_sku'])->toBe((string) $variacao->sub_sku);

    // Produto sem grade segue como era: sem tamanho, com o código do produto.
    DB::table('variations')->where('id', $variacao->id)->update(['name' => 'DUMMY']);
    $sem = $this->getJson("/sells/{$venda}/sheet-data")->assertOk()->json('lines.0');
    expect($sem['variacao'])->toBeNull()->and($sem['product_sku'])->toBe((string) DB::table('products as p')->join('variations as v', 'v.product_id', '=', 'p.id')->where('v.id', $variacao->id)->value('p.sku'));
});

it('UC-VLOJ-792 · devolver com "Cobrar normalmente" não diz que a cliente foi paga; em vale, diz quanto ela recebeu', function (string $opcao, float $pago, float $semPagar) {
    $venda = ($this->vender)([]);
    $this->loja->como($this->usuarioComPermissoes([...$this->papel, 'access_sell_return'], $this->loja->empresa));
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id');
    $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['financeiro' => ['opcao' => $opcao],
        'itens' => [['sell_line_id' => $linha, 'quantidade' => 1, 'motivo' => 'desistencia', 'destino_tipo' => 'estoque', 'destino_location_id' => $this->loja->loc]]])->assertOk();
    $devolucao = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])
        ->get("/vendas/devolucoes/venda/{$venda}")->assertOk()->json('props.venda.devolucao');
    expect([(float) $devolucao['total'], (float) $devolucao['pago'], (float) $devolucao['acertado_sem_pagar'], (float) $devolucao['a_pagar']])->toBe([100.0, $pago, $semPagar, 0.0]);
})->with(['cobrar normalmente' => ['cobrar', 0.0, 100.0], 'vale' => ['vale', 100.0, 0.0]]);

/**
 * CONTA À MÃO: 30,00 recebidos com o caixa fechado e, um minuto depois, 30,00 com o caixa aberto. A gaveta tem 30,00. Apagar o primeiro
 * não mexe nela; apagar o segundo zera.
 */
it('UC-VLOJ-793 · dois recebimentos iguais em menos de dois minutos: só o que entrou no caixa sai dele', function (bool $primeiroODeFora) {
    app(RegrasDaLoja::class)->definir($this->biz, 'crediario', true);
    $venda = ($this->vender)([]);
    $receber = function () use ($venda): int {
        $this->postJson("/sells/{$venda}/quick-payment", ['amount' => 30, 'method' => 'cash'])->assertOk();

        return (int) DB::table('transaction_payments')->where('transaction_id', $venda)->max('id');
    };
    $fora = $receber();
    $this->travel(60)->seconds();
    $turno = ($this->abrir)();
    $dentro = $receber();
    expect(($this->naGaveta)($turno))->toBe(30.0);

    foreach ($primeiroODeFora ? [[$fora, 30.0], [$dentro, 0.0]] : [[$dentro, 0.0], [$fora, 0.0]] as [$pagamento, $resta]) {
        $this->delete("/payments/{$pagamento}", [], $this->ajax)->assertOk()->assertJson(['success' => true]);
        expect(($this->naGaveta)($turno))->toBe($resta);
    }
})->with(['apaga primeiro o de fora' => true, 'apaga primeiro o do caixa' => false]);

it('UC-VLOJ-794 · o Fechamento do dia só fica em Vendas para quem não tem o item Caixa', function () {
    $this->mock(ModuleUtil::class)->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn () => $this->noPlano);
    $this->noPlano = true;
    $comFinanceiro = $this->usuarioComPermissoes([...$this->papel, 'financeiro.access'], $this->loja->empresa);
    $emVendas = fn ($pessoa): bool => in_array('/loja/fechamento', array_column(app(MenuDaLoja::class)->itens($pessoa), 'url'), true);
    expect($emVendas($this->gerente))->toBeFalse(); // função desligada: em lugar nenhum

    app(RegrasDaLoja::class)->definir($this->biz, 'fechamento_da_rede', true);
    expect($emVendas($comFinanceiro))->toBeFalse()->and($emVendas($this->gerente))->toBeTrue(); // sem financeiro.access não há item Caixa
    $this->noPlano = false;
    expect($emVendas($comFinanceiro))->toBeTrue(); // plano sem o módulo
});

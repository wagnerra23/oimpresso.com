<?php

declare(strict_types=1);
// Cobre UC-VLOJ-796 (caso P49: devolver o dinheiro na hora, com a saída no caixa).

use App\Services\Loja\RegrasDaLoja;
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
    $papel = ['sell.create', 'sell.view', 'direct_sell.view', 'direct_sell.access', 'access_default_selling_price', 'access_all_locations', 'view_cash_register', 'close_cash_register', 'access_sell_return'];
    $this->caixa = $this->usuarioComPermissoes([...$papel, 'sell.payments'], $this->loja->empresa);
    $this->semPagar = $this->usuarioComPermissoes($papel, $this->loja->empresa);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P/Preto'], 50.0, [$this->loja->loc => 20.0]);
    $this->loja->como($this->caixa);
    $this->post('/cash-register', ['amount' => '0,00', 'location_id' => $this->loja->loc])->assertRedirect();
    $this->turno = (int) DB::table('cash_registers')->where('user_id', $this->caixa->id)->where('status', 'open')->value('id');
    $this->balcao = (int) DB::table('contacts')->where('business_id', $this->biz)->where('is_default', 1)->value('id')
        ?: (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente padrão', 'mobile' => '', 'is_default' => 1,
            'contact_id' => 'PADRAO-'.uniqid(), 'created_by' => $this->caixa->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->vender = function (array $pago, ?int $cliente = null): int {
        $id = CaixaDaLoja::vender($this, $this->loja->loc, $cliente ?? $this->balcao, [CaixaDaLoja::linha($this->peca, 0, 2, 50)], 100, $pago, ['pay_term_number' => 30]);
        expect($id)->toBeGreaterThan(0, CaixaDaLoja::recusa());

        return $id;
    };
    $this->devolver = fn (int $venda, float $pecas, array $financeiro = ['opcao' => 'devolver', 'metodo' => 'cash']) => $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['financeiro' => $financeiro,
        'itens' => [['sell_line_id' => (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id'), 'quantidade' => $pecas, 'motivo' => 'desistencia', 'destino_tipo' => 'estoque', 'destino_location_id' => $this->loja->loc]]]);
    $this->naTela = fn (int $venda): array => $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])
        ->get("/vendas/devolucoes/venda/{$venda}")->assertOk()->json('props');
    $this->opcao = fn (int $venda): ?array => collect(($this->naTela)($venda)['financeiro']['opcoes'])->firstWhere('valor', 'devolver');
    $this->naGaveta = fn (): float => round((float) DB::table('cash_register_transactions')->where('cash_register_id', $this->turno)->where('pay_method', 'cash')->whereNotNull('transaction_id')
        ->sum(DB::raw("IF(type = 'credit', amount, -1 * amount)")), 2);
    $this->devolucoes = fn (int $venda): int => DB::table('devolucao_ocorrencias')->where('business_id', $this->biz)->where('origem_transaction_id', $venda)->whereNotNull('financeiro_aplicado_em')->count();
});

/** CONTA À MÃO: venda de 2 peças de 50,00 em dinheiro. Gaveta 100,00; volta uma peça, 50,00; volta a outra, 0,00. */
it('UC-VLOJ-796 · venda em dinheiro sem cliente: o dinheiro volta na hora, sai da gaveta e não vira conta a pagar', function () {
    $venda = ($this->vender)(['cash' => 100]);
    expect(($this->opcao)($venda))->toBeNull(); // desligada: a tela segue como era, e a rota recusa
    ($this->devolver)($venda, 1)->assertStatus(422);

    app(RegrasDaLoja::class)->definir($this->biz, 'devolver_na_hora', true);
    $tela = ($this->naTela)($venda)['financeiro'];
    expect($tela['devolver']['disponivel'])->toEqual(100)->and(array_column($tela['devolver']['formas'], 'valor'))->toContain('cash')->not->toContain('advance')->not->toContain('card')
        ->and($tela['padrao'])->not->toBe('devolver')->and(($this->opcao)($venda)['bloqueio'])->toBeNull()->and(($this->naGaveta)())->toBe(100.0);
    $titulos = DB::table('fin_titulos')->where('business_id', $this->biz)->where('tipo', 'pagar')->count();

    $id = (int) ($this->devolver)($venda, 1)->assertOk()->json('ocorrencia.id');
    expect(($this->naGaveta)())->toBe(50.0)->and(($this->naTela)($venda)['financeiro']['devolver']['disponivel'])->toEqual(50);
    ($this->devolver)($venda, 1)->assertOk();
    $d = ($this->naTela)($venda)['venda']['devolucao'];
    expect(($this->naGaveta)())->toBe(0.0)->and([(float) $d['total'], (float) $d['pago'], (float) $d['acertado_sem_pagar'], (float) $d['a_pagar']])->toBe([100.0, 100.0, 0.0, 0.0])
        ->and(DB::table('fin_titulos')->where('business_id', $this->biz)->where('tipo', 'pagar')->count())->toBe($titulos);

    // O dinheiro já saiu: cancelar a devolução é recusado e nada muda.
    $this->postJson("/vendas/devolucoes/{$id}/cancelar", ['motivo' => 'engano'])->assertStatus(422);
    expect(($this->naGaveta)())->toBe(0.0);
});

/** CONTA À MÃO: 60,00 em dinheiro e 40,00 do saldo. A primeira peça (50,00) volta em dinheiro; da segunda só restam 10,00. */
it('UC-VLOJ-796 · o que foi pago com o saldo da cliente não vira dinheiro na devolução', function () {
    app(RegrasDaLoja::class)->definir($this->biz, 'devolver_na_hora', true);
    $cliente = $this->loja->cliente('Cliente Fictícia Saldo');
    DB::table('contacts')->where('id', $cliente)->update(['balance' => 40]);
    $venda = ($this->vender)(['cash' => 60, 'advance' => 40], $cliente);
    expect(($this->naTela)($venda)['financeiro']['devolver']['disponivel'])->toEqual(60);
    ($this->devolver)($venda, 2)->assertStatus(422);
    ($this->devolver)($venda, 1)->assertOk();
    expect(($this->devolver)($venda, 1)->assertStatus(422)->json('mensagem'))->toContain('10,00');
    expect(($this->devolucoes)($venda))->toBe(1)->and(($this->naGaveta)())->toBe(10.0);
    ($this->devolver)($venda, 1, ['opcao' => 'vale'])->assertOk();
    expect((float) DB::table('contacts')->where('id', $cliente)->value('balance'))->toBe(50.0);
});

it('UC-VLOJ-796 · venda com valor a receber não devolve dinheiro, forma desconhecida é recusada e quem não paga não devolve', function () {
    app(RegrasDaLoja::class)->definir($this->biz, 'devolver_na_hora', true);
    $cliente = $this->loja->cliente('Cliente Fictícia A Prazo');
    $aberta = ($this->vender)(['cash' => 40], $cliente);
    expect(($this->opcao)($aberta)['bloqueio'])->toContain('valor a receber');
    ($this->devolver)($aberta, 1)->assertStatus(422);

    $paga = ($this->vender)(['cash' => 100]);
    foreach (['advance', 'card', 'inventada', null] as $metodo) {
        ($this->devolver)($paga, 1, ['opcao' => 'devolver', 'metodo' => $metodo])->assertStatus(422);
    }
    $this->loja->como($this->semPagar);
    expect(($this->devolver)($paga, 1)->assertStatus(422)->json('mensagem'))->toContain('permissão');
    expect(($this->devolucoes)($paga) + ($this->devolucoes)($aberta))->toBe(0)->and(($this->naGaveta)())->toBe(140.0)
        ->and(DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell_return')->whereIn('return_parent_id', [$aberta, $paga])->where('final_total', '>', 0)->count())->toBe(0);
});

/** CONTA À MÃO: 100,00 = 60,00 + 40,00 em dinheiro; 50,00 já voltaram. Sai o de 40: sobram 60 ≥ 50, pode. Sai o de 60: sobrariam 40 < 50, recusa. */
it('UC-VLOJ-811 · recebimento de venda com o dinheiro já devolvido não se exclui se o que sobra não cobre a devolução', function () {
    app(RegrasDaLoja::class)->definir($this->biz, 'devolver_na_hora', true);
    $venda = ($this->vender)(['cash' => 60, 'custom_pay_1' => 40]);
    $id = fn (string $forma): int => (int) DB::table('transaction_payments')->where('transaction_id', $venda)->where('method', $forma)->value('id');
    ($this->devolver)($venda, 1)->assertOk();
    $this->loja->como($this->usuarioComPermissoes(['sell.view', 'direct_sell.view', 'delete_sell_payment', 'access_all_locations'], $this->loja->empresa));
    $excluir = fn (int $p) => $this->delete("/payments/{$p}", [], ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json']);
    expect($this->getJson("/sells/{$venda}/sheet-data")->json('excluir_pagamentos'))->toBe([$id('custom_pay_1')]);
    expect($excluir($id('cash'))->json('success'))->toBeFalse()->and($id('cash'))->toBeGreaterThan(0);
    $excluir($id('custom_pay_1'))->assertJson(['success' => true]);
    expect($this->getJson("/sells/{$venda}/sheet-data")->json('excluir_pagamentos'))->toBe([]);
});

it('UC-S19 · devolver na hora não oferece a vaga 3 sem nome; a página aberta antes ainda grava com ela', function () {
    app(RegrasDaLoja::class)->definir($this->biz, 'devolver_na_hora', true);
    $formas = array_fill_keys(['cash', 'custom_pay_3', 'custom_pay_4'], ['is_enabled' => 1]);
    DB::table('business_locations')->where('id', $this->loja->loc)->update(['default_payment_accounts' => json_encode($formas)]);
    DB::table('business')->where('id', $this->biz)->update(['custom_labels' => null]);
    $venda = ($this->vender)(['cash' => 100]);
    $oferecidas = fn (): array => array_column(($this->naTela)($venda)['financeiro']['devolver']['formas'], 'valor');
    expect($oferecidas())->toBe(['cash', 'custom_pay_4']);
    ($this->devolver)($venda, 1, ['opcao' => 'devolver', 'metodo' => 'custom_pay_3'])->assertOk();

    DB::table('business')->where('id', $this->biz)->update(['custom_labels' => json_encode(['payments' => ['custom_pay_3' => 'Permuta']])]);
    expect($oferecidas())->toBe(['cash', 'custom_pay_3', 'custom_pay_4']);
});

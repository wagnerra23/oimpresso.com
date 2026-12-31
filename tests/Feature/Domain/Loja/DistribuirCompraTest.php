<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Dividir a compra que chegou no centro entre as lojas (chave `distribuir_compra`), pelas rotas de /loja/distribuir-compra.
 *
 * CONTA À MÃO: a compra traz 10 M e 7 P para o centro. O centro já tinha 5 M de antes (não entram na divisão).
 *   vendas em 60 dias: M → loja A 3, loja B 1, centro 0 → 10 × 3/4 = 7,5 e 2,5 → A 7 + 1 (maior sobra, empate: a primeira) = 8, B 2
 *                      P → ninguém vendeu P: vale a venda do produto (3 e 1) → 5,25 e 1,75 → A 5, B 2
 *   mínimo: B de M está com 1, mínimo 2, máximo 6 → falta 5
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $selo = uniqid();
    foreach (['centro' => '0CENTRO', 'a' => 'A', 'b' => 'B'] as $k => $nome) {
        $this->{$k} = EstoqueFixture::locationId($this->biz, "-DIV-{$nome}-{$selo}");
    }
    $todas = DB::table('business_locations')->where('business_id', $this->biz)->whereNotIn('id', [$this->centro, $this->a, $this->b]);
    $todas->update(['is_active' => 0]); // só as três lojas do cenário
    $this->gerente = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.view', 'purchase.update', 'sell.create', 'direct_sell.access'], $this->empresa);
    Colecao::ligar($this->biz, ['distribuir_compra']);
    Lojas::entrar($this, $this->gerente);
    $this->peca = Colecao::peca($this->biz, 'Polo DIV '.$selo, null, ['M', 'P']);
    [$this->m, $this->p] = array_column($this->peca->variations, 'variation_id');
    $cliente = Lojas::contato($this->biz, (int) $this->gerente->id, 'customer');
    foreach ([[$this->a, 3, 3], [$this->b, 2, 1]] as [$loja, $tem, $vende]) {
        Colecao::receber($this->peca, 0, $loja, $tem);
        $this->post('/pos', Lojas::venda($this->peca, 0, $loja, $cliente, $vende));
    }
    Colecao::receber($this->peca, 0, $this->centro, 5);
    $fornecedor = Lojas::contato($this->biz, (int) $this->gerente->id, 'supplier');
    $linha = fn (int $v, int $q) => ['product_id' => $this->peca->productId, 'variation_id' => $v, 'quantity' => (string) $q, 'pp_without_discount' => '10', 'discount_percent' => '0', 'item_tax' => '0', 'tax_id' => '', 'purchase_price' => '10', 'purchase_price_inc_tax' => '10', 'purchase_line_tax_id' => ''];
    $this->post('/purchases', Lojas::compra($this->peca, 0, $this->centro, $fornecedor, 1, ['purchases' => [$linha($this->m, 10), $linha($this->p, 7)], 'total_before_tax' => '170', 'final_total' => '170']))->assertSessionHas('status.success', 1);
    $this->compra = (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'purchase')->max('id');

    $this->abrir = fn () => Colecao::props($this, "/loja/distribuir-compra?compra={$this->compra}", 'Loja/DistribuirCompra/Index')['aberta'];
    $this->linhas = fn () => collect(($this->abrir)()['linhas'])->keyBy('grade');
    $this->dividir = fn (array $celulas) => $this->withHeader('X-Chave-De-Envio', uniqid('env-'))->postJson("/loja/distribuir-compra/{$this->compra}", ['celulas' => array_map(fn ($c) => ['location_id' => $c[0], 'variation_id' => $c[1], 'quantidade' => $c[2]], $celulas)]);
    $this->saldo = fn (int $i, int $loja) => EstoqueFixture::currentStock($this->peca, $i, $loja);
});

it('UC-VLOJ-330 · sugere pela venda de cada loja e pelo mínimo, só com o que a compra trouxe', function () {
    DB::table('loja_minimo_maximo')->insert(['business_id' => $this->biz, 'location_id' => $this->b, 'product_id' => $this->peca->productId, 'variation_id' => $this->m, 'minimo' => 2, 'maximo' => 6]);
    $l = ($this->linhas)();
    expect([(float) $l['M']['chegou'], (float) $l['M']['para_dividir'], (float) $l['P']['para_dividir']])->toBe([10.0, 10.0, 7.0])
        ->and($l['M']['vendas'])->toEqual([$this->a => 8, $this->b => 2])->and($l['P']['vendas'])->toEqual([$this->a => 5, $this->b => 2])
        ->and($l['M']['minimo'])->toEqual([$this->b => 5])->and($l['P']['minimo'])->toEqual([]);
    expect(array_column(Colecao::props($this, '/loja/distribuir-compra')['compras'], 'id'))->toContain($this->compra);
});

it('UC-VLOJ-331 · gera uma transferência pendente por loja, de uma vez; concluir leva as peças, e a rede não ganha nem perde', function () {
    $refs = ($this->dividir)([[$this->a, $this->m, 6], [$this->a, $this->p, 5], [$this->b, $this->m, 2]])->assertOk()->json('transferencias');
    $t = DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell_transfer')->whereIn('ref_no', $refs)->orderBy('id')->get();
    expect($t->map(fn ($x) => [$x->status, (int) $x->location_id, (float) $x->final_total])->all())->toBe([['pending', $this->centro, 110.0], ['pending', $this->centro, 20.0]]);
    expect(($this->saldo)(0, $this->centro))->toBe(15.0); // pendente ainda não mexe

    $l = ($this->linhas)();
    expect([(float) $l['M']['para_dividir'], (float) $l['P']['para_dividir']])->toBe([2.0, 2.0]); // o resto da compra, sem os 5 M de antes
    foreach ($t as $x) {
        $this->postJson("/stock-transfers/update-status/{$x->id}", ['status' => 'completed'])->assertOk()->assertJson(['success' => 1]);
    }
    // M: centro 15 − 8 = 7, A 0 + 6, B 1 + 2 · P: centro 7 − 5 = 2, A 5. Segundo caminho: a rede tem 16 M e 7 P antes e depois.
    expect([($this->saldo)(0, $this->centro), ($this->saldo)(0, $this->a), ($this->saldo)(0, $this->b)])->toBe([7.0, 6.0, 3.0])
        ->and([($this->saldo)(1, $this->centro), ($this->saldo)(1, $this->a)])->toBe([2.0, 5.0])->and((float) ($this->linhas)()['M']['para_dividir'])->toBe(2.0);
});

it('UC-VLOJ-332 · passar do que a compra trouxe recusa tudo; nenhuma transferência nasce pela metade', function () {
    $antes = DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell_transfer')->count();
    expect(($this->dividir)([[$this->a, $this->p, 5], [$this->b, $this->p, 3]])->assertStatus(422)->json('errors.geral.0'))->toContain('só há 7');
    ($this->dividir)([[$this->a, $this->m, 11]])->assertStatus(422); // há 15 no centro, mas a compra trouxe 10
    ($this->dividir)([[$this->centro, $this->m, 1]])->assertStatus(422);
    ($this->dividir)([[$this->a, $this->m, 1], [$this->a, $this->m, 1]])->assertStatus(422);
    ($this->dividir)([[$this->a, $this->m, 10]])->assertOk();
    ($this->dividir)([[$this->b, $this->m, 1]])->assertStatus(422); // já foi toda
    expect(DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell_transfer')->count())->toBe($antes + 1);
});

it('UC-VLOJ-333 · só com a chave, a permissão e nas lojas da pessoa; a vizinha não vê nem divide', function () {
    $doA = Lojas::daLoja($this->usuarioComPermissoes(['purchase.create'], $this->empresa), [$this->a]);
    Lojas::entrar($this, $doA);
    expect(($this->abrir)())->toBeNull();
    ($this->dividir)([[$this->a, $this->m, 1]])->assertNotFound();

    $vizinha = $this->seededSupportClientTenant();
    Colecao::ligar((int) $vizinha->id, ['distribuir_compra']);
    Lojas::entrar($this, $this->usuarioComPermissoes(['access_all_locations', 'purchase.create'], $vizinha));
    expect(($this->abrir)())->toBeNull();
    ($this->dividir)([[$this->a, $this->m, 1]])->assertNotFound();

    Lojas::entrar($this, $this->usuarioComPermissoes(['purchase.view'], $this->empresa));
    $this->get('/loja/distribuir-compra')->assertForbidden();
    Colecao::ligar($this->biz, ['distribuir_compra'], false);
    Lojas::entrar($this, $this->gerente);
    $this->get('/loja/distribuir-compra')->assertNotFound();
});

it('UC-VLOJ-605 · seis cliques em dividir a compra geram uma transferência só', function () {
    $corpo = ['celulas' => [['location_id' => $this->a, 'variation_id' => $this->m, 'quantidade' => 1]]];
    $refs = array_map(fn () => $this->withHeader('X-Chave-De-Envio', 'clique-divisao')->postJson("/loja/distribuir-compra/{$this->compra}", $corpo)->assertOk()->json('transferencias.0'), range(1, 6));
    expect(array_unique($refs))->toHaveCount(1)->and(DB::table('loja_distribuicoes')->where('compra_id', $this->compra)->count())->toBe(1);
});

it('UC-EST-95 · quem não vê o custo divide a compra sem recebê-lo', function () {
    expect(collect(($this->abrir)()['linhas'])->pluck('custo')->filter()->all())->not->toBeEmpty();
    app(App\Services\Suprimentos\RegrasDeSuprimentos::class)->definir($this->biz, 'custo_so_para_quem_ve', true);
    expect(collect(($this->abrir)()['linhas'])->pluck('custo')->unique()->values()->all())->toBe([null]);
});

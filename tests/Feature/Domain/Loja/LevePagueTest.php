<?php

declare(strict_types=1);
// Cobre UC-VLOJ-200 a UC-VLOJ-208 (campanha "leve 3, pague 2" no caixa, conferida no servidor).

use App\Services\Loja\LevePague;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * As peças mais baratas do grupo saem de graça e o que foi pago se reparte entre todas (P60).
 *
 * Conta de partida, à mão: blusas de 100, 80 e 60, leve 3 pague 2. A de 60 sai de graça: 240 − 60 = 180,00, que é 75% de
 * 240. Cada peça fica por 75% do preço: 75,00, 60,00 e 45,00 (soma 180,00).
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->lojaB = EstoqueFixture::locationId($this->biz, '-VLOJ-B');
    $this->vendedora = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $empresa);
    $this->gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'discount.view', 'discount.manage'], $empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $dono = EstoqueFixture::userId($this->biz);
    $this->categoria = (int) DB::table('categories')->insertGetId(['business_id' => $this->biz, 'name' => 'Blusas G', 'category_type' => 'product',
        'parent_id' => 0, 'created_by' => $dono, 'created_at' => now(), 'updated_at' => now()]);
    $this->nova = fn (float $preco) => CaixaDaLoja::peca($this->biz, ['U'], $preco,
        [$this->loja => 20.0, $this->lojaB => 20.0], ['category_id' => $this->categoria]);
    [$this->a, $this->b, $this->c] = [($this->nova)(100.0), ($this->nova)(80.0), ($this->nova)(60.0)];
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'leve_pague', true);
    CaixaDaLoja::entrar($this, $this->vendedora);
    // Cadastro pela tela, com a gerente.
    $this->campanha = function (array $mais = []): int {
        CaixaDaLoja::entrar($this, $this->gerente);
        $id = (int) $this->postJson('/descontos/loja/campanhas', $mais + ['nome' => 'Leve 3 pague 2 em blusas', 'leva' => 3, 'paga' => 2,
            'inicio' => now()->subDay()->format('Y-m-d\TH:i'), 'fim' => now()->addDay()->format('Y-m-d\TH:i'), 'tipo' => 'categoria',
            'alvos' => [$this->categoria]])->assertOk()->json('id');
        CaixaDaLoja::entrar($this, $this->vendedora);

        return $id;
    };
    // A conta que a tela pede ao mudar o carrinho.
    $this->conta = fn (array $linhas, array $mais = []) => $this->postJson('/sells/descontos-da-loja', $mais + ['products' => $linhas,
        'location_id' => $this->loja, 'contact_id' => $this->cliente, 'discount_type' => 'percentage', 'discount_amount' => 0]);
    $this->pago = fn (int $venda, object $peca) => DB::table('transaction_sell_lines')->where('transaction_id', $venda)
        ->where('variation_id', $peca->variations[0]['variation_id'])->orderBy('id')->get()
        ->map(fn ($l) => [(float) $l->quantity, (float) $l->unit_price_before_discount, (float) $l->line_discount_amount, (float) $l->unit_price_inc_tax])->all();
    $this->somaDasLinhas = fn (int $venda) => round((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->sum(DB::raw('quantity * unit_price_inc_tax')), 4);
});

it('UC-VLOJ-200 · leve 3 pague 2: a peça de 60 sai de graça, a venda fecha em 180,00 e cada linha guarda o valor pago', function () {
    $campanha = ($this->campanha)();
    $linhas = [CaixaDaLoja::linha($this->a, 0, 1, 100), CaixaDaLoja::linha($this->b, 0, 1, 80), CaixaDaLoja::linha($this->c, 0, 1, 60)];
    ($this->conta)($linhas)->assertOk()->assertJsonPath('leve_pague.desconto', 60)
        ->assertJsonPath('leve_pague.campanhas.0.gratis', 1)->assertJsonPath('leve_pague.campanhas.0.pecas', 3);

    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, $linhas, 180, ['cash' => 180], ['leve_pague_desconto' => 60]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    // [quantidade, preço cheio, desconto por peça, pago por peça]
    expect(($this->pago)($venda, $this->a))->toBe([[1.0, 100.0, 25.0, 75.0]])
        ->and(($this->pago)($venda, $this->b))->toBe([[1.0, 80.0, 20.0, 60.0]])
        ->and(($this->pago)($venda, $this->c))->toBe([[1.0, 60.0, 15.0, 45.0]]);
    // Segundo caminho: linhas × total × pagamento, e o saldo é o que entrou menos o que saiu.
    $t = DB::table('transactions')->find($venda);
    expect(($this->somaDasLinhas)($venda))->toBe(180.0)
        ->and((float) $t->final_total)->toBe(180.0)->and((float) $t->total_before_tax)->toBe(180.0)->and($t->payment_status)->toBe('paid')
        ->and((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBe(180.0)
        ->and(EstoqueFixture::currentStock($this->c, 0, $this->loja))->toBe(19.0);
    $uso = DB::table('leve_pague_vendas')->where('transaction_id', $venda)->first();
    expect([(int) $uso->campanha_id, (int) $uso->pecas, (int) $uso->gratis, (float) $uso->desconto])->toBe([$campanha, 3, 1, 60.0]);
});

it('UC-VLOJ-201 · a troca credita o que foi pago por peça, e devolver as três devolve 180,00 exatos', function () {
    ($this->campanha)();
    $linhas = [CaixaDaLoja::linha($this->a, 0, 1, 100), CaixaDaLoja::linha($this->b, 0, 1, 80), CaixaDaLoja::linha($this->c, 0, 1, 60)];
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, $linhas, 180, ['cash' => 180], ['leve_pague_desconto' => 60]);
    $devolver = fn (array $pecas) => $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['financeiro' => ['opcao' => 'vale'],
        'itens' => array_map(fn ($p) => ['sell_line_id' => (int) CaixaDaLoja::gravada($venda, $p->variations[0]['variation_id'])->id, 'quantidade' => 1,
            'motivo' => 'desistencia'], $pecas)])->assertOk()->json('ocorrencia.total');

    // A peça "de graça" volta por 45,00: nem 60,00 (não foi isso que ela pagou), nem zero.
    expect((float) $devolver([$this->c]))->toBe(45.0)
        ->and((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'))->toBe(45.0);
    expect((float) $devolver([$this->a, $this->b]))->toBe(135.0);
    // Segundo caminho: o saldo da cliente é o que ela pagou, sem centavo a mais.
    expect((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'))->toBe(180.0);
});

it('UC-VLOJ-202 · conta que não fecha em centavos parte a linha: 3 peças de 100,00 por 200,00 viram 2 × 66,67 e 1 × 66,66', function () {
    ($this->campanha)();
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->a, 0, 3, 100)], 200, ['cash' => 200], ['leve_pague_desconto' => 100]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    expect(($this->pago)($venda, $this->a))->toBe([[2.0, 100.0, 33.33, 66.67], [1.0, 100.0, 33.34, 66.66]])
        ->and(($this->somaDasLinhas)($venda))->toBe(200.0)
        ->and(EstoqueFixture::currentStock($this->a, 0, $this->loja))->toBe(17.0);
    // Devolver as três peças: 2 × 66,67 + 66,66 = 200,00.
    $ids = DB::table('transaction_sell_lines')->where('transaction_id', $venda)->orderBy('id')->pluck('id');
    $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['financeiro' => ['opcao' => 'vale'], 'itens' => [
        ['sell_line_id' => $ids[0], 'quantidade' => 2, 'motivo' => 'desistencia'], ['sell_line_id' => $ids[1], 'quantidade' => 1, 'motivo' => 'desistencia']]])
        ->assertOk()->assertJsonPath('ocorrencia.total', 200);
});

it('UC-VLOJ-203 · quantas saem de graça: 2 peças nenhuma, 4 uma, 7 duas, sempre as mais baratas da venda', function () {
    ($this->campanha)();
    $gratis = fn (array $linhas) => array_values(($this->conta)($linhas)->assertOk()->json('leve_pague.campanhas.0') ? [
        ($r = ($this->conta)($linhas)->json('leve_pague'))['campanhas'][0]['gratis'], (float) $r['desconto']] : [0, 0.0]);
    $l = fn ($p, $q, $preco) => CaixaDaLoja::linha($p, 0, $q, $preco);
    expect($gratis([$l($this->a, 1, 100), $l($this->b, 1, 80)]))->toBe([0, 0.0])
        // 100 + 80 + 60 + 60: uma de graça, a de 60.
        ->and($gratis([$l($this->a, 1, 100), $l($this->b, 1, 80), $l($this->c, 2, 60)]))->toBe([1, 60.0])
        // 3 de 100, 2 de 80, 2 de 60 = 7 peças, dois grupos: as duas de 60.
        ->and($gratis([$l($this->a, 3, 100), $l($this->b, 2, 80), $l($this->c, 2, 60)]))->toBe([2, 120.0])
        // 6 peças com uma só de 60: a de 60 e uma de 80.
        ->and($gratis([$l($this->a, 3, 100), $l($this->b, 2, 80), $l($this->c, 1, 60)]))->toBe([2, 140.0]);
    // Peça de outra categoria não conta para o grupo.
    $fora = CaixaDaLoja::peca($this->biz, ['U'], 10.0, [$this->loja => 5.0]);
    expect($gratis([$l($this->a, 1, 100), $l($this->b, 1, 80), $l($fora, 1, 10)]))->toBe([0, 0.0]);
});

it('UC-VLOJ-204 · o servidor confere: tela com desconto a mais, a menos ou de campanha vencida é recusada e nada grava', function () {
    $campanha = ($this->campanha)();
    $linhas = [CaixaDaLoja::linha($this->a, 0, 1, 100), CaixaDaLoja::linha($this->b, 0, 1, 80), CaixaDaLoja::linha($this->c, 0, 1, 60)];
    $tentar = fn (float $total, float $desconto) => CaixaDaLoja::vender($this, $this->loja, $this->cliente, $linhas, $total, ['cash' => $total], ['leve_pague_desconto' => $desconto]);
    expect($tentar(140, 100))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('agora é R$ 60,00');
    expect($tentar(240, 0))->toBe(0);
    // Desconto certo, mas o total mandado é menor que a conta.
    expect($tentar(150, 60))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('não bate');
    DB::table('leve_pague_campanhas')->where('id', $campanha)->update(['fim' => now()->subMinute()]);
    expect($tentar(180, 60))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('agora é R$ 0,00');
    expect(DB::table('leve_pague_vendas')->where('business_id', $this->biz)->count())->toBe(0)
        ->and(EstoqueFixture::currentStock($this->a, 0, $this->loja))->toBe(20.0);
    // Sem a campanha, a mesma venda sai pelo preço cheio.
    expect($tentar(240, 0))->toBeGreaterThan(0, CaixaDaLoja::recusa());
});

it('UC-VLOJ-205 · não soma com a promoção da peça: vale o que dá a conta menor para a cliente', function () {
    ($this->campanha)();
    $this->regras->definir($this->biz, 'promocao_no_caixa', true);
    // A de 60 está em promoção por 50 (perde 10 se voltar ao cheio). Voltando, o grupo dá 60 de graça: 60 − 10 = 50 a menos.
    $promo = CaixaDaLoja::promocao($this->biz, $this->loja, 'fixed', 10, [], [$this->c->variations[0]['variation_id']]);
    $linhas = [CaixaDaLoja::linha($this->a, 0, 1, 100), CaixaDaLoja::linha($this->b, 0, 1, 80), CaixaDaLoja::linha($this->c, 0, 1, 50)];
    ($this->conta)($linhas)->assertJsonPath('leve_pague.desconto', 50);
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, $linhas, 180, ['cash' => 180], ['leve_pague_desconto' => 50]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    // Paga 180 de 240: a peça volta ao cheio (60), fica por 45 e perde a marca da promoção.
    expect(($this->pago)($venda, $this->c))->toBe([[1.0, 60.0, 15.0, 45.0]])
        ->and(CaixaDaLoja::gravada($venda, $this->c->variations[0]['variation_id'])->discount_id)->toBeNull()
        ->and(($this->somaDasLinhas)($venda))->toBe(180.0);

    // Promoção forte: a de 100 por 20 (perderia 80 para ganhar 60). Fica a promoção e o leve e pague não entra.
    DB::table('discounts')->where('id', $promo)->update(['discount_amount' => 80]);
    DB::table('discount_variations')->where('discount_id', $promo)->update(['variation_id' => $this->a->variations[0]['variation_id']]);
    $linhas = [CaixaDaLoja::linha($this->a, 0, 1, 20), CaixaDaLoja::linha($this->b, 0, 1, 80), CaixaDaLoja::linha($this->c, 0, 1, 60)];
    ($this->conta)($linhas)->assertJsonPath('leve_pague.desconto', 0);
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, $linhas, 160, ['cash' => 160], ['leve_pague_desconto' => 0]);
    expect((int) CaixaDaLoja::gravada($venda, $this->a->variations[0]['variation_id'])->discount_id)->toBe($promo)
        ->and(($this->somaDasLinhas)($venda))->toBe(160.0);
});

it('UC-VLOJ-206 · o desconto da campanha não conta no limite da vendedora; o que ela dá por cima, conta', function () {
    ($this->campanha)();
    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', true);
    $this->vendedora->forceFill(['max_sales_discount_percent' => 10])->save();
    $linhas = [CaixaDaLoja::linha($this->a, 0, 1, 100), CaixaDaLoja::linha($this->b, 0, 1, 80), CaixaDaLoja::linha($this->c, 0, 1, 60)];
    // 25% de campanha + 10% dela sobre os 180: 180 − 18 = 162,00.
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, $linhas, 162, ['cash' => 162], ['leve_pague_desconto' => 60, 'discount_amount' => 10]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())
        ->and((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(162.0);
    // Segundo caminho: linhas (180) menos 10% = 162.
    expect(round(($this->somaDasLinhas)($venda) * 0.9, 2))->toBe(162.0);
    // 11% passa do limite.
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, $linhas, 160.2, ['cash' => 160.2], ['leve_pague_desconto' => 60, 'discount_amount' => 11]))->toBe(0)
        ->and(CaixaDaLoja::recusa())->toContain('acima do seu limite de 10%');
    // Desconto dela no item (8,00 na linha de 80) entra no valor pago e na repartição: 100 + 72 + 60 = 232 − 60 = 172.
    $linhas[1] = CaixaDaLoja::linha($this->b, 0, 1, 80, 8);
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, $linhas, 172, ['cash' => 172], ['leve_pague_desconto' => 60]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->somaDasLinhas)($venda))->toBe(172.0);
});

it('UC-VLOJ-207 · chave desligada, outra loja e empresa vizinha: a venda e o cadastro são como antes', function () {
    ($this->campanha)(['location_id' => $this->loja]);
    $linhas = [CaixaDaLoja::linha($this->a, 0, 1, 100), CaixaDaLoja::linha($this->b, 0, 1, 80), CaixaDaLoja::linha($this->c, 0, 1, 60)];
    ($this->conta)($linhas, ['location_id' => $this->lojaB])->assertJsonPath('leve_pague.desconto', 0);

    $this->regras->definir($this->biz, 'leve_pague', false);
    ($this->conta)($linhas)->assertNotFound();
    $this->get('/descontos/loja')->assertForbidden();
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, $linhas, 240, ['cash' => 240]);
    expect(($this->pago)($venda, $this->c))->toBe([[1.0, 60.0, 0.0, 60.0]])
        ->and(DB::table('leve_pague_vendas')->where('transaction_id', $venda)->count())->toBe(0);

    // A vizinha liga a chave e não enxerga a campanha nem as peças da 98.
    $vizinhaId = (int) $this->vizinha->id;
    $this->regras->definir($vizinhaId, 'leve_pague', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'discount.manage'], $this->vizinha));
    ($this->conta)($linhas)->assertOk()->assertJsonPath('leve_pague.desconto', 0);
    $corpo = ['nome' => 'X', 'leva' => 3, 'paga' => 2, 'inicio' => now()->format('Y-m-d\TH:i'), 'fim' => now()->addDay()->format('Y-m-d\TH:i'), 'tipo' => 'categoria', 'alvos' => [$this->categoria]];
    $this->postJson('/descontos/loja/campanhas', $corpo)->assertUnprocessable()->assertJsonValidationErrors(['alvos.0']);
    $daOutra = (int) DB::table('leve_pague_campanhas')->where('business_id', $this->biz)->value('id');
    $this->postJson("/descontos/loja/campanha/{$daOutra}/alternar", ['ligar' => false])->assertNotFound();
    expect((int) DB::table('leve_pague_campanhas')->where('id', $daOutra)->value('ativa'))->toBe(1);
});

it('UC-VLOJ-208 · cadastro: a tela lista com o resultado, recusa regra sem sentido, e quem só vê não grava', function () {
    $id = ($this->campanha)();
    $linhas = [CaixaDaLoja::linha($this->a, 0, 1, 100), CaixaDaLoja::linha($this->b, 0, 1, 80), CaixaDaLoja::linha($this->c, 0, 1, 60)];
    CaixaDaLoja::vender($this, $this->loja, $this->cliente, $linhas, 180, ['cash' => 180], ['leve_pague_desconto' => 60]);
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->get('/descontos/loja')->assertOk()->assertInertia(fn ($p) => $p->component('Discount/Loja')->where('cupons', null)
        ->where('campanhas.0.id', $id)->where('campanhas.0.vendas', 1)->where('campanhas.0.desconto', 60)->where('campanhas.0.alvos.0.nome', 'Blusas G')->etc());
    $corpo = ['nome' => 'X', 'leva' => 3, 'paga' => 3, 'inicio' => '2026-12-24T10:00', 'fim' => '2026-12-24T09:00', 'tipo' => 'categoria', 'alvos' => []];
    $this->postJson('/descontos/loja/campanhas', $corpo)->assertUnprocessable()->assertJsonValidationErrors(['paga', 'fim', 'alvos']);
    $this->postJson("/descontos/loja/campanha/{$id}/alternar", ['ligar' => false])->assertOk();
    ($this->conta)($linhas)->assertJsonPath('leve_pague.desconto', 0);

    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['discount.view'], $this->seededTenant()));
    $this->get('/descontos/loja')->assertOk()->assertInertia(fn ($p) => $p->where('podeEditar', false)->etc());
    $this->postJson("/descontos/loja/campanha/{$id}/alternar", ['ligar' => true])->assertForbidden();
});

it('UC-VLOJ-202 · a repartição nunca perde nem cria centavo, em 300 carrinhos sorteados', function () {
    ($this->campanha)();
    $calculo = app(LevePague::class);
    mt_srand(208);
    $vars = [$this->a->variations[0]['variation_id'], $this->b->variations[0]['variation_id'], $this->c->variations[0]['variation_id']];
    for ($n = 0; $n < 300; $n++) {
        $linhas = [];
        $pecas = [];
        for ($i = 0, $q = mt_rand(1, 6); $i < $q; $i++) {
            $qtd = mt_rand(1, 5);
            $unit = mt_rand(1, 19999);
            $linhas[$i] = ['variacao' => $vars[$i % 3], 'qtd' => $qtd, 'pago' => $qtd * $unit, 'cheio' => $qtd * $unit];
            array_push($pecas, ...array_fill(0, $qtd, $unit));
        }
        // Segundo caminho: abre peça por peça, ordena e soma as mais baratas.
        sort($pecas);
        $esperado = array_sum(array_slice($pecas, 0, intdiv(count($pecas), 3)));
        $r = $calculo->calcular($this->biz, $this->loja, $linhas);
        expect(array_sum(array_column($r['usos'], 'desconto')))->toBe($esperado);
        if ($esperado > 0) {
            expect(array_sum($r['linhas']))->toBe(array_sum(array_column($linhas, 'pago')) - $esperado)->and(min($r['linhas']))->toBeGreaterThanOrEqual(0);
        }
    }
});

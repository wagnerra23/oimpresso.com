<?php

declare(strict_types=1);
// Cobre UC-VLOJ-469 (M24: regra de promoções no caixa: prioridade, não acumular, por loja; promoção, leve e pague e cupom juntos).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * Peças de 100, 80 e 60 na mesma categoria. Na loja A, a de 100 tem 10% (prioridade 1) e 25% (prioridade 5): sai a 75,00.
 * Nas duas lojas vale "leve 3, pague 2" na categoria e o cupom de 10% que não soma com promoção.
 *
 *   A, peças de 100 e 80: 75 + 80 = 155,00. O cupom daria 18,00 (10% de 180), menos que os 25,00 da promoção: recusado.
 *   B, as mesmas: 180 − 18 = 162,00 com o cupom, porque lá não há promoção.
 *   A, as três: promoção dá 215,00; leve e pague dá 240 − 60 = 180,00. Vale o menor, e a promoção não soma.
 */
uses(DatabaseTransactions::class);

it('UC-VLOJ-469 · prioridade, não acumular e por loja, com as três promoções ligadas e as vendas gravadas', function () {
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $biz = (int) $empresa->id;
    [$a, $b] = [EstoqueFixture::locationId($biz, '-PROMO-A'), EstoqueFixture::locationId($biz, '-PROMO-B')];
    $vendedora = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $empresa);
    $gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'discount.view', 'discount.manage'], $empresa);
    $cliente = CaixaDaLoja::cliente($biz);
    $categoria = (int) DB::table('categories')->insertGetId(['business_id' => $biz, 'name' => 'Blusas M24', 'category_type' => 'product', 'parent_id' => 0, 'created_by' => $gerente->id, 'created_at' => now(), 'updated_at' => now()]);
    [$p100, $p80, $p60] = array_map(fn ($preco) => CaixaDaLoja::peca($biz, ['U'], (float) $preco, [$a => 20.0, $b => 20.0], ['category_id' => $categoria]), [100, 80, 60]);
    foreach (['promocao_no_caixa', 'leve_pague', 'cupom'] as $regra) {
        app(RegrasDaLoja::class)->definir($biz, $regra, true);
    }

    // Cadastro pelas telas.
    CaixaDaLoja::entrar($this, $gerente);
    $quando = ['starts_at' => now()->subDay()->format('d/m/Y H:i'), 'ends_at' => now()->addDay()->format('d/m/Y H:i')];
    foreach ([['Dez por cento', 1, 10], ['Vinte e cinco', 5, 25]] as [$nome, $prioridade, $valor]) {
        $this->post('/discount', $quando + ['name' => $nome, 'location_id' => $a, 'priority' => $prioridade, 'discount_type' => 'percentage', 'discount_amount' => $valor, 'is_active' => 1, 'variation_ids' => [$p100->variations[0]['variation_id']]]);
    }
    $forte = (int) DB::table('discounts')->where('business_id', $biz)->where('name', 'Vinte e cinco')->value('id');
    expect(DB::table('discounts')->where('business_id', $biz)->where('location_id', $a)->count())->toBe(2);
    $this->postJson('/descontos/loja/campanhas', ['nome' => 'Leve 3 pague 2', 'leva' => 3, 'paga' => 2, 'inicio' => now()->subDay()->format('Y-m-d\TH:i'), 'fim' => now()->addDay()->format('Y-m-d\TH:i'), 'tipo' => 'categoria', 'alvos' => [$categoria]])->assertOk();
    $this->postJson('/descontos/loja/cupons', ['codigo' => 'DEZ', 'tipo' => 'percentual', 'valor' => 10, 'acumula_promocao' => false])->assertOk();

    CaixaDaLoja::entrar($this, $vendedora);
    $conta = fn (int $loja, array $linhas, string $cupom = '') => $this->postJson('/sells/descontos-da-loja', ['products' => $linhas, 'location_id' => $loja, 'contact_id' => $cliente, 'discount_type' => 'percentage', 'discount_amount' => 0, 'cupom_codigo' => $cupom])->assertOk();
    $preco = fn (int $loja) => CaixaDaLoja::precoNaTela(CaixaDaLoja::buscar($this, (string) DB::table('products')->where('id', $p100->productId)->value('name'), $loja)[$p100->variations[0]['variation_id']]);
    expect([$preco($a), $preco($b)])->toBe([75.0, 100.0]);

    // Loja A, duas peças: só a de maior prioridade; o cupom, que daria menos, é recusado.
    $duasA = [CaixaDaLoja::linha($p100, 0, 1, 75), CaixaDaLoja::linha($p80, 0, 1, 80)];
    $conta($a, $duasA, 'DEZ')->assertJsonPath('cupom.ok', false)->assertJsonPath('cupom.motivo', 'promocao_maior')->assertJsonPath('leve_pague.desconto', 0);
    $venda = CaixaDaLoja::vender($this, $a, $cliente, $duasA, 155, ['cash' => 155], ['leve_pague_desconto' => 0]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and((int) CaixaDaLoja::gravada($venda, $p100->variations[0]['variation_id'])->discount_id)->toBe($forte);

    // Loja B, as mesmas duas: sem promoção, o cupom vale.
    $duasB = [CaixaDaLoja::linha($p100, 0, 1, 100), CaixaDaLoja::linha($p80, 0, 1, 80)];
    $conta($b, $duasB, 'DEZ')->assertJsonPath('cupom.ok', true)->assertJsonPath('cupom.desconto', 18.0);
    $venda = CaixaDaLoja::vender($this, $b, $cliente, $duasB, 162, ['cash' => 162], ['leve_pague_desconto' => 0, 'cupom_codigo' => 'DEZ', 'cupom_desconto' => 18]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(162.0)
        ->and(CaixaDaLoja::gravada($venda, $p100->variations[0]['variation_id'])->discount_id)->toBeNull();

    // Loja A, as três: o leve e pague dá a conta menor e a promoção sai da peça. A tela soma 215; faltam 35 para 180.
    $tres = [...$duasA, CaixaDaLoja::linha($p60, 0, 1, 60)];
    $conta($a, $tres)->assertJsonPath('leve_pague.desconto', 35);
    $venda = CaixaDaLoja::vender($this, $a, $cliente, $tres, 180, ['cash' => 180], ['leve_pague_desconto' => 35]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(CaixaDaLoja::gravada($venda, $p100->variations[0]['variation_id'])->discount_id)->toBeNull();
    // Segundo caminho: soma das linhas = total = pagamento = 180,00.
    expect(round((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->sum(DB::raw('quantity * unit_price_inc_tax')), 2))->toBe(180.0)
        ->and((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBe(180.0);
    // Querer somar os dois (155 + 0 da peça de 60 = 155) é recusado e nada grava.
    expect(CaixaDaLoja::vender($this, $a, $cliente, $tres, 155, ['cash' => 155], ['leve_pague_desconto' => 60]))->toBe(0);
});

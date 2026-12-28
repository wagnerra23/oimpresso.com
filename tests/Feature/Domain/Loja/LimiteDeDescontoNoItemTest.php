<?php

declare(strict_types=1);
// Cobre UC-VLOJ-50 a UC-VLOJ-54 (o desconto do item conta no limite da vendedora).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * P16: o teto da vendedora (`max_sales_discount_percent`) media só o desconto do total. Com teto de 10%, 50% no item
 * gravava. Com a regra `desconto_do_item_no_limite`, conta o que ela deu no item mais o que deu no total, sobre o
 * valor cheio. A promoção da loja não é desconto dela.
 *
 * Contas à mão (peça de 80,00, teto de 10%):
 *   5% no item + 5% no total: 80 → 76 → 72,20 = 7,80 de desconto = 9,75% → passa
 *   5% no item + 6% no total: 80 → 76 → 71,44 = 8,56 = 10,7% → recusa
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->vendedora = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'edit_product_discount_from_sale_screen', 'direct_sell.update', 'sell.update'], $empresa);
    $this->vendedora->forceFill(['max_sales_discount_percent' => 10])->save();
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 20.0]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', true);
    CaixaDaLoja::entrar($this, $this->vendedora);
    // Uma peça P com desconto no item (%), e desconto no total (%).
    $this->venderCom = fn (float $noItem, float $noTotal, float $total, float $preco = 80.0) => CaixaDaLoja::vender($this, $this->loja, $this->cliente,
        [CaixaDaLoja::linha($this->peca, 0, 1, $preco, $noItem, 'percentage')], $total, ['cash' => $total], ['discount_amount' => $noTotal]);
});

it('UC-VLOJ-50 · 50% no item passa do limite de 10% e é recusado; com a regra desligada, grava como antes', function () {
    expect(($this->venderCom)(50, 0, 40))->toBe(0)
        ->and(CaixaDaLoja::recusa())->toContain('limite de 10%')
        ->and(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(20.0);
    expect(($this->venderCom)(10, 0, 72))->toBeGreaterThan(0, CaixaDaLoja::recusa());

    $this->regras->definir($this->biz, 'desconto_do_item_no_limite', false);
    $venda = ($this->venderCom)(50, 0, 40);
    expect($venda)->toBeGreaterThan(0)->and((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(40.0);
    // Desligada, o teto do total continua valendo.
    expect(($this->venderCom)(0, 15, 68))->toBe(0);
});

it('UC-VLOJ-51 · soma o desconto do item com o do total: 9,75% passa e 10,7% não', function () {
    expect(($this->venderCom)(5, 5, 72.20))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    expect(($this->venderCom)(5, 6, 71.44))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('limite de 10%');

    // Diluído numa venda maior, cabe: 16,00 (20% de uma P) em 160,00 de peças = 10%.
    $duas = [CaixaDaLoja::linha($this->peca, 0, 1, 80, 20, 'percentage'), CaixaDaLoja::linha($this->peca, 1, 1, 80)];
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, $duas, 144, ['cash' => 144]))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    // Preço líquido menor mandado sem declarar o desconto também conta: 80,00 com 60,00 no preço final da linha.
    $calada = array_replace(CaixaDaLoja::linha($this->peca, 0, 1, 80), ['unit_price_inc_tax' => 60]);
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [$calada], 60, ['cash' => 60]))->toBe(0);
});

it('UC-VLOJ-52 · a promoção da loja não gasta o limite da vendedora', function () {
    $this->regras->definir($this->biz, 'promocao_no_caixa', true);
    $promo = CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 25, [], [$this->peca->variations[0]['variation_id']]);

    // 80,00 em promoção = 60,00. Mais 10% dela = 54,00: passa. Mais 11% = 53,40: não.
    expect(($this->venderCom)(10, 0, 54, 60))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    expect(($this->venderCom)(11, 0, 53.40, 60))->toBe(0);
    // A promoção como desconto do item (forma da tela antiga): 80,00 com 25% da promoção.
    $antiga = CaixaDaLoja::linha($this->peca, 0, 1, 80, 25, 'percentage') + ['discount_id' => $promo];
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [$antiga], 60, ['cash' => 60]))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [$antiga], 54, ['cash' => 54], ['discount_amount' => 10]))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    // Dizer que 50% é a promoção não passa: a promoção é de 25%.
    $falsa = CaixaDaLoja::linha($this->peca, 0, 1, 80, 50, 'percentage') + ['discount_id' => $promo];
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [$falsa], 40, ['cash' => 40]))->toBe(0);
});

it('UC-VLOJ-53 · desconto em reais: na tela da venda é da linha inteira, na venda nova (V3) é por peça', function () {
    // 2 × 80,00 com 16,00 na linha = 144,00: 10% de 160,00.
    $linha = fn (float $reais) => [CaixaDaLoja::linha($this->peca, 0, 2, 80, $reais)];
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, $linha(16), 144, ['cash' => 144]))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, $linha(17), 143, ['cash' => 143]))->toBe(0);
    // Na V3 os mesmos 16,00 saem de cada peça: 32,00 de 160,00 = 20%.
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, $linha(16), 128, ['cash' => 128], ['origem_tela' => 'venda_v3']))->toBe(0)
        ->and(CaixaDaLoja::recusa())->toContain('limite de 10%');
});

it('UC-VLOJ-54 · quem não tem teto vende com 50%; a vendedora reabre essa venda sem mexer no desconto e grava', function () {
    $gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'edit_product_discount_from_sale_screen']);
    CaixaDaLoja::entrar($this, $gerente);
    expect(($this->venderCom)(50, 0, 40))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    // Orçamento em aberto (venda paga já não deixa mudar valor).
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 80, 50, 'percentage')], 40, ['cash' => 0], ['status' => 'draft']);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());

    CaixaDaLoja::entrar($this, $this->vendedora);
    $linha = CaixaDaLoja::gravada($venda, $this->peca->variations[0]['variation_id']);
    $pt = fn (float $n) => number_format($n, 4, ',', '');
    $editar = fn (float $desconto) => $this->put("/pos/{$venda}", [
        'transaction_date' => (string) DB::table('transactions')->where('id', $venda)->value('transaction_date'), 'contact_id' => $this->cliente,
        'location_id' => $this->loja, 'status' => 'draft', 'discount_type' => 'percentage', 'discount_amount' => $pt(0), 'tax_rate_id' => null,
        'shipping_charges' => $pt(0), 'calcular_total_no_servidor' => 1, 'staff_note' => 'desconto '.$desconto,
        'products' => [['transaction_sell_lines_id' => $linha->id, 'product_id' => $linha->product_id, 'variation_id' => $linha->variation_id, 'quantity' => $pt(1),
            'unit_price' => $pt(80), 'unit_price_inc_tax' => $pt(80 * (100 - $desconto) / 100), 'item_tax' => $pt(0), 'tax_id' => null,
            'line_discount_amount' => $pt($desconto), 'line_discount_type' => 'percentage', 'imei_number' => '']],
    ]);
    $nota = fn () => DB::table('transactions')->where('id', $venda)->value('staff_note');

    $editar(60);
    expect($nota())->not->toBe('desconto 60')->and(CaixaDaLoja::recusa())->toContain('limite de 10%');
    $editar(50);
    expect($nota())->toBe('desconto 50', CaixaDaLoja::recusa());
});

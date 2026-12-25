<?php

declare(strict_types=1);
// Cobre UC-VLOJ-500 a UC-VLOJ-505 (pedido de atacado digitado na grade, com preço por quantidade).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * CONTA À MÃO. Camiseta de 50,00 em P/Preto, M/Preto, P/Branco, M/Branco. Faixas: 12 peças 10%, 30 peças 20%.
 *   5 + 3 + 2 + 2 = 12 peças → 45,00 cada → 540,00      11 peças → preço cheio, 550,00      30 → 40,00
 *   tabela de atacado a 40,00: 12 peças → 36,00         promoção de 15% (42,50): 12 peças → 42,50 (menor que 45,00); 30 → 40,00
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
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha->id])->update(['common_settings' => null]);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->vendedora = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $empresa);
    $this->gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'product.update'], $empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P/Preto', 'M/Preto', 'P/Branco', 'M/Branco'], 50.0, [$this->loja => 20.0]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'pedido_por_grade', true);
    $this->faixas = function (array $faixas) {
        CaixaDaLoja::entrar($this, $this->gerente);
        $r = $this->postJson('/loja/preco-por-quantidade', ['faixas' => array_map(fn ($f) => ['minimo' => $f[0], 'pct' => $f[1]], $faixas)]);
        CaixaDaLoja::entrar($this, $this->vendedora);

        return $r;
    };
    ($this->faixas)([[12, 10], [30, 20]])->assertOk();
    $this->grade = fn (array $mais = []) => $this->getJson("/loja/pedido-por-grade/{$this->peca->productId}?".http_build_query($mais + ['loja' => $this->loja, 'cliente' => $this->cliente]));
    /** As linhas que a tela põe na venda: quantidade de cada variação, ao preço e com a faixa declarada. */
    $this->linhas = fn (array $qtds, float $preco, float $pct) => array_map(fn (int $i) => ['faixa_pct' => $pct] + CaixaDaLoja::linha($this->peca, $i, $qtds[$i], $preco), array_keys($qtds));
});

it('UC-VLOJ-500 · o pedido de 12 peças digitado na grade sai a 45,00, e o estoque baixa por tamanho e cor', function () {
    $v = array_column($this->peca->variations, 'variation_id');
    $g = ($this->grade)()->assertOk()->assertJsonPath('mode', '2d')->assertJsonPath('cellVariationMap.M__Branco', $v[3])->json();
    expect(array_column($g['rows'], 'label'))->toBe(['P', 'M'])->and(array_column($g['cols'], 'label'))->toBe(['Preto', 'Branco'])
        ->and([(float) $g['pecas'][$v[0]]['cheio'], $g['pecas'][$v[0]]['promocao'], (float) $g['pecas'][$v[0]]['saldo']])->toBe([50.0, null, 20.0]);

    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, ($this->linhas)([5, 3, 2, 2], 45, 10), 540, ['cash' => 540]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa());
    // Segundo caminho: soma das linhas = total = pago, e o saldo é 20 menos o que saiu de cada uma.
    expect((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe(540.0)
        ->and(round((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->sum(DB::raw('quantity * unit_price_inc_tax')), 2))->toBe(540.0)
        ->and((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->sum('line_discount_amount'))->toBe(0.0)
        ->and(array_map(fn ($i) => (float) EstoqueFixture::currentStock($this->peca, $i, $this->loja), [0, 1, 2, 3]))->toBe([15.0, 17.0, 18.0, 18.0]);
});

it('UC-VLOJ-501 · a faixa parte da tabela da venda e não soma com a promoção: vale o menor preço', function () {
    $v = array_column($this->peca->variations, 'variation_id');
    $atacado = CaixaDaLoja::tabela($this->biz, array_fill_keys($v, 40.0));
    expect((float) ($this->grade)(['tabela' => $atacado])->json("pecas.{$v[0]}.cheio"))->toBe(40.0);
    $naTabela = ['price_group' => $atacado, 'default_price_group' => $atacado];
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, ($this->linhas)([12], 35, 10), 420, ['cash' => 420], $naTabela))->toBe(0)
        ->and(CaixaDaLoja::vender($this, $this->loja, $this->cliente, ($this->linhas)([12], 36, 10), 432, ['cash' => 432], $naTabela))->toBeGreaterThan(0, CaixaDaLoja::recusa());

    $this->regras->definir($this->biz, 'promocao_no_caixa', true);
    CaixaDaLoja::promocao($this->biz, $this->loja, 'percentage', 15, [], $v);
    expect((float) ($this->grade)()->json("pecas.{$v[1]}.promocao"))->toBe(42.5);
    // 10% por cima da promoção daria 38,25: recusado. O preço certo é o da promoção.
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, ($this->linhas)([1 => 12], 38.25, 10), 459, ['cash' => 459]))->toBe(0)
        ->and(CaixaDaLoja::vender($this, $this->loja, $this->cliente, ($this->linhas)([1 => 12], 42.5, 10), 510, ['cash' => 510]))->toBeGreaterThan(0, CaixaDaLoja::recusa());
});

it('UC-VLOJ-502 · quantidade que saiu da faixa, ou faixa mudada com a venda aberta, é recusada com o preço certo', function () {
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, ($this->linhas)([5, 3, 2, 1], 45, 10), 495, ['cash' => 495]))->toBe(0)
        ->and(CaixaDaLoja::recusa())->toContain('agora é R$ 50,00')
        ->and(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(20.0);
    ($this->faixas)([[12, 5]])->assertOk();
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, ($this->linhas)([12], 45, 10), 540, ['cash' => 540]))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('agora é R$ 47,50');
    // Preço que a pessoa digitou não declara faixa: segue como sempre foi.
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 44)], 44, ['cash' => 44]))->toBeGreaterThan(0, CaixaDaLoja::recusa());
});

it('UC-VLOJ-503 · as faixas são da gerente, em ordem, e o desconto só cresce', function () {
    ($this->faixas)([[30, 20], [12, 10]])->assertOk();
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->get('/loja/preco-por-quantidade')->assertInertia(fn ($p) => $p->component('Loja/PrecoPorQuantidade/Index')->where('faixas.0.minimo', 12)->where('faixas.1.minimo', 30));
    ($this->faixas)([[12, 10], [12, 15]])->assertStatus(422);
    ($this->faixas)([[12, 10], [30, 8]])->assertStatus(422)->assertJsonPath('message', 'A partir de 30 peças o desconto precisa ser maior que o da faixa anterior.');
    ($this->faixas)([[1, 10]])->assertStatus(422);
    expect(DB::table('loja_faixas_de_preco')->where('business_id', $this->biz)->count())->toBe(2);
    CaixaDaLoja::entrar($this, $this->vendedora);
    $this->postJson('/loja/preco-por-quantidade', ['faixas' => []])->assertForbidden();
});

it('UC-VLOJ-504 · com a trava de preço ligada, quem não pode mudar preço vende pela faixa, e não abaixo dela', function () {
    config(['sells.alcada_preco_no_servidor' => true]);
    expect(CaixaDaLoja::vender($this, $this->loja, $this->cliente, ($this->linhas)([12], 45, 10), 540, ['cash' => 540]))->toBeGreaterThan(0, CaixaDaLoja::recusa())
        ->and(CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 1, 1, 45)], 45, ['cash' => 45]))->toBe(0)
        ->and(CaixaDaLoja::recusa())->toContain('abaixo do preço de tabela');
});

it('UC-VLOJ-505 · [T0] desligada a tela não recebe nada e a rota responde 404; a vizinha não abre a grade nem usa as faixas', function () {
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'direct_sell.access'], $this->seededTenant()));
    $this->get('/sells/create')->assertInertia(fn ($p) => $p->where('pedidoPorGrade.faixas.0.minimo', 12));
    $this->regras->definir($this->biz, 'pedido_por_grade', false);
    $this->get('/sells/create')->assertInertia(fn ($p) => $p->where('pedidoPorGrade', null));
    ($this->grade)()->assertNotFound();

    $this->regras->definir((int) $this->vizinha->id, 'pedido_por_grade', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'product.update'], $this->vizinha));
    $dela = EstoqueFixture::locationId((int) $this->vizinha->id, '-VLOJ-V');
    ($this->grade)(['loja' => $dela])->assertNotFound();
    ($this->grade)()->assertStatus(422); // loja de outra empresa
    $this->get('/loja/preco-por-quantidade')->assertInertia(fn ($p) => $p->where('faixas', []));
});

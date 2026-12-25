<?php

declare(strict_types=1);
// Cobre UC-VLOJ-55 e UC-VLOJ-57 (tabela de preço por loja no caixa; a decisão da tela é UC-VLOJ-56, vitest).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * M06: no caixa React, trocar o Local não trocava a tabela de preço, e a venda da loja B saía com a tabela da loja A.
 * O servidor passa a mandar a tabela de cada loja (prop `precoDaLoja`), só com a regra `tabela_por_loja` ligada.
 *
 * Loja A sem tabela: 80,00. Loja B com a tabela Atacado: P a 60,00, M sem preço nela (80,00).
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->lojaA = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->lojaB = EstoqueFixture::locationId($this->biz, '-VLOJ-B');
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->lojaA => 5.0, $this->lojaB => 5.0]);
    $this->atacado = CaixaDaLoja::tabela($this->biz, [$this->peca->variations[0]['variation_id'] => 60.0]);
    DB::table('business_locations')->where('id', $this->lojaB)->update(['selling_price_group_id' => $this->atacado]);
    $this->permissoes = [...CaixaDaLoja::VENDEDORA, 'direct_sell.access'];
    // O que a tela da venda recebe em `precoDaLoja`.
    $this->tela = function (string $rota): mixed {
        $prop = null;
        $this->get($rota)->assertOk()->assertInertia(function ($p) use (&$prop) {
            $prop = $p->component('Sells/Create', false)->toArray()['props']['precoDaLoja'];
        });

        return $prop;
    };
});

it('UC-VLOJ-55 · a tela da venda recebe a tabela de cada loja, só com a regra ligada e só do que a pessoa pode usar', function () {
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...$this->permissoes, 'selling_price_group.'.$this->atacado], $this->empresa));
    expect(($this->tela)('/sells/create'))->toBeNull();

    app(RegrasDaLoja::class)->definir($this->biz, 'tabela_por_loja', true);
    $prop = ($this->tela)('/sells/create');
    expect($prop['promocaoNoCaixa'])->toBeFalse()
        ->and($prop['tabelaPorLoja'][$this->lojaB])->toBe($this->atacado)
        ->and($prop['tabelaPorLoja'][$this->lojaA])->toBeNull();
    // O balcão recebe o mesmo.
    $this->post('/cash-register', ['amount' => '0,00', 'location_id' => $this->lojaA]);
    expect(($this->tela)('/pos/create'))->toBe($prop);

    // Sem permissão na tabela, a loja B fica no preço normal; sem permissão na loja A, ela nem aparece.
    $soB = $this->usuarioComPermissoes(array_values(array_diff($this->permissoes, ['access_all_locations'])), $this->empresa);
    Spatie\Permission\Models\Permission::findOrCreate('location.'.$this->lojaB, 'web');
    $soB->givePermissionTo('location.'.$this->lojaB);
    CaixaDaLoja::entrar($this, $soB->fresh());
    expect(($this->tela)('/sells/create')['tabelaPorLoja'])->toBe([$this->lojaB => null]);

    // A regra é por empresa: a vizinha segue sem.
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes($this->permissoes, $this->seededSupportClientTenant()));
    EstoqueFixture::locationId(99, '-VLOJ-V');
    expect(($this->tela)('/sells/create'))->toBeNull();
});

it('UC-VLOJ-57 · na loja B a camiseta sai pelo atacado dela, e a venda guarda a tabela usada', function () {
    app(RegrasDaLoja::class)->definir($this->biz, 'tabela_por_loja', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...$this->permissoes, 'selling_price_group.'.$this->atacado], $this->empresa));
    $tabelas = ($this->tela)('/sells/create')['tabelaPorLoja'];
    $nome = (string) DB::table('products')->where('id', $this->peca->productId)->value('name');
    $preco = fn (int $loja) => array_values(array_map(fn ($l) => CaixaDaLoja::precoNaTela($l), collect(
        CaixaDaLoja::buscar($this, $nome, $loja, array_filter(['price_group' => $tabelas[$loja]])))->sortKeys()->all()));
    expect($preco($this->lojaA))->toBe([80.0, 80.0])->and($preco($this->lojaB))->toBe([60.0, 80.0]);

    // 2 P + 1 M na loja B: 2 × 60 + 80 = 200,00 (na tabela da loja A seriam 240,00).
    $venda = CaixaDaLoja::vender($this, $this->lojaB, CaixaDaLoja::cliente($this->biz),
        [CaixaDaLoja::linha($this->peca, 0, 2, 60), CaixaDaLoja::linha($this->peca, 1, 1, 80)], 200, ['cash' => 200],
        ['price_group' => $tabelas[$this->lojaB], 'default_price_group' => $tabelas[$this->lojaB]]);
    $gravada = DB::table('transactions')->where('id', $venda)->first(['final_total', 'selling_price_group_id', 'location_id']);
    expect([(float) $gravada->final_total, (int) $gravada->selling_price_group_id, (int) $gravada->location_id])->toBe([200.0, $this->atacado, $this->lojaB])
        ->and((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->sum(DB::raw('quantity * unit_price_inc_tax')))->toBe(200.0)
        ->and(EstoqueFixture::currentStock($this->peca, 0, $this->lojaB))->toBe(3.0)
        ->and(EstoqueFixture::currentStock($this->peca, 0, $this->lojaA))->toBe(5.0);
});

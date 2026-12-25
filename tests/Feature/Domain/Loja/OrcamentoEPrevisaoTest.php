<?php

declare(strict_types=1);
// Cobre UC-VLOJ-474 a UC-VLOJ-477 (orçamento de compra por coleção e previsão de compra).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;
use Tests\Support\VendaDaLoja;

uses(DatabaseTransactions::class);

beforeEach(function () {
    CaixaDaLoja::semRede();
    $this->travelTo('2026-12-24 10:00:00');
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    $this->loja = EstoqueFixture::locationId($this->biz, '-PRE'.uniqid());
    $this->compradora = $this->usuarioComPermissoes(['purchase.create', 'view_purchase_price', 'purchase_requisition.create', 'access_all_locations'], $empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->ligar = function (string ...$c) {
        array_map(fn ($x) => app(RegrasDaLoja::class)->definir($this->biz, $x, true), $c);
        CaixaDaLoja::entrar($this, $this->compradora);
    };
    $this->peca = function (string $nome, array $saldos, array $produto = [], int $biz = 0): object {
        $p = EstoqueFixture::variableProduct($biz ?: $this->biz, count($saldos));
        DB::table('products')->where('id', $p->productId)->update($produto + ['name' => $nome]);
        $v = [];
        foreach (array_keys($saldos) as $i => $g) {
            DB::table('variations')->where('id', $v[$g] = (int) $p->variations[$i]['variation_id'])->update(['name' => $g]);
            EstoqueFixture::setStock($p, $i, $this->loja, (float) $saldos[$g]);
        }

        return (object) ['id' => $p->productId, 'v' => $v];
    };
    $this->props = function (string $url): array {
        $p = $this->get($url)->assertOk()->viewData('page');

        return $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) ($p['version'] ?? ''), 'X-Inertia-Partial-Component' => $p['component'], 'X-Inertia-Partial-Data' => 'dados'])->assertOk()->json('props') + $p['props'];
    };
});

it('UC-VLOJ-474 · quanto ainda pode comprar = verba menos o recebido menos o comprometido, sem contar o pedido duas vezes', function () {
    CaixaDaLoja::entrar($this, $this->compradora);
    $this->get('/loja/orcamento')->assertNotFound();
    ($this->ligar)('orcamento_de_compra', 'colecao');
    $col = 'Verão '.uniqid();
    $v = ($this->peca)('Vestido', ['P' => 0], ['colecao' => $col])->v['P'];
    $compra = fn (string $status, float $q, float $custo, array $mais = []) => VendaDaLoja::entrada($this->biz, $this->loja, '2026-12-01 10:00:00', $v, $q, $custo, ['status' => $status] + $mais);
    $recebida = $compra('received', 10, 50);                       // 500, e 2 voltaram ao fornecedor = 400
    DB::table('purchase_lines')->where('transaction_id', $recebida)->update(['quantity_returned' => 2]);
    $compra('ordered', 4, 50);                                      // 200 a caminho
    $pedido = $compra('partial', 10, 30, ['type' => 'purchase_order']); // 10 pedidas, 4 já viraram compra: faltam 6 = 180
    DB::table('purchase_lines')->where('transaction_id', $pedido)->update(['po_quantity_purchased' => 4]);
    $compra('ordered', 9, 50, ['type' => 'purchase_requisition']);  // requisição não compromete
    $daViz = ($this->peca)('Da vizinha', ['P' => 0], ['colecao' => $col], $this->viz)->v['P'];
    VendaDaLoja::entrada($this->viz, EstoqueFixture::locationId($this->viz, '-PRE-V'), '2026-12-01 10:00:00', $daViz, 10, 99); // [T0]

    $this->postJson('/loja/orcamento', ['colecao' => mb_strtoupper($col), 'valor' => 1000])->assertOk(); // grafia do cadastro
    $linha = fn () => collect($this->get('/loja/orcamento')->assertOk()->viewData('page')['props']['linhas'])->firstWhere('colecao', $col);
    // 1.000 − 400 − (200 + 180) = 220.
    expect($linha())->toEqual(['colecao' => $col, 'verba' => 1000, 'recebido' => 400, 'comprometido' => 380, 'pode' => 220, 'usado_pct' => 78]);
    $this->postJson('/loja/orcamento', ['colecao' => $col, 'valor' => 0])->assertOk();
    expect($linha())->toMatchArray(['verba' => null, 'pode' => null]);
    // Custo de todas as lojas: quem só tem uma, ou não vê preço de compra, não entra.
    foreach ([['purchase.create', 'view_purchase_price'], ['purchase.create', 'access_all_locations']] as $perm) {
        CaixaDaLoja::entrar($this, $this->usuarioComPermissoes($perm, $this->seededTenant()));
        $this->get('/loja/orcamento')->assertForbidden();
    }
});

it('UC-VLOJ-475 · a previsão usa só os dias em que havia peça, e desconta o saldo e o que já vem', function () {
    ($this->ligar)('previsao_de_compra');
    $p = ($this->peca)('Vestido Sol', ['P' => 9, 'M' => 0]);
    // P: chegou 1 ano atrás, vendeu 18 em 90 dias, nunca faltou. 18 ÷ 90 × 45 = 9; tem 9: não compra.
    VendaDaLoja::entrada($this->biz, $this->loja, '2025-12-01 10:00:00', $p->v['P'], 27);
    VendaDaLoja::criar($this->biz, $this->loja, '2026-11-24 10:00:00', [[$p->v['P'], 18, 100]], $this->cliente);
    // M: chegou há 60 dias (25/10) com 20 e vendeu tudo há 30 (24/11). Com peça: de 25/10 a 24/11, 31 dias; sem: 59.
    // 20 ÷ 31 × 45 = 29,03. Já pedidas 5: compra 30 − 5 = 25 (24,03 para cima).
    VendaDaLoja::entrada($this->biz, $this->loja, '2026-10-25 10:00:00', $p->v['M'], 20);
    VendaDaLoja::criar($this->biz, $this->loja, '2026-11-24 10:00:00', [[$p->v['M'], 20, 100]], $this->cliente);
    VendaDaLoja::entrada($this->biz, $this->loja, '2026-12-20 10:00:00', $p->v['M'], 5, 10, ['status' => 'ordered']);
    $d = ($this->props)("/loja/previsao?loja={$this->loja}&dias=45")['dados'];
    expect(array_map(fn ($l) => [$l['grade'], (float) $l['vendeu'], $l['sem_peca'], (float) $l['epoca'], (float) $l['previsao'], (float) $l['saldo'], (float) $l['vem'], $l['quantidade']], $d['lojas'][0]['linhas']))
        ->toBe([['P', 18.0, 0, 1.0, 9.0, 9.0, 0.0, 0], ['M', 20.0, 59, 1.0, 29.0, 0.0, 5.0, 25]])
        ->and($d['epocas'])->toEqual([['categoria' => 'Sem categoria', 'fator' => 1, 'com_historico' => false]])->and($d['lojas'][0]['pecas'])->toBe(25);
});

it('UC-VLOJ-476 · a época do ano vem da categoria no ano passado, entre metade e o dobro', function () {
    ($this->ligar)('previsao_de_compra');
    $cat = (int) DB::table('categories')->insertGetId(['name' => 'Biquínis P', 'business_id' => $this->biz, 'parent_id' => 0, 'category_type' => 'product', 'created_by' => $this->compradora->id, 'created_at' => now(), 'updated_at' => now()]);
    $p = ($this->peca)('Biquíni', ['P' => 100], ['category_id' => $cat]);
    VendaDaLoja::entrada($this->biz, $this->loja, '2025-01-01 10:00:00', $p->v['P'], 500);
    VendaDaLoja::criar($this->biz, $this->loja, '2026-12-01 10:00:00', [[$p->v['P'], 90, 50]], $this->cliente);  // 1 por dia
    VendaDaLoja::criar($this->biz, $this->loja, '2025-11-01 10:00:00', [[$p->v['P'], 90, 50]], $this->cliente);  // ano passado, 90 dias antes: 1 por dia
    VendaDaLoja::criar($this->biz, $this->loja, '2026-01-10 10:00:00', [[$p->v['P'], 45, 50]], $this->cliente);  // ano passado, 30 dias depois: 1,5 por dia
    // Época 1,5: 1 × 1,5 × 30 = 45; tem 100.
    $ver = fn (int $dias) => ($this->props)("/loja/previsao?loja={$this->loja}&dias={$dias}&categoria={$cat}")['dados'];
    $d = $ver(30);
    expect($d['epocas'])->toEqual([['categoria' => 'Biquínis P', 'fator' => 1.5, 'com_historico' => true]])->and((float) $d['lojas'][0]['linhas'][0]['previsao'])->toBe(45.0);
    VendaDaLoja::criar($this->biz, $this->loja, '2026-01-10 10:00:00', [[$p->v['P'], 400, 50]], $this->cliente); // explodiu: teto no dobro
    expect((float) $ver(30)['epocas'][0]['fator'])->toBe(2.0);
});

it('UC-VLOJ-477 · peça nova pela parecida: o que ela vendeu nos primeiros dias, por tamanho e loja, com o ajuste da compradora', function () {
    ($this->ligar)('previsao_de_compra');
    $p = ($this->peca)('Vestido antigo', ['M/Preto' => 0, 'M/Azul' => 0, 'G/Preto' => 0]);
    VendaDaLoja::entrada($this->biz, $this->loja, '2026-06-01 10:00:00', $p->v['M/Preto'], 50);
    VendaDaLoja::criar($this->biz, $this->loja, '2026-06-10 10:00:00', [[$p->v['M/Preto'], 4, 100], [$p->v['M/Azul'], 3, 100, 1], [$p->v['G/Preto'], 4, 100]], $this->cliente);
    VendaDaLoja::criar($this->biz, $this->loja, '2026-07-10 10:00:00', [[$p->v['G/Preto'], 50, 100]], $this->cliente); // depois dos 30 dias
    // M 4 + 2 = 6 (60%), G 4 (40%). Com 150%: 9 e 6.
    $ver = fn (int $id) => $this->getJson("/loja/previsao/parecida?product_id={$id}&dias=30&ajuste=150");
    $r = $ver($p->id)->assertOk()->json();
    expect($r['chegou'])->toBe('2026-06-01')->and($r['lojas'][0]['pecas'])->toBe(15)
        ->and(array_map(fn ($t) => [$t['tamanho'], (float) $t['vendeu'], $t['comprar'], (float) $t['parte']], $r['lojas'][0]['tamanhos']))->toBe([['M', 6.0, 9, 60.0], ['G', 4.0, 6, 40.0]]);
    $ver(($this->peca)('Da vizinha', ['P' => 0], [], $this->viz)->id)->assertNotFound(); // [T0]
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['sell.create'], $this->seededTenant()));
    $this->get('/loja/previsao')->assertForbidden();
});

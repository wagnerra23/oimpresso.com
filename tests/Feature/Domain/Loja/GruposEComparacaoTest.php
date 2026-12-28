<?php

declare(strict_types=1);
// Cobre UC-VLOJ-478 a UC-VLOJ-482 (grupos de lojas, sortimento por grupo, sugestão de grupos e comparação na mesma base).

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
    $this->loja = fn (string $n, int $biz = 0) => EstoqueFixture::locationId($biz ?: $this->biz, "-G-{$n}".uniqid());
    [$this->a, $this->b, $this->c] = [($this->loja)('A'), ($this->loja)('B'), ($this->loja)('C')];
    $this->gerente = $this->usuarioComPermissoes(['product.update', 'purchase_n_sell_report.view', 'view_purchase_price', 'access_all_locations'], $empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->ligar = function (string $c) {
        app(RegrasDaLoja::class)->definir($this->biz, $c, true);
        CaixaDaLoja::entrar($this, $this->gerente);
    };
    $this->onde = fn (int $produto) => DB::table('product_locations')->where('product_id', $produto)->whereIn('location_id', [$this->a, $this->b, $this->c])->orderBy('location_id')->pluck('location_id')->map(fn ($l) => (int) $l)->all();
});

it('UC-VLOJ-478 · a loja fica num grupo só, e só entram lojas da própria empresa', function () {
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->get('/loja/grupos')->assertNotFound();
    ($this->ligar)('grupos_de_lojas');
    $criar = fn (string $nome, array $lojas, ?int $id = null) => $this->postJson('/loja/grupos'.($id ? "/{$id}" : ''), ['nome' => $nome, 'lojas' => $lojas]);
    $shopping = $criar('Shopping G', [$this->a, $this->b])->assertOk()->json('id');
    $praia = $criar('Praia G', [$this->b, $this->c])->assertOk()->json('id'); // B muda de grupo
    $grupos = collect($this->get('/loja/grupos')->assertOk()->viewData('page')['props']['grupos'])->keyBy('id');
    expect($grupos[$shopping]['lojas'])->toBe([$this->a])->and($grupos[$praia]['lojas'])->toBe([$this->b, $this->c]);
    $criar('Shopping G', [$this->a])->assertStatus(422);
    $criar('Vizinha', [($this->loja)('V', $this->viz)])->assertStatus(422); // [T0]
    // A vizinha não vê, não muda e não apaga; quem não tem todas as lojas não entra.
    app(RegrasDaLoja::class)->definir($this->viz, 'grupos_de_lojas', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['product.update', 'access_all_locations'], $this->seededSupportClientTenant()));
    expect($this->get('/loja/grupos')->assertOk()->viewData('page')['props']['grupos'])->toBe([]);
    $this->postJson("/loja/grupos/{$praia}/excluir")->assertNotFound();
    $this->getJson("/loja/grupos/{$praia}/sortimento")->assertNotFound();
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['product.update'], $this->seededTenant()));
    $this->get('/loja/grupos')->assertForbidden();
});

it('UC-VLOJ-479 · pôr a peça no grupo põe em todas as lojas dele; tirar deixa a loja que ainda tem saldo', function () {
    ($this->ligar)('grupos_de_lojas');
    $id = $this->postJson('/loja/grupos', ['nome' => 'Praia H', 'lojas' => [$this->a, $this->b]])->assertOk()->json('id');
    $colecao = 'Praia '.uniqid();
    $peca = function (string $nome, array $em, int $biz = 0) use ($colecao): object {
        $p = CaixaDaLoja::peca($biz ?: $this->biz, ['P', 'M'], 80, $em, ['colecao' => $colecao]);
        DB::table('products')->where('id', $p->productId)->update(['name' => $nome]);

        return $p;
    };
    $nova = $peca('Biquíni', []);
    $meia = $peca('Canga', [$this->a => 0.0]);
    $sai = $peca('Casaco', [$this->a => 0.0, $this->b => 3.0, $this->c => 0.0]);
    $tela = fn () => array_column($this->getJson("/loja/grupos/{$id}/sortimento?colecao=".urlencode($colecao))->assertOk()->json('pecas'), 'em', 'id');
    expect($tela())->toBe([$nova->productId => 'nenhuma', $meia->productId => 'algumas', $sai->productId => 'todas']);

    $r = $this->postJson("/loja/grupos/{$id}/sortimento", ['entram' => [$nova->productId, $meia->productId], 'saem' => [$sai->productId]])->assertOk()->json();
    // Entram 2 + 1 vínculos. O casaco sai da A (zerada) e fica na B, que tem 6 peças. A C, fora do grupo, não muda.
    expect($r)->toBe(['entraram' => 3, 'sairam' => 1, 'ficaram' => ['Casaco']])
        ->and([($this->onde)($nova->productId), ($this->onde)($meia->productId), ($this->onde)($sai->productId)])->toBe([[$this->a, $this->b], [$this->a, $this->b], [$this->b, $this->c]]);
    $this->postJson("/loja/grupos/{$id}/sortimento", ['entram' => [$nova->productId], 'saem' => []])->assertOk()->assertJson(['entraram' => 0]); // de novo: nada duplica
    $this->postJson("/loja/grupos/{$id}/sortimento", ['entram' => [$peca('Da vizinha', [], $this->viz)->productId], 'saem' => []])->assertStatus(422); // [T0]
});

it('UC-VLOJ-480 · sugere juntar as lojas que vendem a mesma mistura, mesmo de tamanhos diferentes', function () {
    ($this->ligar)('grupos_de_lojas');
    $cat = fn (string $n) => (int) DB::table('categories')->insertGetId(['name' => $n, 'business_id' => $this->biz, 'parent_id' => 0, 'category_type' => 'product', 'created_by' => $this->gerente->id, 'created_at' => now(), 'updated_at' => now()]);
    $praia = CaixaDaLoja::peca($this->biz, ['P', 'M'], 50, [], ['category_id' => $cat('Biquínis G')])->variations;
    $frio = CaixaDaLoja::peca($this->biz, ['P', 'M'], 50, [], ['category_id' => $cat('Casacos G')])->variations;
    $vende = fn (int $loja, array $itens) => VendaDaLoja::criar($this->biz, $loja, '2026-12-01 10:00:00', array_map(fn ($i) => [$i[0]['variation_id'], $i[1], 50], $itens), $this->cliente);
    $vende($this->a, [[$praia[0], 100], [$praia[1], 80]]);
    $vende($this->b, [[$praia[0], 22], [$praia[1], 18]]);            // a mesma mistura, um quinto do tamanho
    $vende($this->c, [[$frio[0], 60], [$praia[0], 5]]);
    $pouca = ($this->loja)('D');
    $vende($pouca, [[$praia[0], 10]]);                                // 10 peças: pouco para dizer
    $r = $this->getJson('/loja/grupos/sugestao')->assertOk()->json();
    expect($r['grupos'])->toBe([['lojas' => [$this->a, $this->b], 'porque' => 'Vendem mais: Biquínis G.'], ['lojas' => [$this->c], 'porque' => 'Vendem mais: Casacos G e Biquínis G.']])
        ->and($r['pouca_venda'])->toContain($pouca)->and(DB::table('loja_grupos')->where('business_id', $this->biz)->count())->toBe(0);
});

it('UC-VLOJ-481 · o crescimento da rede só conta loja que já vendia no ano passado', function () {
    ($this->ligar)('comparar_lojas');
    $p = CaixaDaLoja::peca($this->biz, ['P'], 100, [])->variations[0]['variation_id'];
    $vende = fn (int $loja, string $dia, float $q, float $preco = 100, array $mais = []) => VendaDaLoja::criar($this->biz, $loja, $dia, [[$p, $q, $preco]], $this->cliente, $mais);
    // A: 500 → 700 − 100 devolvidos = 600 (+20%). B: 1.000 → 800 (−20%). C abriu em maio: 5.000, fora da conta.
    $vende($this->a, '2025-11-01 10:00:00', 1);
    $vende($this->a, '2025-12-10 10:00:00', 5);
    $venda = $vende($this->a, '2026-12-10 10:00:00', 7);
    VendaDaLoja::criar($this->biz, $this->a, '2026-12-11 10:00:00', [], $this->cliente, ['type' => 'sell_return', 'final_total' => 100, 'return_parent_id' => $venda]);
    $vende($this->b, '2025-12-01 10:00:00', 10);
    $vende($this->b, '2026-12-05 10:00:00', 4);
    $vende($this->b, '2026-12-06 10:00:00', 4);
    $vende($this->c, '2026-05-01 10:00:00', 1);
    $vende($this->c, '2026-12-05 10:00:00', 50);
    DB::table('loja_metas')->insert(['business_id' => $this->biz, 'location_id' => $this->a, 'mes' => '2026-12', 'valor' => 1200, 'created_at' => now(), 'updated_at' => now()]);
    $ver = function (string $url) {
        $p = $this->get($url)->assertOk()->viewData('page');

        return $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) ($p['version'] ?? ''), 'X-Inertia-Partial-Component' => $p['component'], 'X-Inertia-Partial-Data' => 'dados'])->assertOk()->json('props.dados');
    };
    $d = $ver('/loja/comparar?de=2026-12-01&ate=2026-12-24');
    $l = collect($d['lojas'])->keyBy('id');
    expect($d['antes'])->toBe(['de' => '2025-12-01', 'ate' => '2025-12-24'])
        ->and([(float) $l[$this->a]['agora']['vendido'], (float) $l[$this->a]['antes']['vendido'], (float) $l[$this->a]['cresceu'], (float) $l[$this->a]['meta_pct']])->toBe([600.0, 500.0, 20.0, 50.0])
        ->and([(float) $l[$this->b]['cresceu'], (float) $l[$this->b]['agora']['ticket'], (float) $l[$this->b]['agora']['pecas_por_venda']])->toBe([-20.0, 400.0, 4.0])
        ->and($l[$this->c]['cresceu'])->toBeNull()->and($l[$this->c]['fora'])->toBe('Ainda não vendia no começo do período do ano passado.')
        // Rede: 1.400 contra 1.500 = −6,7%, com 2 lojas. Com a C pareceria +327%.
        ->and($d['total'])->toEqual(['agora' => 1400, 'antes' => 1500, 'lojas' => 2, 'cresceu' => -6.7])
        // Venda sem lote de compra amarrado: margem em branco, e não 100%.
        ->and($l[$this->a]['agora']['margem_pct'])->toBeNull();
    // Meio mês não tem meta.
    expect(collect($ver('/loja/comparar?de=2026-12-05&ate=2026-12-20')['lojas'])->firstWhere('id', $this->a)['meta'])->toBeNull();
});

it('UC-VLOJ-482 · [T0] compara só as lojas da pessoa e da empresa dela, e a margem usa o custo do lote', function () {
    ($this->ligar)('comparar_lojas');
    $peca = CaixaDaLoja::peca($this->biz, ['P'], 100, []);
    $p = $peca->variations[0]['variation_id'];
    $venda = VendaDaLoja::criar($this->biz, $this->a, '2026-12-10 10:00:00', [[$p, 2, 100]], $this->cliente);
    $compra = VendaDaLoja::entrada($this->biz, $this->a, '2026-12-01 10:00:00', $p, 2, 40);
    DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id'), 'purchase_line_id' => DB::table('purchase_lines')->where('transaction_id', $compra)->value('id'), 'quantity' => 2, 'qty_returned' => 0, 'created_at' => now(), 'updated_at' => now()]);
    VendaDaLoja::criar($this->biz, $this->b, '2026-12-10 10:00:00', [[$p, 1, 100]], $this->cliente);
    $lojaViz = ($this->loja)('V', $this->viz);
    VendaDaLoja::criar($this->viz, $lojaViz, '2026-12-10 10:00:00', [[CaixaDaLoja::peca($this->viz, ['P'], 10, [])->variations[0]['variation_id'], 1, 10]], CaixaDaLoja::cliente($this->viz));
    \Spatie\Permission\Models\Permission::findOrCreate("location.{$this->a}", 'web');
    $soA = $this->usuarioComPermissoes(['purchase_n_sell_report.view', 'view_purchase_price'], $this->seededTenant());
    $soA->givePermissionTo("location.{$this->a}");
    CaixaDaLoja::entrar($this, $soA);
    $dados = fn () => $this->get('/loja/comparar?de=2026-12-01&ate=2026-12-24', ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) ($this->get('/loja/comparar')->viewData('page')['version'] ?? ''), 'X-Inertia-Partial-Component' => 'Loja/Comparar/Index', 'X-Inertia-Partial-Data' => 'dados'])->assertOk()->json('props.dados');
    $d = $dados();
    // (200 − 80) ÷ 200 = 60%.
    expect(array_column($d['lojas'], 'id'))->toBe([$this->a])->and((float) $d['lojas'][0]['agora']['margem_pct'])->toBe(60.0);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['purchase_n_sell_report.view', 'access_all_locations'], $this->seededTenant()));
    expect(collect($dados()['lojas'])->firstWhere('id', $this->a)['agora']['margem_pct'])->toBeNull();
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(['sell.create'], $this->seededTenant()));
    $this->get('/loja/comparar')->assertForbidden();
});

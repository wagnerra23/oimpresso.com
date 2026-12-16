<?php

declare(strict_types=1);
// Cobre UC-RES-01, UC-RES-02, UC-RES-03, UC-RES-04, UC-RES-05 (resources/js/Pages/Relatorios/Estoque/Index.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

// Estoque e valores por três caminhos: JSON do DataTable da Blade × props da Page × conta à mão. Local próprio do teste
// (o relatório filtra por local). Tenant 98 × 99 (ADR 0358).

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->tudo = ['stock_report.view', 'access_all_locations', 'view_product_stock_value', 'access_default_selling_price'];
    $this->versaoInertia = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $this->inertia = ['X-Inertia' => 'true', 'X-Inertia-Version' => $this->versaoInertia, 'X-Requested-With' => 'XMLHttpRequest'];
    resEntrar($this, $this->tudo);
});

/** Entra como um usuário do tenant 98 com as permissões dadas (fica em $teste->user). */
function resEntrar($teste, array $permissoes): void
{
    $teste->user = $teste->usuarioComPermissoes($permissoes, $teste->business);
    $teste->actingAs($teste->user);
    session(['user.business_id' => $teste->business->id, 'user.id' => $teste->user->id, 'business.id' => $teste->business->id]);
    // A Blade formata com num_f, que lê a moeda que o SetSessionData põe na sessão no login.
    session(['currency' => ['symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','], 'business.date_format' => 'd/m/Y']);
}

/** Produto com estoque no local: [estoque, preço de venda, comprado, preço de compra, vendido]. */
function resProduto(int $businessId, int $local, int $criador, string $sku, array $v): void
{
    [$estoque, $venda, $comprado, $custo, $vendido] = $v;
    $p = EstoqueFixture::singleProduct($businessId);
    $variacao = $p->variations[0]['variation_id'];
    DB::table('variations')->where('id', $variacao)->update(['sub_sku' => $sku, 'sell_price_inc_tax' => $venda]);
    EstoqueFixture::setStock($p, 0, $local, $estoque);
    // Com filtro de local, o relatório só lista produto disponível no local (product_locations).
    DB::table('product_locations')->insert(['product_id' => $p->productId, 'location_id' => $local]);
    $compra = DB::table('transactions')->insertGetId([
        'business_id' => $businessId, 'location_id' => $local, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'paid',
        'transaction_date' => '2099-01-01 10:00:00', 'final_total' => $comprado * $custo, 'total_before_tax' => $comprado * $custo,
        'created_by' => $criador, 'essentials_duration' => 0, 'ref_no' => 'RES-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $variacao, 'quantity' => $comprado,
        'purchase_price' => $custo, 'purchase_price_inc_tax' => $custo, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    if ($vendido > 0) {
        $venda_id = DB::table('transactions')->insertGetId([
            'business_id' => $businessId, 'location_id' => $local, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid',
            'transaction_date' => '2099-01-02 10:00:00', 'final_total' => $vendido * $venda, 'total_before_tax' => $vendido * $venda,
            'created_by' => $criador, 'essentials_duration' => 0, 'invoice_no' => 'RES-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('transaction_sell_lines')->insert([
            'transaction_id' => $venda_id, 'product_id' => $p->productId, 'variation_id' => $variacao, 'quantity' => $vendido,
            'quantity_returned' => 0, 'unit_price' => $venda, 'unit_price_inc_tax' => $venda, 'unit_price_before_discount' => $venda,
            'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }
}

function resTela($teste, int $local, int $pagina = 1): array
{
    $r = $teste->withHeaders($teste->inertia)->get('/reports/stock-report?'.http_build_query(['tela' => 'nova', 'location_id' => $local, 'page' => $pagina]));
    $r->assertOk();
    expect($r->json('component'))->toBe('Relatorios/Estoque/Index');

    return $r->json('props');
}

test('UC-RES-01 estoque e valor — iguais ao JSON do DataTable da Blade e à conta à mão', function () {
    $local = EstoqueFixture::locationId($this->business->id, '-RES-'.uniqid());
    resProduto($this->business->id, $local, $this->user->id, 'RES-A-'.uniqid(), [7, 20, 7, 12, 2]);

    // Caminho 1: o JSON que o DataTable da Blade pede, com as colunas do report.js.
    $colunas = [];
    foreach ([['action', 'action', 'false'], ['sku', 'variations.sub_sku', 'true'], ['product', 'p.name', 'true'], ['variation', 'variation', 'true'], ['category_name', 'c.name', 'true'], ['location_name', 'l.name', 'true'], ['unit_price', 'variations.sell_price_inc_tax', 'true'], ['stock', 'stock', 'false'], ['stock_price', 'stock_price', 'false'], ['stock_value_by_sale_price', 'stock_value_by_sale_price', 'false'], ['potential_profit', 'potential_profit', 'false'], ['total_sold', 'total_sold', 'false'], ['total_transfered', 'total_transfered', 'false'], ['total_adjusted', 'total_adjusted', 'false']] as $i => [$d, $n, $busca]) {
        $colunas[$i] = ['data' => $d, 'name' => $n, 'searchable' => $busca, 'orderable' => in_array($d, ['action', 'stock_value_by_sale_price', 'potential_profit'], true) ? 'false' : 'true', 'search' => ['value' => '', 'regex' => 'false']];
    }
    $dt = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->get('/reports/stock-report?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => -1, 'columns' => $colunas,
            'order' => [['column' => 1, 'dir' => 'asc']], 'search' => ['value' => '', 'regex' => 'false'], 'location_id' => $local]));
    $dt->assertOk();
    expect($dt->json('error'))->toBeNull();
    expect($dt->json('data'))->toHaveCount(1);
    $orig = fn (string $c) => (float) (preg_match('/data-orig-value="([^"]*)"/', (string) $dt->json('data.0.'.$c), $m) ? $m[1] : 'NaN');

    // Caminho 2: a Page.
    $linha = resTela($this, $local)['linhas'][0];
    $tela = [(float) $linha['estoque'], (float) $linha['valor_compra'], (float) $linha['valor_venda'], (float) $linha['lucro_potencial'], (float) $linha['vendido']];
    expect($tela)->toEqual([$orig('stock'), $orig('stock_price'), $orig('stock_value_by_sale_price'), $orig('potential_profit'), $orig('total_sold')]);

    // Conta à mão: estoque 7; valor pela compra 7 × 12 = 84; pela venda 7 × 20 = 140; lucro 140 − 84 = 56; vendido 2.
    expect($tela)->toEqual([7.0, 84.0, 140.0, 56.0, 2.0]);
});

test('UC-RES-02 — preço e valores só com a permissão, como na Blade', function () {
    $local = EstoqueFixture::locationId($this->business->id, '-RES-'.uniqid());
    resProduto($this->business->id, $local, $this->user->id, 'RES-B-'.uniqid(), [7, 20, 7, 12, 0]);

    resEntrar($this, ['stock_report.view', 'access_all_locations']);
    $props = resTela($this, $local);
    expect([$props['mostra_valor'], $props['mostra_preco']])->toBe([false, false]);
    expect([$props['linhas'][0]['valor_compra'], $props['linhas'][0]['valor_venda'], $props['linhas'][0]['lucro_potencial'], $props['linhas'][0]['preco']])->toBe([null, null, null, null]);
    expect((float) $props['linhas'][0]['estoque'])->toEqual(7.0);
});

test('UC-RES-03 — 25 por página pelo SKU', function () {
    $local = EstoqueFixture::locationId($this->business->id, '-RES-'.uniqid());
    $sufixo = uniqid();
    for ($i = 0; $i < 26; $i++) {
        resProduto($this->business->id, $local, $this->user->id, sprintf('RES%02d-%s', $i, $sufixo), [1, 10, 1, 5, 0]);
    }

    $p1 = resTela($this, $local, 1);
    expect($p1['linhas'])->toHaveCount(25);
    expect($p1['paginacao'])->toMatchArray(['atual' => 1, 'ultima' => 2, 'total' => 26]);
    expect($p1['linhas'][0]['sku'])->toBe('RES00-'.$sufixo);
    expect(array_column(resTela($this, $local, 2)['linhas'], 'sku'))->toBe(['RES25-'.$sufixo]);
});

test('UC-RES-04 Tier 0 — estoque do negócio 99 não aparece; permissão da Blade', function () {
    $alheio = $this->seededSupportClientTenant();
    expect($alheio->id)->not->toBe($this->business->id);
    $donoAlheio = \App\User::factory()->create(['business_id' => $alheio->id])->id;
    $localAlheio = EstoqueFixture::locationId($alheio->id, '-RES-'.uniqid());
    resProduto($alheio->id, $localAlheio, $donoAlheio, 'RES-X-'.uniqid(), [9, 20, 9, 12, 0]);

    expect(resTela($this, $localAlheio)['linhas'])->toBe([]);

    // Sem a permissão: 403 na tela nova e na Blade.
    resEntrar($this, []);
    $this->withHeaders($this->inertia)->get('/reports/stock-report?tela=nova')->assertForbidden();
    $this->withHeaders([])->get('/reports/stock-report')->assertForbidden();
});

test('UC-RES-05 Tier 0 — o JSON do DataTable só traz as colunas de valor com view_product_stock_value', function () {
    $local = EstoqueFixture::locationId($this->business->id, '-RES-'.uniqid());
    resProduto($this->business->id, $local, $this->user->id, 'RES-J-'.uniqid(), [7, 20, 7, 12, 0]);

    $json = function () use ($local) {
        $colunas = [];
        foreach ([['sku', 'variations.sub_sku'], ['stock', 'stock'], ['stock_price', 'stock_price'], ['stock_value_by_sale_price', 'stock_value_by_sale_price'], ['potential_profit', 'potential_profit']] as $i => [$d, $n]) {
            $colunas[$i] = ['data' => $d, 'name' => $n, 'searchable' => $d === 'sku' ? 'true' : 'false', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']];
        }
        $r = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
            ->get('/reports/stock-report?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => -1, 'columns' => $colunas,
                'order' => [['column' => 0, 'dir' => 'asc']], 'search' => ['value' => '', 'regex' => 'false'], 'location_id' => $local]));
        $r->assertOk();
        expect($r->json('error'))->toBeNull();
        $l = $r->json('data.0');
        $orig = fn ($v) => $v === null ? null : (float) (preg_match('/data-orig-value="([^"]*)"/', (string) $v, $m) ? $m[1] : 'NaN');

        return [$orig($l['stock_price']), $orig($l['stock_value_by_sale_price']), $orig($l['potential_profit'])];
    };

    // Com a permissão: os mesmos números de antes (84 · 140 · 56).
    expect($json())->toBe([84.0, 140.0, 56.0]);

    // Sem a permissão: as três colunas vêm vazias, como a Blade já fazia na tela.
    resEntrar($this, ['stock_report.view', 'access_all_locations']);
    expect($json())->toBe([null, null, null]);
});

// ── Onda F-backend (2026-12-14): busca por nome ou SKU e ordem por coluna, no servidor ─────────────────

/** Produto com estoque no local e nome dado (o nome é o que a busca e a ordem por produto leem). */
function resProdutoNomeado(int $businessId, int $local, int $criador, string $sku, string $nome): void
{
    resProduto($businessId, $local, $criador, $sku, [3, 10, 3, 5, 0]);
    DB::table('products')->whereIn('id', DB::table('variations')->where('sub_sku', $sku)->pluck('product_id'))->update(['name' => $nome]);
}

function resTelaCom($teste, array $q): array
{
    $r = $teste->withHeaders($teste->inertia)->get('/reports/stock-report?'.http_build_query(['tela' => 'nova'] + $q));
    $r->assertOk();

    return $r->json('props');
}

test('UC-RES-07 Tier 0 — busca por nome ou SKU no servidor, sem trazer produto do negócio 99', function () {
    $tok = strtoupper(bin2hex(random_bytes(3)));
    $local = EstoqueFixture::locationId($this->business->id, '-RES-'.uniqid());
    resProdutoNomeado($this->business->id, $local, $this->user->id, "RES-$tok-1", "Camiseta $tok Azul");
    resProdutoNomeado($this->business->id, $local, $this->user->id, "RES-$tok-2", "Calça $tok Preta");
    resProdutoNomeado($this->business->id, $local, $this->user->id, 'RES-OUTRO-'.uniqid(), 'Boné sem o termo');
    $alheio = $this->seededSupportClientTenant();
    $localAlheio = EstoqueFixture::locationId($alheio->id, '-RES-'.uniqid());
    resProdutoNomeado($alheio->id, $localAlheio, \App\User::factory()->create(['business_id' => $alheio->id])->id, "RES-$tok-99", "Camiseta $tok do 99");

    // Pelo nome: só a camiseta do 98 (a do 99 tem o mesmo termo e não vem).
    $porNome = resTelaCom($this, ['q' => "Camiseta $tok"]);
    expect(collect($porNome['linhas'])->pluck('sku')->all())->toBe(["RES-$tok-1"]);
    expect($porNome['filtros']['q'])->toBe("Camiseta $tok");
    // Pelo SKU: as duas do 98, nenhuma do 99; e a paginação conta só o resultado da busca.
    $porSku = resTelaCom($this, ['q' => "RES-$tok"]);
    expect(collect($porSku['linhas'])->pluck('sku')->sort()->values()->all())->toBe(["RES-$tok-1", "RES-$tok-2"]);
    expect($porSku['paginacao']['total'])->toBe(2);
    // `%` e `_` na busca são texto, não curinga.
    expect(resTelaCom($this, ['q' => '%'.$tok.'_'])['linhas'])->toBe([]);
});

test('UC-RES-08 — ordem por SKU ou por produto (whitelist) no servidor', function () {
    $tok = strtoupper(bin2hex(random_bytes(3)));
    $local = EstoqueFixture::locationId($this->business->id, '-RES-'.uniqid());
    // SKU e nome em ordens opostas, para a ordem pedida ser visível.
    resProdutoNomeado($this->business->id, $local, $this->user->id, "RES-$tok-C", "$tok Alfa");
    resProdutoNomeado($this->business->id, $local, $this->user->id, "RES-$tok-B", "$tok Beta");
    resProdutoNomeado($this->business->id, $local, $this->user->id, "RES-$tok-A", "$tok Gama");
    $base = ['location_id' => $local];

    expect(collect(resTelaCom($this, $base)['linhas'])->pluck('sku')->all())->toBe(["RES-$tok-A", "RES-$tok-B", "RES-$tok-C"]);
    expect(collect(resTelaCom($this, $base + ['ordem' => 'produto', 'direcao' => 'asc'])['linhas'])->pluck('produto')->all())
        ->toBe(["$tok Alfa", "$tok Beta", "$tok Gama"]);
    expect(collect(resTelaCom($this, $base + ['ordem' => 'sku', 'direcao' => 'desc'])['linhas'])->pluck('sku')->all())
        ->toBe(["RES-$tok-C", "RES-$tok-B", "RES-$tok-A"]);
    // Fora da whitelist: a ordem de sempre (SKU crescente).
    $fora = resTelaCom($this, $base + ['ordem' => 'p.name desc', 'direcao' => 'desc']);
    expect($fora['filtros'])->toMatchArray(['ordem' => 'sku', 'direcao' => 'asc']);
    expect(collect($fora['linhas'])->pluck('sku')->all())->toBe(["RES-$tok-A", "RES-$tok-B", "RES-$tok-C"]);
});

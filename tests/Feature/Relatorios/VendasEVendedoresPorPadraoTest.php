<?php

declare(strict_types=1);
// Cobre UC-RVP-06, UC-RVP-07, UC-RVP-08, UC-RVA-06, UC-RVC-06, UC-RVG-01, UC-RVG-02, UC-RVG-03, UC-RVG-04, UC-COM-06 e UC-COM-07
// (casos.md de VendasProduto, VendasAgrupado, VendasComCompra, VendasPorGrupo e Report/SalesRepresentative).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Support\EstoqueFixture;

/**
 * Vendas por produto (as cinco abas) e Vendedores na tela nova por padrão. O mesmo cenário (duas lojas, dentro e fora do
 * período, dois vendedores) é lido pelo JSON da clássica e pela nova com os mesmos filtros, por quem vê tudo e por quem
 * só tem uma loja. Tenant 98 × 99 (ADR 0358).
 */
uses(DatabaseTransactions::class);

const VPP_PERMISSOES = ['purchase_n_sell_report.view', 'sales_representative.view', 'direct_sell.view', 'sell.view', 'all_expense.access'];
const VPP_PERIODO = ['start_date' => '2031-06-01', 'end_date' => '2031-06-30'];

beforeEach(function () {
    if (! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }
    $this->business = $this->seededTenant();
    $this->inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
    vppEntrar($this, [...VPP_PERMISSOES, 'access_all_locations']);
});

function vppEntrar($teste, array $permissoes, ?int $soNaLoja = null): void
{
    $user = $teste->usuarioComPermissoes($permissoes, $teste->business);
    if ($soNaLoja !== null) {
        $user = \Tests\Support\CenarioDeLojas::daLoja($user, [$soNaLoja]);
    }
    $teste->user = $user;
    $teste->actingAs($user);
    session(['user.business_id' => $teste->business->id, 'user.id' => $user->id, 'business.id' => $teste->business->id,
        'business.date_format' => 'd/m/Y', 'business.time_format' => 24, 'business.currency_precision' => 2,
        'currency' => ['symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
}

/** Categoria ou marca do negócio. */
function vppCadastro($teste, string $tabela, string $nome): int
{
    return DB::table($tabela)->insertGetId(['business_id' => $teste->business->id, 'name' => $nome, 'created_by' => $teste->user->id, 'created_at' => now(), 'updated_at' => now()]
        + ($tabela === 'categories' ? ['parent_id' => 0, 'category_type' => 'product'] : []));
}

/** Produto simples com categoria, marca e saldo na loja; devolve [product_id, variation_id, fixture]. */
function vppProduto($teste, int $loja, float $saldo, ?int $categoria, ?int $marca, array $mais = []): array
{
    $p = EstoqueFixture::singleProduct($teste->business->id);
    DB::table('products')->where('id', $p->productId)->update(['category_id' => $categoria, 'brand_id' => $marca] + $mais);
    EstoqueFixture::setStock($p, 0, $loja, $saldo);

    return [$p->productId, $p->variations[0]['variation_id'], $p];
}

/**
 * Venda finalizada com os itens [produto, vendido, devolvido, preço], paga em parte; devolve o id.
 *
 * @param  list<array{0: array{0: int, 1: int}, 1: float, 2: float, 3: float}>  $itens
 */
function vppVenda($teste, int $loja, int $cliente, string $quando, array $itens, array $mais = []): int
{
    $total = array_sum(array_map(fn ($i) => ($i[1] - $i[2]) * $i[3], $itens));
    $venda = DB::table('transactions')->insertGetId($mais + ['business_id' => $teste->business->id, 'location_id' => $loja, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'partial', 'contact_id' => $cliente, 'transaction_date' => $quando, 'final_total' => $total, 'total_before_tax' => $total,
        'created_by' => $teste->user->id, 'essentials_duration' => 0, 'invoice_no' => 'VPP-'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    foreach ($itens as [$produto, $vendido, $devolvido, $preco]) {
        DB::table('transaction_sell_lines')->insert(['transaction_id' => $venda, 'product_id' => $produto[0], 'variation_id' => $produto[1], 'quantity' => $vendido,
            'quantity_returned' => $devolvido, 'unit_price' => $preco, 'unit_price_inc_tax' => $preco, 'unit_price_before_discount' => $preco, 'item_tax' => 0,
            'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('transaction_payments')->insert(['transaction_id' => $venda, 'business_id' => $teste->business->id, 'amount' => $total / 2, 'method' => 'cash', 'is_return' => 0,
        'paid_on' => $quando, 'payment_ref_no' => 'VPP-P-'.uniqid(), 'created_by' => $teste->user->id, 'created_at' => now(), 'updated_at' => now()]);

    return $venda;
}

function vppCliente($teste): int
{
    return \Tests\Support\CenarioDeLojas::contato($teste->business->id, $teste->user->id, 'customer');
}

function vppNova($teste, string $rota, array $q = []): array
{
    return $teste->flushHeaders()->withHeaders($teste->inertia)->get('/reports/'.$rota.'?'.http_build_query($q))->assertOk()->json('props');
}

/** Linhas do JSON do DataTable da clássica (XHR sem X-Inertia). */
function vppClassica($teste, string $url, array $q = []): array
{
    $r = $teste->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->get($url.'?'.http_build_query($q + ['draw' => 1, 'start' => 0, 'length' => -1]))->assertOk();
    expect($r->json('error'))->toBeNull();

    return $r->json('data');
}

/** O número que a clássica soma no rodapé (`data-orig-value`). */
function vppNumero(mixed $html): float
{
    return round((float) (preg_match('/data-orig-value="([^"]*)"/', (string) $html, $m) ? $m[1] : 0), 4);
}

function vppOrdem(array $linhas): array
{
    sort($linhas);

    return $linhas;
}

/** Duas lojas, duas categorias, duas marcas, um produto sem cadastro, vendas dentro e fora do período. */
function vppCenario($teste): object
{
    $a = EstoqueFixture::locationId($teste->business->id, '-VPP-A-'.uniqid());
    $b = EstoqueFixture::locationId($teste->business->id, '-VPP-B-'.uniqid());
    [$cat1, $cat2] = [vppCadastro($teste, 'categories', 'VPP Adesivos'), vppCadastro($teste, 'categories', 'VPP Lonas')];
    [$mar1, $mar2] = [vppCadastro($teste, 'brands', 'VPP Marca 1'), vppCadastro($teste, 'brands', 'VPP Marca 2')];
    $p1 = vppProduto($teste, $a, 10, $cat1, $mar1);
    $p2 = vppProduto($teste, $a, 5, $cat1, $mar2);
    $p3 = vppProduto($teste, $b, 7, $cat2, $mar1);
    $p4 = vppProduto($teste, $b, 2, null, null);
    $cliente = vppCliente($teste);
    vppVenda($teste, $a, $cliente, '2031-06-05 09:00:00', [[$p1, 4, 1, 20], [$p2, 2, 0, 50]]);
    vppVenda($teste, $a, $cliente, '2031-06-30 18:30:00', [[$p1, 1, 0, 25]]);
    vppVenda($teste, $b, $cliente, '2031-06-10 14:00:00', [[$p3, 3, 0, 40], [$p4, 6, 0, 5]]);
    vppVenda($teste, $a, $cliente, '2031-07-02 10:00:00', [[$p1, 90, 0, 100]]);
    vppVenda($teste, $a, $cliente, '2031-06-06 10:00:00', [[$p1, 50, 0, 9]], ['status' => 'draft']);

    return (object) compact('a', 'b', 'cat1', 'cat2', 'mar1', 'mar2', 'p1', 'p2', 'p3', 'p4', 'cliente');
}

dataset('endereços que abrem na nova', [
    'UC-RVP-06 detalhado' => ['product-sell-report', 'Relatorios/VendasProduto/Index', 'report.product_sell_report'],
    'UC-RVC-06 com a compra' => ['product-sell-report-with-purchase', 'Relatorios/VendasComCompra/Index', null],
    'UC-RVA-06 por dia' => ['product-sell-grouped-report', 'Relatorios/VendasAgrupado/Index', null],
    'UC-RVG-01 por categoria e marca' => ['product-sell-grouped-by', 'Relatorios/VendasPorGrupo/Index', null],
    'UC-COM-06 vendedores' => ['sales-representative-report', 'Report/SalesRepresentative/Index', 'report.sales_representative'],
]);

test('o endereço de sempre abre a tela nova; a clássica só com ?classico=1; sem permissão, 403 nas duas', function (string $rota, string $page, ?string $blade) {
    $this->flushHeaders()->get("/reports/{$rota}?start_date=2031-06-01&end_date=2031-06-30")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->component($page, false));
    expect($this->flushHeaders()->withHeaders($this->inertia)->get("/reports/{$rota}?tela=nova&start_date[]=x&q[]=y")->assertOk()->json('component'))->toBe($page);
    if ($blade !== null) {
        $this->flushHeaders()->get("/reports/{$rota}?classico=1")->assertOk()->assertViewIs($blade);
    }

    vppEntrar($this, ['access_all_locations']);
    $this->flushHeaders()->get("/reports/{$rota}")->assertForbidden();
    $this->flushHeaders()->get("/reports/{$rota}?classico=1")->assertForbidden();
})->with('endereços que abrem na nova');

test('valor — as cinco leituras dão os números da clássica: por período, por loja, com horário e para quem só tem uma loja', function () {
    $c = vppCenario($this);
    // A clássica manda a data com o horário no próprio campo; a nova, separado.
    $dosDois = function (array $q, string $das = '00:00', string $ate = '23:59'): array {
        $classico = ['start_date' => $q['start_date'].' '.$das, 'end_date' => $q['end_date'].' '.$ate] + $q;
        $novo = $q + ['start_time' => $das, 'end_time' => $ate];
        $classica = $nova = [];
        foreach (['product-sell-report' => ['sell_qty', 'subtotal'], 'product-sell-grouped-report' => ['total_qty_sold', 'subtotal'], 'product-sell-report-with-purchase' => ['purchase_quantity']] as $rota => $colunas) {
            $classica[$rota] = vppOrdem(array_map(fn ($l) => array_map(fn ($k) => vppNumero($l[$k]), $colunas), vppClassica($this, '/reports/'.$rota, $classico)));
            $chaves = count($colunas) === 2 ? ['quantidade', 'subtotal'] : ['quantidade'];
            $nova[$rota] = vppOrdem(array_map(fn ($l) => array_map(fn ($k) => round((float) $l[$k], 4), $chaves), vppNova($this, $rota, $novo)['linhas']));
        }
        foreach (['category' => 'category_name', 'brand' => 'brand_name'] as $por => $coluna) {
            $classica[$por] = vppOrdem(array_map(fn ($l) => [html_entity_decode((string) $l[$coluna]), vppNumero($l['total_qty_sold']), vppNumero($l['subtotal'])], vppClassica($this, '/reports/product-sell-grouped-by', $classico + ['group_by' => $por])));
            $props = vppNova($this, 'product-sell-grouped-by', $novo + ['group_by' => $por]);
            $nova[$por] = vppOrdem(array_map(fn ($l) => [$l['nome'], round((float) $l['quantidade'], 4), round((float) $l['subtotal'], 4)], $props['linhas']));
            expect(round((float) $props['rodape']['subtotal'], 4))->toBe(round(array_sum(array_column($classica[$por], 2)), 4));
        }

        return [$classica, $nova];
    };

    [$classica, $nova] = $dosDois(VPP_PERIODO);
    expect($nova)->toBe($classica);
    // Conta à mão: Adesivos 3 × 20 + 2 × 50 + 1 × 25 = 185; Lonas 3 × 40 = 120; sem categoria 6 × 5 = 30.
    expect($nova['category'])->toBe(vppOrdem([['VPP Adesivos', 6.0, 185.0], ['VPP Lonas', 3.0, 120.0], [__('lang_v1.uncategorized'), 6.0, 30.0]]));
    expect($nova['brand'])->toBe(vppOrdem([['VPP Marca 1', 7.0, 205.0], ['VPP Marca 2', 2.0, 100.0], [__('lang_v1.no_brand'), 6.0, 30.0]]));

    // UC-RVP-07: o horário corta a venda das 18h30 do último dia nas duas.
    [$classica, $nova] = $dosDois(VPP_PERIODO, '08:00', '18:00');
    expect($nova)->toBe($classica);
    expect($nova['category'])->toContain(['VPP Adesivos', 5.0, 160.0]);

    foreach ([['location_id' => $c->a], ['location_id' => $c->b], ['category_id' => $c->cat1], ['brand_id' => $c->mar1], ['customer_id' => $c->cliente]] as $filtro) {
        [$classica, $nova] = $dosDois($filtro + VPP_PERIODO);
        expect($nova)->toBe($classica);
        expect($nova['product-sell-report'])->not->toBeEmpty();
    }

    // Quem só tem a loja B não vê a A em nenhuma leitura.
    vppEntrar($this, VPP_PERMISSOES, $c->b);
    [$classica, $nova] = $dosDois(VPP_PERIODO);
    expect($nova)->toBe($classica);
    expect(array_column($nova['category'], 0))->not->toContain('VPP Adesivos');
});

test('UC-RVG-02 — o estoque por categoria soma todos os produtos do grupo, onde a clássica mostra o saldo de um só', function () {
    $c = vppCenario($this);
    $estoque = fn (array $q = []) => collect(vppNova($this, 'product-sell-grouped-by', ['group_by' => 'category'] + $q + VPP_PERIODO)['linhas'])->pluck('estoque', 'nome')->map(fn ($v) => (float) $v)->all();

    // Adesivos: 10 do primeiro produto + 5 do segundo.
    expect($estoque()['VPP Adesivos'])->toBe(15.0);
    $classica = collect(vppClassica($this, '/reports/product-sell-grouped-by', ['group_by' => 'category'] + VPP_PERIODO))->first(fn ($l) => $l['category_name'] === 'VPP Adesivos');
    expect(vppNumero($classica['current_stock']))->toBeIn([10.0, 5.0]);

    // Na loja B não há saldo desses produtos; o saldo que existe em outra loja não aparece para quem só tem a B.
    EstoqueFixture::setStock($c->p3[2], 0, $c->a, 100);
    expect($estoque()['VPP Lonas'])->toBe(107.0);
    vppEntrar($this, VPP_PERMISSOES, $c->b);
    expect($estoque()['VPP Lonas'])->toBe(7.0);
});

test('UC-RVP-08 — campos personalizados do produto aparecem quando a empresa os nomeou, na tela, na busca e no arquivo', function () {
    $loja = EstoqueFixture::locationId($this->business->id, '-VPP-C-'.uniqid());
    $cliente = vppCliente($this);
    $com = vppProduto($this, $loja, 1, null, null, ['product_custom_field1' => 'Azul royal']);
    $sem = vppProduto($this, $loja, 1, null, null);
    $venda = vppVenda($this, $loja, $cliente, '2031-06-05 09:00:00', [[$com, 1, 0, 10], [$sem, 1, 0, 10]]);

    $props = vppNova($this, 'product-sell-report', ['customer_id' => $cliente]);
    expect($props['campos'])->toBe([]);
    session(['business.custom_labels' => json_encode(['product' => ['custom_field_1' => 'Cor', 'custom_field_2' => '']])]);
    $props = vppNova($this, 'product-sell-report', ['customer_id' => $cliente, 'q' => 'azul roy']);
    expect($props['campos'])->toBe(['Cor']);
    expect($props['linhas'])->toHaveCount(1);
    expect($props['linhas'][0]['campos'])->toBe(['Azul royal']);
    expect($props['linhas'][0]['venda_id'])->toBe($venda);

    $csv = $this->flushHeaders()->get('/reports/product-sell-report?'.http_build_query(['tela' => 'nova', 'formato' => 'csv', 'customer_id' => $cliente]))->assertOk()->streamedContent();
    expect($csv)->toContain('Produto;SKU;Cor;Cliente')->toContain('Azul royal')->toContain('R$ 10,00');
    expect(substr_count(trim($csv), "\n"))->toBe(2);
});

test('UC-RVG-03 — os arquivos das outras leituras trazem as linhas da tela', function () {
    $c = vppCenario($this);
    $csv = fn (string $rota, array $q = []) => $this->flushHeaders()->get('/reports/'.$rota.'?'.http_build_query(['tela' => 'nova', 'formato' => 'csv', 'customer_id' => $c->cliente] + $q + VPP_PERIODO))->assertOk()->streamedContent();

    expect($csv('product-sell-grouped-by', ['group_by' => 'category']))->toContain('Categoria;"Estoque atual";"Qtd. vendida";Subtotal')->toContain('"VPP Adesivos";15,00;6,00;"R$ 185,00"');
    expect($csv('product-sell-grouped-by', ['group_by' => 'brand']))->toContain('Marca;')->toContain('"VPP Marca 1";17,00;7,00;"R$ 205,00"');
    expect(substr_count(trim($csv('product-sell-grouped-report')), "\n"))->toBe(5);
    expect($csv('product-sell-report-with-purchase'))->toContain('Compra');
});

test('UC-RVG-04 Tier 0 — venda e estoque de outra empresa não entram na soma por categoria nem por marca', function () {
    vppCenario($this);
    $alheio = $this->seededSupportClientTenant();
    $antes = vppNova($this, 'product-sell-grouped-by', ['group_by' => 'brand'] + VPP_PERIODO)['linhas'];
    $p = EstoqueFixture::singleProduct($alheio->id);
    $loja = EstoqueFixture::locationId($alheio->id);
    EstoqueFixture::setStock($p, 0, $loja, 999);
    $minha = $this->business;
    $this->business = $alheio;
    vppVenda($this, $loja, vppCliente($this), '2031-06-05 09:00:00', [[[$p->productId, $p->variations[0]['variation_id']], 8, 0, 70]]);
    $this->business = $minha;
    expect(vppNova($this, 'product-sell-grouped-by', ['group_by' => 'brand'] + VPP_PERIODO)['linhas'])->toBe($antes);
    foreach (['category', 'brand'] as $por) {
        expect(vppNova($this, 'product-sell-grouped-by', ['group_by' => $por, 'customer_id' => 0, 'location_id' => $loja] + VPP_PERIODO)['linhas'])->toBe([]);
    }
});

test('UC-COM-07 valor — as quatro listas do vendedor batem com a conta direta e com os totais do resumo', function () {
    $loja = EstoqueFixture::locationId($this->business->id, '-VPP-V-'.uniqid());
    $cliente = vppCliente($this);
    $vendedor = \App\User::factory()->create(['business_id' => $this->business->id, 'is_cmmsn_agnt' => 1, 'cmmsn_percent' => 5]);
    $produto = vppProduto($this, $loja, 1, null, null);
    vppVenda($this, $loja, $cliente, '2031-06-05 09:00:00', [[$produto, 2, 0, 150]], ['created_by' => $vendedor->id]);
    vppVenda($this, $loja, $cliente, '2031-06-30 20:00:00', [[$produto, 1, 0, 80]], ['commission_agent' => $vendedor->id]);
    vppVenda($this, $loja, $cliente, '2031-07-01 09:00:00', [[$produto, 9, 0, 80]], ['commission_agent' => $vendedor->id, 'created_by' => $vendedor->id]);
    DB::table('transactions')->insert(['business_id' => $this->business->id, 'location_id' => $loja, 'type' => 'expense', 'status' => 'final', 'payment_status' => 'due',
        'transaction_date' => '2031-06-12 09:00:00', 'final_total' => 33, 'total_before_tax' => 33, 'expense_for' => $vendedor->id, 'ref_no' => 'VPP-D', 'created_by' => $this->user->id,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $filtro = VPP_PERIODO + ['location_id' => $loja];

    // A lista de vendas lê a empresa inteira da sessão (módulos ligados).
    \Tests\Support\CenarioDeLojas::entrar($this, $this->user);
    // Os pedidos que a tela faz (leituraDasListas.ts), com a ordem dela.
    $lista = fn (string $url, array $q, array $colunas, int $ordem) => vppClassica($this, $url, $filtro + $q + ['order' => [['column' => $ordem, 'dir' => 'desc']], 'search' => ['value' => 'VPP-', 'regex' => 'false'],
        'columns' => array_map(fn ($c) => ['data' => $c[0], 'name' => $c[1], 'searchable' => ($c[2] ?? false) ? 'true' : 'false', 'orderable' => 'true', 'search' => ['value' => '', 'regex' => 'false']], $colunas)]);
    $colunasVenda = [['transaction_date', 'transaction_date'], ['invoice_no', 'transactions.invoice_no', true], ['conatct_name', 'conatct_name', true], ['business_location', 'bl.name', true],
        ['payment_status', 'payment_status'], ['final_total', 'final_total'], ['total_paid', 'total_paid'], ['total_remaining', 'total_remaining']];

    $vendas = $lista('/sells', ['created_by' => $vendedor->id], $colunasVenda, 0);
    expect(array_map(fn ($l) => [vppNumero($l['final_total']), vppNumero($l['total_paid']), vppNumero($l['total_remaining'])], $vendas))->toBe([[300.0, 150.0, 150.0]]);
    expect($vendas[0]['DT_RowAttr']['data-href'])->toMatch('/\/sells\/\d+$/');
    // UC-COM-11: a lista diz qual venda teve devolução, o mesmo dado do sinal da clássica.
    expect((int) $vendas[0]['return_exists'])->toBe(0);
    $devolvida = (int) \Illuminate\Support\Str::afterLast($vendas[0]['DT_RowAttr']['data-href'], '/');
    $devolucao = DB::table('transactions')->insertGetId(['business_id' => $this->business->id, 'location_id' => $loja, 'type' => 'sell_return', 'status' => 'final', 'payment_status' => 'due', 'return_parent_id' => $devolvida,
        'transaction_date' => '2031-06-20 09:00:00', 'final_total' => 1, 'total_before_tax' => 1, 'invoice_no' => 'VPP-CN', 'created_by' => $vendedor->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $comDevolucao = $lista('/sells', ['created_by' => $vendedor->id], $colunasVenda, 0)[0];
    expect((int) $comDevolucao['return_exists'])->toBe(1)->and($comDevolucao['invoice_no'])->toContain(__('lang_v1.some_qty_returned_from_sell'));
    DB::table('transactions')->where('id', $devolucao)->delete(); // o resto do teste confere os totais sem ela

    $comissao = $lista('/sells', ['commission_agent' => $vendedor->id], $colunasVenda, 0);
    expect(array_map(fn ($l) => vppNumero($l['final_total']), $comissao))->toBe([80.0]);
    $total = $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/reports/sales-representative-total-commission?'.http_build_query($filtro + ['commission_agent' => $vendedor->id]));
    expect((float) $total->json('total_sales_with_commission'))->toBe(80.0);

    $despesas = $lista('/expenses', ['expense_for' => $vendedor->id], [['transaction_date', 'transaction_date'], ['ref_no', 'ref_no', true], ['category', 'ec.name', true], ['location_name', 'bl.name', true],
        ['payment_status', 'payment_status'], ['final_total', 'final_total'], ['expense_for', 'expense_for'], ['additional_notes', 'additional_notes']], 0);
    expect(array_map(fn ($l) => vppNumero($l['final_total']), $despesas))->toBe([33.0]);

    $pagamentos = $lista('/reports/sell-payment-report', ['commission_agent' => $vendedor->id], [['payment_ref_no', 'payment_ref_no', true], ['paid_on', 'paid_on'], ['amount', 'transaction_payments.amount'],
        ['customer', 'customer'], ['method', 'method'], ['invoice_no', 't.invoice_no', true]], 1);
    expect(array_map(fn ($l) => vppNumero($l['amount']), $pagamentos))->toBe([40.0]);
    expect((int) $pagamentos[0]['transaction_id'])->toBeGreaterThan(0);
});

test('UC-RVP-10 · UC-RVC-07 · UC-RVA-07 · UC-RVG-07 — uma data só também filtra, nas cinco leituras', function () {
    $c = vppCenario($this);
    // A leitura com a compra só mostra item ligado a uma compra: liga uma de junho e a de julho.
    foreach (['2031-06-30 18:30:00' => 1, '2031-07-02 10:00:00' => 90] as $quando => $qtd) {
        $linha = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.contact_id', $c->cliente)->where('t.transaction_date', $quando)->value('l.id');
        $compra = DB::table('transactions')->insertGetId(['business_id' => $this->business->id, 'location_id' => $c->a, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'paid',
            'contact_id' => $c->cliente, 'transaction_date' => '2031-05-01 08:00:00', 'final_total' => 1, 'total_before_tax' => 1, 'created_by' => $this->user->id, 'essentials_duration' => 0,
            'ref_no' => 'VPP-C-'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $lc = DB::table('purchase_lines')->insertGetId(['transaction_id' => $compra, 'product_id' => $c->p1[0], 'variation_id' => $c->p1[1], 'quantity' => 100, 'purchase_price' => 1,
            'purchase_price_inc_tax' => 1, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => $linha, 'purchase_line_id' => $lc, 'quantity' => $qtd, 'qty_returned' => 0, 'created_at' => now(), 'updated_at' => now()]);
    }
    $ver = function (array $datas) use ($c): array {
        $por = [];
        foreach (['product-sell-report' => [], 'product-sell-grouped-report' => [], 'product-sell-report-with-purchase' => [], 'categoria' => ['group_by' => 'category'], 'marca' => ['group_by' => 'brand']] as $nome => $mais) {
            $linhas = vppNova($this, $mais === [] ? $nome : 'product-sell-grouped-by', $datas + $mais + ['customer_id' => $c->cliente])['linhas'];
            $por[$nome] = vppOrdem(array_map(fn ($l) => [round((float) $l['quantidade'], 4), round((float) ($l['subtotal'] ?? 0), 4)], $linhas));
        }

        return $por;
    };

    $de = $ver(['start_date' => '2031-07-01']);
    $ate = $ver(['end_date' => '2031-06-30']);
    expect($de)->toBe($ver(['start_date' => '2031-07-01', 'end_date' => '2031-07-31']))->and($ate)->toBe($ver(VPP_PERIODO));
    // À mão: julho é 90 × 100; junho, por categoria, 185 + 120 + 30.
    foreach (['product-sell-report', 'product-sell-grouped-report', 'categoria', 'marca'] as $nome) {
        expect($de[$nome])->toBe([[90.0, 9000.0]], $nome);
        expect(array_sum(array_column($ate[$nome], 1)))->toBe(335.0, $nome);
    }
    expect(array_column($de['product-sell-report-with-purchase'], 0))->toBe([90.0])->and(array_column($ate['product-sell-report-with-purchase'], 0))->toBe([1.0]);
    // O horário acompanha a data do seu lado: a venda de 02/07 é das 10h, a última de junho é das 18h30.
    expect($ver(['start_date' => '2031-07-02', 'start_time' => '12:00'])['categoria'])->toBe([])
        ->and(array_sum(array_column($ver(['end_date' => '2031-06-30', 'end_time' => '18:00'])['categoria'], 1)))->toBe(310.0);
});

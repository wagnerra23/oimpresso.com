<?php

declare(strict_types=1);
// Cobre UC-RLP-05, UC-RES-09, UC-RES-10, UC-RIM-07, UC-RCT-04, UC-RCT-05, UC-RCP-04, UC-RCP-05, UC-RPC-08, UC-RPC-09,
// UC-RPV-08, UC-RPV-09, UC-RCX-05 e UC-RCX-06 (casos.md de cada tela em resources/js/Pages/Relatorios).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Tests\Support\CenarioDeLojas;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture;

/**
 * Relatórios na tela nova por padrão ([W] 2026-12-25, "Começar agora"): o endereço de sempre abre a Page e a Blade só
 * com `?classico=1`. A troca só vale porque os números batem: o mesmo cenário (duas lojas, dentro e fora do período) é
 * lido pela clássica e pela nova com os mesmos filtros, por quem vê tudo e por quem só tem uma loja.
 * Tenant 98 (ADR 0358). Datas em 2031: `cash_registers.created_at` é TIMESTAMP e não passa de 2038.
 */
uses(DatabaseTransactions::class);

const RTN_PERMISSOES = ['profit_loss_report.view', 'stock_report.view', 'view_product_stock_value', 'access_default_selling_price',
    'tax_report.view', 'contacts_report.view', 'purchase_n_sell_report.view', 'register_report.view', 'view_cash_register', 'close_cash_register'];
const RTN_PERIODO = ['start_date' => '2031-06-01', 'end_date' => '2031-06-30'];

beforeEach(function () {
    if (! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }
    $this->business = $this->seededTenant();
    $this->inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
    rtnEntrar($this, [...RTN_PERMISSOES, 'access_all_locations']);
});

function rtnEntrar($teste, array $permissoes, ?int $soNaLoja = null): void
{
    $user = $teste->usuarioComPermissoes($permissoes, $teste->business);
    if ($soNaLoja !== null) {
        // A loja permitida é permissão direta do usuário (User::permitted_locations).
        \Spatie\Permission\Models\Permission::findOrCreate('location.'.$soNaLoja, 'web');
        $user->givePermissionTo('location.'.$soNaLoja);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $user = \App\User::findOrFail($user->id);
    }
    $teste->user = $user;
    $teste->actingAs($user);
    session(['user.business_id' => $teste->business->id, 'user.id' => $user->id, 'business.id' => $teste->business->id,
        'business.date_format' => 'd/m/Y', 'business.time_format' => 24, 'business.currency_precision' => 2,
        'currency' => ['symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
}

/**
 * Uma loja com compra, venda, despesa, pagamentos, caixa e estoque; tudo repetido em julho (fora do período) com outro valor.
 *
 * @return object{loja: int, contato: int, sku: string, compra: string, venda: string, caixa: int, imposto: int}
 */
function rtnLoja($teste, int $base, int $imposto): object
{
    [$biz, $criador] = [$teste->business->id, $teste->user->id];
    $loja = EstoqueFixture::locationId($biz, '-RTN-'.uniqid());
    $agora = ['created_at' => now(), 'updated_at' => now()];
    $contato = DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'both', 'name' => 'RTN '.uniqid(), 'mobile' => '0', 'created_by' => $criador] + $agora);
    $p = EstoqueFixture::singleProduct($biz);
    $variacao = $p->variations[0]['variation_id'];
    $sku = 'RTN-'.uniqid();
    DB::table('variations')->where('id', $variacao)->update(['sub_sku' => $sku, 'sell_price_inc_tax' => 30]);
    EstoqueFixture::setStock($p, 0, $loja, $base);
    DB::table('product_locations')->insert(['product_id' => $p->productId, 'location_id' => $loja]);

    $ids = [];
    foreach (['2031-06-30 15:00:00' => $base, '2031-07-10 10:00:00' => $base * 100] as $quando => $valor) {
        $tx = fn (string $tipo, string $status, float $total) => DB::table('transactions')->insertGetId([
            'business_id' => $biz, 'location_id' => $loja, 'type' => $tipo, 'status' => $status, 'payment_status' => 'partial', 'contact_id' => $contato,
            'transaction_date' => $quando, 'final_total' => $total + 3, 'total_before_tax' => $total, 'tax_id' => $imposto, 'tax_amount' => 3,
            'created_by' => $criador, 'essentials_duration' => 0, 'ref_no' => 'RTN-R-'.uniqid(), 'invoice_no' => 'RTN-V-'.uniqid(),
        ] + $agora);
        $pago = fn (int $de, float $quanto, string $forma, array $mais) => DB::table('transaction_payments')->insert([
            'transaction_id' => $de, 'business_id' => $biz, 'amount' => $quanto, 'method' => $forma, 'is_return' => 0, 'paid_on' => $quando,
            'payment_ref_no' => 'RTN-P-'.uniqid(), 'created_by' => $criador,
        ] + $mais + $agora);
        $item = ['product_id' => $p->productId, 'variation_id' => $variacao, 'quantity' => 4, 'quantity_returned' => 1, 'item_tax' => 0] + $agora;

        $compra = $tx('purchase', 'received', $valor * 2);
        DB::table('purchase_lines')->insert(['transaction_id' => $compra, 'purchase_price' => $valor, 'purchase_price_inc_tax' => $valor, 'quantity_adjusted' => 1] + $item);
        $pago($compra, $valor, 'cheque', ['cheque_number' => 'CH'.$valor, 'document' => 'recibo.pdf']);
        $venda = $tx('sell', 'final', $valor * 5);
        DB::table('transaction_sell_lines')->insert(['transaction_id' => $venda, 'unit_price' => $valor, 'unit_price_inc_tax' => $valor, 'unit_price_before_discount' => $valor] + $item);
        $pago($venda, $valor * 3, 'card', ['card_transaction_number' => 'CT'.$valor]);
        $tx('expense', 'final', $valor / 2);

        $caixa = DB::table('cash_registers')->insertGetId(['business_id' => $biz, 'location_id' => $loja, 'user_id' => $criador, 'status' => 'open',
            'total_card_slips' => 0, 'total_cheques' => 0, 'created_at' => $quando, 'updated_at' => now()]);
        DB::table('cash_register_transactions')->insert(['cash_register_id' => $caixa, 'amount' => $valor, 'pay_method' => 'cash', 'type' => 'credit', 'transaction_type' => 'sell'] + $agora);
        $ids[] = [$compra, $venda, $caixa];
    }

    return (object) ['loja' => $loja, 'contato' => $contato, 'sku' => $sku, 'imposto' => $imposto, 'caixa' => $ids[0][2],
        'compra' => (string) DB::table('transactions')->where('id', $ids[0][0])->value('ref_no'), 'compraId' => $ids[0][0],
        'venda' => (string) DB::table('transactions')->where('id', $ids[0][1])->value('invoice_no')];
}

function rtnImposto($teste): int
{
    return DB::table('tax_rates')->insertGetId(['business_id' => $teste->business->id, 'name' => 'RTN 10%', 'amount' => 10, 'is_tax_group' => 0,
        'created_by' => $teste->user->id, 'created_at' => now(), 'updated_at' => now()]);
}

/** Props da tela nova pelo endereço comum, sem `tela=nova`. */
function rtnNova($teste, string $rota, array $q): array
{
    $r = $teste->flushHeaders()->withHeaders($teste->inertia)->get('/reports/'.$rota.'?'.http_build_query($q));
    $r->assertOk();

    return $r->json('props');
}

/** As linhas da tela nova em todas as páginas, só com os números pedidos. */
function rtnLinhasDaNova($teste, string $rota, array $q, Closure $numeros): array
{
    $linhas = [];
    $pagina = 1;
    do {
        $props = rtnNova($teste, $rota, $q + ['page' => $pagina]);
        array_push($linhas, ...array_map($numeros, $props['linhas']));
    } while ($pagina++ < $props['paginacao']['ultima']);

    return rtnOrdenadas($linhas);
}

/** As linhas do JSON que o DataTable da clássica recebe (XHR sem X-Inertia), só com os números (`data-orig-value`). */
function rtnLinhasDaClassica($teste, string $rota, array $q, array $colunas): array
{
    $r = $teste->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->get('/reports/'.$rota.'?'.http_build_query($q + ['draw' => 1, 'start' => 0, 'length' => -1]));
    $r->assertOk();
    expect($r->json('error'))->toBeNull();
    $numero = fn ($html) => (float) (preg_match('/data-orig-value="([^"]*)"/', (string) $html, $m) ? $m[1] : 0);

    return rtnOrdenadas(array_map(fn (array $l) => array_map(fn (string $c) => $numero($l[$c] ?? ''), $colunas), $r->json('data')));
}

function rtnOrdenadas(array $linhas): array
{
    $linhas = array_map(fn (array $l) => array_map(fn ($v) => round((float) $v, 4), array_values($l)), $linhas);
    sort($linhas);

    return $linhas;
}

/** Os dois lados do mesmo relatório, com os mesmos filtros: [clássica, nova]. */
function rtnDosDois($teste, string $relatorio, array $q, int $imposto): array
{
    $tabela = function (string $rota, array $colunas, array $chaves) use ($teste, $q): array {
        return [rtnLinhasDaClassica($teste, $rota, $q, $colunas), rtnLinhasDaNova($teste, $rota, $q, fn (array $l) => array_map(fn (string $c) => $l[$c], $chaves))];
    };
    switch ($relatorio) {
        case 'stock-report':
            return $tabela($relatorio, ['stock', 'stock_price', 'stock_value_by_sale_price', 'potential_profit', 'total_sold', 'total_transfered', 'total_adjusted'],
                ['estoque', 'valor_compra', 'valor_venda', 'lucro_potencial', 'vendido', 'transferido', 'ajustado']);
        case 'customer-supplier':
            return $tabela($relatorio, ['total_purchase', 'total_purchase_return', 'total_invoice', 'total_sell_return', 'opening_balance_due', 'due'],
                ['compras', 'devolucoes_compra', 'vendas', 'devolucoes_venda', 'saldo_inicial_devido', 'devido']);
        case 'product-purchase-report':
            return $tabela($relatorio, ['purchase_qty', 'quantity_adjusted', 'subtotal'], ['quantidade', 'ajustado', 'subtotal']);
        case 'purchase-payment-report':
        case 'sell-payment-report':
            return $tabela($relatorio, ['amount'], ['valor']);
        case 'register-report':
            return [rtnLinhasDaClassica($teste, $relatorio, $q, ['total_cash_payment', 'total_card_payment', 'total']),
                rtnLinhasDaNova($teste, $relatorio, $q, fn (array $l) => [$l['valores']['cash'], $l['valores']['card'], $l['total']])];
        case 'tax-report':
            $classica = $nova = [];
            foreach (['purchase', 'sell', 'expense'] as $tipo) {
                $classica[$tipo] = rtnLinhasDaClassica($teste, 'tax-details', $q + ['type' => $tipo], ['total_before_tax', 'tax_'.$imposto]);
                $nova[$tipo] = rtnLinhasDaNova($teste, 'tax-report', $q + ['tipo' => $tipo], fn (array $l) => [$l['total'], $l['impostos'][(string) $imposto]]);
            }
            $classica['diferenca'] = [[(float) $teste->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/reports/tax-report?'.http_build_query($q))->json('tax_diff')]];
            $nova['diferenca'] = [[(float) rtnNova($teste, 'tax-report', $q + ['tipo' => 'purchase'])['resumo']['diferenca']]];

            return [$classica, $nova];
        default: // profit-loss: os números do HTML do partial, na ordem em que aparecem
            $html = (string) $teste->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/reports/profit-loss?'.http_build_query($q))->assertOk()->getContent();
            $naBlade = function (string $rotulo) use ($html): float {
                expect(preg_match('/'.preg_quote($rotulo, '/').'.*?<span class="display_currency"[^>]*>\s*(-?[0-9.]+)/s', $html, $m))->toBe(1);

                return round((float) $m[1], 2);
            };
            $props = rtnNova($teste, 'profit-loss', $q);
            $naNova = fn (string $lado, string $rotulo) => round((float) collect($props[$lado])->firstWhere('rotulo', $rotulo)['valor'], 2);

            return [
                [[$naBlade(__('home.total_sell')), $naBlade(__('report.total_expense')), $naBlade(__('lang_v1.gross_profit').':'), $naBlade(__('report.net_profit').':')]],
                [[$naNova('direita', 'Total de vendas (sem imposto e desconto)'), $naNova('esquerda', 'Total de despesas'), round((float) $props['resultado']['lucro_bruto'], 2), round((float) $props['resultado']['lucro_liquido'], 2)]],
            ];
    }
}

dataset('relatórios que abrem na nova', [
    'UC-RLP-05 lucro' => ['profit-loss', 'Relatorios/LucroPrejuizo/Index', 'report.profit_loss', 'profit_loss_report.view'],
    'UC-RES-09 estoque' => ['stock-report', 'Relatorios/Estoque/Index', 'report.stock_report', 'stock_report.view'],
    'UC-RIM-07 impostos' => ['tax-report', 'Relatorios/Impostos/Index', 'report.tax_report', 'tax_report.view'],
    'UC-RCT-04 contatos' => ['customer-supplier', 'Relatorios/Contatos/Index', 'report.contact', 'contacts_report.view'],
    'UC-RCP-04 compras por produto' => ['product-purchase-report', 'Relatorios/ComprasProduto/Index', 'report.product_purchase_report', 'purchase_n_sell_report.view'],
    'UC-RPC-08 pagamentos de compra' => ['purchase-payment-report', 'Relatorios/PagamentosCompra/Index', 'report.purchase_payment_report', 'purchase_n_sell_report.view'],
    'UC-RPV-08 pagamentos de venda' => ['sell-payment-report', 'Relatorios/PagamentosVenda/Index', 'report.sell_payment_report', 'purchase_n_sell_report.view'],
    'UC-RCX-05 caixa' => ['register-report', 'Relatorios/Caixa/Index', 'report.register_report', 'register_report.view'],
]);

test('o endereço de sempre abre a tela nova com os filtros; a clássica só com ?classico=1; sem permissão, 403 nas duas', function (string $rota, string $page, string $blade) {
    // Menu e favorito: carga cheia, sem X-Inertia, com o filtro que já estava no endereço.
    $this->flushHeaders()->get("/reports/{$rota}?start_date=2031-06-01&end_date=2031-06-30")->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->component($page, false));
    // Visita Inertia (manda X-Requested-With) e o endereço antigo com tela=nova.
    foreach (["/reports/{$rota}", "/reports/{$rota}?tela=nova"] as $url) {
        expect($this->flushHeaders()->withHeaders($this->inertia)->get($url)->assertOk()->json('component'))->toBe($page);
    }
    $this->flushHeaders()->get("/reports/{$rota}?classico=1")->assertOk()->assertViewIs($blade);

    rtnEntrar($this, ['access_all_locations']);
    $this->flushHeaders()->get("/reports/{$rota}")->assertForbidden();
    $this->flushHeaders()->get("/reports/{$rota}?classico=1")->assertForbidden();
})->with('relatórios que abrem na nova');

test('valor — a nova e a clássica dão os mesmos números: por período, por loja e para quem só tem uma loja', function (string $rota) {
    $imposto = rtnImposto($this);
    $a = rtnLoja($this, 10, $imposto);
    $b = rtnLoja($this, 40, $imposto);
    $vazia = fn (array $lados) => collect($lados[1])->flatten()->filter(fn ($v) => (float) $v !== 0.0)->isEmpty();
    // O caixa não tem filtro de loja em nenhuma das telas; o estoque não tem período.
    $periodo = $rota === 'stock-report' ? [] : RTN_PERIODO;

    $lados = [];
    foreach (['tudo' => $periodo, 'loja A' => ['location_id' => $a->loja] + $periodo, 'loja B' => ['location_id' => $b->loja] + $periodo] as $nome => $q) {
        $lados[$nome] = rtnDosDois($this, $rota, $q, $imposto);
        expect($lados[$nome][1])->toEqual($lados[$nome][0], "{$rota}, {$nome}");
        expect($vazia($lados[$nome]))->toBeFalse("{$rota}, {$nome}: o cenário não chegou ao relatório");
    }
    if ($rota !== 'register-report') {
        expect($lados['loja A'][1])->not->toEqual($lados['loja B'][1]); // controle: o filtro de loja muda o número
    }

    // Quem só tem a loja A: sem filtro vê o mesmo que o filtro da loja A, nas duas telas, e pedir a loja B não abre nada.
    rtnEntrar($this, RTN_PERMISSOES, $a->loja);
    $so = rtnDosDois($this, $rota, $periodo, $imposto);
    expect($so[1])->toEqual($so[0], "{$rota}, pessoa de uma loja");
    if ($rota === 'register-report') {
        expect($so[1])->toHaveCount(1);
    } else {
        expect($so[1])->toEqual($lados['loja A'][1]);
        $daOutra = rtnDosDois($this, $rota, ['location_id' => $b->loja] + $periodo, $imposto);
        expect($daOutra[1])->toEqual($daOutra[0], "{$rota}, pedindo a loja de outro");
        expect($vazia($daOutra))->toBeTrue("{$rota}: a loja B apareceu para quem só tem a A");
    }
})->with('relatórios que abrem na nova');

test('valor — fora do período fica de fora (controle de que o filtro de data chega à consulta)', function () {
    $a = rtnLoja($this, 10, rtnImposto($this));
    $q = ['location_id' => $a->loja];
    foreach (['purchase-payment-report' => 10.0, 'sell-payment-report' => 30.0] as $rota => $esperado) {
        expect(rtnLinhasDaNova($this, $rota, $q + RTN_PERIODO, fn (array $l) => [$l['valor']]))->toEqual([[$esperado]]);
        expect(rtnLinhasDaNova($this, $rota, $q, fn (array $l) => [$l['valor']]))->toHaveCount(2);
    }
});

test('UC-RES-10 estoque — resumo do topo igual ao da clássica, histórico, subcategoria e campo personalizado', function () {
    $a = rtnLoja($this, 10, rtnImposto($this));
    $produto = (int) DB::table('variations')->where('sub_sku', $a->sku)->value('product_id');
    $cat = fn (string $nome, int $pai) => DB::table('categories')->insertGetId(['name' => $nome, 'business_id' => $this->business->id, 'parent_id' => $pai,
        'category_type' => 'product', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $mae = $cat('RTN Mãe', 0);
    $filha = $cat('RTN Filha', $mae);
    DB::table('products')->where('id', $produto)->update(['category_id' => $mae, 'sub_category_id' => $filha, 'product_custom_field2' => 'Prateleira 7']);
    // O resumo é o estoque de hoje: a compra precisa ser do passado para ter valor.
    DB::table('transactions')->where('location_id', $a->loja)->update(['transaction_date' => '2026-01-10 10:00:00']);

    $q = ['location_id' => $a->loja, 'category_id' => $mae, 'sub_category_id' => $filha];
    $props = rtnNova($this, 'stock-report', $q);
    expect($props['linhas'])->toHaveCount(1);
    expect($props['linhas'][0]['historico_url'])->toStartWith("/products/stock-history/{$produto}?location_id={$a->loja}&variation_id=");
    expect($props['personalizados'])->toHaveCount(1);
    expect($props['linhas'][0]['personalizados'][$props['personalizados'][0]['indice']])->toBe('Prateleira 7');
    expect(collect($props['subcategorias'])->pluck('id')->all())->toBe([$filha]);
    expect(rtnNova($this, 'stock-report', ['sub_category_id' => $filha + 999] + $q)['linhas'])->toBe([]);

    // O resumo é deferido: vem na segunda visita, com o mesmo número do GET /reports/get-stock-value da clássica.
    $resumo = $this->flushHeaders()->withHeaders($this->inertia + ['X-Inertia-Partial-Component' => 'Relatorios/Estoque/Index', 'X-Inertia-Partial-Data' => 'resumo'])
        ->get('/reports/stock-report?'.http_build_query($q))->json('props.resumo');
    $classica = $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/reports/get-stock-value?'.http_build_query($q))->assertOk()->json();
    expect($resumo)->toEqual($classica);
    expect((float) $resumo['closing_stock_by_pp'])->not->toEqual(0.0);

    // Sem a permissão do valor: sem resumo e sem coluna de valor no CSV.
    rtnEntrar($this, ['stock_report.view', 'access_all_locations']);
    expect(rtnNova($this, 'stock-report', $q)['resumo'])->toBeNull();
    $csv = $this->flushHeaders()->get('/reports/stock-report?'.http_build_query($q + ['formato' => 'csv']))->assertOk()->streamedContent();
    expect($csv)->toContain($a->sku)->not->toContain('Valor (compra)')->not->toContain('Preço de venda');
});

test('UC-RCT-05 · UC-RCP-05 · UC-RPC-09 · UC-RPV-09 — a busca acha a linha no servidor, e o total do período acompanha', function () {
    $imposto = rtnImposto($this);
    $a = rtnLoja($this, 10, $imposto);
    rtnLoja($this, 40, $imposto);
    $nome = (string) DB::table('contacts')->where('id', $a->contato)->value('name');

    expect(rtnNova($this, 'customer-supplier', RTN_PERIODO + ['q' => $nome])['linhas'])->toHaveCount(1);
    $compras = rtnNova($this, 'product-purchase-report', RTN_PERIODO + ['q' => $a->sku])['linhas'];
    expect($compras)->toHaveCount(1)->and($compras[0]['compra_id'])->toBe($a->compraId);

    foreach (['purchase-payment-report' => [$a->compra, 10.0, 'cheque nº CH10', 'PagamentosCompra'], 'sell-payment-report' => [$a->venda, 30.0, 'cartão nº CT10', 'PagamentosVenda']] as $rota => [$q, $valor, $detalhe, $page]) {
        $linhas = rtnNova($this, $rota, RTN_PERIODO + ['q' => $q])['linhas'];
        expect($linhas)->toHaveCount(1);
        expect((float) $linhas[0]['valor'])->toEqual($valor)->and($linhas[0]['forma_detalhe'])->toContain($detalhe);
        $total = $this->flushHeaders()->withHeaders($this->inertia + ['X-Inertia-Partial-Component' => "Relatorios/{$page}/Index", 'X-Inertia-Partial-Data' => 'total_periodo'])
            ->get("/reports/{$rota}?".http_build_query(RTN_PERIODO + ['q' => $q]))->json('props.total_periodo');
        expect((float) $total)->toEqual($valor);
    }
    expect(rtnNova($this, 'purchase-payment-report', RTN_PERIODO + ['q' => $a->compra])['linhas'][0]['documento_url'])->toEndWith('/uploads/documents/recibo.pdf');
});

test('exportar CSV — as linhas do filtro, sem paginar, com a permissão da tela', function (string $rota, array $mais, string $permissao) {
    $a = rtnLoja($this, 10, rtnImposto($this));
    $q = $mais + ['formato' => 'csv'] + ($rota === 'stock-report' ? ['location_id' => $a->loja] : ['location_id' => $a->loja] + RTN_PERIODO);
    $r = $this->flushHeaders()->get("/reports/{$rota}?".http_build_query($q));
    $r->assertOk();
    expect((string) $r->headers->get('Content-Type'))->toContain('text/csv');
    expect(array_filter(explode("\n", trim($r->streamedContent()))))->toHaveCount(2); // cabeçalho + a linha do período

    rtnEntrar($this, ['access_all_locations']);
    $this->flushHeaders()->get("/reports/{$rota}?".http_build_query($q))->assertForbidden();
})->with([
    'UC-RES-09 estoque' => ['stock-report', [], 'stock_report.view'],
    'UC-RIM-07 impostos' => ['tax-details', ['tela' => 'nova', 'tipo' => 'sell'], 'tax_report.view'],
    'UC-RCT-04 contatos' => ['customer-supplier', [], 'contacts_report.view'],
    'UC-RCP-04 compras' => ['product-purchase-report', [], 'purchase_n_sell_report.view'],
    'UC-RCX-05 caixa' => ['register-report', [], 'register_report.view'],
]);

test('UC-RES-11 estoque — compra e venda pelas telas: resumo e tabela batem; compra pendente e venda sem saldo separam os dois, igual na clássica', function () {
    $biz = (int) $this->business->id;
    rtnEntrar($this, [...RTN_PERMISSOES, 'access_all_locations', 'purchase.create', 'sell.create', 'direct_sell.access']);
    CenarioDeLojas::entrar($this, $this->user);
    $loja = EstoqueFixture::locationId($biz, '-RTN-'.uniqid());
    $p = EstoqueFixture::singleProduct($biz);
    DB::table('variations')->where('id', $p->variationId())->update(['default_sell_price' => 20, 'sell_price_inc_tax' => 20]);
    DB::table('product_locations')->insert(['product_id' => $p->productId, 'location_id' => $loja]);
    $fornecedor = CenarioDeLojas::contato($biz, $this->user->id, 'supplier');
    $cliente = CenarioDeLojas::contato($biz, $this->user->id, 'customer');
    $comprar = fn (string $qtd, string $situacao) => SuprimentosFixture::comprar($this, $loja, $fornecedor, [SuprimentosFixture::item($p, $qtd, '12')], (string) ((int) $qtd * 12), ['status' => $situacao]);
    $vender = fn (int $qtd) => $this->post('/pos', CenarioDeLojas::venda($p, 0, $loja, $cliente, $qtd));

    // [resumo compra, resumo venda, tabela compra, tabela venda], nas duas telas.
    $confere = function (array $esperado) use ($loja) {
        $q = ['location_id' => $loja];
        $nova = rtnNova($this, 'stock-report', $q)['rodape'];
        $resumo = $this->flushHeaders()->withHeaders($this->inertia + ['X-Inertia-Partial-Component' => 'Relatorios/Estoque/Index', 'X-Inertia-Partial-Data' => 'resumo'])
            ->get('/reports/stock-report?'.http_build_query($q))->json('props.resumo');
        expect(array_map('floatval', [$resumo['closing_stock_by_pp'], $resumo['closing_stock_by_sp'], $nova['valor_compra'], $nova['valor_venda']]))->toEqual($esperado);

        $topo = $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/reports/get-stock-value?'.http_build_query($q))->json();
        $linha = rtnLinhasDaClassica($this, 'stock-report', $q, ['stock_price', 'stock_value_by_sale_price'])[0];
        expect(array_map('floatval', [$topo['closing_stock_by_pp'], $topo['closing_stock_by_sp'], ...array_values($linha)]))->toEqual($esperado);
        $this->flushHeaders();
    };

    $comprar('10', 'received');
    $vender(3);
    $confere([84.0, 140.0, 84.0, 140.0]);      // 7 × 12 e 7 × 20
    $comprar('5', 'pending');
    $confere([144.0, 240.0, 84.0, 140.0]);     // o resumo soma as 5 que não chegaram
    DB::table('business')->where('id', $biz)->update(['pos_settings' => json_encode(['allow_overselling' => 1])]);
    CenarioDeLojas::entrar($this, $this->user);
    $vender(9);
    $confere([60.0, 100.0, 0.0, -40.0]);       // saldo −2: a tabela acusa, o resumo só vê as 5 pendentes
});

test('UC-RCX-06 caixa — "Fechar caixa" só no caixa aberto e só para quem pode fechar', function () {
    $a = rtnLoja($this, 10, rtnImposto($this));
    $linha = fn () => collect(rtnNova($this, 'register-report', RTN_PERIODO)['linhas'])->firstWhere('id', $a->caixa);
    expect($linha()['fechar_url'])->toBe("/cash-register/close-register/{$a->caixa}");
    $contagem = $linha()['fechar_url'];
    CenarioDeLojas::entrar($this, $this->user);   // a contagem lê os módulos da empresa na sessão, como no login
    $this->flushHeaders()->get($contagem)->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Relatorios/FechamentoCaixa/Index')->where('caixa.id', (int) $a->caixa)->whereNot('contagem', null));
    DB::table('cash_registers')->where('id', $a->caixa)->update(['status' => 'close', 'closed_at' => '2031-06-30 20:00:00']);
    expect($linha()['fechar_url'])->toBeNull();

    DB::table('cash_registers')->where('id', $a->caixa)->update(['status' => 'open']);
    rtnEntrar($this, ['register_report.view', 'access_all_locations']);
    expect($linha()['fechar_url'])->toBeNull();
});

test('UC-RLP-05 · filtro em lista no endereço é ignorado, não derruba o relatório', function (string $rota) {
    $lista = '?'.http_build_query(array_fill_keys(['start_date', 'end_date', 'location_id', 'supplier_id', 'contact_id', 'contact_type', 'customer_group_id', 'payment_types',
        'user_id', 'status', 'category_id', 'sub_category_id', 'brand_id', 'unit_id', 'only_mfg_products', 'variation_id', 'q', 'ordem', 'direcao', 'page', 'formato', 'tipo'], ['x']));
    $this->flushHeaders()->get("/reports/{$rota}{$lista}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('filtros'));
    $this->flushHeaders()->withHeaders($this->inertia)->get("/reports/{$rota}{$lista}")->assertOk();
})->with(['profit-loss', 'stock-report', 'tax-report', 'customer-supplier', 'product-purchase-report', 'purchase-payment-report', 'sell-payment-report', 'register-report']);

test('uma data só também filtra: "de" é dali em diante, "até" é até ali, e as duas metades somam o todo', function (string $rota, Closure $numeros, ?array $aMao) {
    $a = rtnLoja($this, 10, rtnImposto($this));
    $caixas = DB::table('cash_registers')->where('location_id', $a->loja)->pluck('id')->all();
    // O caixa não tem filtro de loja: ficam só os dois do cenário.
    $ver = fn (array $datas) => array_values(array_filter(rtnLinhasDaNova($this, $rota, $datas + ['location_id' => $a->loja], $numeros),
        fn (array $l) => $rota !== 'register-report' || in_array((int) $l[0], $caixas, true)));

    $ate = $ver(['end_date' => '2031-06-30']);
    $de = $ver(['start_date' => '2031-07-01']);
    expect($ate)->toHaveCount(1)->and($de)->toHaveCount(1)
        // O mesmo que o período fechado, que já era conferido com a clássica.
        ->and($ate)->toEqual($ver(RTN_PERIODO))
        ->and($de)->toEqual($ver(['start_date' => '2031-07-01', 'end_date' => '2031-07-31']))
        ->and(rtnOrdenadas([...$ate, ...$de]))->toEqual($ver([]));
    if ($aMao !== null) {
        expect([$ate, $de])->toEqual($aMao);
    }
})->with([
    'UC-RCP-06 compras por produto' => ['product-purchase-report', fn (array $l) => [$l['quantidade'], $l['subtotal']], null],
    'UC-RPC-10 pagamentos de compra' => ['purchase-payment-report', fn (array $l) => [$l['valor']], [[[10.0]], [[1000.0]]]],
    'UC-RPV-11 pagamentos de venda' => ['sell-payment-report', fn (array $l) => [$l['valor']], [[[30.0]], [[3000.0]]]],
    'UC-RCX-08 caixa' => ['register-report', fn (array $l) => [$l['id'], $l['total']], null],
]);

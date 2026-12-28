<?php

declare(strict_types=1);
// Cobre o "corte do último dia do período" (ADR 0482, fora do escopo contábil: conserto comum com teste).

use App\Http\Controllers\ReportController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

// O fim do período chegava cru na consulta: `transaction_date <= '2099-11-30'` para na meia-noite do dia 30 e
// deixa o dia inteiro de fora (Clientes e fornecedores manda só a data), e `<= '2099-12-05 23:59'` deixa de fora
// o que caiu de 23:59:01 a 23:59:59 (Vendas por produto manda hora e minuto). Cada caso lança uma venda no último
// dia e outra no primeiro segundo do dia seguinte: a primeira tem de entrar, a segunda não. Tenant 98 (ADR 0358).

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->user = $this->usuarioComPermissoes(
        ['contacts_report.view', 'purchase_n_sell_report.view', 'access_all_locations'],
        $this->business
    );
    $this->versaoInertia = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $this->inertia = ['X-Inertia' => 'true', 'X-Inertia-Version' => $this->versaoInertia, 'X-Requested-With' => 'XMLHttpRequest'];

    $this->actingAs($this->user);
    session(['user.business_id' => $this->business->id, 'user.id' => $this->user->id, 'business.id' => $this->business->id]);
    session(['business.date_format' => 'd/m/Y', 'business.time_format' => 24, 'business.currency_symbol_placement' => 'before',
        'currency' => ['symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
});

function udpCliente(int $businessId, int $criador): int
{
    return DB::table('contacts')->insertGetId([
        'business_id' => $businessId, 'type' => 'customer', 'name' => 'UDP '.uniqid(), 'mobile' => '0', 'contact_status' => 'active',
        'created_by' => $criador, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Venda final do cliente na data/hora dada, com um item de $qtd × $preco. */
function udpVenda(int $businessId, int $criador, int $cliente, string $quando, float $qtd, float $preco): void
{
    $total = $qtd * $preco;
    $venda = DB::table('transactions')->insertGetId([
        'business_id' => $businessId, 'location_id' => EstoqueFixture::locationId($businessId), 'type' => 'sell',
        'status' => 'final', 'payment_status' => 'due', 'contact_id' => $cliente, 'transaction_date' => $quando,
        'final_total' => $total, 'total_before_tax' => $total, 'created_by' => $criador, 'essentials_duration' => 0,
        'invoice_no' => 'UDP-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $produto = EstoqueFixture::singleProduct($businessId);
    DB::table('transaction_sell_lines')->insert([
        'transaction_id' => $venda, 'product_id' => $produto->productId, 'variation_id' => $produto->variations[0]['variation_id'],
        'quantity' => $qtd, 'quantity_returned' => 0, 'unit_price' => $preco, 'unit_price_inc_tax' => $preco,
        'unit_price_before_discount' => $preco, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Colunas do DataTable como o report.js pede, para o JSON da tela antiga. */
function udpColunas(array $nomes): array
{
    $colunas = [];
    foreach ($nomes as $i => [$d, $n]) {
        $colunas[$i] = ['data' => $d, 'name' => $n, 'searchable' => 'false', 'orderable' => 'false', 'search' => ['value' => '', 'regex' => 'false']];
    }

    return $colunas;
}

test('fimDoPeriodo — dia vira fim do dia, minuto vira fim do minuto, o resto passa igual', function () {
    $m = new ReflectionMethod(ReportController::class, 'fimDoPeriodo');
    $c = app(ReportController::class);

    expect($m->invoke($c, '2099-11-30'))->toBe('2099-11-30 23:59:59');
    expect($m->invoke($c, '2099-12-05 23:59'))->toBe('2099-12-05 23:59:59');
    expect($m->invoke($c, '2099-12-05 18:30'))->toBe('2099-12-05 18:30:59');
    expect($m->invoke($c, '2099-12-05 23:59:59'))->toBe('2099-12-05 23:59:59');
});

test('Clientes e fornecedores — venda no último dia entra (tela nova e antiga); a do dia seguinte não', function () {
    $cliente = udpCliente($this->business->id, $this->user->id);
    udpVenda($this->business->id, $this->user->id, $cliente, '2099-11-30 15:00:00', 1, 100);
    udpVenda($this->business->id, $this->user->id, $cliente, '2099-12-01 00:00:00', 1, 300);
    $periodo = ['start_date' => '2099-11-01', 'end_date' => '2099-11-30', 'contact_id' => $cliente];

    // Tela nova.
    $r = $this->withHeaders($this->inertia)->get('/reports/customer-supplier?'.http_build_query(['tela' => 'nova'] + $periodo));
    $r->assertOk();
    expect($r->json('component'))->toBe('Relatorios/Contatos/Index');
    expect($r->json('props.linhas'))->toHaveCount(1);
    expect((float) $r->json('props.linhas.0.vendas'))->toEqual(100.0);

    // Tela antiga: o JSON do DataTable, com o período no formato que o report.js manda (só a data).
    $dt = $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->get('/reports/customer-supplier?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => -1,
            'columns' => udpColunas([['name', 'name'], ['total_invoice', 'total_invoice']]),
            'order' => [['column' => 0, 'dir' => 'asc']], 'search' => ['value' => '', 'regex' => 'false']] + $periodo));
    $dt->assertOk();
    expect($dt->json('data'))->toHaveCount(1);
    $vendas = preg_match('/data-orig-value="([^"]*)"/', (string) $dt->json('data.0.total_invoice'), $m) ? (float) $m[1] : NAN;
    expect($vendas)->toEqual(100.0);
});

test('Vendas por produto — venda às 23:59:30 do último dia entra (tela nova e antiga); a do dia seguinte não', function () {
    $cliente = udpCliente($this->business->id, $this->user->id);
    udpVenda($this->business->id, $this->user->id, $cliente, '2099-12-05 23:59:30', 2, 10);
    udpVenda($this->business->id, $this->user->id, $cliente, '2099-12-06 00:00:00', 7, 10);

    // Tela nova: período só com datas; o controller monta "início 00:00, fim 23:59".
    $r = $this->withHeaders($this->inertia)->get('/reports/product-sell-report?'.http_build_query(
        ['tela' => 'nova', 'customer_id' => $cliente, 'start_date' => '2099-12-05', 'end_date' => '2099-12-05']
    ));
    $r->assertOk();
    expect($r->json('component'))->toBe('Relatorios/VendasProduto/Index');
    expect($r->json('props.linhas'))->toHaveCount(1);
    expect((float) $r->json('props.rodape.subtotal'))->toEqual(20.0);

    // Tela antiga: o report.js manda "YYYY-MM-DD HH:mm".
    $dt = $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])
        ->get('/reports/product-sell-report?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => -1,
            'columns' => udpColunas([['product_name', 'p.name'], ['invoice_no', 't.invoice_no'], ['subtotal', 'subtotal']]),
            'order' => [['column' => 1, 'dir' => 'desc']], 'search' => ['value' => '', 'regex' => 'false'],
            'customer_id' => $cliente, 'start_date' => '2099-12-05 00:00', 'end_date' => '2099-12-05 23:59']));
    $dt->assertOk();
    expect($dt->json('error'))->toBeNull();
    expect($dt->json('data'))->toHaveCount(1);
});

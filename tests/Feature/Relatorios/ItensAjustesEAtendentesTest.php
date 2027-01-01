<?php

declare(strict_types=1);
// Cobre UC-RIT-01 a 06, UC-RAJ-01 a 05, UC-RAT-01 a 05, UC-RVL-06, UC-RVL-07, UC-RLT-08, UC-RLT-09, UC-RME-06, UC-RME-07, UC-RIA-05 e UC-RIA-06
// (casos.md de cada tela em resources/js/Pages/Relatorios).

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\CenarioDeLojas;
use Tests\Support\EstoqueFixture;

/**
 * Os relatórios que ainda abriam na clássica: Itens e Ajustes (telas novas), Atendentes (a leitura "Pedidos") e Validade, Lotes,
 * Mesas e Itens por atendente, que já tinham tela nova. A troca só vale porque os números batem: o mesmo cenário é lido pelo
 * JSON da clássica e pela Page, com os mesmos filtros. Tenant 98 (ADR 0358), só dado fictício, em junho de 2031.
 */
uses(DatabaseTransactions::class);

const RIA_TUDO = ['purchase_n_sell_report.view', 'stock_report.view', 'sales_representative.view', 'purchase.view', 'view_purchase_price', 'direct_sell.view'];
const RIA_JUNHO = ['start_date' => '2031-06-01', 'end_date' => '2031-06-30'];

beforeEach(function () {
    if (! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory): rode com DB_CONNECTION=mysql.');
    }
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    riaEntrar($this, [...RIA_TUDO, 'access_all_locations']);
    $this->criador = $this->eu->id;
});

function riaEntrar($t, array $permissoes, array $lojas = []): void
{
    $t->eu = CenarioDeLojas::daLoja($t->usuarioComPermissoes($permissoes, $t->empresa), $lojas);
    CenarioDeLojas::entrar($t, $t->eu);
}

/** Uma loja com compra (lote e validade), venda com atendente e mesa, devolução de parte dela e baixa por ajuste; tudo também em julho, com outro valor. */
function riaLoja($t, int $base, ?int $biz = null): object
{
    $biz ??= $t->biz;
    $loja = EstoqueFixture::locationId($biz, '-RIA-'.uniqid());
    $agora = ['created_at' => now(), 'updated_at' => now()];
    $contato = DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'both', 'name' => 'RIA '.uniqid(), 'mobile' => '0', 'created_by' => $t->criador] + $agora);
    $mesa = DB::table('res_tables')->insertGetId(['business_id' => $biz, 'location_id' => $loja, 'name' => 'Mesa '.uniqid(), 'created_by' => $t->criador] + $agora);
    $cat = fn (int $pai) => (int) DB::table('categories')->insertGetId(['business_id' => $biz, 'name' => 'RIA '.uniqid(), 'parent_id' => $pai, 'category_type' => 'product', 'created_by' => $t->criador] + $agora);
    $mae = $cat(0);
    $filha = $cat($mae);
    $p = EstoqueFixture::singleProduct($biz);
    $variacao = $p->variations[0]['variation_id'];
    $sku = 'RIA-'.uniqid();
    DB::table('variations')->where('id', $variacao)->update(['sub_sku' => $sku]);
    DB::table('products')->where('id', $p->productId)->update(['sku' => $sku, 'category_id' => $mae, 'sub_category_id' => $filha]);
    DB::table('product_locations')->insert(['product_id' => $p->productId, 'location_id' => $loja]);

    $ids = [];
    foreach (['2031-06-30 15:00:00' => $base, '2031-07-10 10:00:00' => $base * 100] as $quando => $valor) {
        $tx = fn (string $tipo, string $status, float $total, array $mais = []) => (int) DB::table('transactions')->insertGetId($mais + [
            'business_id' => $biz, 'location_id' => $loja, 'type' => $tipo, 'status' => $status, 'payment_status' => 'paid', 'contact_id' => $contato, 'transaction_date' => $quando,
            'final_total' => $total, 'total_before_tax' => $total, 'tax_amount' => 0, 'created_by' => $t->criador, 'essentials_duration' => 0,
            'ref_no' => 'RIA-R-'.uniqid(), 'invoice_no' => 'RIA-V-'.uniqid()] + $agora);
        $item = ['product_id' => $p->productId, 'variation_id' => $variacao] + $agora;
        $compra = $tx('purchase', 'received', $valor * 10);
        $lc = DB::table('purchase_lines')->insertGetId(['transaction_id' => $compra, 'quantity' => 10, 'quantity_sold' => 4, 'quantity_adjusted' => 2, 'quantity_returned' => 0, 'item_tax' => 0,
            'purchase_price' => $valor, 'purchase_price_inc_tax' => $valor, 'lot_number' => 'L'.$valor.uniqid(), 'exp_date' => substr($quando, 0, 10)] + $item);
        $venda = $tx('sell', 'final', $valor * 8, ['res_waiter_id' => $t->criador, 'res_table_id' => $mesa, 'discount_type' => 'percentage', 'discount_amount' => 10, 'tax_amount' => 3]);
        $lv = DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $venda, 'quantity' => 4, 'quantity_returned' => 1, 'unit_price' => $valor * 2, 'unit_price_inc_tax' => $valor * 2,
            'unit_price_before_discount' => $valor * 2, 'item_tax' => 0, 'sell_line_note' => 'Nota '.$valor, 'res_service_staff_id' => $t->criador, 'children_type' => ''] + $item);
        $ajuste = $tx('stock_adjustment', 'received', $valor * 2, ['adjustment_type' => 'abnormal', 'total_amount_recovered' => 5, 'motivo_do_ajuste' => 'furto', 'additional_notes' => 'arara', 'contact_id' => null]);
        $la = DB::table('stock_adjustment_lines')->insertGetId(['transaction_id' => $ajuste, 'quantity' => 2, 'unit_price' => $valor] + $item);
        $liga = fn (array $d) => DB::table('transaction_sell_lines_purchase_lines')->insert($d + ['purchase_line_id' => $lc, 'qty_returned' => 0] + $agora);
        $liga(['sell_line_id' => $lv, 'quantity' => 4, 'qty_returned' => 1]);
        $liga(['stock_adjustment_line_id' => $la, 'quantity' => 2]);
        $ids[] = compact('compra', 'venda', 'ajuste');
    }

    return (object) (['loja' => $loja, 'contato' => $contato, 'sku' => $sku, 'mae' => $mae, 'filha' => $filha, 'mesa' => $mesa] + $ids[0]);
}

/** A Page pelo endereço comum, numa visita Inertia; `$so` pede a prop deferida. */
function riaNova($t, string $url, array $q, ?string $so = null, ?string $page = null): array
{
    $cab = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];

    return $t->flushHeaders()->withHeaders($so === null ? $cab : $cab + ['X-Inertia-Partial-Component' => $page, 'X-Inertia-Partial-Data' => $so])
        ->get($url.'?'.http_build_query($q))->assertOk()->json('props');
}

/** O que o DataTable da clássica recebe. */
function riaClassica($t, string $url, array $q): array
{
    $r = $t->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'])->get($url.'?'.http_build_query($q + ['draw' => 1, 'start' => 0, 'length' => -1]))->assertOk();
    expect($r->json('error'))->toBeNull();

    return $r->json('data') ?? $r->json();
}

function riaNumeros(array $linhas, array $colunas): array
{
    $numero = fn ($v): float => round((float) (is_string($v) && preg_match('/data-orig-value="([^"]*)"/', $v, $m) ? $m[1] : (is_string($v) ? strip_tags($v) : $v)), 4);
    $l = array_map(fn (array $l) => array_map(fn (string $c) => $numero($l[$c]), $colunas), $linhas);
    sort($l);

    return $l;
}

const RIA_ITENS = [['quantity', 'purchase_price', 'selling_price', 'subtotal'], ['quantidade', 'custo', 'preco', 'subtotal']];

it('abre a tela nova no endereço de sempre; a clássica só com ?classico=1; sem a permissão, 403', function (string $url, string $page, ?string $blade, ?string $permissao) {
    expect($this->flushHeaders()->get($url)->assertOk()->viewData('page')['component'])->toBe($page);
    $this->flushHeaders()->get($url.'?tela=nova')->assertOk();
    if ($blade !== null) {
        $this->flushHeaders()->get($url.'?classico=1')->assertOk()->assertViewIs($blade);
    }
    // Endereço com filtro em lista não derruba a tela.
    $this->flushHeaders()->get($url.'?start_date[]=x&location_id[]=1')->assertOk();
    if ($permissao !== null) {
        riaEntrar($this, [...array_diff(RIA_TUDO, [$permissao]), 'access_all_locations']);
        foreach (['', '?classico=1', '?formato=csv'] as $q) {
            $this->flushHeaders()->get($url.$q)->assertForbidden();
        }
    }
})->with([
    'UC-RIT-01 itens' => ['/reports/items-report', 'Relatorios/Itens/Index', 'report.items_report', null],
    'UC-RAJ-01 ajustes' => ['/reports/stock-adjustment-report', 'Relatorios/Ajustes/Index', 'report.stock_adjustment_report', 'stock_report.view'],
    'UC-RAT-01 atendentes' => ['/reports/service-staff-report', 'Relatorios/Atendentes/Index', 'report.service_staff_report', 'sales_representative.view'],
    'UC-RIA-05 itens por atendente' => ['/reports/service-staff-line-orders', 'Relatorios/ItensPorAtendente/Index', null, 'sales_representative.view'],
    'UC-RVL-06 validade' => ['/reports/stock-expiry', 'Relatorios/Validade/Index', 'report.stock_expiry_report', 'stock_report.view'],
    'UC-RLT-08 lotes' => ['/reports/lot-report', 'Relatorios/Lotes/Index', 'report.lot_report', 'stock_report.view'],
    'UC-RME-06 mesas' => ['/reports/table-report', 'Relatorios/Mesas/Index', 'report.table_report', 'purchase_n_sell_report.view'],
]);

it('UC-RIT-02 · UC-RIT-05 · valor: os itens da nova são os da clássica, por período, loja, fornecedor e cliente, e os da conta à mão', function () {
    $a = riaLoja($this, 10);
    $b = riaLoja($this, 40);
    $recortes = ['loja A' => ['location_id' => $a->loja], 'saída em junho' => ['location_id' => $a->loja, 'sale_start' => '2031-06-01', 'sale_end' => '2031-06-30'],
        'compra em julho' => ['location_id' => $a->loja, 'purchase_start' => '2031-07-01', 'purchase_end' => '2031-07-31'], 'fornecedor' => ['supplier_id' => $a->contato], 'cliente' => ['customer_id' => $b->contato]];
    $quantas = [];
    foreach ($recortes as $nome => $q) {
        $nova = riaNova($this, '/reports/items-report', $q);
        expect(riaNumeros($nova['linhas'], RIA_ITENS[1]))->toEqual(riaNumeros(riaClassica($this, '/reports/items-report', $q), RIA_ITENS[0]), $nome);
        $quantas[$nome] = count($nova['linhas']);
    }
    expect($quantas)->toBe(['loja A' => 4, 'saída em junho' => 2, 'compra em julho' => 2, 'fornecedor' => 4, 'cliente' => 2]);

    // À mão, junho da loja A: 4 vendidos a 20 (1 devolvido) e 2 baixados a 10.
    $q = $recortes['saída em junho'];
    $l = collect(riaNova($this, '/reports/items-report', $q)['linhas'])->keyBy(fn (array $l) => $l['baixa'] ? 'ajuste' : 'venda');
    expect([(float) $l['venda']['subtotal'], (float) $l['venda']['custo'], (float) $l['venda']['devolvido'], $l['venda']['venda_id'], $l['venda']['compra_id'], $l['venda']['descricao']])->toBe([80.0, 10.0, 1.0, $a->venda, $a->compra, 'Nota 10'])
        ->and([(float) $l['ajuste']['subtotal'], $l['ajuste']['venda_id'], $l['ajuste']['cliente']])->toBe([20.0, null, ''])
        ->and((float) riaNova($this, '/reports/items-report', $q, 'total_periodo', 'Relatorios/Itens/Index')['total_periodo'])->toBe(100.0);
    // A busca vale no servidor, e o CSV traz as linhas do filtro.
    expect(riaNova($this, '/reports/items-report', ['q' => $a->sku])['linhas'])->toHaveCount(4)->and(riaNova($this, '/reports/items-report', ['q' => 'nada-disso'])['linhas'])->toBe([]);
    $csv = $this->flushHeaders()->get('/reports/items-report?'.http_build_query($q + ['formato' => 'csv']))->assertOk()->streamedContent();
    expect(array_filter(explode("\n", trim($csv))))->toHaveCount(3)->and($csv)->toContain('Preço de compra')->toContain('Ajuste de estoque');
});

it('UC-RIT-03 · quem não vê preço de compra não recebe o custo nem o valor da baixa, na tela, no total e no arquivo', function () {
    $a = riaLoja($this, 1357);
    riaEntrar($this, ['purchase_n_sell_report.view', 'access_all_locations']);
    $q = ['location_id' => $a->loja, 'sale_start' => '2031-06-01', 'sale_end' => '2031-06-30'];
    $props = riaNova($this, '/reports/items-report', $q);
    expect($props['ve_custo'])->toBeFalse()->and(array_column($props['linhas'], 'custo'))->toBe([null, null]);
    $porTipo = collect($props['linhas'])->keyBy(fn (array $l) => $l['baixa'] ? 'ajuste' : 'venda');
    expect([$porTipo['ajuste']['preco'], $porTipo['ajuste']['subtotal']])->toBe([null, null])->and((float) $porTipo['venda']['subtotal'])->toBe(10856.0)
        ->and((float) riaNova($this, '/reports/items-report', $q, 'total_periodo', 'Relatorios/Itens/Index')['total_periodo'])->toBe(10856.0);
    $csv = $this->flushHeaders()->get('/reports/items-report?'.http_build_query($q + ['formato' => 'csv']))->streamedContent();
    expect($csv)->not->toContain('Preço de compra')->not->toContain('1.357,00')->toContain('10.856,00');

    // A transferência sai do estoque como a venda, mas o preço dela é o de compra: sem link, com o nome e sem valor.
    DB::table('transactions')->where('id', $a->venda)->update(['type' => 'sell_transfer', 'invoice_no' => null, 'ref_no' => 'ST-RIA']);
    $t = fn () => collect(riaNova($this, '/reports/items-report', $q)['linhas'])->firstWhere('baixa', 'transferência');
    expect([$t()['saida'], $t()['venda_id'], $t()['preco'], $t()['subtotal']])->toBe(['ST-RIA', null, null, null])
        ->and((float) riaNova($this, '/reports/items-report', $q, 'total_periodo', 'Relatorios/Itens/Index')['total_periodo'])->toBe(0.0);
    riaEntrar($this, [...RIA_TUDO, 'access_all_locations']);
    expect((float) $t()['subtotal'])->toBe(10856.0);
});

it('UC-RIT-04 · UC-RAJ-04 · UC-RAT-03 · quem só tem uma loja vê só a dela, e outra empresa não entra em nada', function () {
    $a = riaLoja($this, 10);
    $b = riaLoja($this, 40);
    $fora = riaLoja($this, 70, (int) $this->seededSupportClientTenant()->id);
    foreach (['/reports/items-report' => 4, '/reports/service-staff-report' => 1, '/reports/service-staff-line-orders' => 1, '/reports/stock-adjustment-report' => 1, '/reports/lot-report' => 2, '/reports/stock-expiry' => 2, '/reports/table-report' => 1] as $url => $n) {
        expect(riaNova($this, $url, RIA_JUNHO + ['location_id' => $fora->loja])['linhas'])->toBe([], $url);
        riaEntrar($this, RIA_TUDO, [$a->loja]);
        expect(riaNova($this, $url, RIA_JUNHO)['linhas'])->toHaveCount($n, $url)->and(riaNova($this, $url, RIA_JUNHO + ['location_id' => $b->loja])['linhas'])->toBe([], $url);
        riaEntrar($this, [...RIA_TUDO, 'access_all_locations']);
    }
});

it('UC-RAJ-02 · valor: totais, motivos e lista são os da clássica e os da conta à mão', function () {
    $a = riaLoja($this, 10);
    riaLoja($this, 40);
    foreach ([['location_id' => $a->loja] + RIA_JUNHO, ['location_id' => $a->loja, 'start_date' => '2031-01-01', 'end_date' => '2031-12-31'], RIA_JUNHO] as $q) {
        $nova = riaNova($this, '/reports/stock-adjustment-report', $q);
        $t = riaClassica($this, '/reports/stock-adjustment-report', $q);
        expect(array_map(floatval(...), $nova['totais']))->toEqual(['normal' => (float) $t['total_normal'], 'anormal' => (float) $t['total_abnormal'], 'total' => (float) $t['total_amount'], 'recuperado' => (float) $t['total_recovered']])
            ->and(array_map(fn (array $m) => [$m['nome'], $m['ajustes'], (float) $m['pecas'], (float) $m['total']], $nova['por_motivo']))->toEqual(array_map(fn (array $m) => [$m['nome'], $m['ajustes'], (float) $m['pecas'], (float) $m['total']], $t['por_motivo']));
        $lista = riaClassica($this, '/stock-adjustments', $q);
        expect(array_column($nova['linhas'], 'ref'))->toEqualCanonicalizing(array_column($lista, 'ref_no'))
            ->and(array_column($nova['linhas'], 'motivo'))->toEqualCanonicalizing(array_column($lista, 'additional_notes'))
            // Segundo caminho: a soma da lista é o total do topo.
            ->and((float) array_sum(array_column($nova['linhas'], 'total')))->toBe((float) $nova['totais']['total']);
    }
    $junho = riaNova($this, '/reports/stock-adjustment-report', ['location_id' => $a->loja] + RIA_JUNHO);
    expect(array_map(floatval(...), $junho['totais']))->toBe(['normal' => 0.0, 'anormal' => 20.0, 'total' => 20.0, 'recuperado' => 5.0])
        ->and($junho['linhas'][0]['motivo'])->toBe('Furto: arara')->and((float) $junho['por_motivo'][0]['pecas'])->toBe(2.0);
});

it('UC-RAJ-03 · sem ver preço de compra não há valor; sem ver compras não há lista, e os totais seguem', function () {
    $a = riaLoja($this, 1357);
    $q = ['location_id' => $a->loja] + RIA_JUNHO;
    riaEntrar($this, ['stock_report.view', 'purchase.view', 'access_all_locations']);
    $p = riaNova($this, '/reports/stock-adjustment-report', $q);
    expect($p['totais'])->toBeNull()->and($p['por_motivo'][0])->toMatchArray(['nome' => 'Furto', 'ajustes' => 1, 'total' => null])->and([$p['linhas'][0]['total'], $p['linhas'][0]['recuperado']])->toBe([null, null]);
    expect($this->flushHeaders()->get('/reports/stock-adjustment-report?'.http_build_query($q + ['formato' => 'csv']))->streamedContent())->not->toContain('2.714')->not->toContain('Valor recuperado');

    riaEntrar($this, ['stock_report.view', 'view_purchase_price', 'access_all_locations']);
    $p = riaNova($this, '/reports/stock-adjustment-report', $q);
    expect([$p['ve_lista'], $p['abre_ajuste'], $p['linhas'], (float) $p['totais']['total']])->toBe([false, false, [], 2714.0]);
    // Só os próprios ajustes na lista, como na lista de ajustes.
    riaEntrar($this, ['stock_report.view', 'view_own_purchase', 'access_all_locations']);
    expect(riaNova($this, '/reports/stock-adjustment-report', $q)['linhas'])->toBe([]);
});

it('UC-RAT-02 · valor: os pedidos por atendente são os que a clássica pede à lista de Vendas', function () {
    $a = riaLoja($this, 10);
    riaLoja($this, 40);
    $naClassica = fn (array $q) => riaClassica($this, '/sells', ['list_for' => 'service_staff_report', 'res_waiter_id' => $q['service_staff_id'] ?? ''] + $q);
    foreach ([RIA_JUNHO, ['location_id' => $a->loja] + RIA_JUNHO, ['service_staff_id' => $this->criador] + RIA_JUNHO, ['service_staff_id' => 999999] + RIA_JUNHO] as $q) {
        $nova = riaNova($this, '/reports/service-staff-report', $q);
        expect(riaNumeros($nova['linhas'], ['subtotal', 'desconto', 'imposto', 'total']))->toEqual(riaNumeros($naClassica($q), ['total_before_tax', 'discount_amount', 'tax_amount', 'final_total']));
    }
    // À mão: 80 de subtotal, 10% de desconto = 8, imposto 3.
    $q = ['location_id' => $a->loja] + RIA_JUNHO;
    $l = riaNova($this, '/reports/service-staff-report', $q)['linhas'];
    expect($l)->toHaveCount(1)->and(array_map(floatval(...), [$l[0]['subtotal'], $l[0]['desconto'], $l[0]['imposto'], $l[0]['total']]))->toBe([80.0, 8.0, 3.0, 80.0])->and($l[0]['id'])->toBe($a->venda);
    $por = riaNova($this, '/reports/service-staff-report', RIA_JUNHO, 'por_atendente', 'Relatorios/Atendentes/Index')['por_atendente'];
    expect($por)->toHaveCount(1)->and([$por[0]['id'], $por[0]['vendas'], (float) $por[0]['total']])->toBe([$this->criador, 2, 400.0]);
});

it('UC-RAT-04 · quem na lista de Vendas só vê as próprias, aqui também', function () {
    riaLoja($this, 10);
    riaEntrar($this, ['sales_representative.view', 'view_own_sell_only', 'access_all_locations']);
    expect(riaNova($this, '/reports/service-staff-report', RIA_JUNHO)['linhas'])->toBe([])
        ->and(riaNova($this, '/reports/service-staff-report', RIA_JUNHO, 'por_atendente', 'Relatorios/Atendentes/Index')['por_atendente'])->toBe([]);
    // Só as pagas, só as a receber: o recorte da lista de Vendas (a do cenário está paga).
    foreach (['view_paid_sells_only' => 1, 'view_due_sells_only' => 0] as $permissao => $n) {
        riaEntrar($this, ['sales_representative.view', 'direct_sell.view', $permissao, 'access_all_locations']);
        expect(riaNova($this, '/reports/service-staff-report', RIA_JUNHO)['linhas'])->toHaveCount($n, $permissao)
            ->and(riaClassica($this, '/sells', ['list_for' => 'service_staff_report'] + RIA_JUNHO))->toHaveCount($n);
    }
});

it('UC-RAT-05 · sem permissão de venda só o aviso; com qualquer uma, as mesmas vendas que a lista de Vendas mostra', function () {
    riaLoja($this, 10);
    riaEntrar($this, ['sales_representative.view', 'access_all_locations']);
    $p = riaNova($this, '/reports/service-staff-report', RIA_JUNHO);
    expect([$p['ve_lista'], $p['linhas'], $p['paginacao']['total']])->toBe([false, [], 0])
        ->and(riaNova($this, '/reports/service-staff-report', RIA_JUNHO, 'por_atendente', 'Relatorios/Atendentes/Index')['por_atendente'])->toBe([]);
    $this->flushHeaders()->get('/reports/service-staff-report?formato=csv')->assertForbidden();
    $this->flushHeaders()->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/sells?list_for=service_staff_report')->assertForbidden();
    foreach (\App\Transaction::ABRE_A_LISTA as $permissao) {
        riaEntrar($this, ['sales_representative.view', $permissao, 'access_all_locations']);
        $nova = riaNova($this, '/reports/service-staff-report', RIA_JUNHO);
        expect($nova['ve_lista'])->toBeTrue($permissao)
            ->and(count($nova['linhas']))->toBe(count(riaClassica($this, '/sells', ['list_for' => 'service_staff_report'] + RIA_JUNHO)), $permissao);
    }
});

it('UC-RVL-07 · UC-RLT-09 · subcategoria e busca, com os números da clássica, e o arquivo com as mesmas linhas', function (string $url, array $colunas, array $chaves, int $linhas) {
    $a = riaLoja($this, 10);
    riaLoja($this, 40);
    foreach ([['location_id' => $a->loja], ['category_id' => $a->mae, 'sub_category_id' => $a->filha], ['category_id' => $a->mae]] as $q) {
        $nova = riaNova($this, $url, $q);
        expect($nova['linhas'])->toHaveCount($linhas);
        expect(riaNumeros($nova['linhas'], $chaves))->toEqual(riaNumeros(riaClassica($this, $url, $q), $colunas));
    }
    expect(array_column(riaNova($this, $url, ['category_id' => $a->mae])['subcategorias'], 'id'))->toBe([$a->filha])
        ->and(riaNova($this, $url, ['category_id' => $a->mae, 'sub_category_id' => $a->mae])['linhas'])->toBe([])
        ->and(riaNova($this, $url, ['q' => $a->sku])['linhas'])->toHaveCount($linhas);
    $csv = $this->flushHeaders()->get($url.'?'.http_build_query(['q' => $a->sku, 'formato' => 'csv']))->assertOk()->streamedContent();
    expect(array_filter(explode("\n", trim($csv))))->toHaveCount($linhas + 1)->and($csv)->toContain($a->sku);
})->with([
    'validade' => ['/reports/stock-expiry', ['stock_left'], ['saldo'], 2],
    'lotes' => ['/reports/lot-report', ['stock', 'total_sold', 'total_adjusted'], ['estoque', 'vendido', 'ajustado'], 2],
]);

it('UC-RME-07 · UC-RIA-06 · mesas e itens por atendente: os números da clássica e o arquivo com as mesmas linhas', function (string $url, array $colunas, array $chaves, string $noArquivo) {
    $a = riaLoja($this, 10);
    riaLoja($this, 40);
    $q = ['location_id' => $a->loja] + RIA_JUNHO;
    $nova = riaNova($this, $url, $q);
    expect($nova['linhas'])->toHaveCount(1)->and(riaNumeros($nova['linhas'], $chaves))->toEqual(riaNumeros(riaClassica($this, $url, $q), $colunas));
    $csv = $this->flushHeaders()->get($url.'?'.http_build_query($q + ['formato' => 'csv']))->assertOk()->streamedContent();
    expect(array_filter(explode("\n", trim($csv))))->toHaveCount(2)->and($csv)->toContain($noArquivo);
})->with([
    'mesas' => ['/reports/table-report', ['total_sell'], ['total'], '80,00'],
    'itens' => ['/reports/service-staff-line-orders', ['quantity', 'total'], ['quantidade', 'total'], '80,00'],
]);

it('UC-RIT-08 · uma data só também filtra, na saída e na compra, com o total do período e o arquivo', function () {
    $a = riaLoja($this, 10);
    $ver = fn (array $datas) => riaNumeros(riaNova($this, '/reports/items-report', $datas + ['location_id' => $a->loja])['linhas'], RIA_ITENS[1]);
    $total = fn (array $datas) => (float) riaNova($this, '/reports/items-report', $datas + ['location_id' => $a->loja], 'total_periodo', 'Relatorios/Itens/Index')['total_periodo'];
    foreach (['sale', 'purchase'] as $lado) {
        $ate = [$lado.'_end' => '2031-06-30'];
        $de = [$lado.'_start' => '2031-07-01'];
        expect($ver($ate))->toHaveCount(2)->toEqual($ver($ate + [$lado.'_start' => '2031-06-01']))
            ->and($ver($de))->toHaveCount(2)->toEqual($ver($de + [$lado.'_end' => '2031-07-31']))
            // À mão: 4 vendidos a 20 e 2 baixados a 10; julho tem os preços vezes 100.
            ->and($total($ate))->toBe(100.0)->and($total($de))->toBe(10000.0)->and($total([]))->toBe(10100.0);
    }
    $csv = $this->flushHeaders()->get('/reports/items-report?'.http_build_query(['location_id' => $a->loja, 'sale_start' => '2031-07-01', 'formato' => 'csv']))->assertOk()->streamedContent();
    expect(array_filter(explode("\n", trim($csv))))->toHaveCount(3);
});

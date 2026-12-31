<?php

declare(strict_types=1);

use App\Services\Estoque\CustoSoParaQuemVe;
use App\Services\Suprimentos\AntesDeLigarRegra;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Auditoria\Services\AuditEntryService;
use Tests\Support\EstoqueFixture;
use Tests\Support\FabricacaoFixture;
use Tests\Support\PainelDeSuprimentos as Painel;
use Tests\Support\SuprimentosFixture as S;
use Tests\Support\TokenPassport;

uses(DatabaseTransactions::class);

/**
 * US-ESTOQUE-014: na empresa que esconde o custo (`custo_so_para_quem_ve`), ele também não sai por venda, relatório,
 * extrato, mensagem, auditoria, API, aplicativo nem conversa com a Jana.
 *
 * @covers-us US-ESTOQUE-014
 */
const CP_AJAX = ['X-Requested-With' => 'XMLHttpRequest', 'Accept' => 'application/json'];

/** Custo 7.391,37; venda 11.173,53; lucro 3.782,16; compra de 3 = 22.174,11. */
const CP_CUSTO = '/7\.?391[.,]37|3\.?782[.,]16|22\.?174[.,]11|14\.?782[.,]74/';

/** @return array<string, int> os números de cada documento */
function cpCenario(object $t): array
{
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $mu);
    Http::fake();
    $loja = S::local();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    DB::table('variations')->where('id', $p->variationId())->update(['default_purchase_price' => 7391.37, 'dpp_inc_tax' => 7391.37, 'profit_percent' => 51.17, 'default_sell_price' => 11173.53, 'sell_price_inc_tax' => 11173.53]);
    S::entrar($t, ['view_purchase_price', 'purchase.view', 'purchase.create', 'purchase.update', 'purchase.delete', 'stock_adjustment.create']);
    $fornecedor = S::fornecedor();
    $compra = S::comprar($t, $loja, $fornecedor, [S::item($p, '3', '7391.37')], '22174.11', ['status' => 'received']);
    $ajuste = S::ajuste($loja, $p, '1', ['final_total' => '7391.37']);
    $ajuste['products'][0]['unit_price'] = '7391.37';
    $t->post('/stock-adjustments', $ajuste);
    EstoqueFixture::saleWithLine($p, 0, $loja, 1, 11173.53);
    $venda = (int) DB::table('transactions')->where('business_id', S::BIZ)->where('type', 'sell')->max('id');
    $cliente = (int) DB::table('contacts')->insertGetId(['business_id' => S::BIZ, 'type' => 'customer', 'name' => 'Cliente fictício', 'contact_id' => 'C'.uniqid(), 'contact_status' => 'active', 'created_by' => EstoqueFixture::userId(S::BIZ), 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transactions')->where('id', $venda)->update(['contact_id' => $cliente, 'final_total' => 11173.53, 'total_before_tax' => 11173.53, 'transaction_date' => now()]);
    $linhaDaVenda = (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id');
    $lote = (int) DB::table('purchase_lines')->where('transaction_id', $compra->id)->value('id');
    if (! DB::table('transaction_sell_lines_purchase_lines')->where('sell_line_id', $linhaDaVenda)->exists()) {
        DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => $linhaDaVenda, 'purchase_line_id' => $lote, 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
    }

    return ['loja' => $loja, 'produto' => $p->productId, 'variacao' => $p->variationId(), 'fornecedor' => $fornecedor, 'cliente' => $cliente, 'compra' => (int) $compra->id, 'venda' => $venda,
        'ajuste' => (int) DB::table('transactions')->where('business_id', S::BIZ)->where('type', 'stock_adjustment')->max('id')];
}

function cpEsconder(): void
{
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'custo_so_para_quem_ve', true);
}

function cpLer(object $r): string
{
    if ($r->baseResponse instanceof Symfony\Component\HttpFoundation\StreamedResponse) {
        return $r->streamedContent();
    }

    return (string) $r->getContent();
}

/** O trecho em volta do custo, para a falha dizer onde ele saiu; vazio quando não saiu. */
function cpOnde(string $texto): string
{
    return preg_match(CP_CUSTO, $texto, $m, PREG_OFFSET_CAPTURE) === 1 ? substr($texto, max(0, $m[0][1] - 120), 170) : '';
}

it('UC-EST-94 · o endereço da venda, da assistência, da despesa e do pagamento não abre compra nem ajuste, em nenhuma empresa', function () {
    $c = cpCenario($this);
    // Sem a regra ligada: abrir documento de outro tipo não era desejo de ninguém.
    S::entrar($this, ['sell.view', 'direct_sell.access', 'repair.view', 'expense.edit', 'all_expense.access', 'sell.payments']);
    $antes = (float) DB::table('transactions')->where('id', $c['compra'])->value('final_total');
    foreach (['compra', 'ajuste'] as $doc) {
        $this->get("/sells/{$c[$doc]}")->assertNotFound();
        $this->get("/sells/{$c[$doc]}", CP_AJAX)->assertNotFound();
        $this->get("/expenses/{$c[$doc]}/edit")->assertNotFound();
        $this->put("/expenses/{$c[$doc]}", ['final_total' => '1', 'transaction_date' => now()->format('d/m/Y H:i'), 'location_id' => $c['loja'], 'ref_no' => 'x']);
        $this->get("/repair/repair/{$c[$doc]}")->assertNotFound();
        expect(cpOnde(cpLer($this->get("/repair/print-repair/{$c[$doc]}/customer-copy", CP_AJAX))))->toBeEmpty();
        $this->get("/payments/add_payment/{$c[$doc]}", CP_AJAX)->assertForbidden();
    }
    expect((float) DB::table('transactions')->where('id', $c['compra'])->value('final_total'))->toBe($antes);
    $this->get("/sells/{$c['venda']}")->assertOk();
    $this->get("/payments/add_payment/{$c['venda']}", CP_AJAX)->assertOk();
});

it('UC-EST-94 · relatório, extrato e lista não mandam o custo a quem não o vê', function (string $url, array $pode, array $cabecalho = CP_AJAX) {
    $c = cpCenario($this);
    $url = str_replace(array_map(fn ($k) => "{{$k}}", array_keys($c)), array_map('strval', $c), $url);
    $abrir = fn (): string => cpLer($this->get($url, $cabecalho));

    S::entrar($this, $pode);
    expect($abrir())->toMatch(CP_CUSTO, 'sem a regra, nada muda');

    cpEsconder();
    expect(cpOnde($abrir()))->toBeEmpty();

    S::entrar($this, [...$pode, 'view_purchase_price']);
    expect($abrir())->toMatch(CP_CUSTO, 'quem vê continua vendo');
})->with([
    'itens vendidos' => ['/reports/items-report?draw=1&start=0&length=100', []],
    'compras por produto, tela' => ['/reports/product-purchase-report', ['purchase_n_sell_report.view'], []],
    'compras por produto, clássica' => ['/reports/product-purchase-report?draw=1&start=0&length=100', ['purchase_n_sell_report.view']],
    'compras por produto, planilha' => ['/reports/product-purchase-report?export=csv', ['purchase_n_sell_report.view'], []],
    'estoque, tela' => ['/reports/stock-report', ['stock_report.view', 'view_product_stock_value'], []],
    'estoque, clássica' => ['/reports/stock-report?draw=1&start=0&length=100', ['stock_report.view', 'view_product_stock_value']],
    'estoque, planilha' => ['/reports/stock-report?export=csv', ['stock_report.view', 'view_product_stock_value'], []],
    'lucro por produto' => ['/reports/get-profit/product?draw=1&start=0&length=100', ['profit_loss_report.view']],
    'lucro por venda' => ['/reports/get-profit/invoice?draw=1&start=0&length=100', ['profit_loss_report.view']],
    'lucro e perda' => ['/reports/profit-loss', ['profit_loss_report.view'], []],
    'extrato do fornecedor' => ['/contacts/ledger?contact_id={fornecedor}&start_date=2020-01-01&end_date=2099-01-01&format=format_1', ['supplier.view']],
    'estoque do fornecedor' => ['/contacts/stock-report/{fornecedor}?draw=1&start=0&length=100', ['supplier.view']],
]);

it('UC-EST-94 · o resumo do valor do estoque fecha para quem não vê o custo', function () {
    S::entrar($this, ['stock_report.view', 'view_product_stock_value']);
    $this->get('/reports/get-stock-value', CP_AJAX)->assertOk();
    cpEsconder();
    $this->get('/reports/get-stock-value', CP_AJAX)->assertForbidden();
});

it('UC-EST-94 · procurar ou ordenar pelo custo também não o revela', function () {
    $c = cpCenario($this);
    cpEsconder();
    $achou = fn (string $url, string $coluna, string $valor): int => (int) $this->get($url.'?'.http_build_query(['draw' => 1, 'start' => 0, 'length' => 100, 'columns' => [['data' => $coluna, 'name' => $coluna, 'searchable' => 'true', 'orderable' => 'true', 'search' => ['value' => $valor]]]]), CP_AJAX)->assertOk()->json('recordsFiltered');
    S::entrar($this, ['purchase_n_sell_report.view', 'purchase.view', 'manufacturing.access_production']);
    foreach (['/reports/items-report' => 'PL.purchase_price_inc_tax', '/reports/product-purchase-report' => 'purchase_lines.purchase_price_inc_tax'] as $url => $coluna) {
        expect($achou($url, $coluna, '1234.99'))->toBe($achou($url, $coluna, '7391.37'))->toBeGreaterThan(0);
    }
});

it('UC-EST-94 · pelo endereço da compra, ajuste e transferência não dizem o custo nem a quem paga', function () {
    $c = cpCenario($this);
    $saida = DB::table('transactions')->insertGetId(['business_id' => S::BIZ, 'location_id' => $c['loja'], 'type' => 'sell_transfer', 'status' => 'final', 'ref_no' => 'T'.uniqid(), 'transaction_date' => now(), 'final_total' => 7391.37, 'total_before_tax' => 7391.37, 'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $linha = DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $saida, 'product_id' => $c['produto'], 'variation_id' => $c['variacao'], 'quantity' => 1, 'unit_price' => 7391.37, 'unit_price_inc_tax' => 7391.37, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => $linha, 'purchase_line_id' => DB::table('purchase_lines')->where('transaction_id', $c['compra'])->value('id'), 'quantity' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $ver = fn (int $id): string => cpLer($this->get("/purchases/{$id}")->assertOk());
    $itens = fn (): string => cpLer($this->get('/reports/items-report?draw=1&start=0&length=100', CP_AJAX)->assertOk());
    S::entrar($this, ['purchase.view', 'purchase.payments']);
    expect($ver($c['ajuste']))->toMatch(CP_CUSTO, 'sem a regra, nada muda')->and($itens())->toMatch(CP_CUSTO);
    cpEsconder();
    expect(cpOnde($ver($c['ajuste'])))->toBeEmpty()->and(cpOnde($ver($saida)))->toBeEmpty()->and(cpOnde($itens()))->toBeEmpty();
    expect($ver($c['compra']))->toMatch(CP_CUSTO, 'quem paga vê o total da compra');
});

it('UC-EST-94 · a lista clássica de produtos não manda o preço de compra a quem não o vê', function () {
    $c = cpCenario($this);
    $lista = fn (): string => cpLer($this->get('/products?draw=1&start=0&length=100', CP_AJAX)->assertOk());
    S::entrar($this, ['product.view']);
    expect(cpOnde($lista()))->toBeEmpty();
    S::entrar($this, ['product.view', 'view_purchase_price']);
    expect($lista())->toMatch(CP_CUSTO);
});

it('UC-EST-94 · o pagamento da compra some da ficha do fornecedor; quem paga continua vendo', function () {
    $c = cpCenario($this);
    DB::table('transaction_payments')->insert(['business_id' => S::BIZ, 'transaction_id' => $c['compra'], 'payment_for' => $c['fornecedor'], 'amount' => 22174.11, 'method' => 'cash', 'paid_on' => now(), 'created_by' => EstoqueFixture::userId(S::BIZ), 'payment_ref_no' => 'P'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    cpEsconder();
    $ver = fn (): string => cpLer($this->getJson("/cliente/{$c['fornecedor']}/payments-json")->assertOk());
    S::entrar($this, ['supplier.view']);
    expect(cpOnde($ver()))->toBeEmpty();
    S::entrar($this, ['supplier.view', 'purchase.payments']);
    expect($ver())->toMatch(CP_CUSTO);
    $this->get("/contacts/ledger?contact_id={$c['fornecedor']}&start_date=2020-01-01&end_date=2099-01-01&format=format_1", CP_AJAX)->assertOk();
    // O extrato do cliente não mudou para ninguém.
    S::entrar($this, ['customer.view']);
    $this->get("/contacts/ledger?contact_id={$c['cliente']}&start_date=2020-01-01&end_date=2099-01-01&format=format_1", CP_AJAX)->assertOk();
});

it('UC-CSHW-05 · na ficha do contato, o pagamento diz se a compra abre para a pessoa, e o endereço abre mesmo', function () {
    $c = cpCenario($this);
    $abertura = DB::table('transactions')->insertGetId(['business_id' => S::BIZ, 'location_id' => $c['loja'], 'type' => 'opening_balance', 'status' => 'final', 'contact_id' => $c['fornecedor'], 'transaction_date' => now(), 'final_total' => 50, 'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    foreach ([$c['compra'], $abertura] as $id) {
        DB::table('transaction_payments')->insert(['business_id' => S::BIZ, 'transaction_id' => $id, 'payment_for' => $c['fornecedor'], 'amount' => 50, 'method' => 'cash', 'paid_on' => now(), 'created_by' => EstoqueFixture::userId(S::BIZ), 'payment_ref_no' => 'P'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    }
    $abre = fn (): array => collect($this->getJson("/cliente/{$c['fornecedor']}/payments-json")->assertOk()->json('payments'))->pluck('abre_compra', 'transaction_type')->sortKeys()->all();
    S::entrar($this, ['supplier.view', 'sell.view', 'direct_sell.view']);
    expect($abre())->toBe(['opening_balance' => false, 'purchase' => false]);
    $this->get("/purchases/{$c['compra']}")->assertForbidden();
    $this->get("/sells/{$c['compra']}")->assertNotFound();
    S::entrar($this, ['supplier.view', 'purchase.view']);
    expect($abre())->toBe(['opening_balance' => false, 'purchase' => true]);
    $this->get("/purchases/{$c['compra']}")->assertOk();
});

it('UC-EST-94 · a mensagem ao fornecedor não leva o valor da compra', function () {
    $c = cpCenario($this);
    cpEsconder();
    $mandar = fn (int $id, string $modelo) => $this->post('/notification/send', ['transaction_id' => $id, 'template_for' => $modelo, 'to_email' => 'ninguem@example.com', 'subject' => 'x', 'email_body' => 'Total {total_amount}', 'sms_body' => '', 'whatsapp_text' => 'Total {total_amount}', 'mobile_number' => '0000', 'notification_type' => ['whatsapp']], CP_AJAX);
    S::entrar($this, ['purchase.view']);
    $mandar($c['compra'], 'new_order')->assertForbidden();
    $this->get("/notification/get-template/{$c['compra']}/new_order")->assertForbidden();
    expect($mandar($c['venda'], 'new_sale')->getStatusCode())->not->toBe(403);
    S::entrar($this, ['purchase.view', 'view_purchase_price']);
    expect($mandar($c['compra'], 'new_order')->getStatusCode())->not->toBe(403);
});

it('UC-EST-94 · a trilha de auditoria mostra o que mudou sem o preço de compra', function () {
    $c = cpCenario($this);
    $grava = fn (string $tipo, int $id, array $campos): int => (int) DB::table('activity_log')->insertGetId(['log_name' => 'default', 'description' => 'updated', 'event' => 'updated', 'subject_type' => $tipo, 'subject_id' => $id, 'business_id' => S::BIZ,
        'properties' => json_encode(['attributes' => $campos, 'old' => $campos]), 'created_at' => now(), 'updated_at' => now()]);
    $ids = [$grava(App\Variation::class, $c['variacao'], ['default_purchase_price' => '7391.3700', 'default_sell_price' => '11173.53']), $grava(App\PurchaseLine::class, 1, ['purchase_price' => '7391.37', 'quantity' => 3]),
        $grava(App\Transaction::class, $c['compra'], ['final_total' => '22174.11', 'status' => 'received'])];
    $venda = $grava(App\Transaction::class, $c['venda'], ['final_total' => '11173.53']);
    cpEsconder();
    $servico = app(AuditEntryService::class);
    $ler = fn (): string => json_encode([array_map(fn (int $id) => $servico->find(S::BIZ, $id)->toArray(), $ids), collect($servico->list(S::BIZ, [], 200)->items())->map->toArray()]);
    S::entrar($this, ['auditoria.view']);
    expect(cpOnde($ler()))->toBeEmpty()->and($ler())->toContain('11173.53')->and(json_encode($servico->find(S::BIZ, $venda)->toArray()))->toContain('11173.53');
    S::entrar($this, ['auditoria.view', 'view_purchase_price']);
    expect($ler())->toMatch(CP_CUSTO)->and((string) DB::table('activity_log')->where('id', $ids[0])->value('properties'))->toContain('7391.3700');
});

it('UC-EST-94 · na fabricação, quem não vê o custo monta e abre a ordem sem ele', function () {
    $c = cpCenario($this);
    $pronto = EstoqueFixture::singleProduct(S::BIZ);
    $receitaId = FabricacaoFixture::receita($pronto, [$c['variacao'] => 1]);
    $insumo = (int) DB::table('mfg_recipe_ingredients')->where('mfg_recipe_id', $receitaId)->value('id');
    $pode = ['manufacturing.access_production', 'manufacturing.access_recipe'];
    $receita = fn (): string => cpLer($this->get("/manufacturing/get-recipe-details?variation_id={$pronto->variationId()}&location_id={$c['loja']}")->assertOk());
    S::entrar($this, $pode);
    expect(cpOnde($receita()))->toBeEmpty();

    // O custo da ordem é do servidor: sai certo mesmo de quem não o vê.
    $this->post('/manufacturing/production', ['ref_no' => $ref = 'OP'.uniqid(), 'transaction_date' => now()->format('d/m/Y H:i'), 'location_id' => $c['loja'], 'variation_id' => $pronto->variationId(), 'quantity' => '1', 'mfg_wasted_units' => '0',
        'production_cost' => '0', 'mfg_production_cost_type' => 'fixed', 'final_total' => '0', 'ingredients' => [$insumo => ['variation_id' => $c['variacao'], 'quantity' => '1', 'mfg_waste_percent' => '0']]]);
    $ordem = DB::table('transactions')->where('business_id', S::BIZ)->where('type', 'production_purchase')->where('ref_no', $ref)->first(['id', 'final_total']);
    expect((float) $ordem?->final_total)->toBe(7391.37);
    $telas = fn (): string => implode(' ', array_map(fn (string $u) => cpLer($this->get($u, str_contains($u, 'draw') ? CP_AJAX : [])->assertOk()), ["/manufacturing/production/{$ordem->id}", "/manufacturing/production/{$ordem->id}/edit", '/manufacturing/production?draw=1&start=0&length=100']));
    expect(cpOnde($telas()))->toBeEmpty();
    S::entrar($this, [...$pode, 'view_purchase_price']);
    expect($telas())->toMatch(CP_CUSTO)->and($receita())->toMatch(CP_CUSTO);
});

it('UC-EST-94 · a API, o aplicativo e a Jana seguem a mesma regra', function () {
    $c = cpCenario($this);
    app(App\Services\Gestao\FuncoesDaGestao::class)->mudar(S::BIZ, ['lucro_cliente' => true, 'painel' => true]);
    $pode = ['product.view', 'profit_loss_report.view', 'stock_report.view', 'dashboard.data'];
    $quem = S::entrar($this, $pode);
    $ve = S::entrar($this, [...$pode, 'view_purchase_price']);
    $api = fn (App\User $u, string $onde) => TokenPassport::json($this, TokenPassport::emitir($u), 'GET', '/connector/api/'.$onde);
    $lucro = fn (App\User $u): bool => (new Modules\Jana\Ai\Tools\Gestao\GestaoNaConversaTool(S::BIZ, $u->id))->ver('lucro', null)['ok'];
    $aplicativo = fn (App\User $u): bool => app(App\Http\Controllers\Api\App\RelatoriosController::class)->blocosVisiveis($u)['lucratividade'];
    expect(cpLer($api($quem, "product/{$c['produto']}")))->toMatch(CP_CUSTO)->and($lucro($quem))->toBeTrue()->and($aplicativo($quem))->toBeTrue();

    cpEsconder();
    expect(cpLer($api($quem, "product/{$c['produto']}")->assertOk()))->not->toMatch(CP_CUSTO)
        ->and(cpLer($api($quem, 'product-stock-report')))->not->toMatch(CP_CUSTO)
        ->and($api($quem, 'profit-loss-report')->getStatusCode())->toBe(403)
        ->and($lucro($quem))->toBeFalse()->and($aplicativo($quem))->toBeFalse()
        ->and(cpLer($api($ve, "product/{$c['produto']}")))->toMatch(CP_CUSTO)->and($api($ve, 'profit-loss-report')->getStatusCode())->toBe(200)
        ->and($lucro($ve))->toBeTrue()->and($aplicativo($ve))->toBeTrue();
});

it('UC-EST-94 · a trilha de compras diz que o total e os itens mudaram, sem dizer quanto', function () {
    Painel::ligar('trilha_de_compras');
    cpEsconder();
    DB::table('compras_trilha')->insert(['business_id' => S::BIZ, 'transaction_id' => 1, 'documento' => 'PO-1', 'acao' => 'mudou', 'dados' => json_encode(['final_total' => ['1', '22174.11'], 'itens' => ['', 'X: 3 x 7391,37'], 'status' => ['pending', 'received']]),
        'created_by' => EstoqueFixture::userId(S::BIZ), 'anterior' => str_repeat('0', 64), 'selo' => str_repeat('1', 64), 'created_at' => now()]);
    $ver = fn (): string => json_encode(Painel::pagina($this, 'compras/trilha')['linhas'], JSON_UNESCAPED_UNICODE);
    S::entrar($this, ['business_settings.access', 'purchase.view']);
    expect($ver())->not->toMatch(CP_CUSTO)->toContain('mudou total')->toContain('mudou itens')->toContain('situação de pending para received');
    S::entrar($this, ['business_settings.access', 'purchase.view', 'view_purchase_price']);
    expect($ver())->toMatch(CP_CUSTO);
});

it('UC-EST-94 · antes de ligar, a tela diz quem deixa de ver lucro e valor do estoque', function () {
    $quem = S::entrar($this, ['profit_loss_report.view']);
    $quem->forceFill(['first_name' => 'Gerente', 'last_name' => 'Fictício', 'status' => 'active'])->save();
    $regra = collect(app(AntesDeLigarRegra::class)->empresa(S::BIZ)['regras'])->firstWhere('chave', 'custo_so_para_quem_ve');
    expect($regra['aviso'])->toContain('Gerente Fictício')->and($regra['efeito'])->toContain('lucro');
});

it('UC-EST-94 · campo em branco em qualquer nível, sem tocar no resto', function () {
    $r = CustoSoParaQuemVe::tirar(['a' => ['dpp_inc_tax' => 1, 'nome' => 'x', 'b' => (object) ['purchase_price' => 2, 'q' => 3]], 'default_purchase_price' => '4']);
    expect($r)->toEqual(['a' => ['dpp_inc_tax' => null, 'nome' => 'x', 'b' => (object) ['purchase_price' => null, 'q' => 3]], 'default_purchase_price' => null]);
});

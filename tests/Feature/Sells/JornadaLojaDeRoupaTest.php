<?php

// @covers-us US-VEST-020
// @covers-us US-VEST-021
// @covers-us US-VEST-032

declare(strict_types=1);
// Cobre UC-VREM-09, UC-VREM-10 e UC-VREM-11 (resources/js/Pages/Vestuario/Remarcacao/Index.casos.md).

use App\Business;
use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\Vestuario\Http\Controllers\RemarcacaoController;
use Modules\Vestuario\Services\VestuarioSettingsResolver;
use Tests\Support\EstoqueFixture;

/**
 * Loja de roupa: a jornada inteira pelas rotas que as telas chamam, numa loja fictícia (tenant 98, vizinha 99).
 *
 * Âncora: pedido do [W] em 2026-12-24, uma jornada por ramo (gráfica, loja de roupa, oficina), que serve de teste
 * e de roteiro de demonstração. Quem cadastra, compra e remarca é a gerente; quem vende, troca e fecha o caixa é a
 * vendedora. As duas só têm as permissões do papel.
 *
 * CONTA À MÃO (camiseta: custo 40,00, venda 80,00; quatro cores/tamanhos)
 *   compra    P/Preto 5 · M/Preto 10 · P/Azul 5 · M/Azul 5 = 25 × 40,00 = 1.000,00 a pagar ao fornecedor
 *   venda 1   2 M/Preto + 1 P/Azul = 240,00 − 10% = 216,00 = dinheiro 116,00 + cartão 100,00
 *   troca     volta 1 M/Preto: 80,00 − 10% = 72,00 de vale; leva 1 P/Preto de 80,00 = vale 72,00 + dinheiro 8,00
 *   remarca   −25%: 80,00 → 60,00 nas quatro
 *   venda 3   1 M/Azul a 60,00 em dinheiro
 *   caixa     vendas 216,00 + 80,00 + 60,00 = 356,00 = dinheiro 184,00 (116 + 8 + 60) + cartão 100,00 + vale 72,00
 *             gaveta: abertura 100,00 + 184,00 = 284,00
 *   estoque   P/Preto 4 · M/Preto 9 · P/Azul 4 · M/Azul 4
 *
 * O pedido do balcão é o que a tela `Sells/Create` manda (Create.tsx › salvar): números crus, `is_direct_sale = 1`.
 *
 * O que outro teste já prova e aqui não se repete: grade recusada (CadastroProdutoVariacaoTest), compra com frete e
 * imposto (PurchaseCalculoValorEstoqueE2ETest), reversão de remarcação (RemarcacaoContratoTest), crédito com
 * validade e abatimento (DevolucaoFinanceiroOnda3Test), plano de parcelas da Venda V3 (SellsPlanoDeParcelasContratoTest).
 */
uses(DatabaseTransactions::class);

const JLR_CORES = ['P/Preto', 'M/Preto', 'P/Azul', 'M/Azul'];

/** Entra como a pessoa, com a sessão que o login monta para uma empresa brasileira. */
function jlrComo(object $t, User $user): void
{
    $business = Business::findOrFail($user->business_id);
    $business->date_format = 'd/m/Y';
    $business->time_format = 24;
    $t->flushHeaders();
    $t->actingAs($user);
    session([
        'user' => ['id' => (int) $user->id, 'business_id' => (int) $user->business_id], 'business' => $business,
        'currency' => ['id' => (int) $business->currency_id, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
}

function jlrBr(float $n): string
{
    return number_format($n, 2, ',', '.');
}

function jlrContato(object $t, string $tipo, string $nome): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $t->biz, 'type' => $tipo, 'name' => $nome, 'mobile' => '48900000000', 'contact_id' => 'JLR-'.uniqid(),
        'created_by' => $t->gerente->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Cadastra a camiseta com a grade pela tela de Variações e pela de Novo produto. */
function jlrCadastrar(object $t): void
{
    jlrComo($t, $t->gerente);
    $modelo = (int) $t->postJson('/variation-templates', ['name' => 'Tamanho e cor '.uniqid(), 'variation_values' => JLR_CORES])
        ->assertOk()->assertJson(['success' => true])->json('data.id');
    $valores = DB::table('variation_value_templates')->where('variation_template_id', $modelo)->pluck('id', 'name');

    $t->nome = 'Camiseta JLR '.uniqid();
    $t->post('/products', [
        'name' => $t->nome, 'sku' => '', 'type' => 'variable', 'sku_type' => 'with_out_variation', 'barcode_type' => 'C128',
        'unit_id' => EstoqueFixture::unitId($t->biz), 'tax_type' => 'exclusive', 'enable_stock' => 1, 'product_locations' => [$t->loc],
        'product_variation' => [['variation_template_id' => $modelo, 'variations' => array_map(fn ($nome) => [
            'value' => $nome, 'variation_value_id' => $valores[$nome], 'sub_sku' => '', 'default_purchase_price' => '40,00', 'dpp_inc_tax' => '40,00',
            'profit_percent' => '100,00', 'default_sell_price' => '80,00', 'sell_price_inc_tax' => '80,00',
        ], JLR_CORES)]],
    ])->assertSessionHasNoErrors();

    $t->produto = (int) DB::table('products')->where('business_id', $t->biz)->where('name', $t->nome)->value('id');
    expect($t->produto)->toBeGreaterThan(0, 'o cadastro não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));
    $t->var = DB::table('variations')->where('product_id', $t->produto)->pluck('id', 'name')->map(fn ($i) => (int) $i)->all();
    $t->sku = DB::table('variations')->where('product_id', $t->produto)->pluck('sub_sku', 'name')->all();
}

/** Compra pela tela (as quantidades entram pelo mapa da grade). Com `$compra`, edita essa: é assim que se marca como recebida. */
function jlrComprar(object $t, array $qtd, string $status, int $compra = 0): int
{
    jlrComo($t, $t->gerente);
    $mapa = $t->getJson('/purchases/grade-matrix?product_id='.$t->produto)->assertOk()->assertJsonPath('mode', '2d')->json('cellVariationMap');
    $gravadas = DB::table('purchase_lines')->where('transaction_id', $compra)->pluck('id', 'variation_id');
    $linhas = [];
    foreach ($qtd as $nome => $q) {
        $linhas[] = ($compra > 0 ? ['purchase_line_id' => $gravadas[$t->var[$nome]]] : []) + [
            'product_id' => $t->produto, 'variation_id' => $mapa[str_replace('/', '__', $nome)], 'quantity' => (string) $q,
            'pp_without_discount' => '40', 'discount_percent' => '0', 'item_tax' => '0', 'tax_id' => '', 'purchase_price' => '40',
            'purchase_price_inc_tax' => '40', 'purchase_line_tax_id' => '',
        ];
    }
    $total = (string) (array_sum($qtd) * 40);
    $ref = $compra > 0 ? DB::table('transactions')->where('id', $compra)->value('ref_no') : 'JLR-'.uniqid();
    $t->post($compra > 0 ? "/purchases/{$compra}" : '/purchases', ($compra > 0 ? ['_method' => 'PUT'] : []) + [
        'ref_no' => $ref, 'status' => $status, 'contact_id' => $t->fornecedor, 'transaction_date' => now()->format('Y-m-d H:i'),
        'location_id' => $t->loc, 'discount_type' => 'fixed', 'discount_amount' => '0', 'tax_id' => '', 'tax_amount' => '0',
        'shipping_charges' => '0', 'additional_notes' => '', 'exchange_rate' => '1', 'total_before_tax' => $total, 'final_total' => $total,
        'purchases' => $linhas,
    ]);
    expect(session('status.success'))->toBe(1, 'a compra não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));

    return (int) DB::table('transactions')->where('business_id', $t->biz)->where('type', 'purchase')->where('ref_no', $ref)->value('id');
}

/** @return array<string, float> saldo de cada cor/tamanho na loja */
function jlrEstoque(object $t): array
{
    $saldo = [];
    foreach (JLR_CORES as $nome) {
        $saldo[$nome] = (float) DB::table('variation_location_details')->where('variation_id', $t->var[$nome])->where('location_id', $t->loc)->sum('qty_available');
    }

    return $saldo;
}

/** Linha do carrinho como a tela da venda manda (Create.tsx). */
function jlrLinha(object $t, string $nome, int $qtd, float $preco): array
{
    return [
        'product_id' => $t->produto, 'variation_id' => $t->var[$nome], 'name' => $t->nome, 'variation' => $nome, 'sku' => $t->sku[$nome],
        'quantity' => $qtd, 'unit_price' => $preco, 'discount' => 0, 'discount_type' => 'fixed', 'unit_price_inc_tax' => $preco, 'item_tax' => 0,
        'tax_id' => null, 'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'imei_number' => '', 'enable_stock' => 1, 'product_type' => 'single',
    ];
}

/** Grava a venda pela rota que a tela chama. Devolve o id, ou 0 se foi recusada. */
function jlrVender(object $t, array $linhas, float $total, array $pagamentos, array $extra = []): int
{
    $antes = (int) DB::table('transactions')->max('id');
    $t->post('/pos', array_merge([
        'location_id' => $t->loc, 'contact_id' => $t->cliente, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final',
        'invoice_scheme_id' => null, 'invoice_no' => '', 'pay_term_number' => '', 'pay_term_type' => 'days', 'tax_rate_id' => null,
        'products' => $linhas, 'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => 0,
        'payment' => array_map(fn ($forma, $valor) => ['method' => $forma, 'amount' => $valor, 'paid_on' => '', 'account_id' => null, 'note' => ''],
            array_keys($pagamentos), array_values($pagamentos)),
        'is_direct_sale' => 1, 'is_recurring' => 0, 'is_save_and_print' => 0, 'commission_agent' => null, 'sale_note' => '', 'staff_note' => '',
        'shipping_details' => '', 'shipping_address' => '', 'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '', 'final_total' => $total,
    ], $extra));

    return (int) DB::table('transactions')->where('business_id', $t->biz)->where('type', 'sell')->where('id', '>', $antes)->value('id');
}

/** @return array<string, float> o que a tela Caixa mostra hoje por forma de pagamento */
function jlrCaixaDoDia(object $t): array
{
    $manifesto = public_path('build-inertia/manifest.json');
    $props = $t->withHeaders([
        'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1',
        'X-Inertia-Partial-Component' => 'Sells/Caixa/Index', 'X-Inertia-Partial-Data' => 'porFormaPagamento',
    ])->get('/vendas/caixa?date='.now()->toDateString())->assertOk()->json('props');
    $t->flushHeaders();

    return array_map('floatval', array_column($props['porFormaPagamento'], 'total', 'key'));
}

function jlrVenda(int $id): object
{
    return DB::table('transactions')->where('id', $id)->first(['final_total', 'payment_status', 'status', 'contact_id']);
}

function jlrLinhaVendida(object $t, int $venda, string $nome): int
{
    return (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->where('variation_id', $t->var[$nome])->value('id');
}

function jlrSaldoCliente(object $t): float
{
    return (float) DB::table('contacts')->where('id', $t->cliente)->value('balance');
}

/** Remarca a coleção pelo nome da peça: prévia e gravação com a assinatura dela. */
function jlrRemarcar(object $t, float $percentual): array
{
    jlrComo($t, $t->gerente);
    $corpo = ['modo' => 'percentual', 'valor' => $percentual, 'filtro' => ['nome' => $t->nome]];
    $previa = $t->postJson('/vestuario/remarcacao/previa', $corpo)->assertOk()->json();

    return [$previa, (int) $t->postJson('/vestuario/remarcacao', $corpo + ['nome' => 'Liquidação JLR', 'assinatura' => $previa['assinatura']])->assertOk()->json('lote')];
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('vestuario_remarcacoes')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    $ssr = rtrim((string) config('inertia.ssr.url'), '/');
    Http::preventStrayRequests();
    Http::fake($ssr !== '' ? [$ssr.'/*' => Http::response('', 599)] : []);
    Queue::fake();
    Mail::fake();
    Notification::fake();

    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    expect($this->biz)->toBe(98);
    $this->vizinha = $this->seededSupportClientTenant();
    $this->loc = EstoqueFixture::locationId($this->biz, '-JLR');

    // O pacote da loja inclui o Vestuário; a remarcação nasce desligada e a loja liga (setting `remarcacao.enabled`).
    $this->partialMock(ModuleUtil::class, function ($m) {
        $m->shouldReceive('hasThePermissionInSubscription')->byDefault()->passthru();
        $m->shouldReceive('hasThePermissionInSubscription')->withSomeOfArgs('vestuario_module')->andReturn(true);
    });
    foreach ([$this->biz, (int) $this->vizinha->id] as $id) {
        app(VestuarioSettingsResolver::class)->forBusiness($id)->set('remarcacao.enabled', true);
    }

    $this->gerente = $this->usuarioComPermissoes([
        'variation.create', 'product.create', 'product.view', 'purchase.create', 'purchase.view', 'purchase.update', 'access_all_locations',
        'vestuario.etiqueta.view', 'vestuario.etiqueta.create', RemarcacaoController::PERMISSAO, 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar',
    ], $empresa);
    $this->vendedora = $this->usuarioComPermissoes([
        'sell.create', 'sell.view', 'direct_sell.view', 'sell.payments', 'access_sell_return', 'view_cash_register', 'close_cash_register', 'access_all_locations',
    ], $empresa);
    $this->vendedora->forceFill(['max_sales_discount_percent' => 10])->save();
    $this->cliente = jlrContato($this, 'customer', 'Cliente Fictícia JLR');
    $this->fornecedor = jlrContato($this, 'supplier', 'Confecção Fictícia JLR');
});

it('UC-VREM-09 · loja de roupa: da grade à compra, venda, troca, remarcação e fechamento do caixa', function () {
    // 1. Cadastro da camiseta com a grade: quatro cores/tamanhos, cada uma com código e preço próprios, sem saldo.
    jlrCadastrar($this);
    expect(array_keys($this->var))->toBe(JLR_CORES)->and(array_unique($this->sku))->toHaveCount(4);
    expect(jlrEstoque($this))->toBe(['P/Preto' => 0.0, 'M/Preto' => 0.0, 'P/Azul' => 0.0, 'M/Azul' => 0.0]);

    // 2. Compra pedida ao fornecedor: não mexe no estoque. Recebida (Editar compra): entra por cor/tamanho e fica a pagar.
    $grade = ['P/Preto' => 5, 'M/Preto' => 10, 'P/Azul' => 5, 'M/Azul' => 5];
    $compra = jlrComprar($this, $grade, 'ordered');
    expect(array_sum(jlrEstoque($this)))->toBe(0.0);
    expect(jlrComprar($this, $grade, 'received', $compra))->toBe($compra);
    expect(jlrEstoque($this))->toBe(['P/Preto' => 5.0, 'M/Preto' => 10.0, 'P/Azul' => 5.0, 'M/Azul' => 5.0]);
    expect((float) DB::table('transactions')->where('id', $compra)->value('final_total'))->toBe(1000.0);
    expect((float) DB::table('fin_titulos')->where('business_id', $this->biz)->where('tipo', 'pagar')->where('origem_id', $compra)
        ->where('status', '!=', 'cancelado')->sum('valor_aberto'))->toBe(1000.0);

    // 3. Etiqueta: o código impresso é o da cor/tamanho, e bipar esse código no caixa acha só ela.
    $this->get('/vestuario/etiquetas')->assertOk();
    $zpl = $this->postJson('/vestuario/etiquetas/lote/zpl', ['copies' => 2, 'items' => [[
        'product_id' => $this->produto, 'variation_id' => $this->var['M/Preto'], 'nome' => 'Camiseta', 'tamanho' => 'M', 'cor' => 'Preto',
        'preco' => 80, 'sku' => $this->sku['M/Preto'],
    ]]])->assertOk()->getContent();
    expect(substr_count($zpl, '^XA'))->toBe(2)->and($zpl)->toContain('^FD'.$this->sku['M/Preto'].'^FS')->toContain('80,00');

    jlrComo($this, $this->vendedora);
    $bipar = fn (string $nome) => json_decode($this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->get('/products/list?'.http_build_query(['term' => $this->sku[$nome], 'location_id' => $this->loc, 'not_for_selling' => 0, 'search_fields' => ['sku']]))
        ->assertOk()->getContent(), true);
    $achadas = $bipar('M/Preto');
    expect(array_map(fn ($a) => (int) $a['variation_id'], $achadas))->toBe([$this->var['M/Preto']])->and((float) $achadas[0]['selling_price'])->toBe(80.0);
    // UC-S13: a busca diz se o produto controla série; camiseta não pede IMEI na venda.
    expect((int) $achadas[0]['enable_sr_no'])->toBe(0);

    // 4. Sem caixa aberto o balcão manda abrir. Aberto com 100,00, a tela da venda entra.
    $diaAntes = jlrCaixaDoDia($this);
    $this->get('/pos/create')->assertRedirectContains('/cash-register/create');
    $this->post('/cash-register', ['amount' => '100,00', 'location_id' => $this->loc])->assertRedirect();
    $this->get('/pos/create')->assertOk()->assertInertia(fn ($p) => $p->component('Sells/Create', false));

    // Desconto de 15% passa do limite da vendedora (10%): nada grava. Com 10%, vende em duas formas de pagamento.
    $linhas = [jlrLinha($this, 'M/Preto', 2, 80), jlrLinha($this, 'P/Azul', 1, 80)];
    expect(jlrVender($this, $linhas, 204, ['cash' => 204], ['discount_type' => 'percentage', 'discount_amount' => 15]))->toBe(0);
    expect((string) data_get(session('status'), 'msg'))->toContain('limite de 10%');

    $venda1 = jlrVender($this, $linhas, 216, ['cash' => 116, 'card' => 100], ['discount_type' => 'percentage', 'discount_amount' => 10]);
    expect(jlrVenda($venda1))->toMatchObject(['payment_status' => 'paid', 'status' => 'final'])->and((float) jlrVenda($venda1)->final_total)->toBe(216.0);
    expect(DB::table('transaction_payments')->where('transaction_id', $venda1)->orderBy('id')->pluck('amount', 'method')->map(fn ($v) => (float) $v)->all())
        ->toBe(['cash' => 116.0, 'card' => 100.0]);
    expect(jlrEstoque($this))->toBe(['P/Preto' => 5.0, 'M/Preto' => 8.0, 'P/Azul' => 4.0, 'M/Azul' => 5.0]);

    // 5. Troca: volta uma M/Preto. O crédito é o que a cliente pagou por ela (72,00), não o preço de etiqueta.
    $pedido = ['itens' => [['sell_line_id' => jlrLinhaVendida($this, $venda1, 'M/Preto'), 'quantidade' => 1, 'motivo' => 'desistencia']],
        'desconto_tipo' => 'percentage', 'desconto_valor' => 10, 'financeiro' => ['opcao' => 'vale']];
    $dev = $this->postJson("/vendas/devolucoes/venda/{$venda1}/concluir", $pedido)->assertOk()->json('ocorrencia');
    expect((float) $dev['total'])->toBe(72.0)->and(jlrSaldoCliente($this))->toBe(72.0);
    expect(jlrEstoque($this))->toBe(['P/Preto' => 5.0, 'M/Preto' => 9.0, 'P/Azul' => 4.0, 'M/Azul' => 5.0]);
    // A cliente comprou duas: devolver mais duas da mesma linha passa do que falta.
    $pedido['itens'][0]['quantidade'] = 2;
    $this->postJson("/vendas/devolucoes/venda/{$venda1}/concluir", $pedido)->assertStatus(422);

    // 6. Leva uma P/Preto de 80,00. Vale de 80,00 não passa (o saldo é 72,00); 72,00 de vale mais 8,00 em dinheiro, passa.
    $semSaldo = jlrVender($this, [jlrLinha($this, 'P/Preto', 1, 80)], 80, ['advance' => 80]);
    expect($semSaldo)->toBe(0)->and(jlrSaldoCliente($this))->toBe(72.0);
    $venda2 = jlrVender($this, [jlrLinha($this, 'P/Preto', 1, 80)], 80, ['advance' => 72, 'cash' => 8]);
    expect(jlrVenda($venda2)->payment_status)->toBe('paid')->and(jlrSaldoCliente($this))->toBe(0.0);
    expect(jlrEstoque($this))->toBe(['P/Preto' => 4.0, 'M/Preto' => 9.0, 'P/Azul' => 4.0, 'M/Azul' => 5.0]);

    // 7. Remarcação de 25%: prévia, gravação e etiqueta nova. A venda antiga fica como foi.
    [$previa, $lote] = jlrRemarcar($this, -25);
    expect(array_column($previa['linhas'], 'preco_depois'))->toEqual([60, 60, 60, 60]);
    $etiquetas = $this->getJson("/vestuario/remarcacao/{$lote}/etiquetas")->assertOk()->json('items');
    expect($etiquetas)->toHaveCount(4)->and(array_unique(array_map('floatval', array_column($etiquetas, 'preco'))))->toBe([60.0]);
    expect((float) jlrVenda($venda1)->final_total)->toBe(216.0);

    // 8. Vende uma M/Azul pelo preço que o caixa mostra agora. Dinheiro certo.
    jlrComo($this, $this->vendedora);
    $preco = (float) $bipar('M/Azul')[0]['selling_price'];
    expect($preco)->toBe(60.0);
    $venda3 = jlrVender($this, [jlrLinha($this, 'M/Azul', 1, $preco)], 60, ['cash' => 60]);
    expect((float) jlrVenda($venda3)->final_total)->toBe(60.0)->and(jlrVenda($venda3)->payment_status)->toBe('paid');
    expect(jlrEstoque($this))->toBe(['P/Preto' => 4.0, 'M/Preto' => 9.0, 'P/Azul' => 4.0, 'M/Azul' => 4.0]);

    // 9. Tela Caixa: 356,00 no dia, por forma. O fechamento guarda a contagem da gaveta (100,00 + 184,00).
    $dia = jlrCaixaDoDia($this);
    foreach (['cash' => 184.0, 'card' => 100.0, 'advance' => 72.0] as $forma => $valor) {
        expect(round($dia[$forma] - ($diaAntes[$forma] ?? 0), 2))->toBe($valor, "forma {$forma}");
    }
    $registro = (int) DB::table('cash_registers')->where('user_id', $this->vendedora->id)->where('status', 'open')->value('id');
    // O turno da vendedora espera na gaveta o mesmo que ela contou (UC-SCAIXA-16).
    $turno = app(\App\Utils\CashRegisterUtil::class)->getRegisterDetails($registro);
    expect([(float) $turno->cash_in_hand, (float) $turno->total_cash, (float) $turno->total_card])->toBe([100.0, 184.0, 100.0]);
    $this->post('/cash-register/close-register', ['user_id' => $this->vendedora->id, 'closing_amount' => '284,00', 'total_card_slips' => 1, 'total_cheques' => 0])
        ->assertRedirect();
    $fechado = DB::table('cash_registers')->where('id', $registro)->first();
    expect($fechado->status)->toBe('close')->and((float) $fechado->closing_amount)->toBe(284.0);

    // Nada saiu para fora (o desenho das telas no servidor é a própria aplicação e não conta).
    $ssr = rtrim((string) config('inertia.ssr.url'), '/');
    expect(Http::recorded(fn ($pedido) => $ssr === '' || ! str_starts_with($pedido->url(), $ssr))->all())->toBe([]);
    Mail::assertNothingSent();
    Notification::assertNothingSent();
});

it('UC-VREM-10 · cada papel faz só o seu, e a loja vizinha não vê nem mexe em nada', function () {
    jlrCadastrar($this);
    jlrComprar($this, ['P/Preto' => 5, 'M/Preto' => 5], 'received');
    jlrComo($this, $this->vendedora);
    $venda = jlrVender($this, [jlrLinha($this, 'M/Preto', 1, 80)], 80, ['cash' => 80]);
    expect($venda)->toBeGreaterThan(0);

    // A vendedora não cadastra, não compra e não remarca.
    $this->post('/products', ['name' => 'Peça sem permissão', 'type' => 'single'])->assertForbidden();
    $this->post('/purchases', ['ref_no' => 'X'])->assertForbidden();
    $this->postJson('/vestuario/remarcacao/previa', ['modo' => 'percentual', 'valor' => -25, 'filtro' => ['nome' => $this->nome]])->assertForbidden();

    // A gerente remarca, mas não vende nem devolve.
    [, $lote] = jlrRemarcar($this, -25);
    $this->post('/pos', ['status' => 'final'])->assertForbidden();
    $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['itens' => [['sell_line_id' => 1, 'quantidade' => 1]]])->assertForbidden();

    // A vizinha tem todas as permissões, na empresa dela.
    $intrusa = $this->usuarioComPermissoes([
        'product.view', 'product.create', 'purchase.view', 'purchase.create', 'sell.create', 'sell.view', 'direct_sell.view', 'access_sell_return',
        'access_all_locations', RemarcacaoController::PERMISSAO,
    ], $this->vizinha);
    jlrComo($this, $intrusa);
    $linha = jlrLinhaVendida($this, $venda, 'M/Preto');
    expect(json_decode($this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/products/list?term='.urlencode($this->nome))->getContent(), true))->toBe([]);
    $this->getJson('/purchases/grade-matrix?product_id='.$this->produto)->assertNotFound();
    $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['itens' => [['sell_line_id' => $linha, 'quantidade' => 1, 'motivo' => 'desistencia']]])->assertNotFound();
    $this->postJson('/vestuario/remarcacao/previa', ['modo' => 'percentual', 'valor' => -25, 'filtro' => ['nome' => $this->nome]])->assertOk()->assertJsonPath('linhas', []);
    $this->getJson("/vestuario/remarcacao/{$lote}/etiquetas")->assertNotFound();

    expect(jlrEstoque($this))->toBe(['P/Preto' => 5.0, 'M/Preto' => 4.0, 'P/Azul' => 0.0, 'M/Azul' => 0.0]);
    expect(DB::table('variations')->where('product_id', $this->produto)->pluck('sell_price_inc_tax')->map(fn ($p) => (float) $p)->unique()->values()->all())->toBe([60.0]);
});

it('UC-SCAIXA-24 · o dia da loja fecha: dinheiro, cartão, vale da troca e fiado somam o que foi vendido', function () {
    jlrCadastrar($this);
    jlrComprar($this, ['P/Preto' => 5, 'M/Preto' => 10, 'P/Azul' => 5, 'M/Azul' => 5], 'received');
    jlrComo($this, $this->vendedora);
    $caixa = function () {
        $manifesto = public_path('build-inertia/manifest.json');
        $props = $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1',
            'X-Inertia-Partial-Component' => 'Sells/Caixa/Index', 'X-Inertia-Partial-Data' => 'totalDia,aReceberDia'])->get('/vendas/caixa?date='.now()->toDateString())->assertOk()->json('props');
        $this->flushHeaders();

        return [(float) $props['totalDia'], (float) $props['aReceberDia']];
    };
    [$antes, $porForma] = [$caixa(), jlrCaixaDoDia($this)];
    $this->post('/cash-register', ['amount' => '100,00', 'location_id' => $this->loc])->assertRedirect();

    // 240,00 menos 10% = 216,00, em duas formas · volta uma de 72,00 · leva outra de 80,00 com o vale e 8,00 · 2 × 80,00 fiado em 7 dias.
    $venda = jlrVender($this, [jlrLinha($this, 'M/Preto', 2, 80), jlrLinha($this, 'P/Azul', 1, 80)], 216, ['cash' => 116, 'card' => 100], ['discount_type' => 'percentage', 'discount_amount' => 10]);
    $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['itens' => [['sell_line_id' => jlrLinhaVendida($this, $venda, 'M/Preto'), 'quantidade' => 1, 'motivo' => 'desistencia']],
        'desconto_tipo' => 'percentage', 'desconto_valor' => 10, 'financeiro' => ['opcao' => 'vale']])->assertOk();
    jlrVender($this, [jlrLinha($this, 'P/Preto', 1, 80)], 80, ['advance' => 72, 'cash' => 8]);
    $fiado = jlrVender($this, [jlrLinha($this, 'M/Azul', 2, 80)], 160, ['cash' => 0], ['pay_term_number' => 7]);
    expect(jlrVenda($fiado)->payment_status)->toBe('due');

    // Na mão: 216 + 80 + 160 = 456 = 124 (116 + 8) + 100 + 72 + 160. Na gaveta: 100 + 124 = 224.
    $formas = jlrCaixaDoDia($this);
    $dia = array_map(fn ($forma) => round($formas[$forma] - ($porForma[$forma] ?? 0), 2), ['cash', 'card', 'advance']);
    expect($dia)->toBe([124.0, 100.0, 72.0]);
    [$total, $aReceber] = $caixa();
    expect([round($total - $antes[0], 2), round($aReceber - $antes[1], 2)])->toBe([456.0, 160.0]);
    $turno = app(\App\Utils\CashRegisterUtil::class)->getRegisterDetails((int) DB::table('cash_registers')->where('user_id', $this->vendedora->id)->where('status', 'open')->value('id'));
    expect((float) $turno->cash_in_hand + (float) $turno->total_cash)->toBe(224.0);
    expect(jlrEstoque($this))->toBe(['P/Preto' => 4.0, 'M/Preto' => 9.0, 'P/Azul' => 4.0, 'M/Azul' => 3.0]);
});

it('UC-VREM-11 · crediário: a venda a prazo vira conta a receber e a baixa em duas vezes quita', function () {
    jlrCadastrar($this);
    jlrComprar($this, ['P/Preto' => 5, 'M/Preto' => 5], 'received');
    jlrComo($this, $this->vendedora);
    $venda = jlrVender($this, [jlrLinha($this, 'P/Preto', 2, 80)], 160, ['cash' => 0], ['pay_term_number' => 30]);

    expect(jlrVenda($venda)->payment_status)->toBe('due')->and(jlrEstoque($this)['P/Preto'])->toBe(3.0);
    $titulo = fn () => DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $venda)->sole();
    expect([(float) $titulo()->valor_aberto, $titulo()->status, substr((string) $titulo()->vencimento, 0, 10), (int) $titulo()->cliente_id])
        ->toBe([160.0, 'aberto', now()->addDays(30)->toDateString(), $this->cliente]);
    expect(DB::table('transaction_payments')->where('transaction_id', $venda)->exists())->toBeFalse();

    $conta = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Conta JLR', 'account_number' => '999',
        'created_by' => $this->gerente->id, 'created_at' => now(), 'updated_at' => now()]);
    $banco = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz, 'account_id' => $conta, 'banco_codigo' => '077',
        'agencia' => '0001', 'carteira' => '112', 'beneficiario_documento' => '00000000000000', 'beneficiario_razao_social' => 'Loja Fictícia JLR',
        'created_at' => now(), 'updated_at' => now()]);
    $baixar = fn (float $valor) => $this->post("/financeiro/unificado/{$titulo()->id}/baixar",
        ['valor_baixa' => $valor, 'meio_pagamento' => 'pix', 'conta_bancaria_id' => $banco]);

    // A vendedora não dá baixa; a vizinha nem acha o título.
    $baixar(60)->assertForbidden();
    jlrComo($this, $this->usuarioComPermissoes(['financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $this->vizinha));
    $baixar(60)->assertNotFound();
    expect((float) $titulo()->valor_aberto)->toBe(160.0);

    jlrComo($this, $this->gerente);
    $baixar(60)->assertRedirect();
    // A baixa parcial separa o recebido (lançamento filho quitado) e deixa a conta com o resto.
    expect([(float) $titulo()->valor_aberto, $titulo()->status, jlrVenda($venda)->payment_status])->toBe([100.0, 'aberto', 'partial']);
    expect(DB::table('fin_titulos')->where('titulo_pai_id', $titulo()->id)->get(['status', 'valor_total'])->map(fn ($f) => [$f->status, (float) $f->valor_total])->all())
        ->toBe([['quitado', 60.0]]);
    $baixar(100)->assertRedirect();
    expect([(float) $titulo()->valor_aberto, $titulo()->status, jlrVenda($venda)->payment_status])->toBe([0.0, 'quitado', 'paid']);
});

it('UC-VREM-12 · Pix no balcão grava a venda, com ou sem o código da transação', function () {
    jlrCadastrar($this);
    jlrComprar($this, ['P/Preto' => 5], 'received');
    jlrComo($this, $this->vendedora);

    $semCodigo = jlrVender($this, [jlrLinha($this, 'P/Preto', 1, 80)], 80, ['custom_pay_1' => 80]);
    expect($semCodigo)->toBeGreaterThan(0)->and(jlrVenda($semCodigo)->payment_status)->toBe('paid');

    $comCodigo = jlrVender($this, [jlrLinha($this, 'P/Preto', 1, 80)], 80, [], [
        'payment' => [['method' => 'custom_pay_1', 'amount' => 80, 'paid_on' => '', 'account_id' => null, 'note' => '', 'transaction_no' => 'PIX-TESTE-1']],
    ]);
    expect(DB::table('transaction_payments')->where('transaction_id', $comCodigo)->value('transaction_no'))->toBe('PIX-TESTE-1')
        ->and(jlrEstoque($this)['P/Preto'])->toBe(3.0);
});

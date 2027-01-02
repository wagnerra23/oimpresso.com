<?php

// Cobre UC-VEXC-01 a UC-VEXC-06, UC-VCAN-19, UC-VALC-01 a UC-VALC-08, UC-SCAIXA-31, UC-SEDIT-21 a UC-SEDIT-23, UC-SEDIT-55 (resources/js/Pages/Sells),
// UC-IMPV-12, UC-FUNI-30, UC-VAPI-01 e UC-VAPI-02.

declare(strict_types=1);

use App\Business;
use App\Services\Sells\AlcadaDaVenda;
use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Sells\ExclusaoDaVenda;
use App\Services\Sells\ImportSalesService;
use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\Services\Sells\TravaDaVenda;
use App\Transaction;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Financeiro\Services\TituloAutoService;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\TokenPassport;

/**
 * Os casos de uso da revisão de QA de VENDAS (24/12/2026), um teste por regra.
 *
 * Empresa 98, vizinha 99 (ADR 0358). Tudo passa pela porta real: rota da tela, API ou serviço que a tela chama.
 */
uses(DatabaseTransactions::class);

function qavSessao($t, User $user): void
{
    $t->actingAs($user);
    $business = Business::findOrFail($t->biz);
    $business->date_format = 'd/m/Y';
    $business->time_format = 24;
    session([
        'user.business_id' => $t->biz, 'user.id' => $user->id, 'business' => $business,
        'currency' => ['id' => (int) $business->currency_id, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
}

function qavContato(int $biz, int $userId, string $nome): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '48900000000', 'contact_id' => 'QAV-'.uniqid(),
        'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Produto com saldo e lastro de compra (sem lastro a venda é recusada por falta de estoque). */
function qavProduto($t, float $saldo, float $vendidas = 0): array
{
    $p = EstoqueFixture::singleProduct($t->biz);
    EstoqueFixture::setStock($p, 0, $t->loc, $saldo);
    $compra = (int) DB::table('transactions')->insertGetId([
        'business_id' => $t->biz, 'type' => 'purchase', 'status' => 'received', 'location_id' => $t->loc, 'payment_status' => 'paid',
        'transaction_date' => now()->subDays(3), 'total_before_tax' => 0, 'final_total' => 0, 'created_by' => $t->user->id,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $lote = (int) DB::table('purchase_lines')->insertGetId([
        'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'],
        'quantity' => $saldo + $vendidas, 'quantity_sold' => $vendidas, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return ['p' => $p, 'lote' => $lote];
}

/** Venda (orçamento, pedido) de uma linha, sem pagamento, casada com o lote quando é final. */
function qavVenda($t, float $qtd, float $preco, string $status = 'final', string $tipo = 'sell', float $saldo = 7): array
{
    $prod = qavProduto($t, $saldo, $status === 'final' ? $qtd : 0);
    $total = $qtd * $preco;
    $id = (int) DB::table('transactions')->insertGetId([
        'business_id' => $t->biz, 'location_id' => $t->loc, 'contact_id' => $t->contato, 'type' => $tipo, 'status' => $status,
        'is_direct_sale' => 1, 'payment_status' => $status === 'final' ? 'due' : null, 'invoice_no' => 'QAV-'.substr(uniqid(), -8),
        'transaction_date' => now()->startOfMinute(), 'discount_type' => 'fixed', 'discount_amount' => 0, 'shipping_charges' => 0,
        'total_before_tax' => $total, 'final_total' => $total, 'created_by' => $t->user->id, 'essentials_duration' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $linha = (int) DB::table('transaction_sell_lines')->insertGetId([
        'transaction_id' => $id, 'product_id' => $prod['p']->productId, 'variation_id' => $prod['p']->variations[0]['variation_id'],
        'quantity' => $qtd, 'quantity_returned' => 0, 'unit_price_before_discount' => $preco, 'unit_price' => $preco,
        'unit_price_inc_tax' => $preco, 'item_tax' => 0, 'line_discount_amount' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    if ($status === 'final') {
        DB::table('transaction_sell_lines_purchase_lines')->insert([
            'sell_line_id' => $linha, 'purchase_line_id' => $prod['lote'], 'quantity' => $qtd, 'qty_returned' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return ['id' => $id, 'linha' => $linha, 'p' => $prod['p'], 'lote' => $prod['lote'], 'preco' => $preco, 'qtd' => $qtd];
}

/** O que a tela de edição (Sells/Edit e V3) manda no PUT /pos/{id}. Números em pt-BR. */
function qavEdicao($t, array $v, string $status, ?float $qtd = null, array $naLinha = [], array $extra = []): array
{
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');

    return array_merge([
        'transaction_date' => (string) DB::table('transactions')->where('id', $v['id'])->value('transaction_date'),
        'contact_id' => $t->contato, 'location_id' => $t->loc, 'status' => $status, 'discount_type' => 'fixed',
        'discount_amount' => $pt(0), 'tax_rate_id' => null, 'shipping_charges' => $pt(0), 'calcular_total_no_servidor' => 1,
        'products' => [array_merge([
            'transaction_sell_lines_id' => $v['linha'], 'product_id' => $v['p']->productId,
            'variation_id' => $v['p']->variations[0]['variation_id'], 'quantity' => $pt($qtd ?? $v['qtd']),
            'unit_price' => $pt($v['preco']), 'unit_price_inc_tax' => $pt($v['preco']), 'item_tax' => $pt(0), 'tax_id' => null,
            'line_discount_amount' => $pt(0), 'line_discount_type' => 'fixed', 'imei_number' => '',
        ], $naLinha)],
    ], $extra);
}

/** Payload do POST /pos no formato do Sells/Create (venda direta de 3 unidades). */
function qavNovaVenda($t, EstoqueProduto $p, float $preco, float $total, array $extra = []): array
{
    return array_merge([
        'location_id' => $t->loc, 'contact_id' => $t->contato, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final',
        'invoice_scheme_id' => null, 'invoice_no' => '', 'pay_term_number' => '', 'pay_term_type' => 'days', 'tax_rate_id' => null,
        'products' => [[
            'product_id' => $p->productId, 'variation_id' => (int) $p->variations[0]['variation_id'], 'quantity' => 3,
            'unit_price' => $preco, 'unit_price_inc_tax' => $preco, 'item_tax' => 0, 'tax_id' => null, 'line_discount_type' => 'fixed',
            'line_discount_amount' => 0, 'enable_stock' => 1, 'product_type' => 'single', 'imei_number' => '',
        ]],
        'payment' => [['amount' => $total, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']],
        'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00',
        'is_direct_sale' => 1, 'is_recurring' => 0, 'commission_agent' => null, 'sale_note' => '', 'staff_note' => '',
        'shipping_details' => '', 'shipping_address' => '', 'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '',
        'final_total' => $total,
    ], $extra);
}

/** Unidade "caixa com 12" do produto. */
function qavCaixa($t, EstoqueProduto $p): object
{
    $nome = 'Caixa QAV '.uniqid();
    $id = (int) DB::table('units')->insertGetId([
        'business_id' => $t->biz, 'actual_name' => $nome, 'short_name' => 'cx12', 'allow_decimal' => 0,
        'base_unit_id' => $p->unitId, 'base_unit_multiplier' => 12, 'created_by' => $t->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return (object) ['id' => $id, 'nome' => $nome];
}

function qavSalvou(): void
{
    expect((int) data_get(session('status'), 'success', 0))
        ->toBe(1, 'a gravação não aconteceu: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));
}

function qavSaldo($t, EstoqueProduto $p): float
{
    return EstoqueFixture::currentStock($p, 0, $t->loc);
}

function qavNota(int $biz, int $tx, float $valor): int
{
    return (int) DB::table('nfe_emissoes')->insertGetId([
        'business_id' => $biz, 'transaction_id' => $tx, 'modelo' => '55', 'serie' => '977', 'numero' => random_int(1, 99_000_000),
        'chave_44' => str_repeat('4', 44), 'status' => 'autorizada', 'valor_total' => $valor, 'emitido_em' => now()->subHour(),
        'metadata' => json_encode(['nProt' => '100000000000000']), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Título da venda com baixa feita na tela do Financeiro (sem linha em transaction_payments). */
function qavRecebidoNoFinanceiro($t, int $tx, float $valor): int
{
    $titulo = (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $t->biz, 'numero' => 'QAV-'.substr(uniqid(), -8), 'tipo' => 'receber', 'status' => 'quitado',
        'valor_total' => $valor, 'valor_aberto' => 0, 'moeda' => 'BRL', 'emissao' => now()->toDateString(),
        'vencimento' => now()->toDateString(), 'competencia_mes' => now()->format('Y-m'),
        'origem' => 'venda', 'origem_id' => $tx, 'created_by' => $t->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('fin_titulo_baixas')->insert([
        'business_id' => $t->biz, 'titulo_id' => $titulo, 'valor_baixa' => $valor, 'data_baixa' => now()->toDateString(),
        'meio_pagamento' => 'pix', 'idempotency_key' => (string) Str::uuid(), 'created_by' => $t->user->id,
    ]);
    app(PagamentoDaVendaPeloFinanceiro::class)->sincronizarDoTitulo($t->biz, $titulo);

    return $titulo;
}

function qavAjax($t)
{
    return $t->withHeaders(['X-Requested-With' => 'XMLHttpRequest']);
}

/** Tenta excluir pela tela e confere que nada mudou: venda no lugar, saldo igual, mensagem certa. */
function qavExclusaoRecusada($t, array $v, float $saldo, string $mensagem): void
{
    $r = qavAjax($t)->delete("/pos/{$v['id']}");

    expect(DB::table('transactions')->where('id', $v['id'])->exists())->toBeTrue('a venda foi apagada');
    expect(qavSaldo($t, $v['p']))->toBe($saldo);
    expect($r->json('success'))->toBeFalsy();
    expect($r->json('msg'))->toBe($mensagem);
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    Http::fake();
    Queue::fake();

    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    expect($this->biz)->toBe(98);
    $this->loc = EstoqueFixture::locationId($this->biz, '-QAV');
    $this->user = $this->usuarioComPermissoes([
        'sell.create', 'sell.update', 'sell.delete', 'sell.payments', 'sell.view', 'direct_sell.access', 'direct_sell.view',
        'direct_sell.update', 'direct_sell.delete', 'so.create', 'so.update', 'so.delete', 'access_all_locations',
    ], $empresa);
    $this->contato = qavContato($this->biz, (int) $this->user->id, 'Cliente QAV');
    qavSessao($this, $this->user);
});

// ───────────────────────────── orçamento ─────────────────────────────

it('UC-FUNI-30 · orçamento salvo de novo não vira conta a receber; aprovado, vira', function () {
    $o = qavVenda($this, 2, 500, 'draft');
    DB::table('transactions')->where('id', $o['id'])->update(['is_quotation' => 1, 'sub_status' => 'quotation']);
    $titulos = fn () => DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')
        ->where('origem_id', $o['id'])->where('status', '!=', 'cancelado');

    $this->put("/pos/{$o['id']}", qavEdicao($this, $o, 'quotation'))->assertSessionHasNoErrors();
    qavSalvou();
    expect(DB::table('transactions')->where('id', $o['id'])->first(['status', 'payment_status']))
        ->toMatchObject(['status' => 'draft', 'payment_status' => null]);
    expect($titulos()->count())->toBe(0);

    $this->put("/pos/{$o['id']}", qavEdicao($this, $o, 'final'))->assertSessionHasNoErrors();
    qavSalvou();
    expect((float) $titulos()->sum('valor_aberto'))->toBe(1000.0);

    // Voltou a ser orçamento: a conta que ninguém pagou sai do Financeiro.
    Transaction::findOrFail($o['id'])->update(['status' => 'draft']);
    expect($titulos()->count())->toBe(0);
});

// ───────────────────────────── excluir ─────────────────────────────

it('UC-VEXC-01 · venda cancelada não se exclui e o estoque não volta duas vezes', function () {
    $v = qavVenda($this, 3, 20); // saldo 7 depois da venda, 10 antes dela
    app(CancelamentoDaVenda::class)->aplicar($this->biz, $v['id'], 'cliente desistiu');
    expect(qavSaldo($this, $v['p']))->toBe(10.0);

    qavExclusaoRecusada($this, $v, 10.0, ExclusaoDaVenda::MSG_CANCELADA);
    expect((float) DB::table('purchase_lines')->where('id', $v['lote'])->value('quantity_sold'))->toBe(0.0);
});

it('UC-VEXC-02 · venda com nota autorizada não se exclui', function () {
    $v = qavVenda($this, 3, 20);
    qavNota($this->biz, $v['id'], 60);

    qavExclusaoRecusada($this, $v, 7.0, ExclusaoDaVenda::MSG_NOTA);
});

it('UC-VEXC-03 · venda recebida pelo Financeiro não se exclui e o título segue quitado', function () {
    $v = qavVenda($this, 3, 20);
    $titulo = qavRecebidoNoFinanceiro($this, $v['id'], 60);

    qavExclusaoRecusada($this, $v, 7.0, ExclusaoDaVenda::MSG_BAIXA);
    expect(DB::table('fin_titulos')->where('id', $titulo)->value('status'))->toBe('quitado');
});

it('UC-VEXC-04 · venda com boleto ou Pix em aberto não se exclui; cobrança cancelada libera', function () {
    $v = qavVenda($this, 3, 20);
    $cobranca = (int) DB::table('cobrancas')->insertGetId([
        'business_id' => $this->biz, 'origem_type' => 'sale', 'origem_id' => $v['id'], 'status' => 'emitida', 'tipo' => 'boleto',
        'valor_centavos' => 6000, 'vencimento' => now()->addDays(5)->toDateString(), 'idempotency_key' => (string) Str::uuid(),
        'created_at' => now(), 'updated_at' => now(),
    ] + (Schema::hasColumn('cobrancas', 'descricao') ? ['descricao' => 'Teste'] : []));

    qavExclusaoRecusada($this, $v, 7.0, ExclusaoDaVenda::MSG_COBRANCA);

    DB::table('cobrancas')->where('id', $cobranca)->update(['status' => 'cancelada']);
    qavAjax($this)->delete("/pos/{$v['id']}")->assertOk()->assertJson(['success' => true]);
    expect(DB::table('transactions')->where('id', $v['id'])->exists())->toBeFalse();
    expect(qavSaldo($this, $v['p']))->toBe(10.0); // venda sem rastro fora dela: exclui e devolve uma vez
});

it('UC-VEXC-06 · venda com pagamento lançado nela não se exclui; removido o pagamento, exclui', function () {
    $v = qavVenda($this, 3, 20);
    $pagamento = (int) DB::table('transaction_payments')->insertGetId([
        'business_id' => $this->biz, 'transaction_id' => $v['id'], 'amount' => 60, 'method' => 'cash', 'is_return' => 0, 'paid_on' => now(),
        'created_by' => $this->user->id, 'payment_for' => $this->contato, 'created_at' => now(), 'updated_at' => now(),
    ]);

    qavExclusaoRecusada($this, $v, 7.0, ExclusaoDaVenda::MSG_PAGAMENTO);
    expect(DB::table('transaction_payments')->where('id', $pagamento)->exists())->toBeTrue();

    DB::table('transaction_payments')->where('id', $pagamento)->delete();
    qavAjax($this)->delete("/pos/{$v['id']}")->assertOk()->assertJson(['success' => true]);
    expect(DB::table('transactions')->where('id', $v['id'])->exists())->toBeFalse()->and(qavSaldo($this, $v['p']))->toBe(10.0);
});

it('UC-VEXC-05 · pedido de venda não mexe no estoque, nem ao mudar a quantidade nem ao excluir', function () {
    $so = qavVenda($this, 10, 20, 'ordered', 'sales_order', 50);

    $this->put("/pos/{$so['id']}", qavEdicao($this, $so, 'ordered', 4))->assertSessionHasNoErrors();
    qavSalvou();
    expect((float) DB::table('transaction_sell_lines')->where('id', $so['linha'])->value('quantity'))->toBe(4.0);
    expect(qavSaldo($this, $so['p']))->toBe(50.0);

    qavAjax($this)->delete("/pos/{$so['id']}")->assertOk()->assertJson(['success' => true]);
    expect(DB::table('transactions')->where('id', $so['id'])->exists())->toBeFalse();
    expect(qavSaldo($this, $so['p']))->toBe(50.0);
});

// ───────────────────────────── cancelar e editar ─────────────────────────────

it('UC-VCAN-19 · cancelar venda recebida pelo Financeiro é recusado até estornar o recebimento', function () {
    $v = qavVenda($this, 3, 20);
    $titulo = qavRecebidoNoFinanceiro($this, $v['id'], 60);

    expect(app(CancelamentoDaVenda::class)->pendencias($this->biz, $v['id']))->not->toBe([]);
    expect(fn () => app(CancelamentoDaVenda::class)->aplicar($this->biz, $v['id'], 'cliente desistiu'))->toThrow(Exception::class);

    expect(DB::table('transactions')->where('id', $v['id'])->value('status'))->toBe('final');
    expect(DB::table('fin_titulos')->where('id', $titulo)->value('status'))->toBe('quitado');
    expect(qavSaldo($this, $v['p']))->toBe(7.0);
});

/** Paga a venda pela rota da tela de pagamentos, para o turno, a conta e o log nascerem como na vida real. */
function qavPagar($t, int $venda, float $valor, string $forma, ?int $conta = null): void
{
    qavAjax($t)->post('/payments', ['transaction_id' => $venda, 'amount' => number_format($valor, 2, ',', ''), 'method' => $forma,
        'paid_on' => now()->format('d/m/Y H:i'), 'account_id' => $conta, 'note' => '']);
    qavSessao($t, $t->user);
}

/** Pagamentos, situação e o que ficou na conta bancária da venda. */
function qavRecebido(int $venda): array
{
    $pagos = DB::table('transaction_payments')->where('transaction_id', $venda)->orderBy('id')->pluck('amount', 'id')->map(fn ($x) => (float) $x)->all();

    return ['pagos' => $pagos, 'situacao' => DB::table('transactions')->where('id', $venda)->value('payment_status'),
        'na_conta' => (float) DB::table('account_transactions')->where('transaction_id', $venda)->whereNull('deleted_at')->sum('amount')];
}

it('UC-SEDIT-22 · salvar a edição não apaga os pagamentos: um, vários com conta bancária, ou parte de uma venda a prazo', function (array $pagos, string $situacao) {
    // 3 × 20,00 = 60,00. A tela Editar não manda `payment`; só a observação muda.
    $v = qavVenda($this, 3, 20);
    $conta = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Conta QAV', 'account_number' => '1', 'created_by' => $this->user->id,
        'created_at' => now(), 'updated_at' => now()]);
    foreach ($pagos as [$valor, $forma]) {
        qavPagar($this, $v['id'], $valor, $forma, $forma === 'cash' ? null : $conta);
    }
    $antes = qavRecebido($v['id']);
    expect([array_values($antes['pagos']), $antes['situacao']])->toBe([array_column($pagos, 0), $situacao]);
    $titulo = fn () => DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $v['id'])->get(['id', 'status', 'valor_aberto'])->toArray();
    $tituloAntes = $titulo();

    $this->put("/pos/{$v['id']}", qavEdicao($this, $v, 'final', null, [], ['staff_note' => 'endereço conferido']))->assertSessionHasNoErrors();

    expect((int) data_get(session('status'), 'success', 0))->toBe(1)
        ->and(DB::table('transactions')->where('id', $v['id'])->value('staff_note'))->toBe('endereço conferido')
        ->and(qavRecebido($v['id']))->toBe($antes)->and($titulo())->toEqual($tituloAntes);
    $this->artisan('sells:pagamentos-apagados', ['--business' => [$this->biz], '--json' => true])->doesntExpectOutputToContain((string) DB::table('transactions')->where('id', $v['id'])->value('invoice_no'));
})->with([
    'paga em dinheiro' => [[[60.0, 'cash']], 'paid'],
    'dinheiro e cartão na conta' => [[[25.0, 'cash'], [35.0, 'card']], 'paid'],
    'a prazo, com 20,00 recebidos' => [[[20.0, 'card']], 'partial'],
]);

it('UC-SEDIT-23 · a medida acha a venda que perdeu pagamento, não a que teve o pagamento excluído pela tela, e não grava nada', function () {
    [$perdeu, $excluida] = [qavVenda($this, 3, 20), qavVenda($this, 3, 20)];
    foreach ([$perdeu, $excluida] as $v) {
        qavPagar($this, $v['id'], 60, 'cash');
    }
    DB::table('transaction_payments')->where('transaction_id', $perdeu['id'])->delete(); // em bloco, como a edição fazia
    DB::table('transactions')->where('id', $perdeu['id'])->update(['payment_status' => 'due']);
    App\TransactionPayment::where('transaction_id', $excluida['id'])->firstOrFail()->delete();
    $numero = fn (array $v) => (string) DB::table('transactions')->where('id', $v['id'])->value('invoice_no');
    $retrato = fn () => [DB::table('transaction_payments')->count(), DB::table('activity_log')->count(), (string) DB::table('transactions')->max('updated_at')];
    $antes = $retrato();

    Illuminate\Support\Facades\Artisan::call('sells:pagamentos-apagados', ['--business' => [$this->biz], '--json' => true]);
    $r = json_decode(Illuminate\Support\Facades\Artisan::output(), true);
    $achada = collect($r['vendas'])->firstWhere('venda', $numero($perdeu));
    expect($achada)->toMatchArray(['empresa' => $this->biz, 'pagamentos_apagados' => 1, 'valor_apagado' => 60, 'situacao_hoje' => 'due'])
        ->and(collect($r['vendas'])->pluck('venda'))->not->toContain($numero($excluida))->and($retrato())->toBe($antes);
    // Outra empresa não vê a venda desta.
    Illuminate\Support\Facades\Artisan::call('sells:pagamentos-apagados', ['--business' => [99], '--json' => true]);
    expect(json_decode(Illuminate\Support\Facades\Artisan::output(), true)['vendas'])->toBe([]);
});

it('UC-SEDIT-21 · venda cancelada não volta a valer pela edição', function () {
    $v = qavVenda($this, 3, 20);
    $titulo = app(TituloAutoService::class)->sincronizarDeTransacao(Transaction::findOrFail($v['id']));
    app(CancelamentoDaVenda::class)->aplicar($this->biz, $v['id'], 'engano');

    $this->put("/pos/{$v['id']}", qavEdicao($this, $v, 'final'));

    expect((int) data_get(session('status'), 'success', 0))->toBe(0);
    expect(data_get(session('status'), 'msg'))->toBe(TravaDaVenda::MSG_CANCELADA);
    expect(DB::table('transactions')->where('id', $v['id'])->value('status'))->toBe('cancelled');
    expect(DB::table('fin_titulos')->where('id', $titulo->id)->value('status'))->toBe('cancelado');
    expect(qavSaldo($this, $v['p']))->toBe(10.0);
});

it('os pagamentos de uma venda de outra empresa respondem 404', function () {
    $outra = (int) $this->seededSupportClientTenant()->id;
    expect($outra)->toBe(99);
    $dono = EstoqueFixture::userId($outra);
    $tx = (int) DB::table('transactions')->insertGetId([
        'business_id' => $outra, 'location_id' => EstoqueFixture::locationId($outra, '-QAV'), 'contact_id' => qavContato($outra, $dono, 'Cliente Alheio'),
        'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid', 'invoice_no' => 'ALHEIA', 'transaction_date' => now(),
        'total_before_tax' => 100, 'final_total' => 100, 'created_by' => $dono, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    qavAjax($this)->get("/payments/{$tx}")->assertNotFound();
});

// ───────────────────────────── caixa com 12 ─────────────────────────────

it('rascunho de 2 caixas com 12 baixa 24 unidades ao virar venda', function () {
    $d = qavVenda($this, 24, 10, 'draft', 'sell', 100);
    $caixa = qavCaixa($this, $d['p']);
    DB::table('transaction_sell_lines')->where('id', $d['linha'])->update(['sub_unit_id' => $caixa->id]);

    $this->put("/pos/{$d['id']}", qavEdicao($this, $d, 'final', 2, [
        'unit_price' => '120,0000', 'unit_price_inc_tax' => '120,0000',
        'sub_unit_id' => $caixa->id, 'product_unit_id' => $d['p']->unitId, 'base_unit_multiplier' => 12,
    ]))->assertSessionHasNoErrors();
    qavSalvou();

    expect(DB::table('transactions')->where('id', $d['id'])->value('status'))->toBe('final');
    expect((float) DB::table('transaction_sell_lines')->where('id', $d['linha'])->value('quantity'))->toBe(24.0);
    expect(qavSaldo($this, $d['p']))->toBe(76.0);
});

it('UC-IMPV-12 · importar 2 caixas a 120,00 grava venda de 240,00 e baixa 24 unidades', function () {
    request()->setLaravelSession(app('session.store'));
    $p = qavProduto($this, 100)['p'];
    $caixa = qavCaixa($this, $p);
    $linha = [
        'invoice_no' => 'QAVIMP-'.uniqid(), 'customer_name' => 'Cliente QAV', 'customer_phone_number' => '48900000000', 'customer_email' => null,
        'date' => now()->toDateTimeString(), 'product' => null, 'sku' => (string) DB::table('variations')->where('id', $p->variations[0]['variation_id'])->value('sub_sku'),
        'quantity' => 2, 'unit_price' => 120, 'item_tax' => null, 'item_discount' => null, 'item_description' => null, 'order_total' => null,
        'unit' => $caixa->nome, 'types_of_service' => null, 'group_by' => 'A',
    ];

    app(ImportSalesService::class)->importar(['A' => [$linha]], $this->biz, (int) $this->user->id, $this->loc);

    $venda = DB::table('transactions')->where('business_id', $this->biz)->where('invoice_no', $linha['invoice_no'])->first();
    expect((float) $venda->final_total)->toBe(240.0);
    expect((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)->sum(DB::raw('quantity * unit_price_inc_tax')))->toBe(240.0);
    expect(qavSaldo($this, $p))->toBe(76.0);
});

// ───────────────────────────── alçada de preço, total e desconto ─────────────────────────────

it('UC-VALC-01 · total menor que a soma dos itens é recusado', function () {
    $p = qavProduto($this, 10)['p'];

    $this->post('/pos', qavNovaVenda($this, $p, 20.0, 1.0)); // 3 × 20 = 60

    expect(DB::table('transaction_sell_lines')->where('product_id', $p->productId)->exists())->toBeFalse();
    expect((string) data_get(session('status'), 'msg'))->toContain('60,00');
    expect(qavSaldo($this, $p))->toBe(10.0);

    $this->post('/pos', qavNovaVenda($this, $p, 20.0, 60.0));
    expect((float) DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
        ->where('l.product_id', $p->productId)->value('t.final_total'))->toBe(60.0);
    expect(qavSaldo($this, $p))->toBe(7.0);
});

it('UC-VALC-02 · desconto acima do limite do vendedor é recusado; dentro dele, passa', function () {
    $this->user->forceFill(['max_sales_discount_percent' => 10])->save();
    $p = qavProduto($this, 10)['p'];

    $this->post('/pos', qavNovaVenda($this, $p, 20.0, 30.0, ['discount_type' => 'percentage', 'discount_amount' => 50]));
    expect(DB::table('transaction_sell_lines')->where('product_id', $p->productId)->exists())->toBeFalse();
    expect((string) data_get(session('status'), 'msg'))->toContain('limite de 10%');

    $this->post('/pos', qavNovaVenda($this, $p, 20.0, 54.0, ['discount_type' => 'percentage', 'discount_amount' => 10]));
    expect(DB::table('transaction_sell_lines')->where('product_id', $p->productId)->exists())->toBeTrue();
});

it('UC-VALC-06 · quantidade zero ou negativa não vira venda nem mexe no estoque', function (float|string $qtd) {
    $p = qavProduto($this, 10)['p'];
    $venda = qavNovaVenda($this, $p, 20.0, 0.0, ['payment' => []]);
    $venda['products'][0]['quantity'] = $qtd;

    $this->post('/pos', $venda);
    expect((string) data_get(session('status'), 'msg'))->toContain('maior que zero');
    expect(DB::table('transaction_sell_lines')->where('product_id', $p->productId)->exists())->toBeFalse();
    expect(qavSaldo($this, $p))->toBe(10.0);
})->with(['negativa' => [-2], 'zero' => [0], 'em branco' => ['']]);

it('UC-VALC-06 · a edição também recusa, e o preço zero (brinde) continua valendo', function () {
    $p = qavProduto($this, 10)['p'];
    $this->post('/pos', qavNovaVenda($this, $p, 0.0, 0.0, ['payment' => []]));
    $linha = DB::table('transaction_sell_lines')->where('product_id', $p->productId)->first();
    expect($linha)->not->toBeNull((string) data_get(session('status'), 'msg'))->and(qavSaldo($this, $p))->toBe(7.0);

    $this->put("/pos/{$linha->transaction_id}", ['transaction_date' => now()->format('d/m/Y H:i'), 'contact_id' => $this->contato, 'location_id' => $this->loc, 'status' => 'final',
        'discount_type' => 'percentage', 'discount_amount' => '0,0000', 'tax_rate_id' => null, 'shipping_charges' => '0,0000', 'calcular_total_no_servidor' => 1,
        'products' => [['transaction_sell_lines_id' => $linha->id, 'product_id' => $p->productId, 'variation_id' => $linha->variation_id, 'quantity' => '-3,0000', 'unit_price' => '20,0000',
            'unit_price_inc_tax' => '20,0000', 'item_tax' => '0,0000', 'tax_id' => null, 'line_discount_type' => 'fixed', 'line_discount_amount' => '0,0000']]]);
    expect((string) data_get(session('status'), 'msg'))->toContain('maior que zero')->and(qavSaldo($this, $p))->toBe(7.0);
    expect((float) DB::table('transactions')->where('id', $linha->transaction_id)->value('final_total'))->toBe(0.0);
});

it('UC-VALC-07 · desconto maior que o valor da venda é recusado; igual ao valor passa', function (string $tipo, float $demais, float $cabe) {
    $p = qavProduto($this, 10)['p']; // 3 × 20 = 60
    $this->post('/pos', qavNovaVenda($this, $p, 20.0, 0.0, ['payment' => [], 'discount_type' => $tipo, 'discount_amount' => $demais]));
    expect((string) data_get(session('status'), 'msg'))->toContain('maior que o valor da venda');
    expect(DB::table('transaction_sell_lines')->where('product_id', $p->productId)->exists())->toBeFalse();

    $this->post('/pos', qavNovaVenda($this, $p, 20.0, 0.0, ['payment' => [], 'discount_type' => $tipo, 'discount_amount' => $cabe]));
    expect(DB::table('transaction_sell_lines')->where('product_id', $p->productId)->exists())->toBeTrue((string) data_get(session('status'), 'msg'));
})->with(['150%' => ['percentage', 150, 100], 'R$ 61' => ['fixed', 61, 60]]);

it('UC-VALC-06 · orçamento com quantidade zero é salvo, e não vira venda: nem pelo botão, nem pela edição', function () {
    $p = qavProduto($this, 10)['p'];
    $orcamento = qavNovaVenda($this, $p, 20.0, 0.0, ['payment' => [], 'status' => 'quotation']);
    $orcamento['products'][0]['quantity'] = 0;
    $this->post('/pos', $orcamento);
    $linha = DB::table('transaction_sell_lines')->where('product_id', $p->productId)->first();
    expect($linha)->not->toBeNull((string) data_get(session('status'), 'msg'));
    $situacao = fn () => DB::table('transactions')->where('id', $linha->transaction_id)->value('status');
    expect($situacao())->toBe('draft');

    $this->get("/sells/convert-to-draft/{$linha->transaction_id}");
    expect((string) data_get(session('status'), 'msg'))->toContain('maior que zero')->and($situacao())->toBe('draft');

    $v = ['id' => (int) $linha->transaction_id, 'linha' => (int) $linha->id, 'p' => $p, 'qtd' => 0, 'preco' => 20];
    $this->put("/pos/{$v['id']}", qavEdicao($this, $v, 'final'));
    expect((string) data_get(session('status'), 'msg'))->toContain('maior que zero')->and($situacao())->toBe('draft');

    // Com a quantidade certa, o mesmo orçamento vira venda pelo botão.
    $this->put("/pos/{$v['id']}", qavEdicao($this, $v, 'quotation', 2));
    qavSalvou();
    $this->get("/sells/convert-to-draft/{$linha->transaction_id}");
    expect($situacao())->toBe('final')->and(qavSaldo($this, $p))->toBe(8.0);
});

it('UC-VALC-07 · orçamento antigo com desconto maior que o valor não vira venda pelo botão', function (array $gravado, string $situacao) {
    $v = qavVenda($this, 1, 50, 'draft');
    DB::table('transactions')->where('id', $v['id'])->update($gravado);
    $this->get("/sells/convert-to-draft/{$v['id']}");
    expect(DB::table('transactions')->where('id', $v['id'])->value('status'))->toBe($situacao);
    if ($situacao === 'draft') {
        expect((string) data_get(session('status'), 'msg'))->toContain('maior que o valor dele');
    }
})->with([
    'total negativo' => [['discount_type' => 'fixed', 'discount_amount' => 80, 'final_total' => -30], 'draft'],
    'total travado em zero' => [['discount_type' => 'fixed', 'discount_amount' => 80, 'final_total' => 0], 'draft'],
    'acima de 100%' => [['discount_type' => 'percentage', 'discount_amount' => 120, 'final_total' => 0], 'draft'],
    'brinde: desconto do valor inteiro' => [['discount_type' => 'fixed', 'discount_amount' => 50, 'final_total' => 0], 'final'],
    'o desconto cabe com o frete e a embalagem' => [['discount_type' => 'fixed', 'discount_amount' => 64, 'shipping_charges' => 10, 'packing_charge' => 10, 'packing_charge_type' => 'percent', 'final_total' => 1], 'final'],
]);

it('UC-VALC-07 · no PDV o adicional conta no valor: 20 de pizza e 15 de borda com 30 de desconto grava 5', function (float $desconto, ?float $total) {
    \App\CashRegister::create(['business_id' => $this->biz, 'location_id' => $this->loc, 'user_id' => $this->user->id, 'status' => 'open']);
    $pizza = qavProduto($this, 10)['p'];
    $borda = qavProduto($this, 10)['p'];
    DB::table('products')->where('id', $borda->productId)->update(['type' => 'modifier', 'enable_stock' => 0]);
    $pdv = qavNovaVenda($this, $pizza, 20.0, max(0, 35 - $desconto), ['discount_amount' => $desconto]);
    unset($pdv['is_direct_sale']);
    $pdv['products'][0] = ['quantity' => 1, 'modifier' => [(int) $borda->variations[0]['variation_id']], 'modifier_price' => [15], 'modifier_quantity' => [1], 'modifier_set_id' => [$borda->productId]] + $pdv['products'][0];

    $r = $this->post('/pos', $pdv);
    $gravado = DB::table('transactions as t')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')->where('l.product_id', $pizza->productId)->value('t.final_total');
    expect($gravado === null ? null : (float) $gravado)->toBe($total, $r->getContent());
})->with(['30 cabe em 35' => [30, 5.0], '36 não cabe' => [36, null]]);

it('UC-VALC-07 · o frete e as despesas contam no valor: desconto de 60 em 50 de item e 20 de frete vale 10', function () {
    // Venda nova.
    $p = qavProduto($this, 10)['p'];
    $nova = fn (float $frete, float $despesa) => qavNovaVenda($this, $p, 20.0, 60 + $frete + $despesa - 75, ['payment' => [], 'discount_amount' => 75, 'shipping_charges' => $frete,
        'additional_expense_key_1' => 'Montagem', 'additional_expense_value_1' => $despesa]);
    $this->post('/pos', $nova(8, 6));
    expect((string) data_get(session('status'), 'msg'))->toContain('maior que o valor da venda (R$ 74,00)');
    $this->post('/pos', $nova(10, 6));
    expect((float) DB::table('transactions as t')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')->where('l.product_id', $p->productId)->value('t.final_total'))->toBe(1.0);

    // Venda antiga, salva de novo sem mexer no desconto nem no frete.
    $v = qavVenda($this, 1, 50);
    DB::table('transactions')->where('id', $v['id'])->update(['discount_amount' => 60, 'shipping_charges' => 20, 'final_total' => 10]);
    $this->put("/pos/{$v['id']}", qavEdicao($this, $v, 'final', null, [], ['discount_amount' => '60,0000', 'shipping_charges' => '20,0000']));
    qavSalvou();
    expect((float) DB::table('transactions')->where('id', $v['id'])->value('final_total'))->toBe(10.0);
});

it('UC-VALC-07 · desconto igual ao total que a tela mostra passa, com medida quebrada somada linha por linha', function () {
    $recusa = fn (array $itens, float $desconto) => app(\App\Services\Sells\AlcadaDaVenda::class)->recusa($this->user, $this->biz, ['origem_tela' => 'venda-v3', 'status' => 'final', 'discount_type' => 'fixed',
        'discount_amount' => $desconto, 'products' => array_map(fn (array $i) => ['quantity' => $i[0], 'unit_price' => $i[1], 'unit_price_inc_tax' => $i[1], 'line_discount_amount' => 0], $itens)]);
    // 1,7301 × 50,15 = 86,764515 e 3 × 1,0605 × 7,10 = 22,58865: na tela, 86,76 + 22,59. Três de 0,3335 × 10,15 = 3,385025, na tela 3,39.
    $naTela = fn (array $itens) => array_sum(array_map(fn (array $i) => ceil($i[0] * $i[1] * 100) / 100, $itens));
    foreach ([[[1.7301, 50.15], [3.1815, 7.10]], array_fill(0, 3, [0.3335, 10.15])] as $itens) {
        expect($recusa($itens, $naTela($itens)))->toBeNull()->and($recusa($itens, $naTela($itens) + 0.10))->toContain('maior que o valor da venda');
    }
});

it('UC-VALC-08 · desconto do item maior que o preço dele é recusado, também para quem tem limite', function () {
    $this->user->forceFill(['max_sales_discount_percent' => 10])->save();
    $p = qavProduto($this, 10)['p'];
    $com = function (float $desconto) use ($p): array {
        $v = qavNovaVenda($this, $p, 20.0, max(0, 60 - $desconto), ['payment' => []]);
        $v['products'][0] = ['discount' => $desconto, 'line_discount_amount' => $desconto] + $v['products'][0]; // como a tela manda: R$ da linha inteira

        return $v;
    };
    $this->post('/pos', $com(61));
    expect((string) data_get(session('status'), 'msg'))->toContain('maior que o preço dele');
    expect(DB::table('transaction_sell_lines')->where('product_id', $p->productId)->exists())->toBeFalse();

    // 25,00 numa linha de 60,00 cabe, embora passe do preço de uma peça só.
    $this->post('/pos', $com(25));
    expect(DB::table('transaction_sell_lines')->where('product_id', $p->productId)->exists())->toBeTrue((string) data_get(session('status'), 'msg'));
});

it('UC-SCAIXA-31 · venda em dinheiro com o caixa fechado vale, e avisa só quem costuma abrir caixa', function () {
    $p = qavProduto($this, 20)['p'];
    $vende = function (string $forma) use ($p): array {
        $this->post('/pos', qavNovaVenda($this, $p, 20.0, 60.0, ['payment' => [['amount' => 60, 'method' => $forma, 'paid_on' => now()->format('d/m/Y H:i')]]]));

        return (array) session('status');
    };
    expect($vende('cash'))->toMatchArray(['success' => 1])->not->toHaveKey('aviso'); // nunca abriu caixa: nada muda

    $caixa = \App\CashRegister::create(['business_id' => $this->biz, 'location_id' => $this->loc, 'user_id' => $this->user->id, 'status' => 'close', 'closed_at' => now()]);
    $s = $vende('cash');
    expect($s['success'])->toBe(1)->and($s['aviso'] ?? null)->toBeTrue()->and($s['msg'])->toContain('não entrou em nenhum caixa');
    expect($vende('card'))->not->toHaveKey('aviso');

    $caixa->update(['status' => 'open', 'closed_at' => null]);
    expect(DB::table('transaction_sell_lines')->where('product_id', $p->productId)->count())->toBe(3);

    // Com caixa por loja e o caixa aberto em outra: o aviso não diz que ele está fechado.
    app(App\Services\Loja\RegrasDaLoja::class)->definir($this->biz, 'caixa_por_loja', true);
    $outra = (array) DB::table('business_locations')->where('id', $this->loc)->first();
    unset($outra['id']);
    $caixa->update(['location_id' => DB::table('business_locations')->insertGetId(['name' => 'Loja Norte', 'location_id' => 'QAV-N'] + $outra)]);
    $s = $vende('cash');
    expect($s['success'])->toBe(1)->and($s['msg'])->toContain('Seu caixa aberto é de outra loja')->not->toContain('fechado');
});

it('UC-SCAIXA-32 · venda em dinheiro com o caixa aberto desde ontem avisa, uma vez por dia', function () {
    $p = qavProduto($this, 20)['p'];
    $vende = function (string $forma) use ($p): string {
        $this->post('/pos', qavNovaVenda($this, $p, 20.0, 60.0, ['payment' => [['amount' => 60, 'method' => $forma, 'paid_on' => now()->format('d/m/Y H:i')]]]));
        expect((int) data_get(session('status'), 'success'))->toBe(1);

        return (string) data_get(session('status'), 'msg');
    };
    $this->travelTo(now()->startOfDay()->addHours(10));
    $caixa = \App\CashRegister::create(['business_id' => $this->biz, 'location_id' => $this->loc, 'user_id' => $this->user->id, 'status' => 'open']);
    $abriu = function (\Carbon\CarbonInterface $quando) use ($caixa): void {
        \Illuminate\Support\Facades\Cache::flush();
        DB::table('cash_registers')->where('id', $caixa->id)->update(['created_at' => $quando]);
    };
    expect($vende('cash'))->not->toContain('aberto desde'); // aberto hoje
    $abriu(now()->subHours(11));
    expect($vende('cash'))->not->toContain('aberto desde'); // atravessou a meia-noite trabalhando
    $abriu(now()->subDay());
    expect($vende('card'))->not->toContain('aberto desde');
    expect($vende('cash'))->toContain('Seu caixa está aberto desde '.now()->subDay()->format('d/m'));
    expect($vende('cash'))->not->toContain('aberto desde'); // já avisado hoje
});

it('UC-SIDX-49 · a lista diz quem edita e quem exclui cada venda, igual ao que o servidor aceita', function () {
    $v = qavVenda($this, 1, 50);
    $meu = qavVenda($this, 1, 50, 'draft');
    $linha = function (array $permissoes, int $id): array {
        qavSessao($this, $u = $this->usuarioComPermissoes(array_merge(['direct_sell.view', 'access_all_locations', 'draft.view_all', 'list_drafts'], $permissoes), Business::find($this->biz)));
        $r = collect($this->getJson('/sells-list-json?per_page=100')->assertOk()->json('data'))->firstWhere('id', $id);

        return [$r['pode_editar'], $r['pode_excluir']];
    };
    expect($linha([], $v['id']))->toBe([false, false])
        ->and($linha(['direct_sell.update'], $v['id']))->toBe([true, false])
        ->and($linha(['direct_sell.delete'], $v['id']))->toBe([false, true])
        ->and($linha(['sell.delete'], $v['id']))->toBe([false, true])
        // Apagar rascunho não é apagar venda.
        ->and($linha(['draft.delete'], $v['id']))->toBe([false, false]);
    $this->deleteJson("/sells/{$v['id']}", [], ['X-Requested-With' => 'XMLHttpRequest'])->assertForbidden();
    expect(DB::table('transactions')->where('id', $v['id'])->exists())->toBeTrue();
});

it('UC-VALC-05 · desconto em % já dado vale para o mesmo tanto de itens; o orçamento que cresce passa pelo limite', function (bool $regraDaLoja) {
    app(App\Services\Loja\RegrasDaLoja::class)->definir($this->biz, 'desconto_do_item_no_limite', $regraDaLoja);
    $p = qavProduto($this, 500)['p'];
    // Quem não tem limite dá 30% em 3 × 20,00 = 60,00 − 18,00 = 42,00.
    $this->post('/pos', qavNovaVenda($this, $p, 20.0, 42.0, ['status' => 'draft', 'discount_type' => 'percentage', 'discount_amount' => 30]));
    $linha = DB::table('transaction_sell_lines')->where('product_id', $p->productId)->first();
    expect($linha)->not->toBeNull();
    $total = fn (): float => (float) DB::table('transactions')->where('id', $linha->transaction_id)->value('final_total');
    expect($total())->toBe(42.0);

    $this->user->forceFill(['max_sales_discount_percent' => 5])->save();
    $pt = fn (float $n): string => number_format($n, 4, ',', '');
    $salva = function (float $qtd, float $desconto, float $novo = 0) use ($p, $linha, $pt): string {
        $item = fn (float $q) => ['product_id' => $p->productId, 'variation_id' => $linha->variation_id, 'quantity' => $pt($q), 'unit_price' => $pt(20), 'unit_price_inc_tax' => $pt(20),
            'item_tax' => $pt(0), 'tax_id' => null, 'line_discount_type' => 'fixed', 'line_discount_amount' => $pt(0), 'imei_number' => ''];
        $this->put("/pos/{$linha->transaction_id}", ['transaction_date' => now()->format('d/m/Y H:i'), 'contact_id' => $this->contato, 'location_id' => $this->loc, 'status' => 'draft',
            'discount_type' => 'percentage', 'discount_amount' => $pt($desconto), 'tax_rate_id' => null, 'shipping_charges' => $pt(0), 'calcular_total_no_servidor' => 1,
            'products' => [['transaction_sell_lines_id' => $linha->id] + $item($qtd), ...($novo > 0 ? [$item($novo)] : [])]]);

        return (string) data_get(session('status'), 'msg');
    };

    expect($salva(300, 30))->toContain('limite de 5%')->and($total())->toBe(42.0);  // de 3 para 300 peças
    expect($salva(3, 30, 1))->toContain('limite de 5%')->and($total())->toBe(42.0); // item novo
    $salva(3, 30);
    expect($total())->toBe(42.0)->and((int) data_get(session('status'), 'success'))->toBe(1); // sem mexer, grava
    $salva(2, 30);
    expect($total())->toBe(28.0); // peça a menos, grava: 40,00 − 12,00
    $salva(300, 5);
    expect($total())->toBe(5700.0); // dentro do limite, cresce à vontade: 6.000,00 − 300,00
})->with(['sem a regra da loja' => [false], 'com a regra da loja' => [true]]);

it('UC-VALC-05 · desconto em reais já dado não vale para menos peças: 300,00 dados em 300 não ficam em 16', function (string $status, bool $regraDaLoja) {
    app(App\Services\Loja\RegrasDaLoja::class)->definir($this->biz, 'desconto_do_item_no_limite', $regraDaLoja);
    $this->user->forceFill(['max_sales_discount_percent' => 5])->save();
    $p = qavProduto($this, 1000)['p'];
    // 300 × 20,00 = 6.000,00 − 300,00 = 5.700,00: 5%, no limite de quem vende.
    $this->post('/pos', ['products' => [['quantity' => '300,0000'] + qavNovaVenda($this, $p, 20.0, 0)['products'][0]]]
        + qavNovaVenda($this, $p, 20.0, 5700.0, ['status' => $status, 'is_credit_sale' => 1, 'discount_type' => 'fixed', 'discount_amount' => 300]));
    $linha = DB::table('transaction_sell_lines')->where('product_id', $p->productId)->first();
    expect($linha)->not->toBeNull((string) data_get(session('status'), 'msg'));
    $total = fn (): float => (float) DB::table('transactions')->where('id', $linha->transaction_id)->value('final_total');
    expect($total())->toBe(5700.0);

    $pt = fn (float $n): string => number_format($n, 4, ',', '');
    $salva = function (float $qtd, float $desconto) use ($p, $linha, $pt, $status): string {
        $this->put("/pos/{$linha->transaction_id}", ['transaction_date' => now()->format('d/m/Y H:i'), 'contact_id' => $this->contato, 'location_id' => $this->loc, 'status' => $status, 'is_credit_sale' => 1,
            'discount_type' => 'fixed', 'discount_amount' => $pt($desconto), 'tax_rate_id' => null, 'shipping_charges' => $pt(0), 'calcular_total_no_servidor' => 1,
            'products' => [['transaction_sell_lines_id' => $linha->id, 'product_id' => $p->productId, 'variation_id' => $linha->variation_id, 'quantity' => $pt($qtd), 'unit_price' => $pt(20), 'unit_price_inc_tax' => $pt(20),
                'item_tax' => $pt(0), 'tax_id' => null, 'line_discount_type' => 'fixed', 'line_discount_amount' => $pt(0), 'imei_number' => '']]]);

        return (string) data_get(session('status'), 'msg');
    };

    expect($salva(16, 300))->toContain('limite de 5%')->and($total())->toBe(5700.0); // pagaria 20,00 no lugar de 320,00
    $salva(300, 300);
    expect((int) data_get(session('status'), 'success'))->toBe(1)->and($total())->toBe(5700.0); // sem mexer, grava
    $salva(400, 300);
    expect($total())->toBe(7700.0); // peça a mais com o mesmo desconto, grava
    $salva(16, 16);
    expect($total())->toBe(304.0); // dentro do limite, grava: 320,00 − 16,00

    $this->user->forceFill(['max_sales_discount_percent' => null])->save(); // quem não tem limite segue livre
    $salva(10, 16);
    expect($total())->toBe(184.0);
})->with(['orçamento' => ['draft'], 'venda' => ['final']])->with(['sem a regra da loja' => [false], 'com a regra da loja' => [true]]);

it('UC-VALC-03 · com a trava ligada, vendedor sem permissão não vende abaixo do preço de tabela', function () {
    config(['sells.alcada_preco_no_servidor' => true]);
    $p = qavProduto($this, 10)['p']; // preço de tabela da fixture: 20,00
    foreach (['edit_product_price_from_sale_screen', 'edit_product_price_from_pos_screen'] as $perm) {
        Permission::findOrCreate($perm, 'web');
        expect($this->user->can($perm))->toBeFalse();
    }

    $this->post('/pos', qavNovaVenda($this, $p, 1.0, 3.0));
    expect(DB::table('transaction_sell_lines')->where('product_id', $p->productId)->exists())->toBeFalse();
    expect(qavSaldo($this, $p))->toBe(10.0);

    $this->user->givePermissionTo('edit_product_price_from_sale_screen');
    $this->post('/pos', qavNovaVenda($this, $p, 15.0, 45.0));
    expect((float) DB::table('transaction_sell_lines')->where('product_id', $p->productId)->value('unit_price_inc_tax'))->toBe(15.0);
});

it('UC-VALC-04 · com a trava desligada a venda passa e fica registrado que seria recusada', function () {
    config(['sells.alcada_preco_no_servidor' => false]);
    $p = qavProduto($this, 10)['p'];
    Log::spy();

    expect(app(AlcadaDaVenda::class)->recusa($this->user, $this->biz, qavNovaVenda($this, $p, 1.0, 3.0)))->toBeNull();

    Log::shouldHaveReceived('info')->withArgs(fn ($m) => $m === 'venda.alcada.seria_recusada')->once();
});

// ───────────────────────────── API ─────────────────────────────

it('UC-VAPI-01 · pela API valem as permissões da tela', function () {
    $v = qavVenda($this, 3, 20);
    $token = TokenPassport::emitir($this->usuarioComPermissoes([]));
    session()->flush();

    foreach ([['DELETE', "/connector/api/sell/{$v['id']}"], ['PUT', "/connector/api/sell/{$v['id']}"], ['POST', '/connector/api/sell'], ['POST', '/connector/api/sell-return']] as [$metodo, $uri]) {
        TokenPassport::json($this, $token, $metodo, $uri)->assertForbidden();
    }
    expect(DB::table('transactions')->where('id', $v['id'])->exists())->toBeTrue();
});

it('UC-VAPI-02 · pela API valem as travas da venda com nota', function () {
    $v = qavVenda($this, 3, 20);
    qavNota($this->biz, $v['id'], 60);
    $token = TokenPassport::emitir($this->user);
    session()->flush();

    TokenPassport::json($this, $token, 'DELETE', "/connector/api/sell/{$v['id']}")->assertJsonMissing(['success' => true]);
    TokenPassport::json($this, $token, 'PUT', "/connector/api/sell/{$v['id']}", ['products' => [['sell_line_id' => $v['linha'], 'quantity' => 1, 'unit_price' => 20]]]);

    expect(DB::table('transactions')->where('id', $v['id'])->exists())->toBeTrue();
    expect((float) DB::table('transaction_sell_lines')->where('id', $v['linha'])->value('quantity'))->toBe(3.0);
    expect(qavSaldo($this, $v['p']))->toBe(7.0);
});

it('venda final lançada pela API fica gravada e baixa o estoque', function () {
    $p = qavProduto($this, 10)['p'];
    $token = TokenPassport::emitir($this->user);
    session()->flush();

    TokenPassport::json($this, $token, 'POST', '/connector/api/sell', ['sells' => [[
        'location_id' => $this->loc, 'contact_id' => $this->contato, 'status' => 'final',
        'products' => [['product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'], 'quantity' => 3, 'unit_price' => 20]],
        'payments' => [['amount' => 60, 'method' => 'cash']],
    ]]])->assertOk();

    $venda = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
        ->where('l.product_id', $p->productId)->first(['t.final_total', 't.payment_status', 't.status']);
    expect([(float) $venda->final_total, $venda->payment_status, $venda->status])->toBe([60.0, 'paid', 'final']);
    expect(qavSaldo($this, $p))->toBe(7.0);
});

it('UC-VALC-09 · desconto em % com três casas grava o que a tela mostrou, com anexo ou sem', function (mixed $enviado) {
    // 3 peças de 71,30 = 213,90. Quem quer fechar em 203,01 digita 5,093%.
    $p = qavProduto($this, 10)['p'];
    $this->post('/pos', qavNovaVenda($this, $p, 71.3, 203.01, ['discount_type' => 'percentage', 'discount_amount' => $enviado]));
    qavSalvou();
    $venda = DB::table('transactions as t')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')->where('l.product_id', $p->productId)
        ->first(['t.discount_type', 't.discount_amount', 't.final_total', 't.status']);
    expect($venda->status)->toBe('final')->and($venda->discount_type)->toBe('percentage')
        ->and((float) $venda->discount_amount)->toBe(5.093)->and((float) $venda->final_total)->toBe(203.01);
})->with(['número, sem anexo' => 5.093, 'texto do formulário' => '5.093', 'com a casa a mais que a tela manda agora' => '5.0930', 'vírgula da tela antiga' => '5,093']);

it('UC-VALC-09 · o desconto em % de um item com três casas também grava o que a tela mostrou', function (mixed $enviado) {
    $p = qavProduto($this, 10)['p'];
    $nova = qavNovaVenda($this, $p, 71.3, 203.01); // 213,90 menos 5,093%
    $nova['products'][0] = ['discount' => $enviado, 'line_discount_type' => 'percentage', 'line_discount_amount' => $enviado] + $nova['products'][0];
    $this->post('/pos', $nova);
    qavSalvou();
    $venda = DB::table('transactions as t')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')->where('l.product_id', $p->productId)
        ->first(['t.id', 't.final_total', 'l.id as linha', 'l.line_discount_amount', 'l.unit_price']);
    expect((float) $venda->line_discount_amount)->toBe(5.093)->and((float) $venda->final_total)->toBe(203.01)
        ->and((float) $venda->unit_price)->toEqualWithDelta(67.6687, 0.0001);

    // Editada: a mesma digitação num item de outra venda.
    $v = qavVenda($this, 3, 71.3);
    $this->put("/pos/{$v['id']}", qavEdicao($this, $v, 'final', null, ['line_discount_type' => 'percentage', 'line_discount_amount' => $enviado, 'unit_price_inc_tax' => '67,6687']));
    qavSalvou();
    expect((float) DB::table('transaction_sell_lines')->where('id', $v['linha'])->value('line_discount_amount'))->toBe(5.093)
        ->and(round((float) DB::table('transactions')->where('id', $v['id'])->value('final_total'), 2))->toBe(203.01);
})->with(['número, sem anexo' => 5.093, 'texto do formulário' => '5.093', 'com a casa a mais que a tela manda agora' => '5.0930', 'vírgula' => '5,093']);

it('UC-SEDIT-57 · corrigir a venda com desconto no item grava o total que a tela mostra', function (array $linha, float $gravado, array $muda, float $total, array $venda = []) {
    $v = qavVenda($this, 3, 100); // a venda nova e a da gráfica gravam o preço final cheio, com o desconto ao lado
    DB::table('transaction_sell_lines')->where('id', $v['linha'])->update($linha);
    DB::table('transactions')->where('id', $v['id'])->update(['final_total' => $gravado] + $venda);
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');
    $naLinha = ($muda['linha'] ?? []) + ['line_discount_type' => $linha['line_discount_type'], 'line_discount_amount' => $pt($linha['line_discount_amount']), 'unit_price_inc_tax' => $pt($linha['unit_price_inc_tax'] ?? 100)];
    $this->put("/pos/{$v['id']}", qavEdicao($this, $v, 'final', $muda['qtd'] ?? null, $naLinha, [
        'discount_type' => $venda['discount_type'] ?? 'fixed', 'discount_amount' => $pt($venda['discount_amount'] ?? 0), 'shipping_charges' => $pt($venda['shipping_charges'] ?? 0)]));
    qavSalvou();
    expect((float) DB::table('transactions')->where('id', $v['id'])->value('final_total'))->toEqualWithDelta($total, 0.005);
})->with(function () {
    $dez = ['line_discount_type' => 'percentage', 'line_discount_amount' => 10];
    $reais = ['line_discount_type' => 'fixed', 'line_discount_amount' => 10];
    $vira = fn (string $desconto, string $final, string $tipo = 'percentage') => ['linha' => ['line_discount_type' => $tipo, 'line_discount_amount' => $desconto, 'unit_price_inc_tax' => $final]];

    return [
        'sem mexer' => [$dez, 270, [], 270],
        'três viram duas' => [$dez, 270, ['qtd' => 2], 180],
        'três viram quatro' => [$dez, 270, ['qtd' => 4], 360],
        'sem o desconto' => [$dez, 270, $vira('0,0000', '100,0000'), 300],
        '10% vira 20%' => [$dez, 270, $vira('20,0000', '80,0000'), 240],
        '10% vira 20%, na gráfica, que manda o preço cheio' => [$dez, 270, $vira('20,0000', '100,0000'), 240],
        'com 10% na venda também' => [$dez, 243, ['qtd' => 2], 162, ['discount_type' => 'percentage', 'discount_amount' => 10]],
        'com frete' => [$dez, 290, ['qtd' => 2], 200, ['shipping_charges' => 20]],
        'R$ 10 na linha inteira, como a venda nova' => [$reais, 290, ['qtd' => 2], 190],
        'R$ 10 por peça, como a gráfica' => [$reais, 270, ['qtd' => 2], 180],
        'R$ 10 por peça vira R$ 20' => [$reais, 270, $vira('20,0000', '80,0000', 'fixed'), 240],
        '5,093% que ficou como 5093' => [['line_discount_type' => 'percentage', 'line_discount_amount' => 5093], 284.72, ['qtd' => 2], 189.81],
        'preço já com o desconto, como o PDV antigo' => [['unit_price_inc_tax' => 90] + $dez, 270, ['qtd' => 2], 180],
        'vinda de fora, com o total sem o desconto' => [$dez, 300, ['qtd' => 2], 200],
    ];
});

it('UC-SEDIT-57 · tirar da venda o item com desconto tira só o que ele custou', function () {
    $v = qavVenda($this, 3, 100);
    $outro = qavProduto($this, 5, 1);
    $fica = (int) DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $v['id'], 'product_id' => $outro['p']->productId, 'variation_id' => $outro['p']->variations[0]['variation_id'],
        'quantity' => 1, 'quantity_returned' => 0, 'unit_price_before_discount' => 50, 'unit_price' => 50, 'unit_price_inc_tax' => 50, 'item_tax' => 0, 'line_discount_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transaction_sell_lines')->where('id', $v['linha'])->update(['line_discount_type' => 'percentage', 'line_discount_amount' => 10]);
    DB::table('transactions')->where('id', $v['id'])->update(['final_total' => 320]);
    $this->put("/pos/{$v['id']}", qavEdicao($this, ['id' => $v['id'], 'linha' => $fica, 'p' => $outro['p'], 'preco' => 50, 'qtd' => 1], 'final'));
    qavSalvou();
    expect((float) DB::table('transactions')->where('id', $v['id'])->value('final_total'))->toBe(50.0);
});

it('UC-SEDIT-57 · com vários itens, cada um leva o próprio desconto, e mexer em um não muda os outros', function (array $muda, float $total) {
    // 3 × 100,00 com 10% (270,00) + 2 × 50,00 com R$ 10,00 na linha (90,00) + 1 × 40,00 sem desconto = 400,00; 10% na venda: 360,00.
    $v = qavVenda($this, 3, 100);
    $nova = function (float $qtd, float $preco, float $desconto) use ($v): array {
        $prod = qavProduto($this, 9, $qtd);
        $linha = (int) DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $v['id'], 'product_id' => $prod['p']->productId, 'variation_id' => $prod['p']->variations[0]['variation_id'],
            'quantity' => $qtd, 'quantity_returned' => 0, 'unit_price_before_discount' => $preco, 'unit_price' => $preco - $desconto, 'unit_price_inc_tax' => $preco, 'item_tax' => 0,
            'line_discount_type' => 'fixed', 'line_discount_amount' => $desconto, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => $linha, 'purchase_line_id' => $prod['lote'], 'quantity' => $qtd, 'qty_returned' => 0, 'created_at' => now(), 'updated_at' => now()]);

        return ['id' => $v['id'], 'linha' => $linha, 'p' => $prod['p'], 'preco' => $preco, 'qtd' => $qtd, 'desconto' => $desconto];
    };
    [$dois, $tres] = [$nova(2, 50, 10), $nova(1, 40, 0)];
    DB::table('transaction_sell_lines')->where('id', $v['linha'])->update(['line_discount_type' => 'percentage', 'line_discount_amount' => 10]);
    DB::table('transactions')->where('id', $v['id'])->update(['discount_type' => 'percentage', 'discount_amount' => 10, 'final_total' => 360]);

    $pt = fn ($n) => number_format((float) $n, 4, ',', '');
    $envio = qavEdicao($this, $v, 'final', $muda['qtd1'] ?? null, ($muda['linha1'] ?? []) + ['line_discount_type' => 'percentage', 'line_discount_amount' => '10,0000'], ['discount_type' => 'percentage', 'discount_amount' => $pt($muda['geral'] ?? 10)]);
    $envio['products'][] = qavEdicao($this, $dois, 'final', $muda['qtd2'] ?? null, ['line_discount_amount' => '10,0000'])['products'][0];
    $envio['products'][] = qavEdicao($this, $tres, 'final', $muda['qtd3'] ?? null)['products'][0];
    $this->put("/pos/{$v['id']}", $envio);
    qavSalvou();
    expect((float) DB::table('transactions')->where('id', $v['id'])->value('final_total'))->toEqualWithDelta($total, 0.005);
})->with([
    'sem mexer' => [[], 360],
    'o primeiro cai para dois' => [['qtd1' => 2], 279],
    'o segundo sobe para três, com os R$ 10 na linha' => [['qtd2' => 3], 405],
    'só o item sem desconto muda' => [['qtd3' => 2], 396],
    'só o desconto do primeiro muda, para 20%' => [['linha1' => ['line_discount_amount' => '20,0000', 'unit_price_inc_tax' => '80,0000']], 333],
    'só o desconto da venda muda, para 5%' => [['geral' => 5], 380],
]);

it('UC-SEDIT-58 · pela tela antiga e pela integração, abrir e salvar sem mexer não muda o total, e mudar grava o certo', function (string $por, array $linha, float $gravado, float $total, array $muda = [], array $venda = []) {
    $v = qavVenda($this, 3, 100);
    $liquido = 100 - $linha['line_discount_amount']; // preço 100: em % ou em R$ a conta é a mesma. É o que o servidor grava em unit_price, ao pé da letra
    DB::table('transaction_sell_lines')->where('id', $v['linha'])->update(['unit_price' => $liquido] + $linha);
    DB::table('transactions')->where('id', $v['id'])->update(['final_total' => $gravado] + $venda);
    $qtd = $muda['qtd'] ?? 3;
    $desconto = $muda['desconto'] ?? $linha['line_discount_amount'];
    if ($por === 'integração') {
        $token = TokenPassport::emitir($this->user);
        session()->flush();
        $item = ['sell_line_id' => $v['linha']] + (isset($muda['qtd']) ? ['quantity' => $qtd] : []) + (isset($muda['desconto']) ? ['discount_amount' => $desconto] : []);
        TokenPassport::json($this, $token, 'PUT', "/connector/api/sell/{$v['id']}", ['products' => [$item]])->assertOk();
    } else {
        // A tela antiga soma quantidade × preço final que ela mesma calcula, e manda esse total.
        $final = $muda['final'] ?? 100 - $desconto;
        $soma = $qtd * $final * (1 - ($venda['discount_amount'] ?? 0) / 100);
        $pt = fn ($n) => number_format((float) $n, 2, ',', '');
        $this->put("/pos/{$v['id']}", array_diff_key(qavEdicao($this, $v, 'final', $qtd, ['line_discount_type' => $linha['line_discount_type'], 'line_discount_amount' => $pt($desconto), 'unit_price_inc_tax' => $pt($final)],
            ['final_total' => $pt($soma), 'discount_type' => $venda['discount_type'] ?? 'fixed', 'discount_amount' => $pt($venda['discount_amount'] ?? 0)]), ['calcular_total_no_servidor' => 1]));
        qavSalvou();
    }
    expect((float) DB::table('transactions')->where('id', $v['id'])->value('final_total'))->toEqualWithDelta($total, 0.005);
})->with(['tela antiga', 'integração'])->with(function () {
    $reais = ['line_discount_type' => 'fixed', 'line_discount_amount' => 10];
    $dez = ['line_discount_type' => 'percentage', 'line_discount_amount' => 10];
    $mil = ['line_discount_type' => 'percentage', 'line_discount_amount' => 5093];

    return [
        'R$ 10 na linha, sem mexer' => [$reais, 290, 290],
        'R$ 10 na linha, duas' => [$reais, 290, 190, ['qtd' => 2]],
        'R$ 10 na linha, quatro' => [$reais, 290, 390, ['qtd' => 4]],
        'R$ 10 na linha vira R$ 20 por peça' => [$reais, 290, 240, ['desconto' => 20]],
        'R$ 10 por peça, sem mexer' => [$reais, 270, 270],
        'R$ 10 por peça, duas' => [$reais, 270, 180, ['qtd' => 2]],
        '10%, sem mexer' => [$dez, 270, 270],
        '10%, duas' => [$dez, 270, 180, ['qtd' => 2]],
        '10% vira 20%' => [$dez, 270, 240, ['desconto' => 20]],
        '10%, com o preço cheio na tela' => [$dez, 270, 270, ['final' => 100]],
        '5093% que é 5,093%, sem mexer' => [$mil, 284.72, 284.72],
        '5093% que é 5,093%, duas' => [$mil, 284.72, 189.81, ['qtd' => 2]],
        'vinda de fora, total sem o desconto' => [$dez, 300, 300],
        'R$ 10 na linha e 10% na venda' => [$reais, 261, 261, [], ['discount_type' => 'percentage', 'discount_amount' => 10]],
        'R$ 10 na linha e 10% na venda, duas' => [$reais, 261, 171, ['qtd' => 2], ['discount_type' => 'percentage', 'discount_amount' => 10]],
    ];
});

it('UC-SEDIT-58 · a tela que manda o preço cheio e o total já descontado segue valendo o total dela', function (float $mandado) {
    $v = qavVenda($this, 3, 100);
    DB::table('transaction_sell_lines')->where('id', $v['linha'])->update(['line_discount_type' => 'percentage', 'line_discount_amount' => 10]);
    DB::table('transactions')->where('id', $v['id'])->update(['final_total' => 270]);
    $this->put("/pos/{$v['id']}", array_diff_key(qavEdicao($this, $v, 'final', null, ['line_discount_type' => 'percentage', 'line_discount_amount' => '10,0000'], ['final_total' => $mandado]), ['calcular_total_no_servidor' => 1]));
    qavSalvou();
    expect((float) DB::table('transactions')->where('id', $v['id'])->value('final_total'))->toBe(270.0);
})->with(['já descontado' => 270, 'ao pé da letra' => 300]);

it('UC-VALC-09 · a venda antiga que ficou com 5093% é editada e guarda o mesmo total', function () {
    $v = qavVenda($this, 3, 71.3);
    DB::table('transactions')->where('id', $v['id'])->update(['discount_type' => 'percentage', 'discount_amount' => 5093, 'final_total' => 203.01]);
    $edicao = qavEdicao($this, $v, 'final', null, [], ['discount_type' => 'percentage', 'discount_amount' => '5093,0000', 'additional_notes' => 'só a observação']);
    $this->put("/pos/{$v['id']}", $edicao);
    qavSalvou();
    $depois = DB::table('transactions')->where('id', $v['id'])->first();
    expect((float) $depois->final_total)->toBe(203.01)->and($depois->additional_notes)->toBe('só a observação')->and($depois->status)->toBe('final');
});

it('UC-SEDIT-55 · corrigir a venda gravada com desconto maior que o valor grava o total certo', function (array $gravado, array $mudanca, float $total) {
    $v = qavVenda($this, 3, 71.3, $gravado['status'] ?? 'draft'); // 213,90
    DB::table('transactions')->where('id', $v['id'])->update($gravado);
    if (isset($mudanca['linha'])) {
        DB::table('transaction_sell_lines')->where('id', $v['linha'])->update($mudanca['linha']);
    }
    $frete = ['shipping_charges' => number_format((float) ($gravado['shipping_charges'] ?? 0), 4, ',', '')];
    $this->put("/pos/{$v['id']}", qavEdicao($this, $v, $gravado['status'] ?? 'quotation', $mudanca['qtd'] ?? null, $mudanca['naLinha'] ?? [], ['discount_type' => $mudanca['tipo'], 'discount_amount' => $mudanca['valor']] + ($mudanca['extra'] ?? []) + $frete));
    qavSalvou();
    expect((float) DB::table('transactions')->where('id', $v['id'])->value('final_total'))->toEqualWithDelta($total, 0.005); // 4 casas no banco
})->with(function () {
    $reais = ['discount_type' => 'fixed', 'discount_amount' => 500, 'final_total' => 0];
    $mil = ['discount_type' => 'percentage', 'discount_amount' => 5093, 'final_total' => 203.01];
    $itemAParte = ['linha' => ['line_discount_type' => 'fixed', 'line_discount_amount' => 13.9], 'naLinha' => ['line_discount_amount' => '13,9000']];

    return [
        'R$ 500 vira R$ 10' => [$reais, ['tipo' => 'fixed', 'valor' => '10,0000'], 203.9],
        'R$ 500 vira 10%' => [$reais, ['tipo' => 'percentage', 'valor' => '10,0000'], 192.51],
        'R$ 500 vira R$ 10, com frete, embalagem e montagem' => [['shipping_charges' => 20, 'packing_charge' => 5, 'packing_charge_type' => 'fixed', 'additional_expense_value_1' => 7] + $reais, ['tipo' => 'fixed', 'valor' => '10,0000'], 235.9],
        'R$ 500 segue, e agora cabe em dez peças' => [$reais, ['tipo' => 'fixed', 'valor' => '500,0000', 'qtd' => 10], 213.0],
        'R$ 500 segue sem caber em quatro peças' => [$reais, ['tipo' => 'fixed', 'valor' => '500,0000', 'qtd' => 4], 0.0],
        'total negativo, R$ 500 vira R$ 10' => [['final_total' => -286.1] + $reais, ['tipo' => 'fixed', 'valor' => '10,0000'], 203.9],
        'total negativo, salvo sem mexer' => [['final_total' => -286.1] + $reais, ['tipo' => 'fixed', 'valor' => '500,0000'], -286.1],
        '120% vira 10%' => [['discount_type' => 'percentage', 'discount_amount' => 120, 'final_total' => 0], ['tipo' => 'percentage', 'valor' => '10,0000'], 192.51],
        '5093% vira 5,093%' => [$mil, ['tipo' => 'percentage', 'valor' => '5,0930'], 203.01],
        '5093% vira 5,093% na venda já feita' => [['status' => 'final'] + $mil, ['tipo' => 'percentage', 'valor' => '5,0930'], 203.01],
        '5093% vira 10%' => [$mil, ['tipo' => 'percentage', 'valor' => '10,0000'], 192.51],
        '5093% segue, com duas peças' => [['status' => 'final'] + $mil, ['tipo' => 'percentage', 'valor' => '5093,0000', 'qtd' => 2], 135.34],
        '5093% com R$ 13,90 no item, vira zero' => [['final_total' => 189.81] + $mil, ['tipo' => 'fixed', 'valor' => '0,0000'] + $itemAParte, 200.0],
        '5093% com R$ 13,90 no item, vira 5,093%' => [['final_total' => 189.81] + $mil, ['tipo' => 'percentage', 'valor' => '5,0930'] + $itemAParte, 189.81],
        'desconto que cabe: a conta de sempre' => [['discount_type' => 'fixed', 'discount_amount' => 50, 'final_total' => 163.9], ['tipo' => 'fixed', 'valor' => '10,0000'], 203.9],
    ];
});

it('UC-SEDIT-55 · pela integração, a mesma conta', function (array $gravado, array $pedido, float $total) {
    $v = qavVenda($this, 3, 71.3);
    DB::table('transactions')->where('id', $v['id'])->update($gravado);
    $token = TokenPassport::emitir($this->user);
    session()->flush();
    $r = TokenPassport::json($this, $token, 'PUT', "/connector/api/sell/{$v['id']}", $pedido);
    expect((float) DB::table('transactions')->where('id', $v['id'])->value('final_total'))->toEqualWithDelta($total, 0.006, $r->getContent());
})->with([
    'R$ 500 vira R$ 10' => [['discount_type' => 'fixed', 'discount_amount' => 500, 'final_total' => 0], ['discount_type' => 'fixed', 'discount_amount' => 10], 203.9],
    '5093% vira 5,093%' => [['discount_type' => 'percentage', 'discount_amount' => 5093, 'final_total' => 203.01], ['discount_type' => 'percentage', 'discount_amount' => 5.093], 203.01],
    '5093%, só a observação' => [['discount_type' => 'percentage', 'discount_amount' => 5093, 'final_total' => 203.01], ['sale_note' => 'x'], 203.01],
    '5093% segue, com frete' => [['discount_type' => 'percentage', 'discount_amount' => 5093, 'final_total' => 203.01], ['shipping_charges' => 20], 223.01],
]);

it('UC-SEDIT-55 · edição que não manda o desconto não grava a venda sem ele', function () {
    $v = qavVenda($this, 3, 71.3);
    DB::table('transactions')->where('id', $v['id'])->update(['discount_amount' => 13.9, 'final_total' => 200]);
    $edicao = qavEdicao($this, $v, 'final', null, [], ['additional_notes' => 'x']);
    unset($edicao['discount_amount']);
    $this->put("/pos/{$v['id']}", $edicao);
    // Recusada por inteiro, como sempre foi: nada é gravado. Antes, respondia que salvou, com desconto zero e 213,90.
    expect(data_get(session('status'), 'success'))->toBe(0);
});

it('UC-VALC-07 · desconto de 100% é brinde e passa; em %, só acima de 100 não existe', function () {
    $p = qavProduto($this, 10)['p'];
    $this->post('/pos', qavNovaVenda($this, $p, 79.9, 0.0, ['discount_type' => 'percentage', 'discount_amount' => 100, 'payment' => []]));
    qavSalvou();
    expect((float) DB::table('transactions as t')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')->where('l.product_id', $p->productId)->value('t.final_total'))->toBe(0.0);
});

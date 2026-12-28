<?php

// Cobre UC-SCAIXA-16 a UC-SCAIXA-20 (resources/js/Pages/Sells/Caixa/Index.casos.md) e UC-FCX-08
// (resources/js/Pages/Financeiro/Caixa/Index.casos.md).

declare(strict_types=1);

use App\Business;
use App\CashRegister;
use App\TransactionPayment;
use App\User;
use App\Utils\CashRegisterUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Financeiro\Services\TituloAutoService;
use Tests\Support\EstoqueFixture;

/**
 * O turno do caixa conta a venda da tela, o troco e o reembolso (regra do Wagner, 2026-12-24).
 *
 * Empresa 98, vizinha 99 (ADR 0358). Tudo pelas rotas que as telas chamam: POST /pos com `is_direct_sale = 1` (é o que
 * `Sells/Create` manda, no balcão também), PUT /pos/{id}, /payments/{id} e o reembolso da devolução.
 *
 * CONTA À MÃO: peça a 80,00 · abertura do turno 100,00 em dinheiro.
 */
uses(DatabaseTransactions::class);

function tdcComo(object $t, User $user): void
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

function tdcAbrir(object $t): int
{
    $t->post('/cash-register', ['amount' => '100,00', 'location_id' => $t->loc])->assertRedirect();

    return (int) DB::table('cash_registers')->where('business_id', $t->biz)->where('user_id', auth()->id())->where('status', 'open')->value('id');
}

/** POST /pos como a tela da venda manda. `$pagamentos` = [forma, valor] na ordem. */
function tdcVender(object $t, int $qtd, array $pagamentos, array $extra = []): int
{
    $total = $qtd * 80;
    $antes = (int) DB::table('transactions')->max('id');
    $t->post('/pos', array_merge([
        'location_id' => $t->loc, 'contact_id' => $t->cliente, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final',
        'invoice_scheme_id' => null, 'invoice_no' => '', 'pay_term_number' => '', 'pay_term_type' => 'days', 'tax_rate_id' => null,
        'products' => [[
            'product_id' => $t->peca->productId, 'variation_id' => (int) $t->peca->variations[0]['variation_id'], 'quantity' => $qtd,
            'unit_price' => 80, 'unit_price_inc_tax' => 80, 'item_tax' => 0, 'tax_id' => null, 'line_discount_type' => 'fixed',
            'line_discount_amount' => 0, 'enable_stock' => 1, 'product_type' => 'single', 'imei_number' => '',
        ]],
        'payment' => array_map(fn ($p) => ['method' => $p[0], 'amount' => $p[1], 'paid_on' => '', 'account_id' => null, 'note' => ''], $pagamentos),
        'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => 0, 'is_direct_sale' => 1,
        'is_recurring' => 0, 'commission_agent' => null, 'sale_note' => '', 'staff_note' => '', 'shipping_details' => '', 'shipping_address' => '',
        'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '', 'final_total' => $total,
    ], $extra));
    $id = (int) DB::table('transactions')->where('business_id', $t->biz)->where('type', 'sell')->where('id', '>', $antes)->value('id');
    expect($id)->toBeGreaterThan(0, 'a venda não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));

    return $id;
}

/** @return array{dinheiro: float, cartao: float, vendas: float, devolucoes: float} o que a tela Caixa mostra no turno */
function tdcTurno(int $registro): array
{
    $d = app(CashRegisterUtil::class)->getRegisterDetails($registro);

    return [
        'dinheiro' => round((float) $d->cash_in_hand + (float) $d->total_cash - (float) $d->total_cash_refund - (float) $d->total_cash_expense, 2),
        'cartao' => round((float) $d->total_card - (float) $d->total_card_refund, 2),
        'vendas' => round((float) $d->total_sale, 2),
        'devolucoes' => round((float) $d->total_refund, 2),
    ];
}

function tdcFechar(object $t, string $contado): void
{
    $t->post('/cash-register/close-register', ['user_id' => auth()->id(), 'closing_amount' => $contado, 'total_card_slips' => 0, 'total_cheques' => 0])
        ->assertRedirect();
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
    $this->loc = EstoqueFixture::locationId($this->biz, '-TDC');
    $this->papel = [
        'sell.create', 'sell.view', 'sell.update', 'sell.payments', 'edit_sell_payment', 'delete_sell_payment', 'direct_sell.access', 'direct_sell.view',
        'direct_sell.update', 'access_sell_return', 'view_cash_register', 'close_cash_register', 'access_all_locations',
    ];
    $this->caixa = $this->usuarioComPermissoes($this->papel, $empresa);
    $this->cliente = (int) DB::table('contacts')->insertGetId([
        'business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente Fictícia TDC', 'mobile' => '48900000000', 'contact_id' => 'TDC-'.uniqid(),
        'created_by' => $this->caixa->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->peca = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($this->peca, 0, $this->loc, 50);
    $compra = (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->biz, 'type' => 'purchase', 'status' => 'received', 'location_id' => $this->loc, 'payment_status' => 'paid',
        'transaction_date' => now()->subDays(3), 'total_before_tax' => 0, 'final_total' => 0, 'created_by' => $this->caixa->id,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compra, 'product_id' => $this->peca->productId, 'variation_id' => $this->peca->variations[0]['variation_id'], 'quantity' => 50,
        'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0, 'purchase_price' => 40, 'purchase_price_inc_tax' => 40, 'item_tax' => 0,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    tdcComo($this, $this->caixa);
});

it('UC-SCAIXA-16 [V0] a venda da tela entra no turno de quem vendeu, por forma de pagamento', function () {
    $turno = tdcAbrir($this);
    tdcVender($this, 2, [['cash', 100], ['card', 60]]);
    tdcVender($this, 1, [['cash', 80]]);
    expect(tdcTurno($turno))->toBe(['dinheiro' => 280.0, 'cartao' => 60.0, 'vendas' => 240.0, 'devolucoes' => 0.0]);

    // A prazo não passa pela gaveta; orçamento também não.
    tdcVender($this, 1, [['cash', 0]], ['pay_term_number' => 30]);
    tdcVender($this, 1, [['cash', 80]], ['status' => 'quotation']);
    // Lançar hoje a venda da semana passada não põe dinheiro na gaveta de hoje.
    tdcVender($this, 1, [['cash', 80]], ['transaction_date' => now()->subDays(7)->format('d/m/Y H:i')]);
    expect(tdcTurno($turno)['vendas'])->toBe(240.0);
});

it('UC-SCAIXA-17 [T0] sem turno aberto a venda grava igual e não entra no turno de ninguém', function () {
    $colega = $this->usuarioComPermissoes($this->papel, Business::findOrFail($this->biz));
    tdcComo($this, $colega);
    $doColega = tdcAbrir($this);
    // Turno aberto da mesma pessoa na empresa vizinha: nunca recebe venda desta.
    $vizinha = $this->seededSupportClientTenant();
    $daVizinha = (int) CashRegister::create(['business_id' => $vizinha->id, 'user_id' => $this->caixa->id, 'status' => 'open'])->id;

    tdcComo($this, $this->caixa);
    $venda = tdcVender($this, 1, [['cash', 80]]);

    expect(DB::table('transactions')->where('id', $venda)->value('payment_status'))->toBe('paid');
    expect(DB::table('cash_register_transactions')->where('transaction_id', $venda)->exists())->toBeFalse();
    expect(DB::table('cash_register_transactions')->where('cash_register_id', $daVizinha)->exists())->toBeFalse();
    expect(DB::table('cash_register_transactions')->where('cash_register_id', $doColega)->where('transaction_type', 'sell')->exists())->toBeFalse();
});

it('UC-SCAIXA-18 [V0] o troco sai do dinheiro recebido: fica na venda e no turno só o que ela custou', function () {
    $turno = tdcAbrir($this);
    $venda = tdcVender($this, 1, [['cash', 100]]);
    expect(DB::table('transaction_payments')->where('transaction_id', $venda)->get(['method', 'amount', 'note'])->map(fn ($p) => [$p->method, (float) $p->amount, $p->note])->all())
        ->toBe([['cash', 80.0, 'Recebido 100,00, troco 20,00']]);
    expect(tdcTurno($turno)['dinheiro'])->toBe(180.0);

    // Parte no cartão: 50 no cartão + 50 em dinheiro numa venda de 80 = troco de 20 no dinheiro.
    $mista = tdcVender($this, 1, [['card', 50], ['cash', 50]]);
    expect(DB::table('transaction_payments')->where('transaction_id', $mista)->pluck('amount', 'method')->map(fn ($v) => (float) $v)->all())
        ->toBe(['card' => 50.0, 'cash' => 30.0]);
    expect(tdcTurno($turno))->toBe(['dinheiro' => 210.0, 'cartao' => 50.0, 'vendas' => 160.0, 'devolucoes' => 0.0]);

    // Cartão a mais não vira troco: ninguém tira dinheiro que não entrou.
    $cartao = tdcVender($this, 1, [['card', 90]]);
    expect((float) DB::table('transaction_payments')->where('transaction_id', $cartao)->value('amount'))->toBe(90.0);
});

it('UC-SCAIXA-19 [V0] o reembolso em dinheiro sai do turno de quem pagou; cancelar a devolução devolve', function () {
    DB::table('business_locations')->where('id', $this->loc)->update(['default_payment_accounts' => json_encode(['cash' => ['is_enabled' => 1, 'account' => null]])]);
    $venda = tdcVender($this, 2, [['cash', 160]]); // vendida sem turno: a gaveta de hoje não tem esse dinheiro
    $turno = tdcAbrir($this);
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('id');
    $oc = $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", ['itens' => [['sell_line_id' => $linha, 'quantidade' => 1, 'motivo' => 'desistencia']]])
        ->assertOk()->json('ocorrencia');
    expect(tdcTurno($turno)['dinheiro'])->toBe(100.0);

    $this->postJson("/vendas/devolucoes/{$oc['id']}/reembolso", ['valor' => 80, 'metodo' => 'cash', 'data' => now()->toDateString()])->assertOk();
    expect(tdcTurno($turno))->toBe(['dinheiro' => 20.0, 'cartao' => 0.0, 'vendas' => -80.0, 'devolucoes' => 80.0]);

    // Pagamento da devolução apagado: o dinheiro volta para a gaveta.
    $pagamento = TransactionPayment::where('business_id', $this->biz)->where('payment_for', $this->cliente)->orderByDesc('id')->firstOrFail();
    TransactionPayment::deletePayment($pagamento);
    expect(tdcTurno($turno))->toBe(['dinheiro' => 100.0, 'cartao' => 0.0, 'vendas' => 0.0, 'devolucoes' => 0.0]);
});

it('UC-SCAIXA-20 [V0] pagamento trocado ou removido acerta o turno, e o turno fechado não muda', function () {
    $turno = tdcAbrir($this);
    $venda = tdcVender($this, 1, [['cash', 80]]);
    $pagamento = (int) DB::table('transaction_payments')->where('transaction_id', $venda)->value('id');

    // Era cartão, foi lançado em dinheiro.
    $this->put("/payments/{$pagamento}", ['amount' => '80,00', 'method' => 'card', 'paid_on' => now()->format('d/m/Y H:i'), 'note' => ''])->assertRedirect();
    expect(DB::table('transaction_payments')->where('id', $pagamento)->value('method'))->toBe('card');
    expect(tdcTurno($turno))->toMatchArray(['dinheiro' => 100.0, 'cartao' => 80.0]);

    tdcFechar($this, '100,00');
    $fechado = tdcTurno($turno);
    $novo = tdcAbrir($this);
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/payments/{$pagamento}")->assertOk();
    $this->flushHeaders();

    expect(DB::table('transaction_payments')->where('id', $pagamento)->exists())->toBeFalse();
    expect(tdcTurno($turno))->toBe($fechado); // o de ontem fica como foi fechado
    expect(tdcTurno($novo))->toMatchArray(['dinheiro' => 100.0, 'cartao' => -80.0]);
});

it('UC-FCX-08 [V0] o título do caixa fechado leva só o que o Financeiro ainda não tem', function () {
    $conta = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Caixa TDC', 'account_number' => 'CX-TDC-'.uniqid(),
        'created_by' => $this->caixa->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fin_contas_bancarias')->insert(['business_id' => $this->biz, 'account_id' => $conta, 'tipo_conta' => 'caixa', 'banco_codigo' => '000',
        'beneficiario_documento' => '00000000000000', 'beneficiario_razao_social' => 'Loja Fictícia TDC', 'created_at' => now(), 'updated_at' => now()]);
    $turno = tdcAbrir($this);
    tdcVender($this, 1, [['cash', 80]]);              // paga na hora: sem conta própria, entra
    $parcial = tdcVender($this, 1, [['cash', 30]]);   // virou conta a receber e já tem a baixa dos 30
    expect(DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $parcial)->where('status', '<>', 'cancelado')->exists())->toBeTrue();
    expect(tdcTurno($turno)['dinheiro'])->toBe(210.0);
    tdcFechar($this, '210,00');

    $titulo = app(TituloAutoService::class)->sincronizarDeCashRegister(CashRegister::findOrFail($turno));
    expect((float) $titulo?->valor_total)->toBe(80.0); // sem os 100,00 da abertura e sem os 30,00 já baixados
});

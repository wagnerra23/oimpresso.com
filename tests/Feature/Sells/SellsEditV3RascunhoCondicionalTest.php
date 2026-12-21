<?php

// @covers-us US-SELL-081

declare(strict_types=1);
// Cobre UC-V440, UC-V441 e UC-V442 (resources/js/Pages/Sells/CreateV3.casos.md) — o rascunho (a "condicional")
// reaberto na V3: desconto em R$ por item, pagamento lançado ao transformar em venda, e o link do rascunho.

use App\Services\Sells\BaseEdicaoVendaV3;
use App\Transaction;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Rascunho reaberto na V3 e transformado em venda com o pagamento (a "condicional" da loja de roupa).
 *
 * Âncora: o suporte de 2026-12-21 — a loja não conseguia, no rascunho, editar o desconto, transformar em venda
 * e lançar o pagamento depois que `/sells/{id}/edit` passou a abrir o Sells/Edit (sem bloco de pagamento).
 *
 * Caminho sob teste, o de produção: POST /pos (rascunho) e PUT /pos/{id} com `origem_tela=venda_v3`, o payload
 * que a V3 monta (montarPayloadEdicaoVenda): base do BaseEdicaoVendaV3 + linhas em texto pt-BR + `payment`.
 *
 * Valor (REGRA MESTRE), conta à mão — o mesmo número do tests/js/desconto-linha-reais-dominio.test.ts:
 *   Camisa 3 × 50,00 com 5,00 por unidade (em reais) = 3 × 45,00 = 135,00
 *   Calça  2 × 80,00 com 10%                 = 2 × 72,00 = 144,00
 *   Desconto da venda de 9,00 (em reais) = 279,00 − 9,00 = 270,00
 *
 * ⛔ Tenant fictício 98 (ADR 0358). Nunca biz=4 nem biz=1.
 * Não roda local (proibicoes.md): lane `Pest (Sells · MySQL)` (sells-pest.yml).
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente (sqlite :memory: ou DB vazio) — roda na lane MySQL.');
    }

    $this->bizId = EstoqueFixture::businessId();
    expect($this->bizId)->toBe(98); // tenant fictício; nunca 4 nem 1
    $this->locationId = EstoqueFixture::locationId($this->bizId);
    $this->contactId = (int) DB::table('contacts')->where('business_id', $this->bizId)->orderBy('id')->value('id');
    $this->user = User::where('business_id', $this->bizId)->orderBy('id')->first();
    if (! $this->user || $this->contactId === 0) {
        $this->markTestSkipped('Sem user ou contato no business semeado.');
    }
    $this->actingAs($this->user);

    $business = \App\Business::findOrFail($this->bizId);
    $business->date_format = 'd/m/Y';
    $business->time_format = 24;
    $currency = DB::table('currencies')
        ->where('id', DB::table('business')->where('id', $this->bizId)->value('currency_id'))->first();
    session([
        'user.business_id' => $this->bizId,
        'user.id' => $this->user->id,
        'business' => $business,
        'currency' => [
            'id' => (int) ($currency->id ?? 1), 'code' => (string) ($currency->code ?? 'BRL'),
            'symbol' => (string) ($currency->symbol ?? 'R$'),
            'thousand_separator' => (string) ($currency->thousand_separator ?? '.'),
            'decimal_separator' => (string) ($currency->decimal_separator ?? ','),
        ],
    ]);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    // `sell.payments`: sem ela a V3 esconde o pagamento (registrarPagamento) e o update da venda direta não grava
    // pagamento (SellPosController@update, a mesma regra do Blade) — a venda ficaria `due` com o pagamento na tela.
    foreach (['sell.create', 'sell.update', 'direct_sell.access', 'direct_sell.update', 'access_all_locations', 'sell.payments'] as $nome) {
        Permission::findOrCreate($nome, 'web');
        $this->user->givePermissionTo($nome);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    // Cliente padrão da empresa (getWalkInCustomer): sem ele a V3 não monta a gravação.
    if (! DB::table('contacts')->where('business_id', $this->bizId)->where('is_default', 1)->whereIn('type', ['customer', 'both'])->exists()) {
        DB::table('contacts')->where('id', $this->contactId)->update(['is_default' => 1, 'type' => 'customer']);
    }
    config(['feature-flags.forced_on' => '']);
});

/** Produto com estoque e lastro de compra (sem lastro o update recusa ao virar venda). */
function v3rcdProduto(object $test, float $estoque = 30): object
{
    $produto = EstoqueFixture::singleProduct($test->bizId);
    EstoqueFixture::setStock($produto, 0, $test->locationId, $estoque);
    $compraId = (int) DB::table('transactions')->insertGetId([
        'business_id' => $test->bizId, 'type' => 'purchase', 'status' => 'received',
        'location_id' => $test->locationId, 'payment_status' => 'paid',
        'transaction_date' => now()->subDay(), 'total_before_tax' => 0, 'final_total' => 0,
        'created_by' => $test->user->id, 'essentials_duration' => 0,
        'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
    ]);
    DB::table('purchase_lines')->insert([
        'transaction_id' => $compraId, 'product_id' => $produto->productId,
        'variation_id' => $produto->variations[0]['variation_id'], 'quantity' => $estoque,
        'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
        'purchase_price' => 0, 'purchase_price_inc_tax' => 0, 'item_tax' => 0,
        'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
    ]);

    return $produto;
}

/** Linha no formato da V3 (gravacao-dominio.ts::montarPayloadVenda); `$tipo` = 'fixed' (R$ por unidade) ou 'percentage'. */
function v3rcdLinha(object $produto, float|string $qtd, float|string $preco, float|string $desc, string $tipo): array
{
    return [
        'product_id' => $produto->productId, 'variation_id' => (int) $produto->variations[0]['variation_id'],
        'name' => 'x', 'variation' => null, 'sku' => 'x', 'quantity' => $qtd, 'unit_price' => $preco,
        'discount' => $desc, 'discount_type' => $tipo, 'imei_number' => '', 'unit_price_inc_tax' => $preco,
        'item_tax' => 0, 'tax_id' => null, 'line_discount_type' => $tipo, 'line_discount_amount' => $desc,
        'enable_stock' => 1, 'product_type' => 'single',
    ];
}

/** Rascunho (status draft, sem is_quotation): Camisa 3 × 50 − 5 por unidade · Calça 2 × 80 − 10% · venda − 9 = 270,00. */
function v3rcdRascunho(object $test): array
{
    $camisa = v3rcdProduto($test);
    $calca = v3rcdProduto($test);
    $response = $test->post('/pos', [
        'location_id' => $test->locationId, 'contact_id' => $test->contactId,
        'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'draft', 'invoice_no' => '',
        'pay_term_number' => '', 'pay_term_type' => 'days', 'sinal_minimo_pct' => null,
        'commission_agent' => null, 'price_group' => null, 'default_price_group' => null,
        'tax_rate_id' => null, 'vehicle_id' => null,
        'products' => [v3rcdLinha($camisa, 3, 50, 5, 'fixed'), v3rcdLinha($calca, 2, 80, 10, 'percentage')],
        'payment' => [['amount' => 0, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']],
        'discount_type' => 'fixed', 'discount_amount' => 9, 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00',
        'sale_note' => '', 'additional_notes' => '', 'staff_note' => '', 'is_recurring' => 0,
        'customer_secondary_address' => '', 'shipping_details' => '', 'shipping_address' => '',
        'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '',
        'is_direct_sale' => 1, 'is_save_and_print' => 0, 'final_total' => 270,
        'origem_tela' => 'venda_v3', 'producao_linhas' => [null, null],
    ]);

    $id = (int) DB::table('transaction_sell_lines')->where('product_id', $camisa->productId)->value('transaction_id');
    \PHPUnit\Framework\Assert::assertGreaterThan(0, $id, 'store() não gravou o rascunho. status='.$response->status()
        .' erros='.json_encode(session('errors')?->getBag('default')->all() ?? [], JSON_UNESCAPED_UNICODE));
    $venda = DB::table('transactions')->where('id', $id)->first();
    \PHPUnit\Framework\Assert::assertSame(['draft', 0, 98], [$venda->status, (int) $venda->is_quotation, (int) $venda->business_id]);

    return [
        'id' => $id, 'camisa' => $camisa, 'calca' => $calca,
        'linhaCamisa' => (int) DB::table('transaction_sell_lines')->where('transaction_id', $id)->where('product_id', $camisa->productId)->value('id'),
        'linhaCalca' => (int) DB::table('transaction_sell_lines')->where('transaction_id', $id)->where('product_id', $calca->productId)->value('id'),
    ];
}

/** O PUT que a V3 manda; `$pagamentos` vazio = sem receber (a prazo, `is_credit_sale`). */
function v3rcdSalvar(object $test, array $r, bool $converter, array $pagamentos)
{
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');
    $base = app(BaseEdicaoVendaV3::class)->daVenda(Transaction::findOrFail($r['id']));
    $linhas = [];
    foreach ([[$r['camisa'], 3, 50, 5, 'fixed', $r['linhaCamisa']], [$r['calca'], 2, 80, 10, 'percentage', $r['linhaCalca']]] as [$produto, $qtd, $preco, $desc, $tipo, $sellLineId]) {
        $linha = v3rcdLinha($produto, $pt($qtd), $pt($preco), $pt($desc), $tipo);
        $linha['transaction_sell_lines_id'] = $sellLineId;
        $linhas[] = $linha;
    }
    $payload = array_merge($base, [
        'contact_id' => $base['contact_id'], 'discount_type' => 'fixed', 'discount_amount' => 9,
        'shipping_charges' => 0, 'sale_note' => '', 'additional_notes' => '', 'staff_note' => '',
        'commission_agent' => null, 'price_group' => null, 'default_price_group' => null,
        'pay_term_number' => '', 'pay_term_type' => 'days', 'final_total' => 270.0, 'round_off_amount' => 0,
        'origem_tela' => 'venda_v3',
        'status' => $converter ? 'final' : $base['status'],
        'products' => $linhas,
        'producao_linhas' => [null, null],
    ], $converter ? ['invoice_no' => ''] : []);
    $recebe = $converter && $pagamentos !== [];
    if ($recebe) {
        $payload['payment'] = array_map(fn ($p) => ['amount' => $p[0], 'method' => $p[1], 'paid_on' => '', 'account_id' => null, 'note' => ''], $pagamentos);
        unset($payload['is_credit_sale']);
    } else {
        $payload['is_credit_sale'] = 1;
    }

    return $test->put("/pos/{$r['id']}", $payload);
}

function v3rcdPago(int $txId): float
{
    return round((float) DB::table('transaction_payments')->where('transaction_id', $txId)->sum('amount'), 2);
}

it('UC-V441 · o desconto em R$ por unidade grava como fixed e o rascunho reabre na V3 com o R$', function () {
    $r = v3rcdRascunho($this);

    $camisa = DB::table('transaction_sell_lines')->where('id', $r['linhaCamisa'])->first();
    $calca = DB::table('transaction_sell_lines')->where('id', $r['linhaCalca'])->first();
    expect([$camisa->line_discount_type, (float) $camisa->line_discount_amount, (float) $camisa->unit_price_before_discount, (float) $camisa->unit_price])
        ->toBe(['fixed', 5.0, 50.0, 45.0]);
    expect([$calca->line_discount_type, (float) $calca->line_discount_amount, (float) $calca->unit_price])
        ->toBe(['percentage', 10.0, 72.0]);
    // Segundo caminho: a soma das linhas gravadas − o desconto da venda bate o total (3 × 45 + 2 × 72 − 9).
    $somaLinhas = (float) $camisa->quantity * (float) $camisa->unit_price + (float) $calca->quantity * (float) $calca->unit_price;
    expect(round($somaLinhas - 9, 2))->toBe(270.0);
    expect((float) DB::table('transactions')->where('id', $r['id'])->value('final_total'))->toBe(270.0);

    $itens = collect($this->get("/sells/{$r['id']}/edit-v3")->assertOk()
        ->assertInertia(fn ($page) => $page->component('Sells/CreateV3')->where('edicao.status', 'draft'))
        ->viewData('page')['props']['cena']['itens'])->keyBy('sellLineId');
    expect([$itens[$r['linhaCamisa']]['descTipo'], $itens[$r['linhaCamisa']]['desc']])->toBe(['fixo', '5,00']);
    expect([$itens[$r['linhaCalca']]['descTipo'], $itens[$r['linhaCalca']]['desc']])->toBe(['percentual', '10']);
});

it('UC-V440 · transformar o rascunho em venda com o pagamento grava a venda paga, com o total de 270,00', function () {
    $r = v3rcdRascunho($this);

    v3rcdSalvar($this, $r, true, [[270, 'cash']])->assertRedirect();

    $venda = DB::table('transactions')->where('id', $r['id'])->first();
    expect([$venda->status, (int) $venda->is_quotation, (float) $venda->final_total, (int) $venda->business_id])->toBe(['final', 0, 270.0, 98]);
    expect($venda->payment_status)->toBe('paid');
    expect(v3rcdPago($r['id']))->toBe(270.0);
    expect(DB::table('transaction_payments')->where('transaction_id', $r['id'])->value('method'))->toBe('cash');
    // As linhas seguem as mesmas (editadas, não recriadas), com o desconto de cada uma.
    expect(DB::table('transaction_sell_lines')->where('transaction_id', $r['id'])->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all())
        ->toBe([$r['linhaCamisa'], $r['linhaCalca']]);
    expect((float) DB::table('transaction_sell_lines')->where('id', $r['linhaCamisa'])->value('unit_price'))->toBe(45.0);
});

it('UC-V440 · pagamento parcial deixa a venda parcial; sem pagamento ela vira venda a receber', function () {
    $parcial = v3rcdRascunho($this);
    v3rcdSalvar($this, $parcial, true, [[100, 'cash'], [70, 'card']])->assertRedirect();
    $venda = DB::table('transactions')->where('id', $parcial['id'])->first();
    expect([$venda->status, (float) $venda->final_total, $venda->payment_status])->toBe(['final', 270.0, 'partial']);
    expect(v3rcdPago($parcial['id']))->toBe(170.0);

    $semPagamento = v3rcdRascunho($this);
    v3rcdSalvar($this, $semPagamento, true, [])->assertRedirect();
    $venda = DB::table('transactions')->where('id', $semPagamento['id'])->first();
    expect([$venda->status, (float) $venda->final_total, $venda->payment_status])->toBe(['final', 270.0, 'due']);
    expect(v3rcdPago($semPagamento['id']))->toBe(0.0);
});

it('UC-V440 · salvar o rascunho sem transformar não grava pagamento e ele segue rascunho', function () {
    $r = v3rcdRascunho($this);

    v3rcdSalvar($this, $r, false, [[270, 'cash']])->assertRedirect();

    $venda = DB::table('transactions')->where('id', $r['id'])->first();
    expect([$venda->status, (int) $venda->is_quotation, (float) $venda->final_total])->toBe(['draft', 0, 270.0]);
    expect(DB::table('transaction_payments')->where('transaction_id', $r['id'])->count())->toBe(0);
});

it('UC-V442 · rascunho de PDV (sem venda direta) volta da V3 por redirect, não por JSON', function () {
    $r = v3rcdRascunho($this);
    DB::table('transactions')->where('id', $r['id'])->update(['is_direct_sale' => 0]);
    // O PDV exige caixa aberto; a V3 não abre caixa, então o teste deixa um aberto para o usuário.
    if (! DB::table('cash_registers')->where('business_id', $this->bizId)->where('user_id', $this->user->id)->where('status', 'open')->exists()) {
        DB::table('cash_registers')->insert([
            'business_id' => $this->bizId, 'location_id' => $this->locationId, 'user_id' => $this->user->id,
            'status' => 'open', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $resposta = v3rcdSalvar($this, $r, true, [[270, 'cash']]);

    $resposta->assertRedirect();
    expect((string) $resposta->headers->get('content-type'))->not->toContain('application/json');
    expect(DB::table('transactions')->where('id', $r['id'])->value('status'))->toBe('final');
    expect(v3rcdPago($r['id']))->toBe(270.0);
});

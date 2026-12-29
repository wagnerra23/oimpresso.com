<?php

// Cobre UC-SEDIT-42 a UC-SEDIT-48 (resources/js/Pages/Sells/Edit.casos.md).

declare(strict_types=1);

use App\Business;
use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Services\Sells\CancelamentoDaVenda;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\SuprimentosFixture;
use Tests\Support\TokenPassport;

/**
 * O número de série digitado na venda fica no item, volta na edição e, com a regra `numero_de_serie`, liga a peça.
 * Tudo pelas rotas que as telas chamam. Empresa 98, vizinha 99 (ADR 0358).
 *
 * @covers-us US-ESTOQUE-018
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    Http::fake();
    Queue::fake();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    expect($this->biz)->toBe(98);
    $this->loc = EstoqueFixture::locationId($this->biz, '-NSV');
    $this->user = $this->usuarioComPermissoes(['sell.create', 'sell.update', 'sell.delete', 'sell.view', 'direct_sell.access', 'direct_sell.view',
        'direct_sell.update', 'direct_sell.delete', 'access_all_locations'], $empresa);
    $this->contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Cliente NSV',
        'mobile' => '48900000000', 'contact_id' => 'NSV-'.uniqid(), 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->actingAs($this->user);
    $business = Business::findOrFail($this->biz);
    $business->date_format = 'd/m/Y';
    $business->time_format = 24;
    session(['user.business_id' => $this->biz, 'user.id' => $this->user->id, 'business' => $business,
        'currency' => ['id' => (int) $business->currency_id, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
    $this->p = SuprimentosFixture::produtoComSaldo($this->loc, 10);
});

function nsvRegra(bool $ligada = true): void
{
    app(RegrasDeSuprimentos::class)->definir(98, 'numero_de_serie', $ligada ? true : null);
}

/** A peça registrada em Números de série. */
function nsvPeca(EstoqueProduto $p, string $numero, int $empresa = 98): int
{
    return (int) DB::table('estoque_series')->insertGetId(['business_id' => $empresa, 'variation_id' => $p->variationId(), 'numero' => $numero,
        'created_at' => now(), 'updated_at' => now()]);
}

/** Em qual item da venda a peça está; nulo = em estoque. */
function nsvDona(int $peca): ?int
{
    $l = DB::table('estoque_series')->where('id', $peca)->value('sell_line_id');

    return $l === null ? null : (int) $l;
}

function nsvTexto(int $item): string
{
    return (string) DB::table('transaction_sell_lines')->where('id', $item)->value('sell_line_note');
}

/** Venda nova pela tela (Create.tsx). Devolve o id do item, ou 0 se foi recusada. */
function nsvVender(object $t, string $serie, int $qtd = 1): int
{
    $antes = (int) DB::table('transactions')->max('id');
    $t->post('/pos', [
        'location_id' => $t->loc, 'contact_id' => $t->contato, 'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'final',
        'invoice_scheme_id' => null, 'invoice_no' => '', 'pay_term_number' => '', 'pay_term_type' => 'days', 'tax_rate_id' => null,
        'products' => [['product_id' => $t->p->productId, 'variation_id' => $t->p->variationId(), 'quantity' => $qtd, 'unit_price' => 20,
            'unit_price_inc_tax' => 20, 'item_tax' => 0, 'tax_id' => null, 'line_discount_type' => 'fixed', 'line_discount_amount' => 0,
            'enable_stock' => 1, 'product_type' => 'single', 'imei_number' => $serie]],
        'payment' => [['amount' => 20 * $qtd, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']],
        'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00', 'is_direct_sale' => 1,
        'is_recurring' => 0, 'commission_agent' => null, 'sale_note' => '', 'staff_note' => '', 'shipping_details' => '', 'shipping_address' => '',
        'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '', 'final_total' => 20 * $qtd,
    ]);
    $venda = DB::table('transactions')->where('business_id', 98)->where('type', 'sell')->where('id', '>', $antes)->value('id');

    return (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda ?? 0)->value('id');
}

/** Venda (ou orçamento) já gravada, sem pagamento e sem série. @return array{id: int, item: int} */
function nsvGravada(object $t, float $qtd = 1, string $status = 'final'): array
{
    $venda = (int) DB::table('transactions')->insertGetId(['business_id' => 98, 'location_id' => $t->loc, 'contact_id' => $t->contato, 'type' => 'sell',
        'status' => $status, 'sub_status' => $status === 'draft' ? 'quotation' : null, 'is_quotation' => $status === 'draft' ? 1 : 0, 'is_direct_sale' => 1,
        'payment_status' => 'due', 'invoice_no' => 'NSV-'.substr(uniqid(), -8), 'transaction_date' => now()->startOfMinute(), 'discount_type' => 'fixed',
        'discount_amount' => 0, 'shipping_charges' => 0, 'total_before_tax' => $qtd * 20, 'final_total' => $qtd * 20, 'created_by' => $t->user->id,
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $item = (int) DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $venda, 'product_id' => $t->p->productId,
        'variation_id' => $t->p->variationId(), 'quantity' => $qtd, 'quantity_returned' => 0, 'unit_price_before_discount' => 20, 'unit_price' => 20,
        'unit_price_inc_tax' => 20, 'item_tax' => 0, 'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'created_at' => now(), 'updated_at' => now()]);
    if ($status === 'final') {
        $lote = (int) DB::table('purchase_lines')->where('variation_id', $t->p->variationId())->value('id');
        DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => $item, 'purchase_line_id' => $lote, 'quantity' => $qtd,
            'qty_returned' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('purchase_lines')->where('id', $lote)->increment('quantity_sold', $qtd);
        DB::table('variation_location_details')->where('variation_id', $t->p->variationId())->where('location_id', $t->loc)->decrement('qty_available', $qtd);
    }

    return ['id' => $venda, 'item' => $item];
}

/** Salva pela tela Editar venda. `$noItem` é o que a pessoa mudou no item. */
function nsvEditar(object $t, array $v, array $noItem = [], array $extra = []): int
{
    $venda = DB::table('transactions')->where('id', $v['id'])->first();
    $linha = DB::table('transaction_sell_lines')->where('id', $v['item'])->first();
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');
    $t->put("/pos/{$v['id']}", array_merge([
        'transaction_date' => (string) $venda->transaction_date, 'contact_id' => $t->contato, 'location_id' => $t->loc, 'status' => $venda->status,
        'discount_type' => 'fixed', 'discount_amount' => $pt(0), 'tax_rate_id' => null, 'shipping_charges' => $pt(0), 'calcular_total_no_servidor' => 1,
        'products' => [array_merge(['transaction_sell_lines_id' => $v['item'], 'product_id' => $t->p->productId, 'variation_id' => $t->p->variationId(),
            'quantity' => $pt($linha->quantity), 'unit_price' => $pt(20), 'unit_price_inc_tax' => $pt(20), 'item_tax' => $pt(0), 'tax_id' => null,
            'line_discount_amount' => $pt(0), 'line_discount_type' => 'fixed', 'imei_number' => (string) $linha->sell_line_note], $noItem)],
    ], $extra))->assertSessionHasNoErrors();

    return (int) data_get(session('status'), 'success', 0);
}

/** O que a pessoa manda ao trocar o texto do campo na tela nova (edicaoVenda.ts). */
function nsvDigita(string $texto): array
{
    return ['imei_number' => $texto, 'sell_line_note' => $texto];
}

it('UC-SEDIT-42 · com a regra desligada, o número digitado fica no item, volta na edição e nada é ligado nem recusado', function () {
    $peca = nsvPeca($this->p, 'A1');

    $item = nsvVender($this, 'A1');

    expect($item)->toBeGreaterThan(0, 'não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));
    expect(nsvTexto($item))->toBe('A1')->and(nsvDona($peca))->toBeNull();

    $venda = (int) DB::table('transaction_sell_lines')->where('id', $item)->value('transaction_id');
    $m = public_path('build-inertia/manifest.json');
    $linhas = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($m) ? md5_file($m) : '1',
        'X-Inertia-Partial-Component' => 'Sells/Edit', 'X-Inertia-Partial-Data' => 'form'])->get("/sells/{$venda}/edit")->assertOk()->json('props.form.sellDetails');
    expect($linhas[0]['sell_line_note'])->toBe('A1');
    $this->flushHeaders();

    // A mesma série em outra venda passa: sem a regra, ninguém confere.
    expect(nsvTexto(nsvVender($this, 'A1')))->toBe('A1')->and(nsvDona($peca))->toBeNull();
});

it('UC-SEDIT-42 · salvar sem mexer mantém o texto; a tela aberta antes do conserto não apaga nem troca a observação', function () {
    $v = nsvGravada($this);
    DB::table('transaction_sell_lines')->where('id', $v['item'])->update(['sell_line_note' => "gravar o nome\nA1"]);

    expect(nsvEditar($this, $v))->toBe(1)->and(nsvTexto($v['item']))->toBe("gravar o nome\nA1");
    // A tela antiga não mostra o que está gravado: manda vazio, ou só o número novo.
    expect(nsvEditar($this, $v, ['imei_number' => '']))->toBe(1)->and(nsvTexto($v['item']))->toBe("gravar o nome\nA1");
    foreach ([1, 2] as $_) {
        expect(nsvEditar($this, $v, ['imei_number' => 'A2']))->toBe(1)->and(nsvTexto($v['item']))->toBe("gravar o nome\nA1\nA2");
    }
    // Quem apagou, apagou.
    expect(nsvEditar($this, $v, nsvDigita('')))->toBe(1)->and(nsvTexto($v['item']))->toBe('');
});

it('UC-SEDIT-43 · com a regra ligada, a venda leva a peça, e a mesma série em outra venda é recusada sem gravar nada', function () {
    nsvRegra();
    $peca = nsvPeca($this->p, 'A1');
    $item = nsvVender($this, 'A1');
    expect($item)->toBeGreaterThan(0, 'não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));
    expect(nsvDona($peca))->toBe($item);
    $vendas = DB::table('transactions')->where('business_id', 98)->count();
    $saldo = EstoqueFixture::currentStock($this->p, 0, $this->loc);
    expect($saldo)->toBe(9.0);

    expect(nsvVender($this, 'A1'))->toBe(0);

    $numero = DB::table('transactions as t')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 't.id')->where('l.id', $item)->value('t.invoice_no');
    expect((string) data_get(session('status'), 'msg'))->toContain('A1')->toContain("já foi vendido na venda {$numero}");
    expect(DB::table('transactions')->where('business_id', 98)->count())->toBe($vendas)
        ->and(EstoqueFixture::currentStock($this->p, 0, $this->loc))->toBe($saldo)->and(nsvDona($peca))->toBe($item);
});

it('UC-SEDIT-43 · série que não está registrada só fica escrita, e a peça da empresa vizinha ou de outro produto nunca é ligada', function () {
    nsvRegra();
    $this->seededSupportClientTenant();
    $vizinha = nsvPeca($this->p, 'V1', 99);
    $outroProduto = nsvPeca(EstoqueFixture::singleProduct(98), 'V1');

    $item = nsvVender($this, 'V1');

    expect($item)->toBeGreaterThan(0)->and(nsvTexto($item))->toBe('V1');
    expect([nsvDona($vizinha), nsvDona($outroProduto)])->toBe([null, null]);

    // Presa por engano à venda desta empresa, a peça da vizinha não é tocada.
    DB::table('estoque_series')->where('id', $vizinha)->update(['sell_line_id' => $item]);
    $venda = (int) DB::table('transaction_sell_lines')->where('id', $item)->value('transaction_id');
    app(App\Services\Suprimentos\SeriesDaVenda::class)->soltar($venda);
    expect(nsvDona($vizinha))->toBe($item);
});

it('UC-SEDIT-44 · editar o item troca a peça uma vez, repetir não muda nada e o saldo não anda', function () {
    nsvRegra();
    [$a1, $a2, $a3] = [nsvPeca($this->p, 'A1'), nsvPeca($this->p, 'A2'), nsvPeca($this->p, 'A3')];
    $v = nsvGravada($this, 2);
    $saldo = EstoqueFixture::currentStock($this->p, 0, $this->loc);
    $donas = fn () => array_map(nsvDona(...), [$a1, $a2, $a3]);

    foreach ([1, 2] as $_) {
        expect(nsvEditar($this, $v, nsvDigita("A1\nA2")))->toBe(1)->and($donas())->toBe([$v['item'], $v['item'], null]);
    }
    expect(nsvEditar($this, $v, nsvDigita('A1, A3')))->toBe(1)->and($donas())->toBe([$v['item'], null, $v['item']]);
    expect(EstoqueFixture::currentStock($this->p, 0, $this->loc))->toBe($saldo);

    // Três números para duas peças; e uma peça só com dois números.
    expect(nsvEditar($this, $v, nsvDigita('A1, A2, A3')))->toBe(0)->and((string) data_get(session('status'), 'msg'))->toContain('3 números de série para 2 peça');
    expect(nsvEditar($this, $v, ['quantity' => '1,0000']))->toBe(0)->and($donas())->toBe([$v['item'], null, $v['item']]);
    expect(EstoqueFixture::currentStock($this->p, 0, $this->loc))->toBe($saldo);
    expect(nsvEditar($this, $v, ['quantity' => '1,0000'] + nsvDigita('A3')))->toBe(1)->and($donas())->toBe([null, null, $v['item']]);
    expect(EstoqueFixture::currentStock($this->p, 0, $this->loc))->toBe($saldo + 1);
});

it('UC-SEDIT-44 · peça que voltou e foi para outra venda não atrapalha salvar a primeira sem mexer', function () {
    nsvRegra();
    $peca = nsvPeca($this->p, 'A1');
    $a = nsvGravada($this);
    $b = nsvGravada($this);
    expect(nsvEditar($this, $a, nsvDigita('A1')))->toBe(1);
    DB::table('estoque_series')->where('id', $peca)->update(['sell_line_id' => null]); // "Voltou" em Números de série
    expect(nsvEditar($this, $b, nsvDigita('A1')))->toBe(1)->and(nsvDona($peca))->toBe($b['item']);

    expect(nsvEditar($this, $a))->toBe(1)->and(nsvDona($peca))->toBe($b['item']);

    // Desfazer a primeira também não tira a peça da segunda.
    app(CancelamentoDaVenda::class)->aplicar(98, $a['id'], 'cliente desistiu');
    expect(nsvDona($peca))->toBe($b['item']);
});

it('UC-SEDIT-45 · cancelar ou excluir a venda solta a peça, e ela pode ser vendida de novo', function (string $como) {
    nsvRegra();
    $peca = nsvPeca($this->p, 'A1');
    $v = nsvGravada($this);
    expect(nsvEditar($this, $v, nsvDigita('A1')))->toBe(1)->and(nsvDona($peca))->toBe($v['item']);

    $desfaz = fn () => $como === 'cancelar'
        ? app(CancelamentoDaVenda::class)->aplicar(98, $v['id'], 'cliente desistiu')
        : $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/pos/{$v['id']}");
    $desfaz();
    $this->flushHeaders();
    expect(nsvDona($peca))->toBeNull()->and(EstoqueFixture::currentStock($this->p, 0, $this->loc))->toBe(10.0);

    $b = nsvGravada($this);
    expect(nsvEditar($this, $b, nsvDigita('A1')))->toBe(1);
    $desfaz(); // de novo: a peça já é da outra venda
    expect(nsvDona($peca))->toBe($b['item'])->and(EstoqueFixture::currentStock($this->p, 0, $this->loc))->toBe(9.0);
})->with(['cancelar', 'excluir']);

it('UC-SEDIT-45 · tirar o item da venda solta a peça dele', function () {
    nsvRegra();
    $peca = nsvPeca($this->p, 'A1');
    $v = nsvGravada($this);
    expect(nsvEditar($this, $v, nsvDigita('A1')))->toBe(1)->and(nsvDona($peca))->toBe($v['item']);

    // O item sai e entra outro igual, sem série.
    expect(nsvEditar($this, $v, ['transaction_sell_lines_id' => null, 'imei_number' => '', 'enable_stock' => 1, 'product_type' => 'single']))->toBe(1);

    expect(DB::table('transaction_sell_lines')->where('id', $v['item'])->exists())->toBeFalse()->and(nsvDona($peca))->toBeNull();
});

it('UC-SEDIT-43 · o orçamento só escreve a série; ao virar venda, liga a peça, ou é recusado se ela já saiu', function () {
    nsvRegra();
    $peca = nsvPeca($this->p, 'A1');
    [$um, $dois] = [nsvGravada($this, 1, 'draft'), nsvGravada($this, 1, 'draft')];
    DB::table('transaction_sell_lines')->whereIn('id', [$um['item'], $dois['item']])->update(['sell_line_note' => 'A1']);
    expect(nsvDona($peca))->toBeNull();

    $this->get("/sells/convert-to-draft/{$um['id']}")->assertStatus(302);
    expect(DB::table('transactions')->where('id', $um['id'])->value('status'))->toBe('final')->and(nsvDona($peca))->toBe($um['item']);

    $this->get("/sells/convert-to-draft/{$dois['id']}")->assertStatus(302);
    expect((string) data_get(session('status'), 'msg'))->toContain('A1 já foi vendido');
    expect(DB::table('transactions')->where('id', $dois['id'])->value('status'))->toBe('draft')->and(nsvDona($peca))->toBe($um['item']);
});

it('UC-SEDIT-42 · o recibo mostra a série como texto, nunca como código da página, e só com a opção do modelo ligada', function () {
    $v = nsvGravada($this);
    DB::table('transaction_sell_lines')->where('id', $v['item'])->update(['sell_line_note' => "A1\n<b>x</b>"]);
    $layout = \App\InvoiceLayout::where('business_id', $this->biz)->first() ?? \App\InvoiceLayout::findOrFail(DB::table('invoice_layouts')->insertGetId(
        ['business_id' => $this->biz, 'name' => 'NSV', 'is_default' => 1, 'created_at' => now(), 'updated_at' => now()]));
    $linha = function (int $mostra) use ($layout, $v): array {
        $layout->show_sale_description = $mostra;

        return ((array) app(App\Utils\TransactionUtil::class)->getReceiptDetails($v['id'], $this->loc, $layout,
            app(App\Utils\BusinessUtil::class)->getDetails($this->biz), App\BusinessLocation::findOrFail($this->loc), 'browser'))['lines'][0];
    };

    expect($linha(1)['sell_line_note'])->toBe("A1<br />\n&lt;b&gt;x&lt;/b&gt;")
        ->and($linha(0))->not->toHaveKey('sell_line_note');
});

it('UC-SEDIT-42 · com anexo, a quebra de linha chega como CRLF e a observação não dobra; sem o campo no pedido, ela fica e a peça também', function () {
    nsvRegra();
    [$a1, $a2] = [nsvPeca($this->p, 'A1'), nsvPeca($this->p, 'A2')];
    $v = nsvGravada($this, 2);
    expect(nsvEditar($this, $v, nsvDigita("A1\nA2")))->toBe(1);

    foreach ([1, 2] as $_) {
        expect(nsvEditar($this, $v, ['imei_number' => "A1\r\nA2"]))->toBe(1)->and(nsvTexto($v['item']))->toBe("A1\nA2");
    }

    // A tela nova não manda nem `imei_number` nem `sell_line_note` do item que a pessoa não mudou.
    $venda = DB::table('transactions')->where('id', $v['id'])->first();
    $this->put("/pos/{$v['id']}", ['transaction_date' => (string) $venda->transaction_date, 'contact_id' => $this->contato, 'location_id' => $this->loc,
        'status' => 'final', 'discount_type' => 'fixed', 'discount_amount' => '0,0000', 'tax_rate_id' => null, 'shipping_charges' => '0,0000', 'calcular_total_no_servidor' => 1,
        'products' => [['transaction_sell_lines_id' => $v['item'], 'product_id' => $this->p->productId, 'variation_id' => $this->p->variationId(), 'quantity' => '2,0000',
            'unit_price' => '20,0000', 'unit_price_inc_tax' => '20,0000', 'item_tax' => '0,0000', 'tax_id' => null, 'line_discount_amount' => '0,0000', 'line_discount_type' => 'fixed']],
    ])->assertSessionHasNoErrors();
    expect((int) data_get(session('status'), 'success'))->toBe(1)->and(nsvTexto($v['item']))->toBe("A1\nA2")
        ->and([nsvDona($a1), nsvDona($a2)])->toBe([$v['item'], $v['item']]);
});

it('UC-SEDIT-43 · pela API, o orçamento que vira venda sem falar dos itens liga a peça, ou é recusado se ela já saiu', function () {
    nsvRegra();
    $peca = nsvPeca($this->p, 'A1');
    [$um, $dois] = [nsvGravada($this, 1, 'draft'), nsvGravada($this, 1, 'draft')];
    DB::table('transaction_sell_lines')->whereIn('id', [$um['item'], $dois['item']])->update(['sell_line_note' => 'A1']);
    $token = TokenPassport::emitir($this->user);
    session()->flush();
    $status = fn (array $v) => DB::table('transactions')->where('id', $v['id'])->value('status');

    TokenPassport::json($this, $token, 'PUT', "/connector/api/sell/{$um['id']}", ['status' => 'final'])->assertOk()->assertJsonPath('id', $um['id']);
    expect($status($um))->toBe('final')->and(nsvDona($peca))->toBe($um['item'])->and(EstoqueFixture::currentStock($this->p, 0, $this->loc))->toBe(9.0);

    $r = TokenPassport::json($this, $token, 'PUT', "/connector/api/sell/{$dois['id']}", ['status' => 'final'])->assertStatus(400);
    expect((string) json_encode($r->json(), JSON_UNESCAPED_UNICODE))->toContain('A1 já foi vendido');
    expect($status($dois))->toBe('draft')->and(nsvDona($peca))->toBe($um['item'])->and(EstoqueFixture::currentStock($this->p, 0, $this->loc))->toBe(9.0);

    // Venda que já era venda: mexer só na observação dela não liga de novo a peça que voltou.
    DB::table('estoque_series')->where('id', $peca)->update(['sell_line_id' => null]);
    TokenPassport::json($this, $token, 'PUT', "/connector/api/sell/{$um['id']}", ['staff_note' => 'conferida'])->assertOk();
    expect(nsvDona($peca))->toBeNull();
});

/** Trava a venda por nota autorizada ou por ser de um acerto de consignação. */
function nsvTravar(object $t, array $v, string $por): void
{
    if ($por === 'nota') {
        DB::table('nfe_emissoes')->insert(['business_id' => 98, 'transaction_id' => $v['id'], 'modelo' => '55', 'serie' => '9', 'numero' => random_int(800000, 999999),
            'status' => 'autorizada', 'valor_total' => 20, 'emitido_em' => now(), 'metadata' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);

        return;
    }
    DB::table('devolucao_ocorrencias')->insert(['business_id' => 98, 'area' => DevolucaoOcorrencia::AREA_CONSIGNACAO, 'sequencial' => random_int(800000, 999999),
        'numero' => 'AC-NSV', 'origem_transaction_id' => $v['id'], 'acumulador_transaction_id' => $v['id'], 'estado' => 'concluida', 'created_at' => now(), 'updated_at' => now()]);
}

it('UC-SEDIT-46 · na venda com nota ou de acerto, mudar o número é recusado com o motivo, e o resto segue salvando', function (string $por, string $motivo) {
    nsvRegra();
    $v = nsvGravada($this);
    DB::table('transaction_sell_lines')->where('id', $v['item'])->update(['sell_line_note' => 'A1']);
    $travada = function () use ($v) {
        $m = public_path('build-inertia/manifest.json');
        $r = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($m) ? md5_file($m) : '1', 'X-Inertia-Partial-Component' => 'Sells/Edit',
            'X-Inertia-Partial-Data' => 'serieTravada'])->get("/sells/{$v['id']}/edit")->assertOk()->json('props.serieTravada');
        $this->flushHeaders();

        return $r;
    };
    expect($travada())->toBeNull();
    nsvTravar($this, $v, $por);
    expect((string) $travada())->toContain($motivo);

    expect(nsvEditar($this, $v, nsvDigita('A2'), ['additional_notes' => 'portaria']))->toBe(0);
    expect((string) data_get(session('status'), 'msg'))->toContain('Nada foi salvo')->toContain($motivo);
    expect(nsvTexto($v['item']))->toBe('A1')->and(DB::table('transactions')->where('id', $v['id'])->value('additional_notes'))->toBeNull();

    // Sem mexer no número, a observação da venda continua salvando.
    expect(nsvEditar($this, $v, [], ['additional_notes' => 'portaria']))->toBe(1);
    expect(DB::table('transactions')->where('id', $v['id'])->value('additional_notes'))->toBe('portaria')->and(nsvTexto($v['item']))->toBe('A1');

    // Com a regra desligada também: o texto do item se perderia do mesmo jeito, com a tela dizendo "salvo".
    nsvRegra(false);
    expect((string) $travada())->toContain($motivo)->and(nsvEditar($this, $v, nsvDigita('A2'), ['additional_notes' => 'balcão']))->toBe(0);
    expect((string) data_get(session('status'), 'msg'))->toContain('Nada foi salvo');
    expect(nsvTexto($v['item']))->toBe('A1')->and(DB::table('transactions')->where('id', $v['id'])->value('additional_notes'))->toBe('portaria');
    expect(nsvEditar($this, $v, [], ['additional_notes' => 'balcão']))->toBe(1);
    expect(DB::table('transactions')->where('id', $v['id'])->value('additional_notes'))->toBe('balcão');
})->with(['nota' => ['nota', 'cancele a nota'], 'acerto' => ['acerto', 'cancele o acerto']]);

it('UC-SEDIT-47 · a cópia da venda nasce sem o número registrado, com o resto da observação; com a regra desligada, copia tudo', function () {
    nsvPeca($this->p, 'A1');
    $this->seededSupportClientTenant();
    nsvPeca($this->p, 'V9', 99);
    $v = nsvGravada($this);
    DB::table('transaction_sell_lines')->where('id', $v['item'])->update(['sell_line_note' => "gravar o nome\na1, B7\nV9"]);
    $copia = function () use ($v): string {
        $this->get("/sells/duplicate/{$v['id']}")->assertRedirect();
        $nova = (int) DB::table('transactions')->where('business_id', 98)->where('duplicated_from_id', $v['id'])->max('id');
        expect($nova)->toBeGreaterThan($v['id']);

        return nsvTexto((int) DB::table('transaction_sell_lines')->where('transaction_id', $nova)->value('id'));
    };

    expect($copia())->toBe("gravar o nome\na1, B7\nV9");
    nsvRegra();
    expect($copia())->toBe("gravar o nome\nB7\nV9")->and(nsvTexto($v['item']))->toBe("gravar o nome\na1, B7\nV9");
    DB::table('transaction_sell_lines')->where('id', $v['item'])->update(['sell_line_note' => 'A1']);
    expect($copia())->toBe('');
});

it('UC-SEDIT-48 · número que não está registrado avisa sem impedir a venda, uma vez, e só com a regra ligada', function () {
    nsvPeca($this->p, 'A1');
    $status = fn (string $k) => data_get(session('status'), $k);

    expect(nsvVender($this, 'A9'))->toBeGreaterThan(0)->and($status('aviso'))->toBeNull();

    nsvRegra();
    $item = nsvVender($this, 'A9');
    expect($item)->toBeGreaterThan(0)->and(nsvTexto($item))->toBe('A9');
    expect([$status('success'), $status('aviso')])->toBe([1, true])->and((string) $status('msg'))->toContain('A9 não está em Números de série');

    $v = nsvGravada($this, 2);
    expect(nsvEditar($this, $v, nsvDigita("A1\nA8\nembrulhar")))->toBe(1)->and($status('aviso'))->toBeTrue();
    expect((string) $status('msg'))->toContain('Atenção: A8 não está');
    // Salvar de novo sem mexer não repete o aviso, e o número certo não avisa.
    expect(nsvEditar($this, $v))->toBe(1)->and($status('aviso'))->toBeNull();
    expect(nsvEditar($this, $v, nsvDigita('A1')))->toBe(1)->and($status('aviso'))->toBeNull();
});

it('UC-SEDIT-48 · produto que não pede série e não tem peça registrada não avisa', function () {
    nsvRegra();
    expect(nsvVender($this, 'entregar dia 5'))->toBeGreaterThan(0)->and(data_get(session('status'), 'aviso'))->toBeNull();

    DB::table('products')->where('id', $this->p->productId)->update(['enable_sr_no' => 1]);
    expect(nsvVender($this, 'A9'))->toBeGreaterThan(0)->and(data_get(session('status'), 'aviso'))->toBeTrue();
});

it('UC-SEDIT-50 · a busca da venda avisa que o produto já tem peça registrada, só com a regra ligada e só na própria empresa', function () {
    // A busca só devolve produto liberado na filial.
    DB::table('product_locations')->insert(['product_id' => $this->p->productId, 'location_id' => $this->loc]);
    $nome = (string) DB::table('products')->where('id', $this->p->productId)->value('name');
    $busca = function () use ($nome): ?array {
        $linhas = json_decode((string) $this->get('/products/list?'.http_build_query(['term' => $nome, 'location_id' => $this->loc]),
            ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->getContent(), true);

        return collect($linhas)->firstWhere('variation_id', $this->p->variationId());
    };
    nsvRegra();
    expect($busca())->not->toBeNull()->not->toHaveKey('pede_serie');

    // Peça da vizinha com a mesma variação não conta.
    $this->seededSupportClientTenant();
    nsvPeca($this->p, 'V1', 99);
    expect($busca())->not->toHaveKey('pede_serie');

    nsvPeca($this->p, 'A1');
    nsvPeca($this->p, 'A2');
    expect($busca())->toMatchArray(['pede_serie' => 1, 'enable_sr_no' => 0]);

    nsvRegra(false);
    expect($busca())->not->toBeNull()->not->toHaveKey('pede_serie');
});

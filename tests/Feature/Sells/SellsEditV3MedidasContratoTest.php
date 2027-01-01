<?php

// @covers-us US-SELL-081

declare(strict_types=1);
// Cobre UC-V417, UC-V418, UC-V419, UC-V420, UC-V433, UC-V449, UC-V450 (resources/js/Pages/Sells/CreateV3.casos.md).

use App\Services\Sells\BaseEdicaoVendaV3;
use App\Services\Sells\MedidasDaLinhaV3;
use App\Transaction;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Núcleo da gráfica na V3 · F1 — orçamento com medidas, reaberto na V3 (US-SELL-081).
 *
 * Âncora: o pedido do [W] para o caminho da gráfica — "a gráfica salva um orçamento de 2 peças de
 * 3 × 2 m, reabre na V3, transforma em venda, e as medidas e os dados de produção ficam em cada
 * linha". Os casos saem dessa frase, não do código.
 *
 * Caminhos sob teste, os de produção: POST /pos (SellPosController@store) e PUT /pos/{id}
 * (SellPosController@update), os dois com `origem_tela=venda_v3`, e GET /sells/{id}/edit-v3.
 * O payload do PUT é o que `montarPayloadEdicaoVenda` (gravacao-dominio.ts) monta: a base do
 * BaseEdicaoVendaV3 + os campos da tela + linhas em texto pt-BR + `producao_linhas`.
 *
 * Valor (REGRA MESTRE), conta à mão: 12 × 10,00 + 2 × 5,00 = 130,00; reaberto com 3 peças de
 * 3 × 2 m = 18 m² → 18 × 10,00 + 2 × 5,00 = 190,00. Estoque de A ao virar venda: 30 − 18 = 12.
 *
 * ⛔ Tenant fictício 98 (ADR 0358) contra o 2º business semeado. Nunca biz=4.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente (sqlite :memory: ou DB vazio) — roda na lane MySQL.');
    }
    expect(Schema::hasTable(MedidasDaLinhaV3::TABELA))->toBeTrue();

    $this->bizId = EstoqueFixture::businessId(); // 98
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
    v3medPermitir($this->user, ['sell.create', 'sell.update', 'direct_sell.access', 'direct_sell.update', 'access_all_locations']);

    // Cliente padrão da empresa (getWalkInCustomer): sem ele a V3 não monta a gravação.
    if (! DB::table('contacts')->where('business_id', $this->bizId)->where('is_default', 1)->whereIn('type', ['customer', 'both'])->exists()) {
        DB::table('contacts')->where('id', $this->contactId)->update(['is_default' => 1, 'type' => 'customer']);
    }
    config(['feature-flags.forced_on' => '']);
});

function v3medPermitir(User $user, array $nomes): void
{
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    foreach ($nomes as $nome) {
        Permission::findOrCreate($nome, 'web');
        $user->givePermissionTo($nome);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
}

/** Produto com estoque e lastro de compra (sem lastro o update recusa ao virar venda). */
function v3medProduto(object $test, float $estoque = 30): object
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

/** Linha no formato da V3 (gravacao-dominio.ts::montarPayloadVenda), desconto em %. */
function v3medLinha(object $produto, float|string $qtd, float|string $preco): array
{
    return [
        'product_id' => $produto->productId, 'variation_id' => (int) $produto->variations[0]['variation_id'],
        'name' => 'x', 'variation' => null, 'sku' => 'x', 'quantity' => $qtd, 'unit_price' => $preco,
        'discount' => 0, 'discount_type' => 'percentage', 'imei_number' => '', 'unit_price_inc_tax' => $preco,
        'item_tax' => 0, 'tax_id' => null, 'line_discount_type' => 'percentage', 'line_discount_amount' => 0,
        'enable_stock' => 1, 'product_type' => 'single',
    ];
}

/** 2 peças de 3 × 2 m = 12 m², impressão e local escolhidos, funcionário desta empresa. */
function v3medProducaoA(object $test, int $pecas = 2): array
{
    return [
        'pecas' => $pecas, 'altura' => 3, 'largura' => 2, 'area' => $pecas * 6,
        'tipo_impressao' => 'Digital — UV', 'local_aplicacao' => 'Fachada', 'funcionario_id' => $test->user->id,
    ];
}

/** Orçamento da V3 pelo store: A = 12 m² × 10,00 com medidas, B = 2 × 5,00 sem medidas. */
function v3medOrcamento(object $test, array $extra = [], ?string $notaA = null): array
{
    $a = v3medProduto($test);
    $b = v3medProduto($test);
    $linhaA = v3medLinha($a, 12, 10);
    if ($notaA !== null) {
        $linhaA['sell_line_note'] = $notaA;
    }
    $payload = $extra + [
        'location_id' => $test->locationId, 'contact_id' => $test->contactId,
        'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'quotation', 'invoice_no' => '',
        'pay_term_number' => '', 'pay_term_type' => 'days', 'sinal_minimo_pct' => null,
        'commission_agent' => null, 'price_group' => null, 'default_price_group' => null,
        'tax_rate_id' => null, 'vehicle_id' => null,
        'products' => [$linhaA, v3medLinha($b, 2, 5)],
        'payment' => [['amount' => 0, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']],
        'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00',
        'sale_note' => '', 'additional_notes' => '', 'staff_note' => '', 'is_recurring' => 0,
        'customer_secondary_address' => '', 'shipping_details' => '', 'shipping_address' => '',
        'shipping_charges' => 0, 'shipping_status' => '', 'delivered_to' => '',
        'is_direct_sale' => 1, 'is_save_and_print' => 0, 'final_total' => 130,
        'origem_tela' => 'venda_v3',
        'producao_linhas' => [v3medProducaoA($test), null],
    ];
    $payload = array_filter($payload, fn ($v) => $v !== '__fora__');
    $response = $test->post('/pos', $payload);

    $id = (int) DB::table('transaction_sell_lines')->where('product_id', $a->productId)->value('transaction_id');
    \PHPUnit\Framework\Assert::assertGreaterThan(
        0,
        $id,
        'store() não gravou o orçamento. status='.$response->status()
            .' erros='.json_encode(session('errors')?->getBag('default')->all() ?? [], JSON_UNESCAPED_UNICODE)
    );

    return [
        'id' => $id, 'a' => $a, 'b' => $b,
        'linhaA' => (int) DB::table('transaction_sell_lines')->where('transaction_id', $id)->where('product_id', $a->productId)->value('id'),
        'linhaB' => (int) DB::table('transaction_sell_lines')->where('transaction_id', $id)->where('product_id', $b->productId)->value('id'),
    ];
}

/** O PUT que a V3 manda (montarPayloadEdicaoVenda): base + campos da tela + linhas pt-BR + produção. */
function v3medPayloadEdicao(array $o, array $produtos, array $producao, float $total, bool $converter): array
{
    $pt = fn ($n) => number_format((float) $n, 4, ',', '');
    $base = app(BaseEdicaoVendaV3::class)->daVenda(Transaction::findOrFail($o['id']));
    $linhas = [];
    foreach ($produtos as [$produto, $qtd, $preco, $sellLineId]) {
        $linha = v3medLinha($produto, $pt($qtd), $pt($preco));
        $linha['discount'] = $pt(0);
        $linha['line_discount_amount'] = $pt(0);
        if ($sellLineId !== null) {
            $linha['transaction_sell_lines_id'] = $sellLineId;
        }
        $linhas[] = $linha;
    }

    return array_merge($base, [
        'contact_id' => $base['contact_id'], 'discount_type' => 'fixed', 'discount_amount' => 0,
        'shipping_charges' => 0, 'sale_note' => '', 'additional_notes' => '', 'staff_note' => '',
        'commission_agent' => null, 'price_group' => null, 'default_price_group' => null,
        'pay_term_number' => '', 'pay_term_type' => 'days', 'final_total' => $total, 'round_off_amount' => 0,
        'origem_tela' => 'venda_v3',
        'status' => $converter ? 'final' : $base['status'],
        'products' => $linhas,
        'producao_linhas' => $producao,
        'is_credit_sale' => 1,
    ], $converter ? ['invoice_no' => ''] : []);
}

it('UC-V417 · o orçamento da V3 grava peças, altura, largura, área e produção de cada linha', function () {
    $o = v3medOrcamento($this);

    $linhas = DB::table(MedidasDaLinhaV3::TABELA)->where('transaction_id', $o['id'])->get();
    expect($linhas)->toHaveCount(1); // B não tem medida nem produção: não vira linha vazia
    $a = $linhas->first();
    expect((int) $a->business_id)->toBe($this->bizId);
    expect((int) $a->transaction_sell_line_id)->toBe($o['linhaA']);
    expect((int) $a->pecas)->toBe(2);
    expect((float) $a->altura)->toBe(3.0);
    expect((float) $a->largura)->toBe(2.0);
    expect((float) $a->area)->toBe(12.0);
    expect($a->tipo_impressao)->toBe('Digital — UV');
    expect($a->local_aplicacao)->toBe('Fachada');
    expect((int) $a->funcionario_id)->toBe((int) $this->user->id);

    // Valor intocado: a quantidade faturada continua na linha da venda, e o total é o da conta à mão.
    expect((float) DB::table('transaction_sell_lines')->where('id', $o['linhaA'])->value('quantity'))->toBe(12.0);
    $venda = DB::table('transactions')->where('id', $o['id'])->first();
    expect((float) $venda->final_total)->toBe(130.0);
    expect($venda->status)->toBe('draft');
    expect((int) $venda->is_quotation)->toBe(1);
});

it('UC-V417 · funcionário de outra empresa não entra, e sem a marca da V3 o store não grava medidas', function () {
    $outroBiz = EstoqueFixture::secondBusinessId();
    $alheio = $outroBiz !== null ? (int) DB::table('users')->where('business_id', $outroBiz)->orderBy('id')->value('id') : 0;
    $alheio = $alheio > 0 ? $alheio : 2147483000; // id que nenhum usuário desta empresa tem

    $o = v3medOrcamento($this, ['producao_linhas' => [array_merge(v3medProducaoA($this), ['funcionario_id' => $alheio]), null]]);
    $linha = DB::table(MedidasDaLinhaV3::TABELA)->where('transaction_sell_line_id', $o['linhaA'])->first();
    expect($linha)->not->toBeNull();
    expect($linha->funcionario_id)->toBeNull();
    expect((int) $linha->pecas)->toBe(2);

    // Fronteira: Create, PDV e Blade não mandam origem_tela — o store não lê producao_linhas.
    $sem = v3medOrcamento($this, ['origem_tela' => '__fora__']);
    expect(DB::table(MedidasDaLinhaV3::TABELA)->where('transaction_id', $sem['id'])->count())->toBe(0);
});

it('UC-V418 · a leitura das medidas é por empresa: daLinha e daVenda não alcançam outra', function () {
    $o = v3medOrcamento($this);

    $daLinha = MedidasDaLinhaV3::daLinha($this->bizId, $o['linhaA']);
    expect($daLinha)->toMatchArray([
        'transaction_sell_line_id' => $o['linhaA'], 'pecas' => 2, 'altura' => 3.0, 'largura' => 2.0,
        'area' => 12.0, 'tipo_impressao' => 'Digital — UV', 'local_aplicacao' => 'Fachada',
        'funcionario_id' => (int) $this->user->id,
    ]);
    expect(MedidasDaLinhaV3::daLinha($this->bizId, $o['linhaB']))->toBeNull();
    expect(array_keys(MedidasDaLinhaV3::daVenda($this->bizId, $o['id'])))->toBe([$o['linhaA']]);

    $outro = EstoqueFixture::secondBusinessId() ?? 2147483000;
    expect(MedidasDaLinhaV3::daLinha($outro, $o['linhaA']))->toBeNull();
    expect(MedidasDaLinhaV3::daVenda($outro, $o['id']))->toBe([]);
});

it('UC-V419 · sem flag nenhuma ligada, /sells/{id}/edit-v3 abre o orçamento na V3', function () {
    $o = v3medOrcamento($this);
    config(['feature-flags.forced_on' => '']);
    $this->get("/sells/{$o['id']}/edit-v3")->assertOk()->assertInertia(fn ($page) => $page->component('Sells/CreateV3'));
});

it('UC-V419 · reaberto na V3, o orçamento volta com as medidas e a produção de cada linha', function () {
    $o = v3medOrcamento($this);

    $props = $this->get("/sells/{$o['id']}/edit-v3")
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Sells/CreateV3'))
        ->viewData('page')['props'];

    expect($props['edicao']['saleId'])->toBe($o['id']);
    expect($props['edicao']['status'])->toBe('quotation');
    expect($props['edicao']['podeConverter'])->toBeTrue();
    expect($props['gravacao']['locationId'])->toBe($this->locationId);
    expect($props['gravacao']['contactId'])->toBe($this->contactId);

    $itens = collect($props['cena']['itens'])->keyBy('sellLineId');
    expect($itens)->toHaveCount(2);
    $a = $itens[$o['linhaA']];
    expect($a['qtd'])->toBe('12,00'); // como ao lançar: a área tem ao menos 2 casas (UC-V478)
    expect($a['preco'])->toBe('10,00');
    // toEqual: o número pode chegar como 3 ou 3.0 conforme a serialização da prop.
    expect($a['dimensoes'])->toEqual(['pecas' => 2, 'altura' => 3.0, 'largura' => 2.0, 'area' => 12.0]);
    expect($a['medidas'])->toBe('2 peças de 3,00 × 2,00 m');
    expect($a['impressao'])->toBe('Digital — UV');
    expect($a['local'])->toBe('Fachada');
    expect($a['executanteId'])->toBe((string) $this->user->id);
    expect($a['ids']['productId'])->toBe($o['a']->productId);
    expect($itens[$o['linhaB']]['dimensoes'])->toBeNull();

    // O funcionário do serviço é um usuário desta empresa (a lista do lançamento).
    $ids = collect($props['gravacao']['funcionarios'])->pluck('id')->all();
    expect($ids)->toContain((string) $this->user->id);
    foreach ($ids as $id) {
        expect((int) DB::table('users')->where('id', (int) $id)->value('business_id'))->toBe($this->bizId);
    }
});

it('UC-V419 · orçamento de outra empresa responde 404, sem direct_sell.update responde 403 e venda finalizada vai ao editor atual', function () {

    $outroBiz = EstoqueFixture::secondBusinessId();
    if ($outroBiz !== null) {
        $deOutra = (int) DB::table('transactions')->insertGetId([
            'business_id' => $outroBiz, 'location_id' => EstoqueFixture::locationId($outroBiz), 'type' => 'sell',
            'status' => 'draft', 'is_quotation' => 1, 'sub_status' => 'quotation', 'payment_status' => 'due',
            'transaction_date' => now(), 'total_before_tax' => 0, 'final_total' => 0,
            'created_by' => EstoqueFixture::userId($outroBiz), 'essentials_duration' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->get("/sells/{$deOutra}/edit-v3")->assertNotFound();
    }
    $this->get('/sells/2147483000/edit-v3')->assertNotFound();

    $o = v3medOrcamento($this);
    DB::table('transactions')->where('id', $o['id'])->update(['status' => 'final', 'is_quotation' => 0, 'sub_status' => null]);
    $this->get("/sells/{$o['id']}/edit-v3")->assertRedirect(action([\App\Http\Controllers\SellController::class, 'edit'], [$o['id'], 'editor' => 'atual']));

    // Sem a alçada de edição do editor atual (direct_sell.update / so.update), 403. Usuário novo, sem
    // o papel Admin# (que passa em tudo pelo Gate::before), só com criar venda e os locais.
    $semAlcada = v3medOrcamento($this);
    $vendedor = User::factory()->create(['business_id' => $this->bizId]);
    v3medPermitir($vendedor, ['sell.create', 'access_all_locations']);
    $this->actingAs($vendedor);
    session(['user.id' => $vendedor->id]);
    $this->get("/sells/{$semAlcada['id']}/edit-v3")->assertForbidden();
});

it('UC-V419 · salvar o orçamento reaberto regrava as medidas: muda a linha A, apaga a de B e cria a da linha nova', function () {
    $o = v3medOrcamento($this);
    $c = v3medProduto($this);

    // A passa a 3 peças de 3 × 2 m = 18 m²; B segue sem medida; C entra com 1 peça de 1,5 × 0,75 m = 1,125 m².
    $producaoC = ['pecas' => 1, 'altura' => 1.5, 'largura' => 0.75, 'area' => 1.125, 'tipo_impressao' => null, 'local_aplicacao' => null, 'funcionario_id' => null];
    $payload = v3medPayloadEdicao($o, [[$o['a'], 18, 10, $o['linhaA']], [$o['b'], 2, 5, $o['linhaB']], [$c, 1.125, 8, null]],
        [v3medProducaoA($this, 3), null, $producaoC], 199.0, false);
    $this->put("/pos/{$o['id']}", $payload);

    $venda = DB::table('transactions')->where('id', $o['id'])->first();
    expect($venda->status)->toBe('draft');
    expect((int) $venda->is_quotation)->toBe(1);
    // 18 × 10 + 2 × 5 + 1,125 × 8 = 180 + 10 + 9 = 199
    expect((float) $venda->final_total)->toBe(199.0);

    $linhaC = (int) DB::table('transaction_sell_lines')->where('transaction_id', $o['id'])->where('product_id', $c->productId)->value('id');
    expect($linhaC)->toBeGreaterThan(0);
    // 1,125 m² vai como "1,1250": o num_uf não lê como milhar.
    expect((float) DB::table('transaction_sell_lines')->where('id', $linhaC)->value('quantity'))->toBe(1.125);

    $medidas = MedidasDaLinhaV3::daVenda($this->bizId, $o['id']);
    expect(array_keys($medidas))->toEqualCanonicalizing([$o['linhaA'], $linhaC]);
    expect($medidas[$o['linhaA']]['pecas'])->toBe(3);
    expect($medidas[$o['linhaA']]['area'])->toBe(18.0);
    expect($medidas[$linhaC]['area'])->toBe(1.125);
    expect($medidas[$linhaC]['largura'])->toBe(0.75);
});

it('UC-V433 · a observação do item grava em sell_line_note, volta ao reabrir e sai quando o operador apaga', function () {
    $nota = fn (int $linha): string => (string) DB::table('transaction_sell_lines')->where('id', $linha)->value('sell_line_note');
    $o = v3medOrcamento($this, [], 'Sangria de 5cm em cada lado');

    expect($nota($o['linhaA']))->toBe('Sangria de 5cm em cada lado');
    expect($nota($o['linhaB']))->toBe('');

    $itens = collect($this->get("/sells/{$o['id']}/edit-v3")->assertOk()->viewData('page')['props']['cena']['itens'])->keyBy('sellLineId');
    expect($itens[$o['linhaA']]['nota'])->toBe('Sangria de 5cm em cada lado');
    expect($itens[$o['linhaB']]['nota'])->toBe('');

    // Reaberto: A vai sem a chave (o operador apagou a nota) e B ganha uma. Valor igual: 12 × 10 + 2 × 5 = 130.
    $payload = v3medPayloadEdicao($o, [[$o['a'], 12, 10, $o['linhaA']], [$o['b'], 2, 5, $o['linhaB']]], [v3medProducaoA($this), null], 130.0, false);
    $payload['products'][1]['sell_line_note'] = 'Entregar com a nota fiscal';
    $this->put("/pos/{$o['id']}", $payload);

    expect($nota($o['linhaA']))->toBe('');
    expect($nota($o['linhaB']))->toBe('Entregar com a nota fiscal');
    expect((float) DB::table('transactions')->where('id', $o['id'])->value('final_total'))->toBe(130.0);
});

it('UC-V420 · transformar o orçamento reaberto em venda muda o status pelo mesmo update e as medidas ficam em cada linha', function () {
    $o = v3medOrcamento($this);
    $numeroDoOrcamento = (string) DB::table('transactions')->where('id', $o['id'])->value('invoice_no');
    $estoqueAntes = EstoqueFixture::currentStock($o['a'], 0, $this->locationId);

    $payload = v3medPayloadEdicao($o, [[$o['a'], 12, 10, $o['linhaA']], [$o['b'], 2, 5, $o['linhaB']]],
        [v3medProducaoA($this), null], 130.0, true);
    $this->put("/pos/{$o['id']}", $payload);

    $venda = DB::table('transactions')->where('id', $o['id'])->first();
    expect($venda->status)->toBe('final');
    expect((int) $venda->is_quotation)->toBe(0);
    expect($venda->sub_status)->toBeNull();
    expect((float) $venda->final_total)->toBe(130.0);
    expect((string) $venda->invoice_no)->not->toBe($numeroDoOrcamento);
    expect((int) $venda->business_id)->toBe($this->bizId);
    // A venda nasce a prazo: a conversão não lança recebimento.
    expect((float) DB::table('transaction_payments')->where('transaction_id', $o['id'])->sum('amount'))->toBe(0.0);
    // O estoque sai pelo update de sempre: 12 m² de A.
    expect(EstoqueFixture::currentStock($o['a'], 0, $this->locationId))->toBe($estoqueAntes - 12);

    $a = MedidasDaLinhaV3::daLinha($this->bizId, $o['linhaA']);
    expect($a)->not->toBeNull();
    expect($a['pecas'])->toBe(2);
    expect($a['area'])->toBe(12.0);
    expect($a['tipo_impressao'])->toBe('Digital — UV');
});

it('UC-V420 · sem a marca da V3 o update não mexe nas medidas (Edit, Blade)', function () {
    $o = v3medOrcamento($this);
    $payload = v3medPayloadEdicao($o, [[$o['a'], 12, 10, $o['linhaA']], [$o['b'], 2, 5, $o['linhaB']]], [null, null], 130.0, false);
    unset($payload['origem_tela']);
    $this->put("/pos/{$o['id']}", $payload);

    // producao_linhas veio vazio, mas sem origem_tela é ignorado: a medida de A continua.
    expect(MedidasDaLinhaV3::daLinha($this->bizId, $o['linhaA']))->not->toBeNull();
});

it('UC-SH-18 · a gaveta oferece "Abrir na V3" para orçamento e rascunho (UC-V442), e o link abre na V3', function () {
    v3medPermitir($this->user, ['direct_sell.view', 'direct_sell.update']);
    $o = v3medOrcamento($this);
    $headers = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];

    $url = $this->withHeaders($headers)->get("/sells/{$o['id']}/sheet-data")->assertOk()->json('urls.editar_v3');
    expect($url)->toBe("/sells/{$o['id']}/edit-v3");
    $this->get($url)->assertOk()->assertInertia(fn ($page) => $page->component('Sells/CreateV3'));

    // Controle negativo: virou venda final, a gaveta não oferece mais a V3.
    DB::table('transactions')->where('id', $o['id'])->update(['status' => 'final', 'is_quotation' => 0, 'sub_status' => null]);
    expect($this->withHeaders($headers)->get("/sells/{$o['id']}/sheet-data")->assertOk()->json('urls.editar_v3'))->toBeNull();
});

/* UC-V449/V450 — as instruções de produção e a observação interna gravam na linha. */
function v3medPosto(int $bizId, string $nome): int
{
    return (int) DB::table('pcp_postos')->insertGetId([
        'business_id' => $bizId, 'codigo' => 'V3-'.uniqid(), 'nome' => $nome, 'setor' => 'Acabamento',
        'tipo_custo' => 'maquina', 'custo_hora' => '30.00', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** Instruções completas, como a V3 manda (gravacao-dominio.ts::producaoParaEnvio). */
function v3medInstrucoes(int $postoId, int $localId): array
{
    return [
        'acabamento' => 'Ilhós a cada 50cm', 'posto_id' => $postoId, 'prioridade' => 'urgente',
        'local_estoque_id' => $localId, 'prazo_equipe' => '2026-12-29', 'prazo_etapa' => '2026-12-30',
        'obs_producao' => '  Sangria de 5cm  ', 'arquivo_arte' => 'servidor/arte/lona.pdf', 'obs_interna' => 'Conferir perfil ICC',
    ];
}

it('UC-V449 · UC-V450 · as instruções de produção e a observação interna gravam na linha, sem mexer em valor nem em sell_line_note', function () {
    expect(Schema::hasTable('pcp_postos'))->toBeTrue();
    expect(Schema::hasColumn(MedidasDaLinhaV3::TABELA, 'obs_interna'))->toBeTrue();
    $posto = v3medPosto($this->bizId, 'Solda de lona HF');

    $o = v3medOrcamento($this, ['producao_linhas' => [
        array_merge(v3medProducaoA($this), v3medInstrucoes($posto, $this->locationId)),
        // B sem medida, só com a observação interna: vira linha de produção mesmo assim.
        ['pecas' => 1, 'obs_interna' => 'Só a interna'],
    ]]);

    $a = DB::table(MedidasDaLinhaV3::TABELA)->where('transaction_sell_line_id', $o['linhaA'])->first();
    expect($a->acabamento)->toBe('Ilhós a cada 50cm');
    expect((int) $a->posto_id)->toBe($posto);
    expect($a->prioridade)->toBe('urgente');
    expect((int) $a->local_estoque_id)->toBe($this->locationId);
    expect(substr((string) $a->prazo_equipe, 0, 10))->toBe('2026-12-29');
    expect(substr((string) $a->prazo_etapa, 0, 10))->toBe('2026-12-30');
    expect($a->obs_producao)->toBe('Sangria de 5cm');
    expect($a->arquivo_arte)->toBe('servidor/arte/lona.pdf');
    expect($a->obs_interna)->toBe('Conferir perfil ICC');
    expect((int) $a->pecas)->toBe(2); // as medidas continuam

    $b = DB::table(MedidasDaLinhaV3::TABELA)->where('transaction_sell_line_id', $o['linhaB'])->first();
    expect($b)->not->toBeNull();
    expect($b->obs_interna)->toBe('Só a interna');
    expect($b->altura)->toBeNull();

    // A observação interna não vai para o documento do cliente, e o valor é o da conta à mão (130,00).
    expect((string) DB::table('transaction_sell_lines')->where('id', $o['linhaA'])->value('sell_line_note'))->toBe('');
    expect((float) DB::table('transactions')->where('id', $o['id'])->value('final_total'))->toBe(130.0);
    expect((float) DB::table('transaction_sell_lines')->where('id', $o['linhaA'])->value('quantity'))->toBe(12.0);
});

it('UC-V449 [T0] · posto e local de outra empresa não entram; prioridade fora da lista e data inválida viram ausência', function () {
    $outroBiz = EstoqueFixture::secondBusinessId();
    expect($outroBiz)->not->toBeNull();
    $postoAlheio = v3medPosto($outroBiz, 'Posto de outra empresa');
    $localAlheio = EstoqueFixture::locationId($outroBiz);
    expect($localAlheio)->toBeGreaterThan(0);

    $o = v3medOrcamento($this, ['producao_linhas' => [array_merge(v3medProducaoA($this), [
        'posto_id' => $postoAlheio, 'local_estoque_id' => $localAlheio,
        'prioridade' => 'imediata', 'prazo_equipe' => '2026-02-31', 'prazo_etapa' => '29/12/2026',
        'obs_interna' => 'fica',
    ]), null]]);

    $a = DB::table(MedidasDaLinhaV3::TABELA)->where('transaction_sell_line_id', $o['linhaA'])->first();
    expect($a->posto_id)->toBeNull();
    expect($a->local_estoque_id)->toBeNull();
    expect($a->prioridade)->toBeNull();
    expect($a->prazo_equipe)->toBeNull();
    expect($a->prazo_etapa)->toBeNull();
    // Controle positivo: o resto da mesma linha gravou.
    expect($a->obs_interna)->toBe('fica');
    expect((int) $a->pecas)->toBe(2);
});

it('UC-V449 · UC-V450 · reaberto na V3, o item volta com as instruções (prazos em dd/mm/aaaa) e a tela recebe só os postos e locais desta empresa', function () {
    $posto = v3medPosto($this->bizId, 'Látex HP 3600');
    $alheio = v3medPosto(EstoqueFixture::secondBusinessId() ?? 2147483000, 'Posto de outra empresa');
    $o = v3medOrcamento($this, ['producao_linhas' => [array_merge(v3medProducaoA($this), v3medInstrucoes($posto, $this->locationId)), null]]);

    $props = $this->get("/sells/{$o['id']}/edit-v3")->assertOk()->viewData('page')['props'];
    $itens = collect($props['cena']['itens'])->keyBy('sellLineId');
    expect($itens[$o['linhaA']]['instrucoes'])->toBe([
        'acabamento' => 'Ilhós a cada 50cm', 'postoId' => $posto, 'prioridade' => 'urgente',
        'localEstoqueId' => $this->locationId, 'prazoEquipe' => '29/12/2026', 'prazoEtapa' => '30/12/2026',
        'obsProducao' => 'Sangria de 5cm', 'arquivoArte' => 'servidor/arte/lona.pdf', 'obsInterna' => 'Conferir perfil ICC',
    ]);
    expect($itens[$o['linhaB']]['instrucoes'])->toBeNull();

    $ids = collect($props['gravacao']['postos'])->pluck('id')->all();
    expect($ids)->toContain($posto);
    expect($ids)->not->toContain($alheio);
    expect(collect($props['gravacao']['postos'])->firstWhere('id', $posto)['nome'])->toBe('Látex HP 3600 · Acabamento');
    foreach (collect($props['gravacao']['locaisEstoque'])->pluck('id') as $id) {
        expect((int) DB::table('business_locations')->where('id', $id)->value('business_id'))->toBe($this->bizId);
    }
    expect(collect($props['gravacao']['locaisEstoque'])->pluck('id')->all())->toContain($this->locationId);
});

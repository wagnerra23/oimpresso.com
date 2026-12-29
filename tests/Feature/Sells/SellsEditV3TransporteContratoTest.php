<?php

// @covers-us US-SELL-081

declare(strict_types=1);
// Cobre UC-V429, UC-V430, UC-V434 e UC-V435 (resources/js/Pages/Sells/CreateV3.casos.md).

use App\Http\Controllers\SellsV3Controller;
use App\Services\Sells\BaseEdicaoVendaV3;
use App\Transaction;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Venda V3 · o transporte do orçamento reaberto não se perde ao salvar (UC-V429).
 *
 * Âncora: decisão do [L] (18/12/2026) — "segue com o conserto do transporte na edição". O defeito:
 * a V3 grava frete por conta, placa, UF, volumes, espécie e pesos ao CRIAR (POST /pos), mas o
 * PUT /pos/{id} do orçamento reaberto passava por `updateSellTransaction`, que não gravava essas
 * colunas — e a gaveta reabria no padrão.
 *
 * Caminhos sob teste, os de produção: POST /pos e PUT /pos/{id} (SellPosController), com o payload
 * que `montarPayloadEdicaoVenda` monta, e GET /sells/{id}/edit-v3.
 *
 * Valor: nenhum. Só colunas de transporte; o frete (dinheiro) segue em `shipping_charges`, e o
 * total do PUT é o mesmo do orçamento (2 × 5,00 = 10,00).
 *
 * ⛔ Tenant fictício 98 (ADR 0358). Nunca biz=4.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente (sqlite :memory: ou DB vazio) — roda na lane MySQL.');
    }
    foreach (['mod_frete', 'placa', 'uf', 'qtd_volumes', 'especie', 'numeracao_volumes', 'peso_bruto', 'peso_liquido'] as $coluna) {
        expect(Schema::hasColumn('transactions', $coluna))->toBeTrue();
    }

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
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    foreach (['sell.create', 'sell.update', 'direct_sell.access', 'direct_sell.update', 'access_all_locations'] as $nome) {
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

/** Transporte como `camposDoTransporte` (entrega-dominio.ts) manda. */
function v3trpTransporte(array $sobre = []): array
{
    return $sobre + [
        'mod_frete' => 1, 'transportadora_id' => null, 'placa' => 'ABC1D23', 'uf' => 'PR',
        'qtd_volumes' => 3, 'numeracao_volumes' => '1 a 3', 'especie' => 'Caixa',
        'peso_bruto' => 12.5, 'peso_liquido' => 11.25,
        'shipping_status' => 'packed', 'shipping_details' => 'RASTREIO-1',
        'shipping_address' => 'Rua de Teste, 10 · Centro', 'delivered_to' => 'Recebedor de Teste',
    ];
}

/** Linha no formato da V3, sem desconto. */
function v3trpLinha(object $produto, string $qtd, string $preco): array
{
    return [
        'product_id' => $produto->productId, 'variation_id' => (int) $produto->variations[0]['variation_id'],
        'name' => 'x', 'variation' => null, 'sku' => 'x', 'quantity' => $qtd, 'unit_price' => $preco,
        'discount' => '0,0000', 'discount_type' => 'percentage', 'imei_number' => '', 'unit_price_inc_tax' => $preco,
        'item_tax' => 0, 'tax_id' => null, 'line_discount_type' => 'percentage', 'line_discount_amount' => '0,0000',
        'enable_stock' => 1, 'product_type' => 'single',
    ];
}

/** Orçamento da V3 pelo store, com o transporte de `v3trpTransporte`. Devolve [id, produto, linha]. */
function v3trpOrcamento(object $test, array $extra = []): array
{
    $produto = EstoqueFixture::singleProduct($test->bizId);
    EstoqueFixture::setStock($produto, 0, $test->locationId, 30);
    $payload = $extra + v3trpTransporte() + [
        'location_id' => $test->locationId, 'contact_id' => $test->contactId,
        'transaction_date' => now()->format('d/m/Y H:i'), 'status' => 'quotation', 'invoice_no' => '',
        'pay_term_number' => '', 'pay_term_type' => 'days', 'sinal_minimo_pct' => null,
        'commission_agent' => null, 'price_group' => null, 'default_price_group' => null,
        'tax_rate_id' => null, 'vehicle_id' => null,
        'products' => [v3trpLinha($produto, '2,0000', '5,0000')],
        'payment' => [['amount' => 0, 'method' => 'cash', 'paid_on' => '', 'account_id' => null, 'note' => '']],
        'discount_type' => 'fixed', 'discount_amount' => 0, 'rp_redeemed' => 0, 'rp_redeemed_amount' => '0.00',
        'sale_note' => '', 'additional_notes' => '', 'staff_note' => '', 'is_recurring' => 0,
        'customer_secondary_address' => '', 'shipping_charges' => 0,
        'is_direct_sale' => 1, 'is_save_and_print' => 0, 'final_total' => 10,
        'origem_tela' => 'venda_v3',
        'producao_linhas' => [null],
    ];
    $response = $test->post('/pos', $payload);

    $id = (int) DB::table('transaction_sell_lines')->where('product_id', $produto->productId)->value('transaction_id');
    \PHPUnit\Framework\Assert::assertGreaterThan(
        0,
        $id,
        'store() não gravou o orçamento. status='.$response->status()
            .' erros='.json_encode(session('errors')?->getBag('default')->all() ?? [], JSON_UNESCAPED_UNICODE)
    );
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $id)->value('id');

    return [$id, $produto, $linha];
}

/** O PUT que a V3 manda (montarPayloadEdicaoVenda): base + campos da tela + linha já gravada. */
function v3trpEdicao(int $id, object $produto, int $linha, array $transporte): array
{
    $base = app(BaseEdicaoVendaV3::class)->daVenda(Transaction::findOrFail($id));

    return array_merge($base, [
        'discount_type' => 'fixed', 'discount_amount' => 0, 'shipping_charges' => 0,
        'sale_note' => '', 'additional_notes' => '', 'staff_note' => '', 'commission_agent' => null,
        'price_group' => null, 'default_price_group' => null, 'pay_term_number' => '', 'pay_term_type' => 'days',
        'final_total' => 10, 'round_off_amount' => 0, 'origem_tela' => 'venda_v3',
        'products' => [v3trpLinha($produto, '2,0000', '5,0000') + ['transaction_sell_lines_id' => $linha]],
        'producao_linhas' => [null],
        'is_credit_sale' => 1,
    ], $transporte);
}

it('UC-V429 · salvar o orçamento reaberto grava o transporte que mudou', function () {
    [$id, $produto, $linha] = v3trpOrcamento($this);
    $antes = DB::table('transactions')->where('id', $id)->first();
    expect($antes->placa)->toBe('ABC1D23')->and($antes->uf)->toBe('PR')->and((int) $antes->mod_frete)->toBe(1);

    $novo = v3trpTransporte([
        'mod_frete' => 2, 'placa' => 'XYZ9A87', 'uf' => 'SC', 'qtd_volumes' => 5,
        'numeracao_volumes' => '1 a 5', 'especie' => 'Palete', 'peso_bruto' => 20, 'peso_liquido' => 18.5,
        'shipping_status' => 'shipped', 'shipping_details' => 'RASTREIO-2',
    ]);
    $this->put("/pos/{$id}", v3trpEdicao($id, $produto, $linha, $novo));

    $depois = DB::table('transactions')->where('id', $id)->first();
    expect((int) $depois->mod_frete)->toBe(2)
        ->and($depois->placa)->toBe('XYZ9A87')
        ->and($depois->uf)->toBe('SC')
        ->and((int) $depois->qtd_volumes)->toBe(5)
        ->and($depois->numeracao_volumes)->toBe('1 a 5')
        ->and($depois->especie)->toBe('Palete')
        ->and((float) $depois->peso_bruto)->toBe(20.0)
        ->and((float) $depois->peso_liquido)->toBe(18.5)
        ->and($depois->shipping_status)->toBe('shipped')
        ->and($depois->shipping_details)->toBe('RASTREIO-2');
    // Valor intocado: o total é o do orçamento.
    expect((float) $depois->final_total)->toBe(10.0);
});

it('UC-V429 · quem não manda o transporte (tela atual, API) não apaga o gravado', function () {
    [$id, $produto, $linha] = v3trpOrcamento($this);

    // Só a base e os campos da tela, sem nenhuma chave de transporte da NF-e.
    $this->put("/pos/{$id}", v3trpEdicao($id, $produto, $linha, []));

    $depois = DB::table('transactions')->where('id', $id)->first();
    expect((int) $depois->mod_frete)->toBe(1)
        ->and($depois->placa)->toBe('ABC1D23')
        ->and($depois->uf)->toBe('PR')
        ->and((int) $depois->qtd_volumes)->toBe(3)
        ->and((float) $depois->peso_bruto)->toBe(12.5);
});

it('UC-V429 · reabrir o orçamento devolve o transporte gravado para a gaveta', function () {
    [$id] = v3trpOrcamento($this);

    $this->get("/sells/{$id}/edit-v3")->assertOk()->assertInertia(fn ($page) => $page
        ->component('Sells/CreateV3')
        ->where('edicao.inicio.transporte.modFrete', 1)
        ->where('edicao.inicio.transporte.placa', 'ABC1D23')
        ->where('edicao.inicio.transporte.uf', 'PR')
        ->where('edicao.inicio.transporte.qtdVolumes', 3)
        ->where('edicao.inicio.transporte.numeracao', '1 a 3')
        ->where('edicao.inicio.transporte.especie', 'Caixa')
        ->where('edicao.inicio.transporte.statusRemessa', 'packed')
        ->where('edicao.inicio.transporte.rastreio', 'RASTREIO-1')
        ->where('edicao.inicio.transporte.enderecoEntrega', 'Rua de Teste, 10 · Centro')
        ->where('edicao.inicio.transporte.recebedor', 'Recebedor de Teste')
        ->etc());
});

it('UC-V429 · venda sem transporte (colunas no default) reabre como "sem ocorrência"', function () {
    expect(SellsV3Controller::transporteGravado([]))->toMatchArray([
        'modFrete' => 9, 'transportadoraId' => null, 'placa' => '', 'qtdVolumes' => 0,
        'pesoBruto' => 0.0, 'enderecoEntrega' => '', 'recebedor' => '',
    ]);
    expect(SellsV3Controller::transporteGravado(['mod_frete' => 7])['modFrete'])->toBe(9);
    expect(SellsV3Controller::transporteGravado(['peso_bruto' => '12.5000'])['pesoBruto'])->toBe(12.5);
});

it('UC-V430 · Renavam, modalidade, UF de destino e coleta gravam ao criar, ao editar e voltam ao reabrir', function () {
    if (! Schema::hasColumn('transactions', 'data_coleta')) {
        $this->markTestSkipped('Migration do transporte complementar não rodou nesta base.');
    }
    [$id, $produto, $linha] = v3trpOrcamento($this, [
        'renavam' => '1234-5678-901', 'modalidade_transporte' => 'Motoboy', 'uf_destino_transporte' => 'rs',
        'codigo_coleta' => 'COL-77', 'data_coleta' => '2026-12-20',
    ]);
    $criada = DB::table('transactions')->where('id', $id)->first();
    expect($criada->renavam)->toBe('12345678901')
        ->and($criada->modalidade_transporte)->toBe('Motoboy')
        ->and($criada->uf_destino_transporte)->toBe('RS')
        ->and($criada->codigo_coleta)->toBe('COL-77')
        ->and((string) $criada->data_coleta)->toStartWith('2026-12-20');

    $this->get("/sells/{$id}/edit-v3")->assertOk()->assertInertia(fn ($page) => $page
        ->where('edicao.inicio.transporte.renavam', '12345678901')
        ->where('edicao.inicio.transporte.modalidade', 'Motoboy')
        ->where('edicao.inicio.transporte.ufDestino', 'RS')
        ->where('edicao.inicio.transporte.codigoColeta', 'COL-77')
        ->where('edicao.inicio.transporte.dataColeta', '20/12/2026')
        ->etc());

    $this->put("/pos/{$id}", v3trpEdicao($id, $produto, $linha, v3trpTransporte([
        'renavam' => '', 'modalidade_transporte' => 'Frota própria', 'uf_destino_transporte' => 'SC',
        'codigo_coleta' => 'COL-88', 'data_coleta' => '31/02/2026',
    ])));
    $editada = DB::table('transactions')->where('id', $id)->first();
    expect($editada->renavam)->toBeNull()
        ->and($editada->modalidade_transporte)->toBe('Frota própria')
        ->and($editada->uf_destino_transporte)->toBe('SC')
        ->and($editada->codigo_coleta)->toBe('COL-88')
        ->and($editada->data_coleta)->toBeNull(); // 31/02 não existe: não grava data inventada
});

it('UC-V430 · a data da coleta só aceita data que existe', function () {
    expect(\App\Utils\TransactionUtil::dataDaColeta('20/12/2026'))->toBe('2026-12-20')
        ->and(\App\Utils\TransactionUtil::dataDaColeta('2026-12-20'))->toBe('2026-12-20')
        ->and(\App\Utils\TransactionUtil::dataDaColeta('31/02/2026'))->toBeNull()
        ->and(\App\Utils\TransactionUtil::dataDaColeta('amanhã'))->toBeNull()
        ->and(\App\Utils\TransactionUtil::dataDaColeta(''))->toBeNull();
});

it('UC-V434 · ANTT, marca dos volumes e previsão de entrega gravam ao criar, ao editar e voltam ao reabrir', function () {
    if (! Schema::hasColumn('transactions', 'marca_volumes')) {
        $this->markTestSkipped('Migration de ANTT e marca dos volumes não rodou nesta base.');
    }
    [$id, $produto, $linha] = v3trpOrcamento($this, [
        'rntc' => ' 41120487 ', 'marca_volumes' => 'Gráfica Teste', 'previsao_entrega' => '2026-12-22',
    ]);
    $criada = DB::table('transactions')->where('id', $id)->first();
    expect($criada->rntc)->toBe('41120487')
        ->and($criada->marca_volumes)->toBe('Gráfica Teste')
        ->and((string) $criada->delivery_date)->toStartWith('2026-12-22')
        ->and((float) $criada->final_total)->toBe(10.0);

    $this->get("/sells/{$id}/edit-v3")->assertOk()->assertInertia(fn ($page) => $page
        ->where('edicao.inicio.transporte.rntc', '41120487')
        ->where('edicao.inicio.transporte.marca', 'Gráfica Teste')
        ->where('edicao.inicio.transporte.previsaoEntrega', '22/12/2026')
        ->etc());

    $this->put("/pos/{$id}", v3trpEdicao($id, $produto, $linha, v3trpTransporte([
        'rntc' => '', 'marca_volumes' => 'Loja Centro', 'previsao_entrega' => '31/02/2027',
    ])));
    $editada = DB::table('transactions')->where('id', $id)->first();
    expect($editada->rntc)->toBeNull()
        ->and($editada->marca_volumes)->toBe('Loja Centro')
        ->and($editada->delivery_date)->toBeNull() // 31/02 não existe: não grava data inventada
        ->and((float) $editada->final_total)->toBe(10.0);
});

it('UC-V434 · venda sem as chaves novas não mexe na previsão de entrega gravada (controle)', function () {
    [$id, $produto, $linha] = v3trpOrcamento($this, ['previsao_entrega' => '22/12/2026']);
    expect((string) DB::table('transactions')->where('id', $id)->value('delivery_date'))->toStartWith('2026-12-22');

    $this->put("/pos/{$id}", v3trpEdicao($id, $produto, $linha, v3trpTransporte()));
    expect((string) DB::table('transactions')->where('id', $id)->value('delivery_date'))->toStartWith('2026-12-22');
});

/** Usuário do business dado, só para este teste (a transação é revertida). */
function v3trpUsuario(int $bizId, string $nome): int
{
    return User::factory()->create([
        'business_id' => $bizId, 'user_type' => 'user', 'is_cmmsn_agnt' => 0,
        'surname' => null, 'first_name' => $nome, 'last_name' => 'de Teste',
    ])->id;
}

it('UC-V435 · o entregador grava ao criar, troca ao editar e volta ao reabrir', function () {
    $um = v3trpUsuario($this->bizId, 'Entregador Um');
    $dois = v3trpUsuario($this->bizId, 'Entregador Dois');

    [$id, $produto, $linha] = v3trpOrcamento($this, ['entregador_id' => (string) $um]);
    $criada = DB::table('transactions')->where('id', $id)->first();
    expect((int) $criada->delivery_person)->toBe($um)
        ->and((float) $criada->final_total)->toBe(10.0);

    $this->get("/sells/{$id}/edit-v3")->assertOk()->assertInertia(fn ($page) => $page
        ->where('edicao.inicio.transporte.entregadorId', (string) $um)
        ->missing('edicao.inicio.transporte.entregadorNome')
        ->etc());

    $this->put("/pos/{$id}", v3trpEdicao($id, $produto, $linha, v3trpTransporte(['entregador_id' => (string) $dois])));
    $editada = DB::table('transactions')->where('id', $id)->first();
    expect((int) $editada->delivery_person)->toBe($dois)
        ->and((float) $editada->final_total)->toBe(10.0);

    $this->put("/pos/{$id}", v3trpEdicao($id, $produto, $linha, v3trpTransporte(['entregador_id' => ''])));
    expect(DB::table('transactions')->where('id', $id)->value('delivery_person'))->toBeNull();
});

it('UC-V435 · [T0] usuário de outra empresa não entra como entregador', function () {
    $outra = (int) DB::table('business')->where('id', '!=', $this->bizId)->where('id', '!=', 4)->orderBy('id')->value('id');
    if ($outra === 0) {
        $this->markTestSkipped('Só há um business nesta base.');
    }
    $alheio = v3trpUsuario($outra, 'Pessoa de Outra Empresa');

    [$id] = v3trpOrcamento($this, ['entregador_id' => (string) $alheio]);
    expect(DB::table('transactions')->where('id', $id)->value('delivery_person'))->toBeNull();
});

it('UC-V435 · entregador excluído do cadastro volta com o nome e não se perde ao salvar', function () {
    $um = v3trpUsuario($this->bizId, 'Entregador Antigo');
    [$id, $produto, $linha] = v3trpOrcamento($this, ['entregador_id' => (string) $um]);
    User::findOrFail($um)->delete();

    $this->get("/sells/{$id}/edit-v3")->assertOk()->assertInertia(fn ($page) => $page
        ->where('edicao.inicio.transporte.entregadorId', (string) $um)
        ->where('edicao.inicio.transporte.entregadorNome', 'Entregador Antigo de Teste')
        ->etc());

    $this->put("/pos/{$id}", v3trpEdicao($id, $produto, $linha, v3trpTransporte(['entregador_id' => (string) $um])));
    expect((int) DB::table('transactions')->where('id', $id)->value('delivery_person'))->toBe($um);
});

it('UC-V435 · quem não manda a chave nova não mexe no entregador gravado (controle)', function () {
    $um = v3trpUsuario($this->bizId, 'Entregador Um');
    [$id, $produto, $linha] = v3trpOrcamento($this, ['entregador_id' => (string) $um]);

    $this->put("/pos/{$id}", v3trpEdicao($id, $produto, $linha, v3trpTransporte()));
    expect((int) DB::table('transactions')->where('id', $id)->value('delivery_person'))->toBe($um);
});

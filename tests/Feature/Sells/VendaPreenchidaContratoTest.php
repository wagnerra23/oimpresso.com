<?php

declare(strict_types=1);

use App\Services\Sells\VendaPreenchida;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * @covers-us US-SELL-080
 *
 * UC-SPRE-01..06 (resources/js/Pages/Sells/Create.casos.md) — venda aberta com cliente e
 * produto pré-preenchidos por query string (`?contact_id=&product_id=&qty=&origem=`), a porta
 * do "Renovar pacote" do Fisio (US-FISIO-022).
 *
 * Tier 0 (ADR 0093): contato e produto só do business da sessão; id de outra empresa é
 * ignorado e não vaza nada. VALOR: a linha chega pelo MESMO preço que o operador teria ao
 * adicionar o produto à mão (filterProduct + variation_group_price ?? selling_price) — prova
 * por dois caminhos no UC-SPRE-03 (preço base e preço do grupo, conferidos contra o que foi
 * gravado nas tabelas de preço).
 *
 * Tenant 98 (ADR 0358). Nunca biz=4.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente (sqlite :memory: ou DB vazio) — roda na lane MySQL.');
    }

    $this->bizId = EstoqueFixture::businessId();
    $this->locationId = EstoqueFixture::locationId($this->bizId);
    $this->contactId = (int) DB::table('contacts')->where('business_id', $this->bizId)
        ->whereIn('type', ['customer', 'both'])->whereNull('deleted_at')->orderBy('id')->value('id');
    $this->user = User::where('business_id', $this->bizId)->orderBy('id')->first();
    if (! $this->user || $this->contactId === 0) {
        $this->markTestSkipped('Sem user ou cliente no business seeded.');
    }
});

/** Produto vendável no local do teste, com preço base conhecido. */
function vendaPreenchidaProduto(int $bizId, int $locationId, float $preco): array
{
    $produto = EstoqueFixture::singleProduct($bizId);
    $variacao = $produto->variationId();
    DB::table('variations')->where('id', $variacao)->update(['sell_price_inc_tax' => $preco]);
    DB::table('product_locations')->insert(['product_id' => $produto->productId, 'location_id' => $locationId]);

    return ['product_id' => $produto->productId, 'variation_id' => $variacao];
}

/** Abre a tela por /pos/create (Inertia) com a query dada. */
function vendaPreenchidaAbrir(object $test, string $query = ''): \Illuminate\Testing\TestResponse
{
    $business = \App\Business::findOrFail($test->bizId);
    $business->date_format = 'd/m/Y';
    $business->time_format = 24;
    $test->actingAs($test->user);
    session(['user.business_id' => $test->bizId, 'user.id' => $test->user->id, 'business' => $business]);

    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    Permission::findOrCreate('sell.create', 'web');
    $test->user->givePermissionTo('sell.create');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    DB::table('cash_registers')->insert([
        'business_id' => $test->bizId,
        'location_id' => $test->locationId,
        'user_id' => $test->user->id,
        'status' => 'open',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $manifest = public_path('build-inertia/manifest.json');

    $resposta = $test->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
    ])->get('/pos/create'.($query !== '' ? '?'.$query : ''));

    \PHPUnit\Framework\Assert::assertSame(200, $resposta->status(), 'GET /pos/create não abriu a tela: HTTP '.$resposta->status().' '.mb_substr((string) $resposta->getContent(), 0, 300));

    return $resposta;
}

it('UC-SPRE-01 · sem parâmetros a tela de venda abre como sempre (prefill nulo, carrinho vazio)', function () {
    $resposta = vendaPreenchidaAbrir($this);

    expect($resposta->json('component'))->toBe('Sells/Create');
    expect($resposta->json('props.prefill'))->toBeNull();
});

it('UC-SPRE-02 · cliente e produto da própria empresa chegam preenchidos, com a quantidade do link', function () {
    $p = vendaPreenchidaProduto($this->bizId, $this->locationId, 80.0);

    $resposta = vendaPreenchidaAbrir($this, http_build_query([
        'contact_id' => $this->contactId,
        'product_id' => $p['product_id'],
        'qty' => '3',
        'origem' => 'fisio_pacote:12',
    ]));

    $prefill = $resposta->json('props.prefill');
    expect($prefill['cliente']['id'])->toBe($this->contactId);
    expect($prefill['itens'])->toHaveCount(1);
    expect($prefill['itens'][0]['product_id'])->toBe($p['product_id']);
    expect($prefill['itens'][0]['variation_id'])->toBe($p['variation_id']);
    expect((float) $prefill['itens'][0]['quantity'])->toBe(3.0);
    expect($prefill['origem'])->toBe('fisio_pacote:12');
    expect($prefill['avisos'])->toBe([]);

    // Sem grupo de preço na abertura, a linha vale o preço base gravado na variação.
    if ($resposta->json('props.defaultPriceGroupId') === null) {
        expect((float) $prefill['itens'][0]['unit_price'])->toBe(80.0);
    }
});

it('UC-SADI-02 · o cliente do link chega com o crédito dele, para a venda abater sozinha', function () {
    DB::table('contacts')->where('id', $this->contactId)->update(['balance' => '60.0000']);

    $prefill = vendaPreenchidaAbrir($this, http_build_query(['contact_id' => $this->contactId]))->json('props.prefill');

    expect($prefill['cliente']['id'])->toBe($this->contactId);
    expect((float) $prefill['cliente']['balance'])->toBe(60.0);
});

it('UC-SPRE-03 · o preço da linha é o mesmo da busca manual: base sem grupo, preço do grupo com grupo', function () {
    $p = vendaPreenchidaProduto($this->bizId, $this->locationId, 123.45);
    $grupo = (int) DB::table('selling_price_groups')->insertGetId([
        'name' => 'SPRE-'.uniqid(), 'business_id' => $this->bizId, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('variation_group_prices')->insert([
        'variation_id' => $p['variation_id'], 'price_group_id' => $grupo,
        'price_inc_tax' => 99.9, 'price_type' => 'fixed', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $servico = app(VendaPreenchida::class);
    $query = ['product_id' => (string) $p['product_id']];

    // Caminho 1: o serviço que a tela usa.
    $semGrupo = $servico->paraTela($this->bizId, $query, $this->locationId, null);
    $comGrupo = $servico->paraTela($this->bizId, $query, $this->locationId, $grupo);

    // Caminho 2: o número gravado nas tabelas de preço (variations / variation_group_prices).
    $base = (float) DB::table('variations')->where('id', $p['variation_id'])->value('sell_price_inc_tax');
    $doGrupo = (float) DB::table('variation_group_prices')->where('variation_id', $p['variation_id'])
        ->where('price_group_id', $grupo)->value('price_inc_tax');

    expect((float) $semGrupo['itens'][0]['unit_price'])->toBe($base)->toBe(123.45);
    expect((float) $comGrupo['itens'][0]['unit_price'])->toBe($doGrupo)->toBe(99.9);
});

it('UC-SPRE-04 · cliente e produto de OUTRA empresa são ignorados e nada deles chega à tela', function () {
    $outroBiz = EstoqueFixture::secondBusinessId();
    if ($outroBiz === null) {
        $this->markTestSkipped('Sem 2º business semeado pro adversário cross-tenant.');
    }

    $contatoAlheio = (int) DB::table('contacts')->insertGetId([
        'business_id' => $outroBiz, 'type' => 'customer', 'name' => 'Paciente Alheio SPRE', 'mobile' => '0',
        'created_by' => EstoqueFixture::userId($outroBiz), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $produtoAlheio = EstoqueFixture::singleProduct($outroBiz);
    $nomeAlheio = (string) DB::table('products')->where('id', $produtoAlheio->productId)->value('name');

    $resposta = vendaPreenchidaAbrir($this, http_build_query([
        'contact_id' => $contatoAlheio,
        'product_id' => $produtoAlheio->productId,
    ]));

    $prefill = $resposta->json('props.prefill');
    expect($prefill['cliente'])->toBeNull();
    expect($prefill['itens'])->toBe([]);
    expect($prefill['avisos'])->toBe([VendaPreenchida::AVISO_CLIENTE, VendaPreenchida::AVISO_PRODUTO]);

    $corpo = (string) $resposta->getContent();
    expect(str_contains($corpo, 'Paciente Alheio SPRE'))->toBeFalse();
    expect(str_contains($corpo, $nomeAlheio))->toBeFalse();
});

it('UC-SPRE-05 · produto inexistente ou id malformado é ignorado, com aviso', function () {
    $servico = app(VendaPreenchida::class);
    $inexistente = (int) DB::table('products')->max('id') + 100000;

    foreach ([(string) $inexistente, 'abc', '-1', '0', '1 OR 1=1'] as $id) {
        $r = $servico->paraTela($this->bizId, ['product_id' => $id], $this->locationId, null);
        expect($r['itens'])->toBe([]);
        expect($r['avisos'])->toBe([VendaPreenchida::AVISO_PRODUTO]);
    }

    // Produto da empresa que não está no local da venda também não entra.
    $foraDoLocal = EstoqueFixture::singleProduct($this->bizId);
    $r = $servico->paraTela($this->bizId, ['product_id' => (string) $foraDoLocal->productId], $this->locationId, null);
    expect($r['itens'])->toBe([]);
});

it('UC-SPRE-06 · a origem válida é gravada só na venda da própria empresa; origem inválida não grava', function () {
    if (! Schema::hasColumn('transactions', 'origem')) {
        $this->markTestSkipped('Coluna transactions.origem ausente — rode a migration 2026_12_01_110100.');
    }

    $nova = fn (int $biz) => (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'type' => 'sell', 'status' => 'final',
        'location_id' => EstoqueFixture::locationId($biz), 'payment_status' => 'due',
        'transaction_date' => now(), 'total_before_tax' => 0, 'final_total' => 0, 'essentials_duration' => 0,
        'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now(),
    ]);

    $venda = $nova($this->bizId);
    VendaPreenchida::gravarOrigem($this->bizId, $venda, 'fisio_pacote:12');
    expect(DB::table('transactions')->where('id', $venda)->value('origem'))->toBe('fisio_pacote:12');

    $semOrigem = $nova($this->bizId);
    VendaPreenchida::gravarOrigem($this->bizId, $semOrigem, "fisio_pacote:12'; drop table x");
    expect(DB::table('transactions')->where('id', $semOrigem)->value('origem'))->toBeNull();

    $outroBiz = EstoqueFixture::secondBusinessId();
    if ($outroBiz !== null) {
        $alheia = $nova($outroBiz);
        // Business da sessão errado para a venda: não grava.
        VendaPreenchida::gravarOrigem($this->bizId, $alheia, 'fisio_pacote:12');
        expect(DB::table('transactions')->where('id', $alheia)->value('origem'))->toBeNull();
    }
});

it('UC-SCLI-02 · /sells/create diz se o usuário pode cadastrar cliente', function () {
    $abrir = function (array $permissoes) {
        $id = DB::table('users')->insertGetId([
            'first_name' => 'SCLI', 'username' => 'scli_'.uniqid(), 'password' => bcrypt('ci'),
            'business_id' => $this->bizId, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $user = User::findOrFail($id);
        foreach (array_merge(['direct_sell.access', 'access_all_locations'], $permissoes) as $permissao) {
            Permission::findOrCreate($permissao, 'web');
            $user->givePermissionTo($permissao);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $business = \App\Business::findOrFail($this->bizId);
        $business->date_format = 'd/m/Y';
        $business->time_format = 24;
        $this->actingAs($user);
        session(['user.business_id' => $this->bizId, 'user.id' => $user->id, 'business' => $business]);
        $manifest = public_path('build-inertia/manifest.json');
        $resposta = $this->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
        ])->get('/sells/create');
        $resposta->assertStatus(200);

        return $resposta->json('props.permissions.criarCliente');
    };

    expect($abrir([]))->toBeFalse()
        ->and($abrir(['customer.create']))->toBeTrue();
});

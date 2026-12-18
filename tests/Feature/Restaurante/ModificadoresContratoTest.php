<?php

declare(strict_types=1);
// Cobre UC-MODIF-01, UC-MODIF-02, UC-MODIF-03, UC-MODIF-04, UC-MODIF-05, UC-MODIF-06, UC-MODIF-07 (Restaurante/Modificadores/Index.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Thread restaurante/playbook/02, F3 — /modules/modifiers em Inertia atrás da flag useV2RestauranteModificadores.
 *
 * A flag é ligada pelo override de ambiente (`feature-flags.forced_on`, inerte em produção).
 * A Blade está travada em ModificadoresBaselineTest. Tenant de teste 98 x cliente fictício 99 (ADR 0358).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    // As telas moram no Modules/Restaurante, atrás do pacote (ADR 0503).
    \Tests\Support\RestaurantePacote::ligar();

    if (! Schema::hasTable('res_product_modifier_sets') || ! Schema::hasColumn('transactions', 'essentials_duration')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->versaoInertia = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
});

function modContrEntrar($teste, array $permissoes): \App\User
{
    $user = $teste->usuarioComPermissoes($permissoes, $teste->business);
    $teste->actingAs($user);
    session(['user.business_id' => $teste->business->id, 'user.id' => $user->id, 'business.id' => $teste->business->id]);

    return $user;
}

function modContrProduto(int $businessId, int $criador, string $nome, string $tipo = 'single'): int
{
    return DB::table('products')->insertGetId([
        'name' => $nome, 'business_id' => $businessId, 'type' => $tipo, 'tax_type' => 'inclusive',
        'sku' => 'MODC-'.uniqid(), 'created_by' => $criador, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function modContrConjunto(int $businessId, int $criador, string $nome, array $modificadores): int
{
    $id = modContrProduto($businessId, $criador, $nome, 'modifier');
    $pv = DB::table('product_variations')->insertGetId(['name' => 'DUMMY', 'product_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
    foreach ($modificadores as $m) {
        DB::table('variations')->insert([
            'name' => $m, 'product_id' => $id, 'product_variation_id' => $pv, 'sub_sku' => 'MODCV-'.uniqid(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    return $id;
}

function modContrInertia($teste, array $extra = []): \Illuminate\Testing\TestResponse
{
    return $teste->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => $teste->versaoInertia, 'X-Requested-With' => 'XMLHttpRequest',
    ] + $extra)->get('/modules/modifiers');
}

function modContrFlagDesligada(): void
{
    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function isOn(string $flag, array $attrs = []): bool
        {
            return $flag === 'useV2RestauranteModificadores' ? false : parent::isOn($flag, $attrs);
        }
    });
}

test('UC-MODIF-01 com a flag ligada, GET /modules/modifiers renderiza Inertia (não a DataTable)', function () {
    config(['feature-flags.forced_on' => 'useV2RestauranteModificadores']);
    modContrEntrar($this, ['product.view']);

    $r = modContrInertia($this);

    $r->assertOk();
    expect($r->json('component'))->toBe('Restaurante/Modificadores/Index');
});

test('UC-MODIF-02 com a flag desligada, ou com ?classico=1, GET /modules/modifiers segue na Blade', function () {
    modContrEntrar($this, ['product.view']);
    modContrFlagDesligada();
    $this->get('/modules/modifiers')->assertOk()->assertViewIs('restaurant.modifier_sets.index');

    app()->forgetInstance(\App\Services\FeatureFlagService::class);
    config(['feature-flags.forced_on' => 'useV2RestauranteModificadores']);
    $this->get('/modules/modifiers?classico=1')->assertOk()->assertViewIs('restaurant.modifier_sets.index');
});

test('UC-MODIF-03 Tier 0 — meus conjuntos, com modificadores e só os produtos do meu negócio', function () {
    config(['feature-flags.forced_on' => 'useV2RestauranteModificadores']);
    $user = modContrEntrar($this, ['product.view']);
    $outro = $this->seededSupportClientTenant();

    $meu = modContrConjunto($this->business->id, $user->id, 'Acabamento '.uniqid(), ['Bastão', 'Ilhós']);
    $alheio = modContrConjunto($outro->id, $user->id, 'Alheio '.uniqid(), ['X']);
    $produtoMeu = 'Banner '.uniqid();
    $produtoAlheio = 'Alheio '.uniqid();
    DB::table('res_product_modifier_sets')->insert([
        ['modifier_set_id' => $meu, 'product_id' => modContrProduto($this->business->id, $user->id, $produtoMeu)],
        ['modifier_set_id' => $meu, 'product_id' => modContrProduto($outro->id, $user->id, $produtoAlheio)],
    ]);

    $r = modContrInertia($this, ['X-Inertia-Partial-Component' => 'Restaurante/Modificadores/Index', 'X-Inertia-Partial-Data' => 'conjuntos']);
    $r->assertOk();
    $conjuntos = collect($r->json('props.conjuntos') ?? [])->keyBy('id');

    expect($conjuntos->has($alheio))->toBeFalse();
    expect($conjuntos[$meu]['modificadores'])->toBe(['Bastão', 'Ilhós']);
    expect($conjuntos[$meu]['produtos'])->toBe([$produtoMeu]);
});

test('UC-MODIF-04 quem só cadastra também vê a lista; quem só vê não gerencia', function () {
    config(['feature-flags.forced_on' => 'useV2RestauranteModificadores']);

    modContrEntrar($this, ['product.create']);
    $r = modContrInertia($this);
    $r->assertOk();
    expect($r->json('component'))->toBe('Restaurante/Modificadores/Index');
    expect($r->json('props.pode_gerenciar'))->toBeTrue();

    modContrEntrar($this, ['product.view']);
    expect(modContrInertia($this)->json('props.pode_gerenciar'))->toBeFalse();
});

/** Chamada JSON como a gaveta faz (fetch com X-Requested-With e Accept JSON). */
function modContrAjax($teste, string $metodo, string $url, array $dados = []): \Illuminate\Testing\TestResponse
{
    $teste->flushHeaders();

    return $teste->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->json($metodo, $url, $dados);
}

/** Preços gravados de um conjunto, por nome do modificador, como float. */
function modContrPrecos(int $conjunto): array
{
    return DB::table('variations')->where('product_id', $conjunto)->whereNull('deleted_at')->orderBy('id')
        ->get(['name', 'sell_price_inc_tax', 'default_sell_price', 'dpp_inc_tax'])
        ->mapWithKeys(fn ($v) => [$v->name => [(float) $v->sell_price_inc_tax, (float) $v->default_sell_price, (float) $v->dpp_inc_tax]])
        ->all();
}

/*
 * REGRA MESTRE DE VALOR — dupla prova do preço. A gaveta manda o preço como o TEXTO digitado (igual ao input da
 * Blade) e o ProductUtil o lê com Util::num_uf. Cada caso é conferido por dois caminhos independentes:
 *   (a) o valor esperado calculado À MÃO, escrito literal na tabela;
 *   (b) Util::num_uf aplicado ao mesmo texto — o que a Blade gravaria pelo mesmo store.
 * Os dois têm de bater com o que ficou no banco, nas três colunas de preço que o store preenche.
 */
dataset('precosDigitados', [
    'vírgula decimal'          => ['2,50', 2.50],
    'milhar e vírgula'         => ['1.234,56', 1234.56],
    'ponto com 2 casas'        => ['80.00', 80.00],
    'ponto com 3 casas = mil'  => ['25.000', 25000.00],
    'inteiro'                  => ['7', 7.00],
    'símbolo de moeda'         => ['R$ 3,90', 3.90],
]);

test('UC-MODIF-05 Tier 0 — a gaveta cria o conjunto no meu negócio, com o preço lido como na Blade', function (string $texto, float $aMao) {
    modContrEntrar($this, ['product.create', 'product.view']);
    $nome = 'Extras '.uniqid();

    modContrAjax($this, 'POST', '/modules/modifiers', [
        'name' => $nome, 'modifier_name' => ['Ilhós'], 'modifier_price' => [$texto],
    ])->assertOk()->assertJson(['success' => 1]);

    $conjunto = (int) DB::table('products')->where('name', $nome)->value('id');
    expect(DB::table('products')->where('id', $conjunto)->value('business_id'))->toBe($this->business->id);
    $pelaBlade = app(\App\Utils\Util::class)->num_uf($texto);
    expect($pelaBlade)->toBe($aMao);
    expect(modContrPrecos($conjunto))->toBe(['Ilhós' => [$aMao, $aMao, $aMao]]);
})->with('precosDigitados');

test('UC-MODIF-05 sem nome, sem modificador ou com preço sem número a gaveta recebe o erro do campo (422)', function () {
    modContrEntrar($this, ['product.create']);

    modContrAjax($this, 'POST', '/modules/modifiers', ['name' => '', 'modifier_name' => ['A'], 'modifier_price' => ['1']])
        ->assertStatus(422)->assertJsonValidationErrors(['name']);
    modContrAjax($this, 'POST', '/modules/modifiers', ['name' => 'X', 'modifier_name' => [], 'modifier_price' => []])
        ->assertStatus(422)->assertJsonValidationErrors(['modifier_name']);
    modContrAjax($this, 'POST', '/modules/modifiers', ['name' => 'X', 'modifier_name' => ['A'], 'modifier_price' => ['abc']])
        ->assertStatus(422)->assertJsonValidationErrors(['modifier_price.0']);
});

test('UC-MODIF-06 Tier 0 — editar pela gaveta: salvar sem mexer não muda o preço, e o conjunto alheio não abre', function () {
    modContrEntrar($this, ['product.create', 'product.update', 'product.view']);
    $nome = 'Editar '.uniqid();
    modContrAjax($this, 'POST', '/modules/modifiers', [
        'name' => $nome, 'modifier_name' => ['Bastão', 'Ilhós', 'Laminação'], 'modifier_price' => ['2,5', '12,345', '1.234,56'],
    ])->assertOk()->assertJson(['success' => 1]);
    $conjunto = (int) DB::table('products')->where('name', $nome)->value('id');
    $antes = modContrPrecos($conjunto);
    expect(array_map(fn ($p) => $p[0], $antes))->toBe(['Bastão' => 2.5, 'Ilhós' => 12.345, 'Laminação' => 1234.56]);

    // A gaveta abre o conjunto em JSON, com o preço como o banco guarda.
    $json = modContrAjax($this, 'GET', "/modules/modifiers/{$conjunto}/edit")->assertOk()->json();
    expect(collect($json['modificadores'])->pluck('nome')->all())->toBe(['Bastão', 'Ilhós', 'Laminação']);

    // O que a gaveta reenvia ao salvar sem mexer: precoParaTela() do texto do banco (travado em
    // tests/js/restaurante-modificador-preco.test.ts) — "2.5000" → "2,5", "12.3450" → "12,345", "1234.5600" → "1234,56".
    $paraTela = fn (string $banco) => (fn ($p) => isset($p[1]) && rtrim($p[1], '0') !== '' ? $p[0].','.rtrim($p[1], '0') : $p[0])(explode('.', $banco));
    $ids = collect($json['modificadores'])->pluck('id');
    modContrAjax($this, 'PUT', "/modules/modifiers/{$conjunto}", [
        'name' => $nome,
        'modifier_name_edit' => collect($json['modificadores'])->mapWithKeys(fn ($m) => [$m['id'] => $m['nome']])->all(),
        'modifier_price_edit' => collect($json['modificadores'])->mapWithKeys(fn ($m) => [$m['id'] => $paraTela($m['preco'])])->all(),
    ])->assertOk()->assertJson(['success' => 1]);
    expect(modContrPrecos($conjunto))->toBe($antes);

    // Mudar um preço e incluir uma linha nova: o resto fica igual.
    modContrAjax($this, 'PUT', "/modules/modifiers/{$conjunto}", [
        'name' => $nome,
        'modifier_name_edit' => [$ids[0] => 'Bastão', $ids[1] => 'Ilhós', $ids[2] => 'Laminação'],
        'modifier_price_edit' => [$ids[0] => '3,10', $ids[1] => '12,345', $ids[2] => '1234,56'],
        'modifier_name' => ['Instalação'], 'modifier_price' => ['150,00'],
    ])->assertOk()->assertJson(['success' => 1]);
    expect(array_map(fn ($p) => $p[0], modContrPrecos($conjunto)))
        ->toBe(['Bastão' => 3.1, 'Ilhós' => 12.345, 'Laminação' => 1234.56, 'Instalação' => 150.0]);

    $outro = $this->seededSupportClientTenant();
    $alheio = modContrConjunto($outro->id, 1, 'Alheio '.uniqid(), ['X']);
    modContrAjax($this, 'GET', "/modules/modifiers/{$alheio}/edit")->assertNotFound();
    modContrAjax($this, 'PUT', "/modules/modifiers/{$alheio}", ['name' => 'Tomado', 'modifier_name' => ['Y'], 'modifier_price' => ['1']])
        ->assertOk()->assertJson(['success' => 0]);
    expect(DB::table('products')->where('id', $alheio)->value('name'))->not->toBe('Tomado');
});

test('UC-MODIF-07 Tier 0 — excluir tira só o conjunto do meu negócio, e cada ação pede a sua permissão', function () {
    $user = modContrEntrar($this, ['product.delete', 'product.view']);
    $meu = modContrConjunto($this->business->id, $user->id, 'Sai '.uniqid(), ['A']);
    $outro = $this->seededSupportClientTenant();
    $alheio = modContrConjunto($outro->id, $user->id, 'Fica '.uniqid(), ['B']);

    modContrAjax($this, 'DELETE', "/modules/modifiers/{$meu}")->assertOk()->assertJson(['success' => 1]);
    modContrAjax($this, 'DELETE', "/modules/modifiers/{$alheio}")->assertOk();
    expect(DB::table('products')->where('id', $meu)->exists())->toBeFalse();
    expect(DB::table('products')->where('id', $alheio)->exists())->toBeTrue();

    config(['feature-flags.forced_on' => 'useV2RestauranteModificadores']);
    $this->flushHeaders();
    $props = modContrInertia($this)->json('props');
    expect([$props['pode_criar'], $props['pode_editar'], $props['pode_excluir']])->toBe([false, false, true]);
});

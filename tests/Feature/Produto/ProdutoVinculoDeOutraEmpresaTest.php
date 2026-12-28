<?php

declare(strict_types=1);

// Cobre UC-PCAD-35 (Create.casos.md), UC-PEDIT-38 (Edit.casos.md) e UC-PIDX-59 (Index.casos.md) —
// resources/js/Pages/Produto. G-2 rastreabilidade caso↔teste (ADR 0264).

use App\Product;
use App\Variation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * O produto só se liga a cadastro da própria empresa: categoria, marca, unidade, garantia, imposto,
 * local do negócio, componente do kit e a variação do kit.
 *
 * ÂNCORA (contrato, não implementação): ADR 0093 (isolamento entre empresas, Tier 0) + CU-PROD-10.1 do
 * SDD. No Editar só se confere o que mudou: vínculo antigo já gravado não impede de editar o resto.
 *
 * ⛔ Tenant 98 (ADR 0358) contra o vizinho fictício 99. NUNCA biz=4.
 * ⚠️ SKIP sem schema MySQL: leia assertions, não "0 failed" (LC-13).
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente — roda na lane MySQL / CT 100.');
    }
    try {
        $this->business = $this->seededTenant();
        $this->vizinho = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente — rode com DB_CONNECTION=mysql no CT 100.');
    }
    $this->user = \App\User::where('business_id', $this->business->id)->first();
    if (! $this->user) {
        $this->markTestSkipped('Sem user no business seeded.');
    }
    $this->actingAs($this->user);
    session(['user.business_id' => $this->business->id, 'user.id' => $this->user->id, 'business.id' => $this->business->id]);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    foreach (['product.create', 'product.update', 'access_all_locations'] as $permissao) {
        Permission::findOrCreate($permissao, 'web');
        $this->user->givePermissionTo($permissao);
    }
});

/** Um cadastro auxiliar da empresa. A coluna `tax` aponta para `tax_rates`; as outras, para a tabela do nome. */
function vincCadastro(int $biz, string $campo): int
{
    $nome = 'VINC ' . $campo . ' ' . uniqid();
    $dono = EstoqueFixture::userId($biz);
    $base = ['business_id' => $biz, 'name' => $nome, 'created_at' => now(), 'updated_at' => now()];

    return (int) match ($campo) {
        'category_id', 'sub_category_id' => DB::table('categories')->insertGetId($base + ['parent_id' => 0, 'created_by' => $dono, 'category_type' => 'product']),
        'brand_id' => DB::table('brands')->insertGetId($base + ['created_by' => $dono]),
        'warranty_id' => DB::table('warranties')->insertGetId($base + ['duration' => 1, 'duration_type' => 'months']),
        'tax' => DB::table('tax_rates')->insertGetId($base + ['amount' => 10, 'created_by' => $dono]),
        'unit_id', 'secondary_unit_id' => DB::table('units')->insertGetId(['business_id' => $biz, 'actual_name' => $nome, 'short_name' => 'vn', 'allow_decimal' => 1, 'created_by' => $dono, 'created_at' => now(), 'updated_at' => now()]),
    };
}

function vincNovo(int $biz, string $nome, array $extra = []): array
{
    return $extra + [
        'name' => $nome, 'sku' => '', 'type' => 'single', 'unit_id' => EstoqueFixture::unitId($biz),
        'tax_type' => 'exclusive', 'barcode_type' => 'C128', 'enable_stock' => 1,
        'single_dpp' => '10,00', 'single_dpp_inc_tax' => '10,00', 'profit_percent' => '0', 'single_dsp' => '20,00', 'single_dsp_inc_tax' => '20,00',
    ];
}

function vincEditar(Product $p, array $extra = []): array
{
    return $extra + [
        'name' => $p->name, 'sku' => $p->sku, 'brand_id' => $p->brand_id ?? '', 'unit_id' => $p->unit_id,
        'category_id' => $p->category_id ?? '', 'sub_category_id' => $p->sub_category_id ?? '', 'tax' => $p->tax ?? '',
        'tax_type' => $p->tax_type, 'barcode_type' => $p->barcode_type, 'alert_quantity' => '', 'weight' => '',
        'product_description' => '', 'product_locations' => [], 'warranty_id' => $p->warranty_id ?? '', 'secondary_unit_id' => $p->secondary_unit_id ?? '',
    ];
}

function vincKit(int $biz, int $componente): array
{
    $kit = EstoqueFixture::singleProduct($biz, false);
    DB::table('products')->where('id', $kit->productId)->update(['type' => 'combo']);
    Variation::findOrFail($kit->variationId(0))->update([
        'default_purchase_price' => 10, 'default_sell_price' => 20, 'sell_price_inc_tax' => 20,
        'combo_variations' => [['variation_id' => $componente, 'quantity' => 1, 'unit_id' => EstoqueFixture::unitId($biz)]],
    ]);

    return [Product::findOrFail($kit->productId), $kit->variationId(0)];
}

function vincPrecosDoKit(int $variacaoId, int $componente, int $biz, string $quantidade = '1'): array
{
    return [
        'combo_variation_id' => $variacaoId, 'item_level_purchase_price_total' => '11,00', 'purchase_price_inc_tax' => '11,00',
        'profit_percent' => '0', 'selling_price' => '33,00', 'selling_price_inc_tax' => '33,00',
        'composition_variation_id' => [$componente], 'quantity' => [$quantidade], 'unit' => [EstoqueFixture::unitId($biz)],
    ];
}

const VINC_CAMPOS = ['category_id', 'sub_category_id', 'brand_id', 'unit_id', 'secondary_unit_id', 'warranty_id', 'tax'];

it('UC-PCAD-35 · Novo recusa o imposto de outra empresa e aceita o da própria [T0]', function () {
    $biz = (int) $this->business->id;
    $nome = 'Produto UC-PCAD-35 ' . uniqid();

    $this->post('/products', vincNovo($biz, $nome, ['tax' => vincCadastro((int) $this->vizinho->id, 'tax')]))
        ->assertSessionHasErrors(['tax' => 'O imposto escolhido não é desta empresa.']);
    expect(Product::where('name', $nome)->exists())->toBeFalse();

    $meu = vincCadastro($biz, 'tax');
    $this->post('/products', vincNovo($biz, $nome, ['tax' => $meu]))->assertSessionHasNoErrors();
    expect((int) Product::where('name', $nome)->value('tax'))->toBe($meu);
});

it('UC-PCAD-35 · Novo e cadastro rápido recusam o local do negócio de outra empresa [T0]', function (string $rota) {
    $biz = (int) $this->business->id;
    $alheio = EstoqueFixture::locationId((int) $this->vizinho->id);
    $meu = EstoqueFixture::locationId($biz);
    $nome = 'Produto UC-PCAD-35 local ' . uniqid();

    $this->post($rota, vincNovo($biz, $nome, ['product_locations' => [$meu, $alheio]]))
        ->assertSessionHasErrors(['product_locations' => 'Um dos locais escolhidos não é desta empresa.']);
    expect(Product::where('name', $nome)->exists())->toBeFalse();

    $this->post($rota, vincNovo($biz, $nome, ['product_locations' => [$meu]]))->assertSessionHasNoErrors();
    expect(Product::where('name', $nome)->firstOrFail()->product_locations()->pluck('business_locations.id')->all())->toBe([$meu]);
})->with(['/products', '/products/save_quick_product']);

it('UC-PCAD-35 · Novo recusa kit com componente de outra empresa e aceita o da própria [T0]', function () {
    $biz = (int) $this->business->id;
    $alheio = EstoqueFixture::singleProduct((int) $this->vizinho->id)->variationId(0);
    $meu = EstoqueFixture::singleProduct($biz)->variationId(0);
    $nome = 'Kit UC-PCAD-35 ' . uniqid();
    $kit = fn (int $componente) => vincNovo($biz, $nome, ['type' => 'combo'] + vincPrecosDoKit(0, $componente, $biz));

    $this->post('/products', $kit($alheio))
        ->assertSessionHasErrors(['composition_variation_id' => 'Um dos itens do kit não é desta empresa.']);
    expect(Product::where('name', $nome)->exists())->toBeFalse();

    $this->post('/products', $kit($meu))->assertSessionHasNoErrors();
    $gravado = Variation::where('product_id', Product::where('name', $nome)->value('id'))->firstOrFail();
    expect((int) $gravado->combo_variations[0]['variation_id'])->toBe($meu);
});

it('UC-PEDIT-38 · Editar recusa o vínculo de outra empresa e aceita o da própria [T0]', function (string $campo) {
    $biz = (int) $this->business->id;
    $p = Product::findOrFail(EstoqueFixture::singleProduct($biz, false)->productId);
    $antes = $p->getAttribute($campo);

    $this->put("/products/{$p->id}", vincEditar($p, [$campo => vincCadastro((int) $this->vizinho->id, $campo), 'name' => 'Não pode gravar']))
        ->assertSessionHasErrors([$campo]);
    $depois = Product::findOrFail($p->id);
    expect($depois->getAttribute($campo))->toBe($antes)->and($depois->name)->toBe($p->name);

    $meu = vincCadastro($biz, $campo);
    $this->put("/products/{$p->id}", vincEditar($p, [$campo => $meu]))->assertSessionHasNoErrors();
    expect((int) Product::findOrFail($p->id)->getAttribute($campo))->toBe($meu);
})->with(VINC_CAMPOS);

it('UC-PCAD-35 · UC-PEDIT-38 · texto no lugar do código do cadastro é recusado, não vira "sem vínculo" [T0]', function (string $campo) {
    $biz = (int) $this->business->id;
    $p = Product::findOrFail(EstoqueFixture::singleProduct($biz, false)->productId);
    $this->put("/products/{$p->id}", vincEditar($p, [$campo => 'abc']))->assertSessionHasErrors([$campo]);

    $nome = 'Produto UC-PCAD-35 texto ' . uniqid();
    $this->post('/products', [$campo => 'abc'] + vincNovo($biz, $nome))->assertSessionHasErrors([$campo]);
    expect(Product::where('name', $nome)->exists())->toBeFalse();
})->with(VINC_CAMPOS);

it('UC-PEDIT-38 · vínculo antigo que não mudou não impede de editar o resto', function () {
    $p = Product::findOrFail(EstoqueFixture::singleProduct((int) $this->business->id, false)->productId);
    $antigo = vincCadastro((int) $this->vizinho->id, 'brand_id');
    DB::table('products')->where('id', $p->id)->update(['brand_id' => $antigo]);
    $p->refresh();

    $this->put("/products/{$p->id}", vincEditar($p, ['name' => 'Editado UC-PEDIT-38']))->assertSessionHasNoErrors();
    expect(Product::findOrFail($p->id)->name)->toBe('Editado UC-PEDIT-38');
});

it('UC-PEDIT-38 · Editar recusa o local do negócio de outra empresa e aceita o da própria [T0]', function () {
    $biz = (int) $this->business->id;
    $p = Product::findOrFail(EstoqueFixture::singleProduct($biz, false)->productId);
    $meu = EstoqueFixture::locationId($biz);
    $alheio = EstoqueFixture::locationId((int) $this->vizinho->id);

    $this->put("/products/{$p->id}", vincEditar($p, ['product_locations' => [$meu, $alheio]]))
        ->assertSessionHasErrors(['product_locations']);
    expect($p->product_locations()->count())->toBe(0);

    $this->put("/products/{$p->id}", vincEditar($p, ['product_locations' => [$meu]]))->assertSessionHasNoErrors();
    expect($p->product_locations()->pluck('business_locations.id')->all())->toBe([$meu]);
});

it('UC-PEDIT-38 · Editar o kit não regrava o preço da variação de outra empresa [T0] [V0]', function () {
    $biz = (int) $this->business->id;
    $componente = EstoqueFixture::singleProduct($biz)->variationId(0);
    [$kit, $minha] = vincKit($biz, $componente);
    $alheia = EstoqueFixture::singleProduct((int) $this->vizinho->id)->variationId(0);
    Variation::whereKey($alheia)->update(['default_sell_price' => 60]);

    $this->put("/products/{$kit->id}", vincEditar($kit, vincPrecosDoKit($alheia, $componente, $biz)))
        ->assertSessionHasErrors(['combo_variation_id']);
    expect((float) Variation::findOrFail($alheia)->default_sell_price)->toBe(60.0);

    // Controle positivo: o mesmo envio com a variação do próprio kit grava.
    $this->put("/products/{$kit->id}", vincEditar($kit, vincPrecosDoKit($minha, $componente, $biz)))->assertSessionHasNoErrors();
    expect((float) Variation::findOrFail($minha)->default_sell_price)->toBe(33.0);
});

it('UC-PEDIT-38 · Editar o kit recusa componente de outra empresa [T0]', function () {
    $biz = (int) $this->business->id;
    $componente = EstoqueFixture::singleProduct($biz)->variationId(0);
    [$kit, $minha] = vincKit($biz, $componente);
    $alheio = EstoqueFixture::singleProduct((int) $this->vizinho->id)->variationId(0);

    $this->put("/products/{$kit->id}", vincEditar($kit, vincPrecosDoKit($minha, $alheio, $biz)))
        ->assertSessionHasErrors(['composition_variation_id']);
    expect((int) Variation::findOrFail($minha)->combo_variations[0]['variation_id'])->toBe($componente);
});

it('UC-PCAD-35 · Novo recusa kit com a unidade do item de outra empresa e aceita a da própria [T0]', function () {
    $biz = (int) $this->business->id;
    $componente = EstoqueFixture::singleProduct($biz)->variationId(0);
    $nome = 'Kit UC-PCAD-35 unidade ' . uniqid();
    $kit = fn (int $unidade) => vincNovo($biz, $nome, ['type' => 'combo', 'unit' => [$unidade]] + vincPrecosDoKit(0, $componente, $biz));

    $this->post('/products', $kit(vincCadastro((int) $this->vizinho->id, 'unit_id')))
        ->assertSessionHasErrors(['unit' => 'A unidade de um dos itens do kit não é desta empresa.']);
    expect(Product::where('name', $nome)->exists())->toBeFalse();

    $this->post('/products', $kit($minha = vincCadastro($biz, 'unit_id')))->assertSessionHasNoErrors();
    $gravado = Variation::where('product_id', Product::where('name', $nome)->value('id'))->firstOrFail();
    expect((int) $gravado->combo_variations[0]['unit_id'])->toBe($minha);
});

it('UC-PEDIT-38 · Editar o kit recusa a unidade do item de outra empresa, e a antiga não trava [T0]', function () {
    $biz = (int) $this->business->id;
    $componente = EstoqueFixture::singleProduct($biz)->variationId(0);
    [$kit, $minha] = vincKit($biz, $componente);
    $alheia = vincCadastro((int) $this->vizinho->id, 'unit_id');
    $envio = ['unit' => [$alheia]] + vincPrecosDoKit($minha, $componente, $biz);

    $this->put("/products/{$kit->id}", vincEditar($kit, $envio))->assertSessionHasErrors(['unit']);
    expect((int) Variation::findOrFail($minha)->combo_variations[0]['unit_id'])->toBe(EstoqueFixture::unitId($biz));

    Variation::findOrFail($minha)->update(['combo_variations' => [['variation_id' => $componente, 'quantity' => 1, 'unit_id' => $alheia]]]);
    $this->put("/products/{$kit->id}", vincEditar($kit, $envio))->assertSessionHasNoErrors();
    expect((float) Variation::findOrFail($minha)->default_sell_price)->toBe(33.0);
});

it('UC-PEDIT-38 · Editar o kit sem mandar a composição guarda os itens e o preço [V0]', function () {
    $biz = (int) $this->business->id;
    $componente = EstoqueFixture::singleProduct($biz)->variationId(0);
    [$kit, $minha] = vincKit($biz, $componente);

    // É o envio da tela Editar React: ela não manda nada do kit.
    $this->put("/products/{$kit->id}", vincEditar($kit, ['name' => 'Kit editado UC-PEDIT-38']))->assertRedirect();

    expect(Product::findOrFail($kit->id)->name)->toBe('Kit editado UC-PEDIT-38');
    $v = Variation::findOrFail($minha);
    expect((float) $v->default_sell_price)->toBe(20.0);
    expect((int) $v->combo_variations[0]['variation_id'])->toBe($componente);
});

it('UC-PIDX-59 · pôr local em vários produtos recusa o local de outra empresa [T0]', function () {
    $biz = (int) $this->business->id;
    $p = Product::findOrFail(EstoqueFixture::singleProduct($biz, false)->productId);
    $lote = fn (int $local) => $this->post('/products/bulk-update-location', ['products' => (string) $p->id, 'update_type' => 'add', 'product_location' => [$local]]);

    $lote(EstoqueFixture::locationId((int) $this->vizinho->id))->assertJson(['success' => 0, 'msg' => 'Um dos locais escolhidos não é desta empresa.']);
    expect($p->product_locations()->count())->toBe(0);

    $meu = EstoqueFixture::locationId($biz);
    $lote($meu)->assertJson(['success' => 1]);
    expect($p->product_locations()->pluck('business_locations.id')->all())->toBe([$meu]);
});

/** Um modelo de variação da empresa com um valor. @return array{0: int, 1: int} */
function vincModelo(int $biz): array
{
    $datas = ['created_at' => now(), 'updated_at' => now()];
    $modelo = (int) DB::table('variation_templates')->insertGetId($datas + ['business_id' => $biz, 'name' => 'VINC Modelo ' . uniqid()]);

    return [$modelo, (int) DB::table('variation_value_templates')->insertGetId($datas + ['variation_template_id' => $modelo, 'name' => 'Azul'])];
}

/** O `product_variation` que a tela antiga manda ao acrescentar uma variação no Editar. */
function vincGrade(array $linha, array $valor): array
{
    $precos = ['default_purchase_price' => '10,00', 'dpp_inc_tax' => '10,00', 'profit_percent' => '0', 'default_sell_price' => '20,00', 'sell_price_inc_tax' => '20,00'];

    return ['sku_type' => 'with_out_variation', 'product_variation' => [$linha + ['variations' => [$valor + $precos + ['sub_sku' => '']]]]];
}

it('UC-PEDIT-38 · Editar recusa o modelo de variação de outra empresa e não grava valor nele [T0]', function () {
    $biz = (int) $this->business->id;
    $p = Product::findOrFail(EstoqueFixture::variableProduct($biz, 1)->productId);
    [$alheio, $valorAlheio] = vincModelo((int) $this->vizinho->id);
    $valoresDe = fn (int $modelo) => DB::table('variation_value_templates')->where('variation_template_id', $modelo)->orderBy('id')->pluck('name')->all();
    $gruposDo = fn (int $modelo) => DB::table('product_variations')->where('product_id', $p->id)->where('variation_template_id', $modelo)->count();

    // Valor digitado (que nasceria dentro do modelo) e valor já existente no modelo.
    foreach ([['value' => 'INVASOR'], ['value' => 'Azul', 'variation_value_id' => $valorAlheio]] as $valor) {
        $this->put("/products/{$p->id}", vincEditar($p, vincGrade(['variation_template_id' => $alheio], $valor)));
        expect($valoresDe($alheio))->toBe(['Azul']);
        expect($gruposDo($alheio))->toBe(0);
        $this->assertSame(['O modelo de variação não pertence a este negócio.'], session('errors')?->get('product_variation'));
    }

    // Controle positivo: o mesmo envio com o modelo da própria empresa grava.
    [$meu] = vincModelo($biz);
    $this->put("/products/{$p->id}", vincEditar($p, vincGrade(['variation_template_id' => $meu], ['value' => 'Verde'])))->assertSessionHasNoErrors();
    expect($valoresDe($meu))->toBe(['Azul', 'Verde']);
    expect($gruposDo($meu))->toBe(1);
});

it('UC-PEDIT-38 · Editar recusa o valor que não é do modelo de variação escolhido [T0]', function () {
    $biz = (int) $this->business->id;
    $p = Product::findOrFail(EstoqueFixture::variableProduct($biz, 1)->productId);
    [$meu] = vincModelo($biz);
    [, $valorAlheio] = vincModelo((int) $this->vizinho->id);

    $this->put("/products/{$p->id}", vincEditar($p, vincGrade(['variation_template_id' => $meu], ['value' => 'Azul', 'variation_value_id' => $valorAlheio])))
        ->assertSessionHasErrors(['product_variation' => 'O valor escolhido não é deste modelo de variação.']);
    expect(DB::table('product_variations')->where('product_id', $p->id)->count())->toBe(1);
});

it('UC-PEDIT-38 · modelo novo criado pelo nome no Editar nasce nesta empresa [T0]', function () {
    $biz = (int) $this->business->id;
    $p = Product::findOrFail(EstoqueFixture::variableProduct($biz, 1)->productId);
    $nome = 'VINC Novo ' . uniqid();
    // O vizinho tem um modelo com o mesmo nome: não pode ser aproveitado.
    DB::table('variation_templates')->insert(['business_id' => $this->vizinho->id, 'name' => $nome, 'created_at' => now(), 'updated_at' => now()]);

    $this->put("/products/{$p->id}", vincEditar($p, vincGrade(['name' => $nome], ['value' => 'Verde'])))->assertSessionHasNoErrors();

    $meu = DB::table('variation_templates')->where('name', $nome)->where('business_id', $biz)->value('id');
    expect($meu)->not->toBeNull();
    expect(DB::table('variation_templates')->where('name', $nome)->count())->toBe(2);
    expect(DB::table('product_variations')->where('product_id', $p->id)->where('variation_template_id', $meu)->count())->toBe(1);
});

it('createVariableProductVariations recusa sozinho o modelo de outra empresa, sem depender de quem chama [T0]', function () {
    $p = EstoqueFixture::variableProduct((int) $this->business->id, 1);
    [$alheio] = vincModelo((int) $this->vizinho->id);
    $grade = vincGrade(['variation_template_id' => $alheio], ['value' => 'INVASOR'])['product_variation'];

    expect(fn () => app(\App\Utils\ProductUtil::class)->createVariableProductVariations($p->productId, $grade, 'with_out_variation'))
        ->toThrow(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect(DB::table('variation_value_templates')->where('variation_template_id', $alheio)->pluck('name')->all())->toBe(['Azul']);
});

it('UC-PEDIT-38 · grupo antigo ligado a modelo de outra empresa aceita variação nova sem gravar no modelo dela [T0]', function () {
    $biz = (int) $this->business->id;
    $feito = EstoqueFixture::variableProduct($biz, 1);
    $p = Product::findOrFail($feito->productId);
    $grupo = $feito->variations[0]['product_variation_id'];
    $precos = ['default_purchase_price' => '10,00', 'dpp_inc_tax' => '10,00', 'profit_percent' => '0', 'default_sell_price' => '20,00', 'sell_price_inc_tax' => '20,00'];
    $envio = fn (string $novo) => vincEditar($p, ['sku_type' => 'with_out_variation', 'product_variation_edit' => [$grupo => [
        'name' => 'Cor',
        'variations_edit' => Variation::where('product_id', $p->id)->get()->mapWithKeys(fn ($v) => [$v->id => ['value' => $v->name] + $precos])->all(),
        'variations' => [['value' => $novo, 'sub_sku' => ''] + $precos],
    ]]]);
    $valoresDe = fn (int $modelo) => DB::table('variation_value_templates')->where('variation_template_id', $modelo)->orderBy('id')->pluck('name')->all();

    [$alheio] = vincModelo((int) $this->vizinho->id);
    DB::table('product_variations')->where('id', $grupo)->update(['variation_template_id' => $alheio]);
    foreach (['INVASOR', 'Azul'] as $novo) { // valor que não existe no modelo dela e valor que existe
        $this->put("/products/{$p->id}", $envio($novo))->assertSessionHasNoErrors();
        expect($valoresDe($alheio))->toBe(['Azul']);
        $gravada = Variation::where('product_id', $p->id)->where('name', $novo)->firstOrFail();
        expect($gravada->variation_value_id)->toBeNull();
        expect((float) $gravada->default_sell_price)->toBe(20.0);
    }

    // Controle positivo: com o modelo da própria empresa o valor novo entra nele, como antes.
    [$meu] = vincModelo($biz);
    DB::table('product_variations')->where('id', $grupo)->update(['variation_template_id' => $meu]);
    $this->put("/products/{$p->id}", $envio('Verde'))->assertSessionHasNoErrors();
    expect($valoresDe($meu))->toBe(['Azul', 'Verde']);
    expect(Variation::where('product_id', $p->id)->where('name', 'Verde')->firstOrFail()->variation_value_id)->not->toBeNull();
});

<?php

declare(strict_types=1);
// Cobre UC-PCAD-44 (resources/js/Pages/Produto/Create.casos.md) e UC-PEDIT-45
// (resources/js/Pages/Produto/Edit.casos.md) — G-2 rastreabilidade caso↔teste (ADR 0264).

use App\Domain\Produto\CodigoDeBarras;
use App\Product;
use App\User;
use App\Utils\ProductUtil;
use App\Variation;
use App\VariationTemplate;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\NfeBrasil\Services\NfeService;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * EAN do produto (`variations.ean`): campo próprio no cadastro, separado do SKU.
 *
 * ÂNCORA (contrato, não implementação): decisão do [L] em 2026-12-28 ("resolver definitivo") + CU-PROD-18
 * do SDD do cadastro + a regra GS1 do dígito verificador + ADR 0093 (Tier 0). O EAN vai na nota fiscal e é
 * o que o leitor acha; em branco, vale o SKU que já é um EAN, como era antes de o campo existir.
 *
 * ⛔ Tenant 98 (ADR 0358) contra o vizinho fictício 99. NUNCA biz=4.
 * ⚠️ SKIP sem schema MySQL: leia assertions, não "0 failed" (LC-13).
 */
uses(DatabaseTransactions::class);

/** Os 12 primeiros números são sorteados (prefixo 789, Brasil) e o último é a conta da GS1, feita aqui e não pelo código testado. */
function eanDeTeste(): string
{
    $corpo = '789' . str_pad((string) random_int(0, 999_999_999), 9, '0', STR_PAD_LEFT);
    $soma = 0;
    foreach (str_split($corpo) as $i => $n) {
        $soma += (int) $n * ($i % 2 === 0 ? 1 : 3);
    }

    return $corpo . ((10 - $soma % 10) % 10);
}

/** O que o Edit.tsx manda sempre; o EAN só vai quando a pessoa mexeu. */
function eanPayloadEdit(Product $produto, array $extra = []): array
{
    return $extra + [
        'name' => $produto->name, 'sku' => $produto->sku, 'brand_id' => '', 'unit_id' => $produto->unit_id, 'category_id' => '',
        'sub_category_id' => '', 'tax' => '', 'tax_type' => $produto->tax_type, 'barcode_type' => $produto->barcode_type,
        'alert_quantity' => '', 'weight' => '', 'product_description' => '', 'product_locations' => [], 'warranty_id' => '',
        'expiry_period' => '', 'expiry_period_type' => '', 'preparation_time_in_minutes' => '',
    ];
}

function eanPayloadNovo(int $bizId, string $nome, array $extra = []): array
{
    return $extra + [
        'name' => $nome, 'sku' => '', 'type' => 'single', 'unit_id' => EstoqueFixture::unitId($bizId), 'tax_type' => 'exclusive',
        'enable_stock' => 1, 'single_dpp' => '10', 'single_dpp_inc_tax' => '10', 'profit_percent' => '100', 'single_dsp' => '20', 'single_dsp_inc_tax' => '20',
    ];
}

/** O EAN de cada variação do produto, na ordem em que foram criadas. */
function eansDoProduto(int $produtoId): array
{
    return Variation::where('product_id', $produtoId)->orderBy('id')->pluck('ean')->all();
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente — roda na lane MySQL / CT 100.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->vizinho = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente — rode com DB_CONNECTION=mysql no CT 100.');
    }
    $this->user = User::where('business_id', $this->biz)->first();
    if (! $this->user) {
        $this->markTestSkipped('Sem user no business seeded.');
    }
    $this->actingAs($this->user);
    session(['user.business_id' => $this->biz, 'user.id' => $this->user->id]);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    foreach (['product.create', 'product.update'] as $permissao) {
        Permission::findOrCreate($permissao, 'web');
    }
    $this->user->givePermissionTo(['product.create', 'product.update']);
});

// ── a regra ──────────────────────────────────────────────────────────────────

it('UC-PCAD-44 · só vale o código com tamanho, dígito e prefixo certos, e envio malformado não derruba a tela', function () {
    expect(CodigoDeBarras::valido(' 4006381333931 '))->toBe('4006381333931');
    expect(CodigoDeBarras::valido('96385074'))->toBe('96385074');
    foreach (['4006381333930', '123', 'BAN-01', '', null, ['4006381333931']] as $errado) {
        expect(CodigoDeBarras::valido($errado))->toBeNull();
    }
});

it('UC-PCAD-44 · o EAN do campo vem antes do SKU; em branco, vale o SKU que já é um EAN', function () {
    expect(CodigoDeBarras::daVariacao('96385074', '4006381333931'))->toBe('96385074');
    expect(CodigoDeBarras::daVariacao(null, 'BAN-01', '4006381333931'))->toBe('4006381333931');
    expect(CodigoDeBarras::daVariacao(null, 'BAN-01', 'BAN-01'))->toBeNull();
});

// ── Novo ─────────────────────────────────────────────────────────────────────

it('UC-PCAD-44 · o produto novo grava o EAN e o SKU em campos separados', function () {
    $ean = eanDeTeste();
    $nome = 'Produto UC-PCAD-44 ' . uniqid();
    $this->post('/products', eanPayloadNovo($this->biz, $nome, ['sku' => 'EANT-' . uniqid(), 'ean' => $ean]))->assertSessionHasNoErrors();

    $produto = Product::where('business_id', $this->biz)->where('name', $nome)->firstOrFail();
    expect($produto->sku)->toStartWith('EANT-');
    expect(eansDoProduto($produto->id))->toBe([$ean]);
});

it('UC-PCAD-44 · sem o campo (tela antiga) o produto nasce com o EAN em branco', function () {
    $nome = 'Produto UC-PCAD-44 blade ' . uniqid();
    $this->post('/products', eanPayloadNovo($this->biz, $nome))->assertSessionHasNoErrors();
    expect(eansDoProduto(Product::where('business_id', $this->biz)->where('name', $nome)->firstOrFail()->id))->toBe([null]);
});

it('UC-PCAD-44 · recusa o código que não é EAN e o que já é de outro produto da empresa, sem gravar', function () {
    $usado = eanDeTeste();
    $outro = EstoqueFixture::singleProduct($this->biz);
    Variation::whereKey($outro->variations[0]['variation_id'])->update(['ean' => $usado]);
    $noSku = eanDeTeste();
    $terceiro = EstoqueFixture::singleProduct($this->biz);
    Variation::whereKey($terceiro->variations[0]['variation_id'])->update(['sub_sku' => $noSku]);

    foreach (['4006381333930', 'BAN-01', $usado, $noSku] as $ean) {
        $nome = 'Recusado UC-PCAD-44 ' . uniqid();
        $this->post('/products', eanPayloadNovo($this->biz, $nome, ['ean' => $ean]))->assertSessionHasErrors('ean');
        expect(Product::where('name', $nome)->exists())->toBeFalse();
    }
});

it('UC-PCAD-44 · o SKU novo não pode ser o EAN de outro produto da empresa', function () {
    $ean = eanDeTeste();
    $outro = EstoqueFixture::singleProduct($this->biz);
    Variation::whereKey($outro->variations[0]['variation_id'])->update(['ean' => $ean]);

    $this->post('/products', eanPayloadNovo($this->biz, 'SKU repetido ' . uniqid(), ['sku' => $ean]))->assertSessionHasErrors('sku');
});

it('UC-PCAD-44 · o mesmo EAN em outra empresa não impede o cadastro [T0]', function () {
    $ean = eanDeTeste();
    $alheio = EstoqueFixture::singleProduct($this->vizinho);
    Variation::whereKey($alheio->variations[0]['variation_id'])->update(['ean' => $ean]);

    $nome = 'Produto UC-PCAD-44 vizinho ' . uniqid();
    $this->post('/products', eanPayloadNovo($this->biz, $nome, ['ean' => $ean]))->assertSessionHasNoErrors();
    expect(eansDoProduto(Product::where('business_id', $this->biz)->where('name', $nome)->firstOrFail()->id))->toBe([$ean]);
});

it('UC-PCAD-44 · na grade, cada valor grava o seu EAN, e o repetido é recusado', function () {
    [$p, $m] = [eanDeTeste(), eanDeTeste()];
    $linha = fn (string $valor, ?string $ean) => array_filter(['value' => $valor, 'variation_value_id' => '', 'sub_sku' => '', 'ean' => $ean,
        'default_purchase_price' => '10', 'dpp_inc_tax' => '10', 'profit_percent' => '100', 'default_sell_price' => '20', 'sell_price_inc_tax' => '20'], fn ($v) => $v !== null);
    // O Novo recusa a grade sem modelo (UC-PCAD-32).
    $modelo = VariationTemplate::create(['name' => 'Tamanho ' . uniqid(), 'business_id' => $this->biz]);
    $grade = fn (array $linhas) => ['type' => 'variable', 'sku_type' => 'with_out_variation',
        'product_variation' => [['variation_template_id' => $modelo->id, 'variations' => $linhas]]];

    $nome = 'Camiseta UC-PCAD-44 ' . uniqid();
    $this->post('/products', eanPayloadNovo($this->biz, $nome, $grade([$linha('P', $p), $linha('M', $m), $linha('G', null)])))->assertSessionHasNoErrors();
    expect(eansDoProduto(Product::where('business_id', $this->biz)->where('name', $nome)->firstOrFail()->id))->toBe([$p, $m, null]);

    $repetido = eanDeTeste();
    $nome = 'Camiseta repetida UC-PCAD-44 ' . uniqid();
    $this->post('/products', eanPayloadNovo($this->biz, $nome, $grade([$linha('P', $repetido), $linha('M', $repetido)])))
        ->assertSessionHasErrors(['product_variation' => "O EAN {$repetido} aparece em mais de um valor da variação."]);
    expect(Product::where('name', $nome)->exists())->toBeFalse();

    // O sub-SKU digitado também não pode ser o EAN de outro produto: o leitor acharia dois.
    $nome = 'Camiseta sub-SKU UC-PCAD-44 ' . uniqid();
    $this->post('/products', eanPayloadNovo($this->biz, $nome, $grade([array_replace($linha('P', null), ['sub_sku' => $p])])))
        ->assertSessionHasErrors(['product_variation' => "O SKU {$p} já existe em outro produto."]);
    expect(Product::where('name', $nome)->exists())->toBeFalse();
});

// ── Editar ───────────────────────────────────────────────────────────────────

it('UC-PEDIT-45 · a tela Editar recebe o EAN gravado, trocar grava, apagar tira, e não mandar preserva', function () {
    $p = EstoqueFixture::singleProduct($this->biz);
    [$ean, $novo] = [eanDeTeste(), eanDeTeste()];
    Variation::whereKey($p->variations[0]['variation_id'])->update(['ean' => $ean]);

    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $this->get("/products/{$p->productId}/edit", ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao])
        ->assertOk()->assertJsonPath('props.product.ean', $ean);

    // Sem o campo (a tela antiga e o Editar sem mexer): o nome muda e o EAN fica.
    $this->put("/products/{$p->productId}", eanPayloadEdit(Product::findOrFail($p->productId), ['name' => 'Editado ' . uniqid()]));
    expect(Product::findOrFail($p->productId)->name)->toStartWith('Editado ');
    expect(eansDoProduto($p->productId))->toBe([$ean]);

    $this->put("/products/{$p->productId}", eanPayloadEdit(Product::findOrFail($p->productId), ['ean' => $novo]))->assertSessionHasNoErrors();
    expect(eansDoProduto($p->productId))->toBe([$novo]);

    $this->put("/products/{$p->productId}", eanPayloadEdit(Product::findOrFail($p->productId), ['ean' => '']))->assertSessionHasNoErrors();
    expect(eansDoProduto($p->productId))->toBe([null]);
});

it('UC-PEDIT-45 · editar recusa EAN inválido e o de outro produto, sem gravar nada', function () {
    $p = EstoqueFixture::singleProduct($this->biz);
    $outro = EstoqueFixture::singleProduct($this->biz);
    $usado = eanDeTeste();
    Variation::whereKey($outro->variations[0]['variation_id'])->update(['ean' => $usado]);
    $nomeAntes = Product::findOrFail($p->productId)->name;

    foreach (['4006381333930', $usado] as $ean) {
        $this->put("/products/{$p->productId}", eanPayloadEdit(Product::findOrFail($p->productId), ['name' => 'Não pode gravar', 'ean' => $ean]))->assertSessionHasErrors('ean');
        expect(Product::findOrFail($p->productId)->name)->toBe($nomeAntes);
        expect(eansDoProduto($p->productId))->toBe([null]);
    }
});

it('UC-PEDIT-45 · na grade, grava o EAN da linha mexida sem tocar no preço, e trocar o de duas linhas passa', function () {
    $p = EstoqueFixture::variableProduct($this->biz, 2);
    [$v1, $v2] = [$p->variations[0]['variation_id'], $p->variations[1]['variation_id']];
    [$a, $b] = [eanDeTeste(), eanDeTeste()];
    Variation::whereKey($v1)->update(['ean' => $a, 'default_sell_price' => 12.6543]);
    Variation::whereKey($v2)->update(['ean' => $b]);
    $enviar = fn (array $linhas) => $this->put("/products/{$p->productId}", eanPayloadEdit(Product::findOrFail($p->productId), ['variacoes_editadas' => $linhas]));

    $enviar([$v1 => ['ean' => $b], $v2 => ['ean' => $a]])->assertSessionHasNoErrors();
    expect(eansDoProduto($p->productId))->toBe([$b, $a]);
    expect((float) Variation::findOrFail($v1)->default_sell_price)->toBe(12.6543);

    // Só a linha 1, com o EAN que já é da linha 2.
    $enviar([$v1 => ['ean' => $a]])->assertSessionHasErrors('product_variation');
    expect(eansDoProduto($p->productId))->toBe([$b, $a]);
});

it('UC-PEDIT-45 · variação de outra empresa não recebe EAN pelo meu produto [T0]', function () {
    $meu = EstoqueFixture::variableProduct($this->biz, 1);
    $alheio = EstoqueFixture::variableProduct($this->vizinho, 1);
    [$minha, $alheia] = [$meu->variations[0]['variation_id'], $alheio->variations[0]['variation_id']];
    $ean = eanDeTeste();

    $enviar = fn (array $linhas) => $this->put("/products/{$meu->productId}", eanPayloadEdit(Product::findOrFail($meu->productId), ['variacoes_editadas' => $linhas]));

    // Controle positivo: o mesmo envio, só com a minha, grava.
    $enviar([$minha => ['ean' => $ean]])->assertSessionHasNoErrors();
    expect(eansDoProduto($meu->productId))->toBe([$ean]);

    // Com a de outra empresa junto, o envio inteiro volta (UC-PEDIT-32): nem a minha muda.
    $enviar([$minha => ['ean' => eanDeTeste()], $alheia => ['ean' => eanDeTeste()]]);
    expect(eansDoProduto($meu->productId))->toBe([$ean]);
    expect(eansDoProduto($alheio->productId))->toBe([null]);
});

// ── onde o EAN é usado ───────────────────────────────────────────────────────

it('UC-PCAD-44 · a busca da venda acha pelo EAN e devolve o código, só na própria empresa [T0]', function () {
    $ean = eanDeTeste();
    $meu = EstoqueFixture::singleProduct($this->biz);
    $alheio = EstoqueFixture::singleProduct($this->vizinho);
    foreach ([$meu, $alheio] as $p) {
        Variation::whereKey($p->variations[0]['variation_id'])->update(['ean' => $ean]);
    }

    foreach (['like', 'exact'] as $modo) {
        $achados = app(ProductUtil::class)->filterProduct($this->biz, $ean, null, null, null, [], ['name', 'sku', 'sub_sku'], false, $modo);
        expect($achados->pluck('product_id')->map(fn ($id) => (int) $id)->all())->toBe([$meu->productId]);
        expect($achados->first()->ean)->toBe($ean);
    }
});

it('UC-V459 · quem desmarca o EAN na busca da venda não acha por ele, e só o EAN marcado acha', function () {
    $ean = eanDeTeste();
    $p = EstoqueFixture::singleProduct($this->biz);
    Variation::whereKey($p->variations[0]['variation_id'])->update(['ean' => $ean]);
    $sku = (string) Variation::whereKey($p->variations[0]['variation_id'])->value('sub_sku');
    // Pela rota que a tela chama: é ela que põe o sub_sku quando vem `sku`.
    $achou = fn (string $termo, array $campos) => collect($this->get(
        '/products/list?' . http_build_query(['term' => $termo, 'search_fields' => $campos]),
        ['X-Requested-With' => 'XMLHttpRequest'],
    )->assertOk()->json())->pluck('product_id')->map(fn ($id) => (int) $id)->contains($p->productId);

    expect($achou($ean, ['name', 'sku']))->toBeTrue(); // as telas que só mandam `sku` seguem achando
    expect($achou($ean, ['name', 'sku', 'ean']))->toBeTrue();
    expect($achou($ean, ['ean']))->toBeTrue();
    expect($achou($ean, ['name', 'sku', 'sem_ean']))->toBeFalse();
    expect($achou($sku, ['name', 'sku', 'sem_ean']))->toBeTrue();
    expect($achou($sku, ['ean']))->toBeFalse();
});

it('UC-V459 · a busca recebe os nomes dos campos personalizados da empresa da sessão', function () {
    session(['business.custom_labels' => json_encode(['product' => ['custom_field_1' => ' Referência ', 'custom_field_2' => '', 'custom_field_5' => 'Fora da busca']])]);
    expect((array) \App\Domain\Produto\NomesDosCampos::daBusca())->toBe(['1' => 'Referência']);

    session(['business.custom_labels' => null]);
    expect((array) \App\Domain\Produto\NomesDosCampos::daBusca())->toBe([]);
});

it('UC-PCAD-44 · a nota fiscal leva o EAN do campo; em branco, o SKU que já é EAN; sem nenhum, nada', function () {
    $local = EstoqueFixture::locationId($this->biz);
    $gtinDaNota = function (?string $ean, string $sku) use ($local) {
        $p = EstoqueFixture::singleProduct($this->biz);
        Variation::whereKey($p->variations[0]['variation_id'])->update(['ean' => $ean, 'sub_sku' => $sku]);
        Product::whereKey($p->productId)->update(['sku' => $sku]);
        $venda = EstoqueFixture::saleWithLine($p, 0, $local, 1);

        return app(NfeService::class)->linhasDaVenda($this->biz, $venda['transaction_id'])[0]['gtin'];
    };
    [$ean, $skuEan] = [eanDeTeste(), eanDeTeste()];

    expect($gtinDaNota($ean, 'EANT-' . uniqid()))->toBe($ean);
    expect($gtinDaNota($ean, $skuEan))->toBe($ean);
    expect($gtinDaNota(null, $skuEan))->toBe($skuEan);
    expect($gtinDaNota(null, 'EANT-' . uniqid()))->toBeNull();
});

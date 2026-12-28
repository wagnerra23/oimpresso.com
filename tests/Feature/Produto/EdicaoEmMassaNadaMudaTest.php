<?php

declare(strict_types=1);

// Cobre UC-PBULK-12 a UC-PBULK-18 (resources/js/Pages/Produto/BulkEdit.casos.md) — G-2 rastreabilidade caso↔teste.

use App\User;
use App\Variation;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;

/**
 * A edição em massa não pode apagar nem mudar o que a pessoa não mexeu: é o erro que se multiplica por N produtos.
 *
 * Os produtos nascem cheios (inclusive os campos que a tela não mostra), o teste abre a tela, monta o envio como ela monta
 * e compara todas as colunas das tabelas do produto antes e depois. Vale para a tela React e para a antiga.
 *
 * ⛔ Tenant 98 contra o vizinho fictício 99 (ADR 0358). NUNCA biz=4.
 */
uses(DatabaseTransactions::class);

function emnadaVisita(): array
{
    return [
        'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
    ];
}

function emnadaCadastro(string $tabela, int $biz, int $uid, array $extra = []): int
{
    return (int) DB::table($tabela)->insertGetId($extra + ['business_id' => $biz, 'name' => 'EM ' . $tabela . uniqid(), 'created_by' => $uid, 'created_at' => now(), 'updated_at' => now()]);
}

function emnadaTabela(int $biz): int
{
    return (int) DB::table('selling_price_groups')->insertGetId(['business_id' => $biz, 'name' => 'EM Revenda ' . uniqid(), 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
}

function emnadaProduto(string $tipo, int $biz): EstoqueProduto
{
    if ($tipo === 'variable') {
        return EstoqueFixture::variableProduct($biz, 3);
    }
    $p = EstoqueFixture::singleProduct($biz);
    if ($tipo === 'combo') {
        $item = EstoqueFixture::singleProduct($biz);
        DB::table('products')->where('id', $p->productId)->update(['type' => 'combo']);
        DB::table('variations')->where('id', $p->variationId(0))->update(['combo_variations' => json_encode([
            ['variation_id' => $item->variationId(0), 'quantity' => 2.5, 'unit_id' => $item->unitId],
        ])]);
    }

    return $p;
}

/** Dá valor às colunas do produto, com quatro casas nos preços e um local que a tela não lista. */
function emnadaEncher(EstoqueProduto $p, int $biz, int $uid, int $tabela): void
{
    $categoria = emnadaCadastro('categories', $biz, $uid, ['parent_id' => 0, 'category_type' => 'product']);
    $campos = [];
    for ($i = 1; $i <= 20; $i++) {
        $campos["product_custom_field{$i}"] = "valor {$i}";
    }
    DB::table('products')->where('id', $p->productId)->update($campos + [
        'brand_id' => emnadaCadastro('brands', $biz, $uid),
        'category_id' => $categoria, 'sub_category_id' => emnadaCadastro('categories', $biz, $uid, ['parent_id' => $categoria, 'category_type' => 'product']),
        'tax' => emnadaCadastro('tax_rates', $biz, $uid, ['amount' => 18]), 'tax_type' => 'inclusive',
        'enable_stock' => 1, 'alert_quantity' => 1.1255, 'expiry_period' => 6.5, 'expiry_period_type' => 'months',
        'enable_sr_no' => 1, 'not_for_selling' => 1, 'weight' => '1,75', 'image' => 'em.png', 'woocommerce_disable_sync' => 1,
        'product_description' => '<p>Placa <strong>ACM</strong></p>', 'preparation_time_in_minutes' => 45,
        'ncm' => '39269090', 'cest' => '1001100', 'perc_icms' => 12.5, 'cfop_interno' => '5102', 'cst_csosn' => '102',
        'origem_mercadoria' => 2, 'peso_liquido' => 1.125, 'largura_cm' => 30.5, 'politica_preco' => 'margem', 'margem_alvo_pct' => 40,
    ]);
    $visivel = EstoqueFixture::locationId($biz, '-EM');
    $desativado = EstoqueFixture::locationId($biz, '-EMOFF');
    DB::table('business_locations')->where('id', $desativado)->update(['is_active' => 0]);
    DB::table('product_locations')->where('product_id', $p->productId)->delete();
    foreach ([$visivel, $desativado] as $local) {
        DB::table('product_locations')->insert(['product_id' => $p->productId, 'location_id' => $local]);
    }
    foreach ($p->variations as $i => $v) {
        Variation::whereKey($v['variation_id'])->update(['default_purchase_price' => 10.1234, 'dpp_inc_tax' => 11.9456, 'profit_percent' => 25.4321, 'default_sell_price' => 12.6987, 'sell_price_inc_tax' => 14.9845]);
        // Uma linha com preço em dinheiro e as outras em percentual: o tipo também não pode mudar.
        DB::table('variation_group_prices')->insert(['variation_id' => $v['variation_id'], 'price_group_id' => $tabela, 'price_inc_tax' => 13.5555, 'price_type' => $i === 0 ? 'fixed' : 'percentage', 'created_at' => now(), 'updated_at' => now()]);
        EstoqueFixture::setStock($p, $i, $visivel, 7.25);
    }
}

/** Tudo o que pertence aos produtos, linha por linha, sem as datas de alteração. */
function emnadaRetrato(array $ids): array
{
    $variacoes = DB::table('variations')->whereIn('product_id', $ids)->pluck('id')->all();
    $linhas = fn ($consulta): array => $consulta->get()->map(fn ($l): array => array_diff_key((array) $l, ['updated_at' => 1]))->all();
    $dosProdutos = fn (string $tabela, string $ordem = 'id'): array => $linhas(DB::table($tabela)->whereIn('product_id', $ids)->orderBy('product_id')->orderBy($ordem));

    return [
        'products' => $linhas(DB::table('products')->whereIn('id', $ids)->orderBy('id')),
        'variations' => $dosProdutos('variations'),
        'product_variations' => $dosProdutos('product_variations'),
        'product_locations' => $dosProdutos('product_locations', 'location_id'),
        'product_racks' => $dosProdutos('product_racks'),
        'variation_group_prices' => $linhas(DB::table('variation_group_prices')->whereIn('variation_id', $variacoes)->orderBy('id')),
        'variation_location_details' => $dosProdutos('variation_location_details'),
    ];
}

/** As colunas que mudaram entre dois retratos: ['variations.sell_price_inc_tax' => ['14.9845', '20.0000'], ...]. */
function emnadaMudou(array $antes, array $depois): array
{
    $mudou = [];
    foreach ($antes as $tabela => $linhas) {
        expect($depois[$tabela])->toHaveCount(count($linhas));
        foreach ($linhas as $i => $linha) {
            foreach ($linha as $coluna => $valor) {
                if ((string) $valor !== (string) $depois[$tabela][$i][$coluna]) {
                    $mudou["{$tabela}.{$coluna}"] = (float) $depois[$tabela][$i][$coluna];
                }
            }
        }
    }

    return $mudou;
}

function emnadaAbrir(object $t, array $ids): array
{
    return $t->withHeaders(emnadaVisita())->postJson('/products/bulk-edit', ['selected_products' => implode(',', $ids)])->assertOk()->json('props');
}

/** O envio com o produto inteiro, da tela aberta antes do UC-PBULK-18: o servidor continua aceitando. */
function emnadaEnvio(array $props): array
{
    $produtos = [];
    foreach ($props['products'] as $p) {
        $produtos[$p['id']] = [
            'category_id' => $p['categoryId'], 'sub_category_id' => $p['subCategoryId'], 'brand_id' => $p['brandId'], 'tax' => $p['tax'],
            'product_locations' => $p['productLocations'],
            'variations' => array_fill_keys(array_column($p['variations'], 'id'), []),
        ];
    }

    return ['so_mexidos' => true, 'products' => $produtos];
}

function emnadaSalvar(object $t, array $envio): TestResponse
{
    return $t->withHeaders(emnadaVisita())->postJson('/products/bulk-update', $envio);
}

/** Abre a tela antiga e devolve o formulário como o navegador, sem mexer. */
function emnadaSalvarNaAntiga(object $t, array $ids): void
{
    $html = (string) $t->flushHeaders()->post('/products/bulk-edit', ['selected_products' => implode(',', $ids)])->assertOk()->assertViewIs('product.bulk-edit')->getContent();
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
    $xp = new DOMXPath($dom);
    $pares = [];
    foreach ($xp->query('//input[starts-with(@name,"products[")]') as $campo) {
        $pares[] = urlencode($campo->getAttribute('name')) . '=' . urlencode($campo->getAttribute('value'));
    }
    foreach ($xp->query('//select[starts-with(@name,"products[")]') as $select) {
        $escolhidas = $xp->query('.//option[@selected]', $select);
        if ($escolhidas->length === 0 && ! $select->hasAttribute('multiple')) {
            $pares[] = urlencode($select->getAttribute('name')) . '=';
        }
        foreach ($escolhidas as $opcao) {
            $pares[] = urlencode($select->getAttribute('name')) . '=' . urlencode($opcao->getAttribute('value'));
        }
    }
    parse_str(implode('&', $pares), $envio);
    $t->post('/products/bulk-update', $envio);
}

/** Liga a chave do cadastro React só para as empresas dadas. */
function emnadaChave(array $empresas): void
{
    app()->instance(\App\Services\FeatureFlagService::class, new class($empresas) extends \App\Services\FeatureFlagService
    {
        public function __construct(private array $ligadas) {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return $flag === 'useV2ProdutoCadastro' && in_array((int) ($attrs['business_id'] ?? 0), $this->ligadas, true);
        }
    });
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente — roda na lane MySQL / CT 100.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinho = (int) $this->seededSupportClientTenant()->id;
    $id = DB::table('users')->insertGetId(['first_name' => 'EM Lote', 'username' => 'em_' . uniqid(), 'password' => bcrypt('ci'), 'business_id' => $this->biz, 'user_type' => 'user', 'allow_login' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $this->user = User::findOrFail($id);
    foreach (['product.update', 'product.view', 'access_all_locations'] as $permissao) {
        $this->user->givePermissionTo(Permission::findOrCreate($permissao, 'web'));
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($this->user);
    session([
        'user.business_id' => $this->biz, 'user.id' => $id, 'business.id' => $this->biz,
        'currency' => ['id' => 1, 'code' => 'BRL', 'symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ','],
    ]);
    $this->tabela = emnadaTabela($this->biz);
    $this->cheio = function (string $tipo): EstoqueProduto {
        $p = emnadaProduto($tipo, $this->biz);
        emnadaEncher($p, $this->biz, (int) $this->user->id, $this->tabela);

        return $p;
    };
});

it('UC-PBULK-12 · abrir e salvar sem mexer não muda nenhuma coluna de produto simples, com variação e kit [V0]', function (string $tela) {
    $ids = array_map(fn (string $tipo): int => ($this->cheio)($tipo)->productId, ['single', 'variable', 'combo']);
    $antes = emnadaRetrato($ids);
    expect($antes['product_locations'])->toHaveCount(6)->and($antes['variation_group_prices'])->toHaveCount(5);

    foreach ([1, 2] as $vez) { // duas vezes: o arredondamento que anda um pouco a cada salvar também aparece
        if ($tela === 'react') {
            emnadaSalvar($this, emnadaEnvio(emnadaAbrir($this, $ids)))->assertRedirect('products');
        } else {
            emnadaSalvarNaAntiga($this, $ids);
        }
        expect(session('status.success'))->toBe(1, (string) session('status.msg'))->and(emnadaRetrato($ids))->toEqual($antes);
    }
})->with(['react', 'antiga']);

/*
 * Produto com imposto de 18%, compra 10,1234 (11,9456), lucro 25,4321%, venda 12,6987 (14,9845). Contas à mão, quatro casas:
 *   compra 20            → com imposto 20 × 1,18 = 23,60; lucro (12,6987 − 20) ÷ 20 = −36,5065%; venda fica
 *   compra com imp. 23,60 → sem imposto 23,6 ÷ 1,18 = 20; o mesmo lucro; venda fica
 *   lucro 50             → venda 10,1234 × 1,5 = 15,1851; com imposto 15,1851 × 1,18 = 17,918418 → 17,9184; compra fica
 *   venda 20             → com imposto 23,60; lucro (20 − 10,1234) ÷ 10,1234 = 97,5621%; compra fica
 *   venda com imp. 23,60 → sem imposto 20; o mesmo lucro
 */
it('UC-PBULK-13 · mexer num preço muda só ele e os que saem dele, com a conta conferida [V0]', function (string $campo, float $valor, array $esperado) {
    $p = ($this->cheio)('single');
    $outro = ($this->cheio)('variable');
    $antes = emnadaRetrato([$p->productId, $outro->productId]);

    $envio = emnadaEnvio(emnadaAbrir($this, [$p->productId, $outro->productId]));
    $envio['products'][$p->productId]['variations'][$p->variationId(0)] = [$campo => $valor];
    emnadaSalvar($this, $envio)->assertRedirect('products');

    expect(emnadaMudou($antes, emnadaRetrato([$p->productId, $outro->productId])))->toEqual(array_combine(array_map(fn ($c) => "variations.{$c}", array_keys($esperado)), $esperado));
})->with([
    'compra' => ['default_purchase_price', 20, ['default_purchase_price' => 20.0, 'dpp_inc_tax' => 23.6, 'profit_percent' => -36.5065]],
    'compra com imposto' => ['dpp_inc_tax', 23.6, ['default_purchase_price' => 20.0, 'dpp_inc_tax' => 23.6, 'profit_percent' => -36.5065]],
    'lucro' => ['profit_percent', 50, ['profit_percent' => 50.0, 'default_sell_price' => 15.1851, 'sell_price_inc_tax' => 17.9184]],
    'venda' => ['default_sell_price', 20, ['default_sell_price' => 20.0, 'sell_price_inc_tax' => 23.6, 'profit_percent' => 97.5621]],
    'venda com imposto' => ['sell_price_inc_tax', 23.6, ['default_sell_price' => 20.0, 'sell_price_inc_tax' => 23.6, 'profit_percent' => 97.5621]],
]);

it('UC-PBULK-13 · o preço da tabela mexido muda só ele, e o tipo percentual fica [V0]', function () {
    $p = ($this->cheio)('variable');
    $antes = emnadaRetrato([$p->productId]);
    $props = emnadaAbrir($this, [$p->productId]);
    expect($props['products'][0]['variations'][1]['groupPrices'][$this->tabela])->toEqual(['valor' => 13.5555, 'tipo' => 'percentage']);

    $envio = emnadaEnvio($props);
    $envio['products'][$p->productId]['variations'][$p->variationId(1)] = ['group_prices' => [$this->tabela => 8.5]];
    emnadaSalvar($this, $envio);

    expect(emnadaMudou($antes, emnadaRetrato([$p->productId])))->toBe(['variation_group_prices.price_inc_tax' => 8.5]);
    expect(DB::table('variation_group_prices')->where('variation_id', $p->variationId(1))->value('price_type'))->toBe('percentage');
});

it('UC-PBULK-13 · lucro abaixo de -100% daria venda negativa, e o lote recusa [V0]', function () {
    $p = ($this->cheio)('single');
    $antes = emnadaRetrato([$p->productId]);
    $envio = emnadaEnvio(emnadaAbrir($this, [$p->productId]));
    $envio['products'][$p->productId]['variations'][$p->variationId(0)] = ['profit_percent' => -150];

    expect(emnadaSalvar($this, $envio)->json('props.recusa'))->toContain('não pode ser negativo');
    expect(emnadaRetrato([$p->productId]))->toEqual($antes);
});

it('UC-PBULK-14 · a chave da empresa decide a tela, e ?classico=1 volta à antiga', function () {
    $p = ($this->cheio)('single');
    $abrir = fn (string $url = '/products/bulk-edit') => $this->flushHeaders()->post($url, ['selected_products' => (string) $p->productId])->assertOk();

    emnadaChave([]);
    $abrir()->assertViewIs('product.bulk-edit');
    emnadaChave([$this->vizinho]); // ligada noutra empresa não vale para esta
    $abrir()->assertViewIs('product.bulk-edit');
    emnadaChave([$this->biz]);
    $abrir()->assertInertia(fn (AssertableInertia $page) => $page->component('Produto/BulkEdit')->has('products', 1)->where('products.0.id', $p->productId));
    $abrir('/products/bulk-edit?classico=1')->assertViewIs('product.bulk-edit');

    // Recarregar perde a seleção: volta para a lista em vez de procurar o produto "bulk-edit".
    $this->flushHeaders()->get('/products/bulk-edit')->assertRedirect('products');
    $this->get('/products/bulk-update')->assertRedirect('products');
});

it('UC-PBULK-15 · o lote recusado volta para a tela React com o motivo e nada grava', function () {
    $p = ($this->cheio)('single');
    $antes = emnadaRetrato([$p->productId]);
    $envio = emnadaEnvio(emnadaAbrir($this, [$p->productId]));
    $envio['products'][$p->productId]['tax'] = emnadaCadastro('tax_rates', $this->vizinho, EstoqueFixture::userId($this->vizinho), ['amount' => 10]);

    $r = emnadaSalvar($this, $envio)->assertOk();
    expect($r->json('component'))->toBe('Produto/BulkEdit')
        ->and($r->json('props.recusa'))->toContain('Nada foi gravado')
        ->and($r->json('props.products.0.id'))->toBe($p->productId);
    expect(emnadaRetrato([$p->productId]))->toEqual($antes);
});

it('UC-PBULK-16 · tirar um local que a tela lista não tira o que ela não lista', function (string $caso) {
    $p = ($this->cheio)('single');
    $locais = fn (): array => DB::table('product_locations')->where('product_id', $p->productId)->orderBy('location_id')->pluck('location_id')->all();
    [$visivel, $oculto] = [EstoqueFixture::locationId($this->biz, '-EM'), EstoqueFixture::locationId($this->biz, '-EMOFF')];
    if ($caso === 'fora da permissão') { // o local está ativo, mas a pessoa só vê o outro
        DB::table('business_locations')->where('id', $oculto)->update(['is_active' => 1]);
        $this->user->revokePermissionTo('access_all_locations');
        $this->user->givePermissionTo(Permission::findOrCreate('location.' . $visivel, 'web'));
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->user->fresh());
    }
    $props = emnadaAbrir($this, [$p->productId]);
    expect(array_key_exists($oculto, $props['businessLocations']))->toBeFalse()->and(array_key_exists($visivel, $props['businessLocations']))->toBeTrue();

    $envio = emnadaEnvio($props);
    $envio['products'][$p->productId]['product_locations'] = [];
    emnadaSalvar($this, $envio);
    expect($locais())->toBe([$oculto]);
})->with(['desativado', 'fora da permissão']);

it('UC-PBULK-17 · acrescentar um produto à lista aberta traz a mesma linha, só da própria empresa [T0]', function () {
    $p = ($this->cheio)('variable');
    $daTela = emnadaAbrir($this, [$p->productId])['products'][0];
    $json = $this->flushHeaders()->getJson("/products/get-product-to-edit/{$p->productId}")->assertOk()->json();
    expect($json)->toEqual($daTela)->and($json['variations'])->toHaveCount(3);

    $alheio = EstoqueFixture::singleProduct($this->vizinho);
    $this->getJson("/products/get-product-to-edit/{$alheio->productId}")->assertNotFound();
});

/*
 * Ana abre dois produtos; Bia muda categoria, marca, imposto (18% → 10%) e locais deles; Ana muda um preço num só e salva.
 * Conta à mão: compra 20 com o imposto de agora, 10% → 22,00; lucro (12,6987 − 20) ÷ 20 = −36,5065%. A venda fica como a Bia deixou.
 */
it('UC-PBULK-18 · o que outra pessoa mudou depois de a tela abrir continua lá, nos dois produtos [V0]', function () {
    [$a, $b] = [($this->cheio)('single'), ($this->cheio)('variable')];
    $ids = [$a->productId, $b->productId];
    emnadaAbrir($this, $ids); // Ana

    $uid = (int) $this->user->id;
    $novoLocal = EstoqueFixture::locationId($this->biz, '-EMNOVO');
    $categoria = emnadaCadastro('categories', $this->biz, $uid, ['parent_id' => 0, 'category_type' => 'product']);
    DB::table('products')->whereIn('id', $ids)->update([ // Bia
        'category_id' => $categoria, 'sub_category_id' => null, 'brand_id' => emnadaCadastro('brands', $this->biz, $uid), 'tax' => emnadaCadastro('tax_rates', $this->biz, $uid, ['amount' => 10]),
    ]);
    foreach ($ids as $id) {
        DB::table('product_locations')->insert(['product_id' => $id, 'location_id' => $novoLocal]);
    }
    DB::table('variations')->whereIn('product_id', $ids)->update(['sell_price_inc_tax' => 13.9686]);
    $antes = emnadaRetrato($ids);

    emnadaSalvar($this, ['so_mexidos' => true, 'lote' => implode(',', $ids), 'products' => [
        $a->productId => ['variations' => [$a->variationId(0) => ['default_purchase_price' => 20]]],
    ]])->assertRedirect('products');

    expect(session('status.success'))->toBe(1, (string) session('status.msg'))
        ->and(emnadaMudou($antes, emnadaRetrato($ids)))->toEqual(['variations.default_purchase_price' => 20.0, 'variations.dpp_inc_tax' => 22.0, 'variations.profit_percent' => -36.5065]);
});

it('UC-PBULK-18 · mudar só o imposto refaz o preço com imposto de todas as variações, e nada mais [V0]', function () {
    $p = ($this->cheio)('variable');
    $antes = emnadaRetrato([$p->productId]);
    $dez = emnadaCadastro('tax_rates', $this->biz, (int) $this->user->id, ['amount' => 10]);

    emnadaSalvar($this, ['so_mexidos' => true, 'products' => [$p->productId => ['tax' => $dez]]])->assertRedirect('products');

    // 10,1234 × 1,1 = 11,13574 → 11,1357; 12,6987 × 1,1 = 13,96857 → 13,9686.
    expect(emnadaMudou($antes, emnadaRetrato([$p->productId])))->toEqual(['products.tax' => (float) $dez, 'variations.dpp_inc_tax' => 11.1357, 'variations.sell_price_inc_tax' => 13.9686]);
    expect(DB::table('variations')->where('product_id', $p->productId)->pluck('sell_price_inc_tax')->map(fn ($v) => (float) $v)->all())->toBe([13.9686, 13.9686, 13.9686]);
});

it('UC-PBULK-18 · marcar e desmarcar local mexe só nele; tirar o imposto e a marca grava vazio', function () {
    $p = ($this->cheio)('single');
    $locais = fn (): array => DB::table('product_locations')->where('product_id', $p->productId)->orderBy('location_id')->pluck('location_id')->all();
    [$visivel, $oculto, $novo] = [EstoqueFixture::locationId($this->biz, '-EM'), EstoqueFixture::locationId($this->biz, '-EMOFF'), EstoqueFixture::locationId($this->biz, '-EMNOVO')];
    $antes = emnadaRetrato([$p->productId]);
    $enviar = fn (array $linha) => emnadaSalvar($this, ['so_mexidos' => true, 'products' => [$p->productId => $linha]])->assertRedirect('products');

    $enviar(['locais_novos' => [$novo]]);
    expect($locais())->toEqualCanonicalizing([$visivel, $oculto, $novo]);
    $enviar(['locais_tirados' => [$novo, $oculto]]); // o oculto a tela não lista: não sai
    expect($locais())->toEqualCanonicalizing([$visivel, $oculto])->and(emnadaRetrato([$p->productId]))->toEqual($antes);

    $enviar(['tax' => null, 'brand_id' => null]);
    expect((array) DB::table('products')->where('id', $p->productId)->first(['tax', 'brand_id']))->toBe(['tax' => null, 'brand_id' => null])
        ->and((float) DB::table('variations')->where('product_id', $p->productId)->value('sell_price_inc_tax'))->toBe(12.6987);
});

it('UC-PBULK-18 · local de outra empresa é recusado, e a tela volta com todos os produtos que estavam abertos [T0]', function () {
    [$a, $b] = [($this->cheio)('single'), ($this->cheio)('single')];
    $ids = [$a->productId, $b->productId];
    $antes = emnadaRetrato($ids);

    $r = emnadaSalvar($this, ['so_mexidos' => true, 'lote' => implode(',', $ids), 'products' => [
        $a->productId => ['locais_novos' => [EstoqueFixture::locationId($this->vizinho, '-EM')]],
    ]])->assertOk();

    expect($r->json('props.recusa'))->toContain('Nada foi gravado')->and(array_column($r->json('props.products'), 'id'))->toEqualCanonicalizing($ids)
        ->and(emnadaRetrato($ids))->toEqual($antes);
});

<?php

declare(strict_types=1);

// Cobre UC-PBULK-10 e UC-PBULK-11 (resources/js/Pages/Produto/BulkEdit.casos.md). G-2 rastreabilidade caso↔teste (ADR 0264).

use App\Utils\ProductUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\Support\EstoqueFixture;

/**
 * Edição em massa Blade, a tela que a lista de produtos abre: salvar sem mexer não muda preço nem inventa preço
 * zero em tabela de preço.
 *
 * ÂNCORA (contrato, não implementação): REGRA MESTRE de valor (proibicoes.md). O envio é o formulário real: o
 * teste abre a tela, relê os campos do HTML e devolve como o navegador.
 *
 * ⛔ Tenant 98 (ADR 0358). NUNCA biz=4.
 * ⚠️ SKIP sem schema MySQL: leia assertions, não "0 failed" (LC-13).
 */
uses(DatabaseTransactions::class);

const PBB_CAMPOS = ['default_purchase_price', 'dpp_inc_tax', 'profit_percent', 'default_sell_price', 'sell_price_inc_tax'];
const PBB_QUATRO_CASAS = [18.1818, 20.0, 83.3352, 33.3333, 36.6666];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente — roda na lane MySQL / CT 100.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente — rode com DB_CONNECTION=mysql no CT 100.');
    }
    $user = \App\User::where('business_id', $this->biz)->first();
    if (! $user) {
        $this->markTestSkipped('Sem user no business seeded.');
    }
    $this->actingAs($user);
    session([
        'user.business_id' => $this->biz, 'user.id' => $user->id, 'business.id' => $this->biz, 'business.currency_precision' => 2,
        'currency' => ['decimal_separator' => ',', 'thousand_separator' => '.', 'symbol' => 'R$', 'code' => 'BRL', 'symbol_placement' => 'before'],
    ]);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    Permission::findOrCreate('product.update', 'web');
    $user->givePermissionTo('product.update');

    $produto = EstoqueFixture::singleProduct($this->biz);
    $this->produto = (int) $produto->productId;
    $this->variacao = (int) $produto->variationId(0);
    $imposto = DB::table('tax_rates')->insertGetId(['business_id' => $this->biz, 'name' => 'PBB ' . uniqid(), 'amount' => 10, 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('products')->where('id', $this->produto)->update(['tax' => $imposto]);
    DB::table('variations')->where('id', $this->variacao)->update(array_combine(PBB_CAMPOS, PBB_QUATRO_CASAS));
});

function pbbLer(int $variacao): array
{
    return array_map('floatval', array_values((array) DB::table('variations')->where('id', $variacao)->first(PBB_CAMPOS)));
}

function pbbTabela(int $biz): int
{
    return (int) DB::table('selling_price_groups')->insertGetId(['name' => 'PBB ' . uniqid(), 'business_id' => $biz, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
}

function pbbPrecoNaTabela(int $variacao, int $tabela, float $preco, string $tipo = 'fixed'): void
{
    DB::table('variation_group_prices')->insert(['variation_id' => $variacao, 'price_group_id' => $tabela, 'price_inc_tax' => $preco, 'price_type' => $tipo, 'created_at' => now(), 'updated_at' => now()]);
}

/** Abre a tela, troca os campos de preço dados e salva como o navegador faria. */
function pbbSalvar(mixed $t, array $trocas = []): void
{
    $html = (string) $t->post('/products/bulk-edit', ['selected_products' => (string) $t->produto])->assertOk()->getContent();
    $dom = new DOMDocument();
    @$dom->loadHTML('<?xml encoding="utf-8"?>' . $html);
    $xp = new DOMXPath($dom);
    $pares = [];
    foreach ($xp->query('//input[starts-with(@name,"products[")]') as $campo) {
        $pares[] = urlencode($campo->getAttribute('name')) . '=' . urlencode($campo->getAttribute('value'));
    }
    foreach ($xp->query('//select[starts-with(@name,"products[")]//option[@selected]') as $opcao) {
        $select = $xp->query('ancestor::select', $opcao)->item(0);
        $pares[] = urlencode($select->getAttribute('name')) . '=' . urlencode($opcao->getAttribute('value'));
    }
    parse_str(implode('&', $pares), $envio);
    $linha = &$envio['products'][$t->produto];
    $linha += ['category_id' => '', 'sub_category_id' => '', 'brand_id' => '', 'tax' => ''];
    expect($linha['variations'][$t->variacao] ?? [])->toHaveKeys(PBB_CAMPOS); // a tela mandou os cinco preços
    $linha['variations'][$t->variacao] = array_replace_recursive($linha['variations'][$t->variacao], $trocas);

    $t->post('/products/bulk-update', $envio);
    expect(session('status')['success'] ?? null)->toBe(1);
}

it('UC-PBULK-10 · salvar sem mexer mantém as quatro casas do preço [V0]', function () {
    $tabela = pbbTabela($this->biz);
    pbbPrecoNaTabela($this->variacao, $tabela, 12.3456);

    pbbSalvar($this);
    pbbSalvar($this);

    expect(pbbLer($this->variacao))->toBe(PBB_QUATRO_CASAS)
        ->and((float) DB::table('variation_group_prices')->where('variation_id', $this->variacao)->where('price_group_id', $tabela)->value('price_inc_tax'))->toBe(12.3456);
});

it('UC-PBULK-10 · mudar a venda grava o digitado e mantém a compra como estava [V0]', function () {
    // O que o JS da tela preenche ao digitar 44 em "venda com imposto": 44 ÷ 1,10 = 40; margem sobre a compra mostrada (18,18) = 120,02.
    pbbSalvar($this, ['sell_price_inc_tax' => '44,00', 'default_sell_price' => '40,00', 'profit_percent' => '120,02']);

    expect(pbbLer($this->variacao))->toBe([18.1818, 20.0, 120.02, 40.0, 44.0]);
});

it('UC-PBULK-10 · um centavo a mais é mudança e fica gravado [V0]', function () {
    pbbSalvar($this, ['sell_price_inc_tax' => '36,68']);

    expect(pbbLer($this->variacao)[4])->toBe(36.68);
});

it('UC-PBULK-11 · tabela sem preço continua sem preço, e a venda não sai por zero [V0]', function (string $campo) {
    $tabela = pbbTabela($this->biz);

    pbbSalvar($this, ['group_prices' => [$tabela => $campo]]);

    expect(DB::table('variation_group_prices')->where('variation_id', $this->variacao)->where('price_group_id', $tabela)->exists())->toBeFalse()
        ->and(app(ProductUtil::class)->getVariationGroupPrice($this->variacao, $tabela, null)['price_inc_tax'])->toBe('');
})->with(['zero, como a tela mostra' => ['0'], 'zero formatado' => ['0,00'], 'vazio' => ['']]);

it('UC-PBULK-11 · preço digitado em tabela sem preço é gravado [V0]', function () {
    $tabela = pbbTabela($this->biz);

    pbbSalvar($this, ['group_prices' => [$tabela => '15,50']]);

    expect((float) app(ProductUtil::class)->getVariationGroupPrice($this->variacao, $tabela, null)['price_inc_tax'])->toBe(15.5);
});

it('UC-PBULK-11 · preço que já existe na tabela pode mudar, inclusive para zero, e o tipo fica [V0]', function () {
    [$fixo, $percentual] = [pbbTabela($this->biz), pbbTabela($this->biz)];
    pbbPrecoNaTabela($this->variacao, $fixo, 19.95);
    pbbPrecoNaTabela($this->variacao, $percentual, 90, 'percentage');

    pbbSalvar($this, ['group_prices' => [$fixo => '0,00']]);

    $linhas = DB::table('variation_group_prices')->where('variation_id', $this->variacao)->get()->keyBy('price_group_id');
    expect((float) $linhas[$fixo]->price_inc_tax)->toBe(0.0)
        ->and((float) $linhas[$percentual]->price_inc_tax)->toBe(90.0)
        ->and($linhas[$percentual]->price_type)->toBe('percentage');
});

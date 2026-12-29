<?php

declare(strict_types=1);

/**
 * Pest 4 Browser · o produto aberto ao lado da conversa da Jana (UC-PIDX-57).
 *
 * A ficha do produto (`app/Services/Jana/ProdutoAoLado.php`) leva para `/products?ver={id}`: a
 * lista de produtos com o painel de detalhe aberto. A aba "Tela" do painel da Jana abre esse
 * endereço com `lado=1`, num quadro de cerca de 576px. Este teste abre a mesma URL nessa largura,
 * espera o painel carregar o produto e mede o layout resolvido: sem o menu do sistema, sem rolagem
 * lateral na página e nada passando da largura. Só tabela larga, dentro de um contêiner que rola e
 * cabe no quadro, não conta como vazamento; o que vazar sai listado pelo nome.
 *
 * Usuário e empresa do tenant do gate (VisregTenantSeeder), como o `TelasFabricacaoTest`. A
 * moldura vale para toda empresa; outras chaves desligadas por stub. Cria e apaga um produto marcado (sem estoque, sem preço).
 * Roda só no CI (step do visual-regression.yml).
 */

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;

const PAL_SKU = 'E2E-AOLADO-PROD';
const PAL_NOME = 'Produto E2E ao lado';

beforeEach(function () {
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => 'oimpresso_test',
    ]);
    DB::purge('mysql');

    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return false; // As chaves da Jana saíram em 2026-12-17 (decisão [W]); as outras seguem desligadas.
        }
    });

    palLimpar();
});

afterEach(function () {
    palLimpar();
    app()->forgetInstance(\App\Services\FeatureFlagService::class);
});

function palLimpar(): void
{
    $ids = DB::table('products')->where('sku', PAL_SKU)->pluck('id')->all();
    if ($ids === []) {
        return;
    }
    DB::table('variations')->whereIn('product_id', $ids)->delete();
    DB::table('product_variations')->whereIn('product_id', $ids)->delete();
    DB::table('products')->whereIn('id', $ids)->delete();
}

/** Admin do tenant do gate. Falha alto: sem fixture não pode virar verde silencioso. */
function palAdmin(): User
{
    $business = Business::orderBy('id')->first();
    if (! $business) {
        throw new RuntimeException('Sem business seedado: o VisregTenantSeeder não rodou.');
    }
    $admin = User::where('business_id', $business->id)->orderBy('id')->first();
    if (! $admin) {
        throw new RuntimeException('Sem user no business seedado: não dá pra autenticar.');
    }

    return $admin;
}

/** Produto simples do tenant do gate, sem estoque. */
function palProduto(User $admin): int
{
    $biz = (int) $admin->business_id;
    $unit = (int) DB::table('units')->where('business_id', $biz)->orderBy('id')->value('id');
    $p = (int) DB::table('products')->insertGetId([
        'business_id' => $biz, 'name' => PAL_NOME, 'type' => 'single', 'unit_id' => $unit,
        'tax_type' => 'exclusive', 'sku' => PAL_SKU, 'barcode_type' => 'C128', 'enable_stock' => 0,
        'alert_quantity' => 0, 'created_by' => $admin->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $pv = DB::table('product_variations')->insertGetId([
        'product_id' => $p, 'name' => 'DUMMY', 'is_dummy' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('variations')->insert([
        'name' => 'DUMMY', 'product_id' => $p, 'product_variation_id' => $pv, 'sub_sku' => PAL_SKU,
        'default_purchase_price' => 0, 'dpp_inc_tax' => 0, 'profit_percent' => 0,
        'default_sell_price' => 0, 'sell_price_inc_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return $p;
}

/** Abre `/products?ver={id}&lado=1` a 576px e espera o painel com o produto carregado. */
function palAbrir()
{
    $admin = palAdmin();
    $id = palProduto($admin);
    $page = visit('/_visreg-login/'.$admin->id.'?to='.urlencode("/products?ver={$id}&lado=1"))->resize(576, 900);
    $pronto = "(() => { const s = document.querySelector('[data-slot=\"sheet-content\"]');"
        ." return !!s && !s.querySelector('[aria-busy=\"true\"]') && s.innerText.includes('".PAL_NOME."'); })()";
    for ($i = 0; $i < 60; $i++) {
        if ($page->script($pronto) === true) {
            return $page;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException('O painel do produto não carregou no quadro ao lado.');
}

function palMedir($page): array
{
    return json_decode((string) $page->script(<<<'JS'
        (() => {
          const largura = document.documentElement.clientWidth;
          const rolaPorDentro = (el) => {
            // Só tabela larga pode passar da largura, e só se o contêiner que a rola couber no quadro.
            const tabela = el.closest('table');
            if (!tabela) return false;
            for (let a = tabela.parentElement; a && a !== document.body; a = a.parentElement) {
              if (getComputedStyle(a).overflowX !== 'visible') return a.getBoundingClientRect().right <= largura + 1;
            }
            return false;
          };
          const vazam = [];
          for (const el of document.querySelectorAll('body *')) {
            const r = el.getBoundingClientRect();
            if (r.width === 0 || r.right <= largura + 1) continue;
            const pai = el.parentElement?.getBoundingClientRect();
            if (pai && pai.right > largura + 1) continue;
            if (rolaPorDentro(el)) continue;
            vazam.push(`${el.tagName.toLowerCase()}${el.dataset.contract ? '[' + el.dataset.contract + ']' : ''}.${String(el.className).slice(0, 60)} → ${Math.round(r.right)}`);
            if (vazam.length >= 8) break;
          }
          return JSON.stringify({
            moldura: document.querySelector('[data-moldura]')?.getAttribute('data-moldura') ?? null,
            menu: !!document.querySelector('aside.sb'),
            lado: new URLSearchParams(location.search).get('lado'),
            rolagem: document.documentElement.scrollWidth > largura,
            vazam,
          });
        })()
    JS), true);
}

it('UC-PIDX-57 · o produto abre ao lado: painel carregado, sem menu, cabe em 576px', function () {
    $m = palMedir(palAbrir());

    expect($m['lado'])->toBe('1')
        ->and($m['moldura'])->toBe('lado')
        ->and($m['menu'])->toBeFalse()
        ->and($m['vazam'])->toBe([])
        ->and($m['rolagem'])->toBeFalse();
});

it('UC-PIDX-57 · o produto ao lado abre sem erro de JS e no axe', function () {
    palAbrir()->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
});

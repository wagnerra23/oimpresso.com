<?php

declare(strict_types=1);

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Schema;

/**
 * Item "WooCommerce" do hub Vendas — só aparece para quem a tela deixa entrar (lote 1.4 da auditoria
 * Woocommerce, 2026-12-22, achado S16).
 *
 * Antes o ghost `woocommerce` era fixo: todo usuário do hub Vendas recebia o link, e quem não tinha o
 * pacote `woocommerce_module` caía em 403 em /woocommerce. Agora a guarda é a mesma da rota
 * (WoocommerceAuthorizationService::podeAcessarModulo) mais ao menos uma permissão `woocommerce.*`.
 *
 * Caminho real: a requisição a /sells passa pelo AdminSidebarMenu e o assert lê os ghosts serializados
 * em `shell.menu`. Controle positivo em todos os casos: o ghost do Catálogo QR (pacote e product.view
 * liberados), para que o "não contém" não passe no vácuo.
 *
 * Pacote pelo ModuleUtil parcial; permissões do papel reais. Tenant de teste 98 (ADR 0358), nunca biz=4.
 * ⚠️ SKIP sem schema MySQL: leia assertions, não "0 failed" (LC-13).
 *
 * @see app/Http/Middleware/AdminSidebarMenu.php  bloco //Sell dropdown, $woocommerce_visible
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('business_locations')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    wooMenuPacote(true);
});

function wooMenuPacote(bool $temWoo): void
{
    $GLOBALS['woo_menu_tem_pacote'] = $temWoo;
    if (! (app()->bound(ModuleUtil::class) && app(ModuleUtil::class) instanceof \Mockery\MockInterface)) {
        $mu = Mockery::mock(ModuleUtil::class)->makePartial();
        $mu->shouldReceive('hasThePermissionInSubscription')
            ->andReturnUsing(fn ($biz, $perm) => $perm === 'woocommerce_module' ? $GLOBALS['woo_menu_tem_pacote'] : true);
        app()->instance(ModuleUtil::class, $mu);
    }
}

/** Hrefs dos ghosts do menu serializado, achatados. */
function wooMenuGhosts($teste, array $permissoes): array
{
    $teste->actingAs($teste->usuarioComPermissoes($permissoes, $teste->business));
    $resp = $teste->get('/sells');
    $resp->assertOk();

    $hrefs = [];
    $walk = function (array $itens) use (&$walk, &$hrefs) {
        foreach ($itens as $item) {
            foreach ((array) ($item['ghosts'] ?? []) as $ghost) {
                $hrefs[] = (string) ($ghost['href'] ?? '');
            }
            $walk((array) ($item['children'] ?? []));
        }
    };
    $walk((array) data_get($resp->viewData('page'), 'props.shell.menu', []));

    return $hrefs;
}

const WOO_MENU_BASE = ['sell.view', 'product.view', 'access_all_locations'];

test('com o pacote e uma permissão do módulo, o menu mostra WooCommerce [T0]', function () {
    $ghosts = wooMenuGhosts($this, [...WOO_MENU_BASE, 'woocommerce.sync_orders']);

    $this->assertContains('/product-catalogue/catalogue-qr', $ghosts, 'controle positivo: ghosts serializados');
    $this->assertContains('/woocommerce', $ghosts);
});

test('sem o pacote woocommerce_module, o menu não mostra WooCommerce, mesmo com a permissão [T0]', function () {
    wooMenuPacote(false);
    $ghosts = wooMenuGhosts($this, [...WOO_MENU_BASE, 'woocommerce.sync_orders']);

    $this->assertContains('/product-catalogue/catalogue-qr', $ghosts, 'controle positivo: ghosts serializados');
    $this->assertNotContains('/woocommerce', $ghosts);
});

test('com o pacote e sem nenhuma permissão woocommerce.*, o menu não mostra WooCommerce [T0]', function () {
    $ghosts = wooMenuGhosts($this, WOO_MENU_BASE);

    $this->assertContains('/product-catalogue/catalogue-qr', $ghosts, 'controle positivo: ghosts serializados');
    $this->assertNotContains('/woocommerce', $ghosts);
});

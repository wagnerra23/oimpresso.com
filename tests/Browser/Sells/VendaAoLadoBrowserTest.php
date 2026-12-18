<?php

declare(strict_types=1);

/**
 * Pest 4 Browser · a venda aberta ao lado da conversa da Jana (UC-SH-20).
 *
 * A Jana abre a venda pelo link da ficha (`/sells?open={id}`) com `lado=1`, num quadro de
 * cerca de 576px (45% de 1280). Aqui se mede, no navegador, o que a pessoa vê nesse quadro:
 * sem o menu do sistema, a gaveta da venda aberta e inteira na largura, sem rolagem lateral.
 *
 * Mede o layout resolvido (getBoundingClientRect, scrollWidth), não as classes: a classe é
 * a intenção, a medida é o que aparece (§5 2026-07-16).
 *
 * Tenant 98 (VisregEmptyTenantSeeder), moldura sem chave (toda empresa), outras chaves desligadas por stub;
 * cria e apaga um cliente e uma venda marcados. Roda só no CI (step do visual-regression.yml).
 */

use Illuminate\Support\Facades\DB;

const VAL_BIZ = 98;
const VAL_ADMIN = 98;
const VAL_MARCA = 'E2E-AOLADO-VENDA';

beforeEach(function () {
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => 'oimpresso_test',
    ]);
    DB::purge('mysql');

    if (! DB::table('users')->where('id', VAL_ADMIN)->where('business_id', VAL_BIZ)->exists()) {
        throw new RuntimeException('Admin do tenant 98 ausente: o VisregEmptyTenantSeeder não rodou.');
    }

    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return false; // As chaves da Jana saíram em 2026-12-17 (decisão [W]); as outras seguem desligadas.
        }
    });

    valLimpar();
});

afterEach(function () {
    valLimpar();
    app()->forgetInstance(\App\Services\FeatureFlagService::class);
});

function valLimpar(): void
{
    DB::table('transactions')->where('business_id', VAL_BIZ)->where('invoice_no', VAL_MARCA)->delete();
    DB::table('contacts')->where('business_id', VAL_BIZ)->where('contact_id', VAL_MARCA)->delete();
}

function valVenda(): int
{
    $cliente = DB::table('contacts')->insertGetId([
        'business_id' => VAL_BIZ, 'type' => 'customer', 'is_customer' => 1, 'name' => 'Cliente E2E ao lado',
        'contact_id' => VAL_MARCA, 'created_by' => VAL_ADMIN, 'is_default' => 0,
    ]);

    return (int) DB::table('transactions')->insertGetId([
        'business_id' => VAL_BIZ, 'location_id' => VAL_BIZ, 'type' => 'sell', 'status' => 'final',
        'payment_status' => 'due', 'contact_id' => $cliente, 'invoice_no' => VAL_MARCA,
        'transaction_date' => now()->toDateTimeString(), 'total_before_tax' => 10, 'final_total' => 10,
        'created_by' => VAL_ADMIN, 'essentials_duration' => 0,
    ]);
}

/** Abre a venda ao lado, no quadro de 576px, e espera a gaveta. */
function valAbrir(int $id, int $largura = 576)
{
    $destino = "/sells?open={$id}&lado=1";
    $page = visit('/_visreg-login/'.VAL_ADMIN.'?to='.urlencode($destino))->resize($largura, 900);

    for ($i = 0; $i < 60; $i++) {
        if ($page->script("!!document.querySelector('[data-slot=\"sheet-content\"]')") === true) {
            return $page;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException("A gaveta da venda não abriu a {$largura}px.");
}

it('UC-SH-20 · a 576px, sem o menu do sistema, a gaveta da venda cabe inteira e não há rolagem lateral', function () {
    $page = valAbrir(valVenda());

    $medida = $page->script(<<<'JS'
        (() => {
          const g = document.querySelector('[data-slot="sheet-content"]').getBoundingClientRect();
          const raiz = document.documentElement;
          return JSON.stringify({
            moldura: document.querySelector('[data-moldura]')?.getAttribute('data-moldura') ?? null,
            menu: !!document.querySelector('aside.sb'),
            esquerda: Math.round(g.left),
            direita: Math.round(g.right),
            largura: raiz.clientWidth,
            rolagem: raiz.scrollWidth > raiz.clientWidth,
          });
        })()
    JS);
    $m = json_decode((string) $medida, true);

    expect($m['moldura'])->toBe('lado')
        ->and($m['menu'])->toBeFalse()
        ->and($m['esquerda'])->toBeGreaterThanOrEqual(0)
        ->and($m['direita'])->toBeLessThanOrEqual($m['largura'])
        ->and($m['rolagem'])->toBeFalse();
});

it('UC-SH-20 · a venda ao lado abre sem erro de JS e no axe', function () {
    valAbrir(valVenda())->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
});

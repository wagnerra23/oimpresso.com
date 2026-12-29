<?php

declare(strict_types=1);

/**
 * Pest 4 Browser · o cliente aberto ao lado da conversa da Jana (UC-CIDX-52; até 2026-12-20 era
 * "UC-CIDX-48", id que colidia com o do cadastro novo em PF — cada teste creditava o outro).
 *
 * A Jana abre o cliente pelo link da ficha (`/cliente/{id}`) com `lado=1`, num quadro de cerca
 * de 576px. A rota tem dois caminhos, e os dois são medidos:
 *  - lista nova ligada (`mwart.cliente_index.enabled`): redireciona para `/cliente?contact_id=`
 *    e abre a gaveta; o redirecionamento tem de manter o `lado=1`;
 *  - desligada: a tela do cliente inteira (`Cliente/Show`).
 *
 * Mede o layout resolvido: sem o menu do sistema e nada passando da largura do quadro. Na falha,
 * o teste lista pelo nome o que vazou.
 *
 * Tenant 98 (VisregEmptyTenantSeeder), moldura sem chave (toda empresa), outras chaves desligadas por stub; cria e apaga um cliente
 * marcado. Roda só no CI (step do visual-regression.yml).
 */

use Illuminate\Support\Facades\DB;

const CAL_BIZ = 98;
const CAL_ADMIN = 98;
const CAL_MARCA = 'E2E-AOLADO-CLI';

beforeEach(function () {
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => 'oimpresso_test',
    ]);
    DB::purge('mysql');

    if (! DB::table('users')->where('id', CAL_ADMIN)->where('business_id', CAL_BIZ)->exists()) {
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

    calLimpar();
});

afterEach(function () {
    calLimpar();
    app()->forgetInstance(\App\Services\FeatureFlagService::class);
});

function calLimpar(): void
{
    DB::table('contacts')->where('business_id', CAL_BIZ)->where('contact_id', CAL_MARCA)->delete();
}

function calCliente(): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => CAL_BIZ, 'type' => 'customer', 'is_customer' => 1, 'name' => 'Cliente E2E ao lado',
        'contact_id' => CAL_MARCA, 'created_by' => CAL_ADMIN, 'is_default' => 0,
    ]);
}

/** Abre o cliente no quadro de 576px e espera o sinal da tela. */
function calAbrir(int $id, string $sinal)
{
    $page = visit('/_visreg-login/'.CAL_ADMIN.'?to='.urlencode("/cliente/{$id}?lado=1"))->resize(576, 900);
    for ($i = 0; $i < 60; $i++) {
        if ($page->script("!!document.querySelector('{$sinal}')") === true) {
            return $page;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException("O cliente não montou ({$sinal}) no quadro ao lado.");
}

/** Moldura, menu, rolagem lateral e o que passa da largura (pelo nome). */
function calMedir($page): array
{
    return json_decode((string) $page->script(<<<'JS'
        (() => {
          const largura = document.documentElement.clientWidth;
          const vazam = [];
          for (const el of document.querySelectorAll('body *')) {
            const r = el.getBoundingClientRect();
            if (r.width === 0 || r.right <= largura + 1) continue;
            const pai = el.parentElement?.getBoundingClientRect();
            if (pai && pai.right > largura + 1) continue;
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

it('UC-CIDX-52 · lista nova ligada: o redirecionamento mantém o quadro e a gaveta cabe em 576px', function () {
    config(['mwart.cliente_index.enabled' => true]);
    $m = calMedir(calAbrir(calCliente(), '[data-contract="drawer-de-detalhe"]'));

    expect($m['lado'])->toBe('1')
        ->and($m['moldura'])->toBe('lado')
        ->and($m['menu'])->toBeFalse()
        ->and($m['vazam'])->toBe([])
        ->and($m['rolagem'])->toBeFalse();
});

it('UC-CIDX-52 · lista nova desligada: a tela do cliente cabe em 576px, sem menu', function () {
    config(['mwart.cliente_index.enabled' => false]);
    $m = calMedir(calAbrir(calCliente(), '[data-moldura] main'));

    expect($m['moldura'])->toBe('lado')
        ->and($m['menu'])->toBeFalse()
        ->and($m['vazam'])->toBe([])
        ->and($m['rolagem'])->toBeFalse();
});

it('UC-CIDX-52 · o cliente ao lado abre sem erro de JS e no axe', function () {
    config(['mwart.cliente_index.enabled' => true]);
    calAbrir(calCliente(), '[data-contract="drawer-de-detalhe"]')->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
});

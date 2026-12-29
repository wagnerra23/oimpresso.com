<?php

declare(strict_types=1);

/**
 * Pest 4 Browser · lista de clientes (/cliente) a 1280 e 1440 px, com axe (UC-CIDX-53).
 *
 * 1280 é o monitor da persona de balcão; 1440, o de escritório. Mede no Chromium real o que o
 * Vitest (tests/js/cliente-index-a11y-forma.test.tsx) não alcança: contraste (axe nível 1 =
 * crítico + sério), a tabela cabendo sem rolagem lateral e a busca rápida (⌘K) abrindo como
 * caixa de combinação com a lista de resultados ligada ao campo.
 *
 * Tenant 98 (VisregEmptyTenantSeeder) — nunca o 4. TODAS as chaves de recurso ficam desligadas
 * por stub do FeatureFlagService (a cobrança segue desligada em produção; nada é ligado aqui).
 * Cria e apaga um cliente marcado. Roda só no CI (step advisory do visual-regression.yml).
 */

use Illuminate\Support\Facades\DB;

const CIX_BIZ = 98;
const CIX_ADMIN = 98;
const CIX_MARCA = 'E2E-LISTA-CLI';

beforeEach(function () {
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => 'oimpresso_test',
    ]);
    DB::purge('mysql');

    if (! DB::table('users')->where('id', CIX_ADMIN)->where('business_id', CIX_BIZ)->exists()) {
        throw new RuntimeException('Admin do tenant 98 ausente: o VisregEmptyTenantSeeder não rodou.');
    }

    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return false; // Tudo desligado: a tela tem de funcionar inteira sem chave nenhuma.
        }
    });

    cixLimpar();
    DB::table('contacts')->insert([
        'business_id' => CIX_BIZ, 'type' => 'customer', 'is_customer' => 1, 'name' => 'Cliente E2E lista',
        'contact_id' => CIX_MARCA, 'created_by' => CIX_ADMIN, 'is_default' => 0,
    ]);
});

afterEach(function () {
    cixLimpar();
    app()->forgetInstance(\App\Services\FeatureFlagService::class);
});

function cixLimpar(): void
{
    DB::table('contacts')->where('business_id', CIX_BIZ)->where('contact_id', CIX_MARCA)->delete();
}

/** Abre a lista na largura pedida e espera a linha do cliente marcado (a tabela é deferida). */
function cixAbrir(int $largura)
{
    $page = visit('/_visreg-login/'.CIX_ADMIN.'?to='.urlencode('/cliente'))->resize($largura, 900);
    for ($i = 0; $i < 60; $i++) {
        if ($page->script("document.body.innerText.includes('Cliente E2E lista')") === true) {
            return $page;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException("A lista de clientes não mostrou o cliente marcado a {$largura}px.");
}

it('UC-CIDX-53 · a lista cabe sem rolagem lateral, sem erro de JS e sem violação axe crítica ou séria', function (int $largura) {
    $page = cixAbrir($largura);

    $rolagem = $page->script('document.documentElement.scrollWidth > document.documentElement.clientWidth');
    expect($rolagem)->toBeFalse();

    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
})->with(['balcão 1280' => [1280], 'escritório 1440' => [1440]]);

it('UC-CIDX-53 · ⌘K abre a busca rápida como caixa de combinação ligada à lista de resultados', function () {
    $page = cixAbrir(1280);
    $page->script("window.dispatchEvent(new KeyboardEvent('keydown', { key: 'k', ctrlKey: true, bubbles: true }))");
    $page->wait(0.3);

    $m = json_decode((string) $page->script(<<<'JS'
        (() => {
          const campo = document.querySelector('[role="combobox"][aria-label="Termo de busca"]');
          const lista = campo && document.getElementById(campo.getAttribute('aria-controls'));
          const ativa = campo && document.getElementById(campo.getAttribute('aria-activedescendant') || '');
          return JSON.stringify({
            campo: !!campo,
            lista: lista?.getAttribute('role') ?? null,
            ativaSelecionada: ativa?.getAttribute('aria-selected') ?? null,
          });
        })()
    JS), true);

    expect($m['campo'])->toBeTrue()
        ->and($m['lista'])->toBe('listbox')
        ->and($m['ativaSelecionada'])->toBe('true');

    $page->assertNoAccessibilityIssues(level: 1);
});

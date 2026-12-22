<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — as 3 telas React do WooCommerce no navegador, cada uma com axe.
 *
 * Telas (Modules/Woocommerce/Resources/js/Pages/Woocommerce/):
 *   'Woocommerce/Painel/Index'       /woocommerce
 *   'Woocommerce/Configuracao/Index' /woocommerce/api-settings
 *   'Woocommerce/Log/Index'          /woocommerce/view-sync-log
 *
 * ── O BURACO QUE ISTO FECHA (medido, não suposto) ─────────────────────────────
 * Auditoria do Woocommerce aprovada por [W] em 2026-12-22, eixo 1, lote 3: nenhuma das 3 telas
 * tinha teste de navegador, axe nem vitest. Os UC só eram defendidos pelos testes Feature
 * (`Modules/Woocommerce/Tests/Feature/{Painel,Configuracao,Log}ContratoTest.php`), que provam o
 * payload Inertia, não que o navegador pinta a tela depois do `<Deferred>`.
 *
 * ── O QUE PROVA (viewport 1280) ───────────────────────────────────────────────
 *   - Painel · UC-WOOP-01 + UC-WOOP-03 [T0]: com a flag ligada a tela React monta; o produto sem
 *     id na loja do business 98 aparece como "Pendente de vínculo"; o do 99 não chega ao DOM.
 *   - Configuração · UC-WOOC-01 + UC-WOOC-03 [T0]: os 6 segredos salvos não chegam ao HTML; os 6
 *     campos aparecem como preenchidos; o endereço da loja aparece no campo.
 *   - Log · UC-WOOL-01 + UC-WOOL-03 [T0] + UC-WOOL-04: a execução com erro do 98 mostra o erro com
 *     o produto e o pedido; a busca pelo registro do 99 não acha nada.
 *   - Em cada tela: nenhum erro de JavaScript nem log de console, e 0 violações axe-core CRITICAL
 *     (`level: 0`, piso do A11yAxeBrowserTest).
 *
 * ── O QUE NÃO PROVA ──────────────────────────────────────────────────────────
 *   - Sincronizar, reiniciar e mapa de impostos: chamam a loja (API externa).
 *   - Forma comparada ao protótipo (medição design-diff) e pixel: nenhum `screenshot()` (ADR 0445).
 *   - Ligar a flag em produção: é decisão do [W]. Aqui ela é ligada só neste processo, por stub.
 *
 * ── COMO ENTRA ────────────────────────────────────────────────────────────────
 * Usuário `VisregEmptyTenantSeeder::USER_EMPTY` (id 98, business 98, papel `Admin#98` — tenant
 * fictício, ADR 0358; nunca biz=4 nem biz=1). O papel não dá `superadmin`, então o acesso vem do
 * pacote: cada caso grava uma assinatura com `woocommerce_module` e a apaga no fim. As rotas do
 * módulo têm `SetSessionData`, então o login vai direto para a tela.
 *
 * ── DADO ──────────────────────────────────────────────────────────────────────
 * Produtos e logs com marcador único (98 e 99), apagados pelos ids no `afterEach`. As colunas de
 * configuração da loja do business 98 são lidas antes e restauradas depois. Sem valor monetário
 * e sem dado pessoal real.
 *
 * ── ONDE RODA ─────────────────────────────────────────────────────────────────
 * CI apenas (memory/proibicoes.md §Ambiente): step "E2E de comportamento + axe · Woocommerce
 * (3 telas)" do `visual-regression.yml`.
 */

use Database\Seeders\VisregEmptyTenantSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

const WOOBRW_ADVERSARIO = 99;
const WOOBRW_ASSINATURA = 900110;
const WOOBRW_COLUNAS = ['woocommerce_api_settings', 'woocommerce_wh_oc_secret', 'woocommerce_wh_ou_secret', 'woocommerce_wh_od_secret', 'woocommerce_wh_or_secret'];

beforeEach(function () {
    config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'oimpresso_test']);
    DB::purge('mysql');

    // Falha alto: tenant ou schema ausente não pode virar verde por pulo.
    if (! DB::table('users')->where('id', VisregEmptyTenantSeeder::USER_EMPTY)->where('business_id', VisregEmptyTenantSeeder::BIZ_EMPTY)->exists()) {
        throw new RuntimeException('Sem o usuario 98 do business 98: o VisregEmptyTenantSeeder nao rodou.');
    }
    if (! DB::table('business')->where('id', WOOBRW_ADVERSARIO)->exists()) {
        throw new RuntimeException('Sem o business 99: o VisregTenantBLeakSeeder nao rodou.');
    }
    if (! Schema::hasColumn('products', 'woocommerce_product_id') || ! Schema::hasTable('woocommerce_sync_logs')) {
        throw new RuntimeException('Schema do Woocommerce ausente: as migrations do modulo nao rodaram.');
    }

    $this->wooMarca = 'WOOBRW'.strtoupper(substr(uniqid(), -6));
    $this->wooIds = ['products' => [], 'woocommerce_sync_logs' => []];
    $this->wooConfigAntes = (array) DB::table('business')->where('id', VisregEmptyTenantSeeder::BIZ_EMPTY)->first(WOOBRW_COLUNAS);

    DB::table('subscriptions')->where('id', WOOBRW_ASSINATURA)->delete();
    DB::table('subscriptions')->insert([
        'id' => WOOBRW_ASSINATURA,
        'business_id' => VisregEmptyTenantSeeder::BIZ_EMPTY,
        'package_id' => 900001, // pacote do VisregTenantSeeder; o que vale aqui é o package_details
        'start_date' => now()->toDateString(), // a mais recente vence em active_subscription()
        'end_date' => '2099-12-31',
        'package_price' => 0,
        'package_details' => json_encode(['name' => 'Fixture Woocommerce browser', 'woocommerce_module' => '1']),
        'created_id' => VisregEmptyTenantSeeder::USER_EMPTY,
        'status' => 'approved',
    ]);

    // A flag liga só neste processo; as outras chaves seguem desligadas.
    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return $flag === 'useV2WoocommercePainel';
        }
    });
});

afterEach(function () {
    foreach ($this->wooIds as $tabela => $ids) {
        if ($ids !== []) {
            DB::table($tabela)->whereIn('id', $ids)->delete();
        }
    }
    DB::table('subscriptions')->where('id', WOOBRW_ASSINATURA)->delete();
    if ($this->wooConfigAntes !== []) {
        DB::table('business')->where('id', VisregEmptyTenantSeeder::BIZ_EMPTY)->update($this->wooConfigAntes);
    }
    app()->forgetInstance(\App\Services\FeatureFlagService::class);
});

/** Produto sem id na loja (pendente). Nome com prefixo que ordena primeiro: a lista vem 50 por página, por nome. */
function wooBrwProduto($test, int $biz, string $sufixo): string
{
    $nome = '0000 '.$test->wooMarca.'-'.$sufixo;
    $test->wooIds['products'][] = (int) DB::table('products')->insertGetId([
        'name' => $nome, 'business_id' => $biz, 'type' => 'single', 'tax_type' => 'inclusive',
        'sku' => $test->wooMarca.'-'.$sufixo, 'created_by' => (int) DB::table('business')->where('id', $biz)->value('owner_id'),
        'woocommerce_product_id' => null, 'woocommerce_disable_sync' => 0, 'created_at' => now()->subDay(), 'updated_at' => now()->subDay(),
    ]);

    return $nome;
}

/** Log de pedidos com um erro de produto não encontrado. O 98 vem por último no tempo: abre no topo da lista. */
function wooBrwLog($test, int $biz, string $registro, string $produto): void
{
    $test->wooIds['woocommerce_sync_logs'][] = (int) DB::table('woocommerce_sync_logs')->insertGetId([
        'business_id' => $biz, 'sync_type' => 'orders', 'operation_type' => 'created',
        'data' => json_encode([$registro]),
        'details' => json_encode([['error_type' => 'order_product_not_found', 'product' => $produto, 'order_number' => '9001']]),
        'created_by' => (int) DB::table('business')->where('id', $biz)->value('owner_id'),
        'created_at' => now()->addMinutes(10), 'updated_at' => now()->addMinutes(10),
    ]);
}

/**
 * Loga como o usuário 98 direto na rota e espera os marcadores e o seletor da tela React.
 * Falha dizendo o último estado lido.
 */
function wooBrwAbrir(string $rota, array $marcadores, string $seletor)
{
    $page = visit('/_visreg-login/'.VisregEmptyTenantSeeder::USER_EMPTY.'?to='.urlencode($rota))->resize(1280, 800);

    $marcas = json_encode(array_map('mb_strtolower', $marcadores));
    $sel = json_encode($seletor);
    $js = "(() => { const t = (document.body ? document.body.innerText : '').replace(/\\s+/g, ' ').toLowerCase();"
        ." if (/unauthorized action/.test(t)) return 'ERRO-403';"
        ." if (!document.querySelector({$sel})) return 'SEM ' + {$sel};"
        ." const falta = {$marcas}.filter((m) => !t.includes(m));"
        ." return falta.length ? 'FALTA ' + falta.join(',') : 'PRONTO'; })()";

    $ultimo = null;
    for ($i = 0; $i < 40; $i++) {
        $ultimo = (string) $page->script($js);
        if ($ultimo === 'PRONTO') {
            expect((string) $page->script('window.location.pathname'))->toBe(parse_url($rota, PHP_URL_PATH));

            return $page;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException("A tela {$rota} nao estabilizou — ultimo estado: '{$ultimo}'.");
}

it('[T0] UC-WOOP-01 · UC-WOOP-03 · o painel React mostra o produto pendente do 98 e não o do 99, sem violação axe CRITICAL', function () {
    $proprio = wooBrwProduto($this, VisregEmptyTenantSeeder::BIZ_EMPTY, 'PROPRIO');
    $alheio = wooBrwProduto($this, WOOBRW_ADVERSARIO, 'ALHEIO');

    $page = wooBrwAbrir('/woocommerce', [$proprio, 'pendentes de vínculo'], '[data-contract="produtos-table"]');

    $n = json_encode($proprio);
    $linha = (string) $page->script("(() => { const tr = [...document.querySelectorAll('tbody tr')].find((r) => r.innerText.includes({$n})); return tr ? tr.innerText : 'SEM-LINHA'; })()");
    expect($linha)->toContain('Pendente de vínculo');
    expect(str_contains((string) $page->script('document.documentElement.outerHTML'), $alheio))->toBeFalse();

    $page->assertNoJavaScriptErrors()->assertNoConsoleLogs();
    $page->assertNoAccessibilityIssues(level: 0);
});

it('[T0] UC-WOOC-01 · UC-WOOC-03 · a configuração React não leva nenhum dos 6 segredos ao HTML e os mostra como preenchidos', function () {
    $segredos = [];
    foreach (['woocommerce_consumer_key' => 'ck_', 'woocommerce_consumer_secret' => 'cs_', 'woocommerce_wh_oc_secret' => 'oc_',
        'woocommerce_wh_ou_secret' => 'ou_', 'woocommerce_wh_od_secret' => 'od_', 'woocommerce_wh_or_secret' => 'or_'] as $campo => $prefixo) {
        $segredos[$campo] = $prefixo.$this->wooMarca.bin2hex(random_bytes(6));
    }
    $url = 'https://'.strtolower($this->wooMarca).'.exemplo.test';
    DB::table('business')->where('id', VisregEmptyTenantSeeder::BIZ_EMPTY)->update([
        'woocommerce_api_settings' => json_encode([
            'woocommerce_app_url' => $url,
            'woocommerce_consumer_key' => $segredos['woocommerce_consumer_key'],
            'woocommerce_consumer_secret' => $segredos['woocommerce_consumer_secret'],
            'woocommerce_wh_oc_secret' => $segredos['woocommerce_wh_oc_secret'],
        ]),
        'woocommerce_wh_oc_secret' => $segredos['woocommerce_wh_oc_secret'], 'woocommerce_wh_ou_secret' => $segredos['woocommerce_wh_ou_secret'],
        'woocommerce_wh_od_secret' => $segredos['woocommerce_wh_od_secret'], 'woocommerce_wh_or_secret' => $segredos['woocommerce_wh_or_secret'],
    ]);

    $page = wooBrwAbrir('/woocommerce/api-settings', ['chaves da api', 'webhooks de pedido'], '[data-contract="chaves"]');

    $html = (string) $page->script('document.documentElement.outerHTML');
    foreach ($segredos as $campo => $valor) {
        expect(str_contains($html, $valor))->toBeFalse("o segredo {$campo} chegou ao HTML");
    }
    expect((int) $page->script("document.querySelectorAll('[data-segredo=\"preenchido\"]').length"))->toBe(6);
    expect((string) $page->script("document.getElementById('woocommerce_app_url').value"))->toBe($url);

    $page->assertNoJavaScriptErrors()->assertNoConsoleLogs();
    $page->assertNoAccessibilityIssues(level: 0);
});

it('[T0] UC-WOOL-01 · UC-WOOL-03 · UC-WOOL-04 · o log React mostra o erro da execução do 98 e a busca não acha o registro do 99', function () {
    $produto98 = 'CAMISA '.$this->wooMarca;
    $alheio = '#ALHEIO-'.$this->wooMarca;
    wooBrwLog($this, WOOBRW_ADVERSARIO, $alheio, 'CALCA '.$this->wooMarca);
    wooBrwLog($this, VisregEmptyTenantSeeder::BIZ_EMPTY, '#'.$this->wooMarca, $produto98);

    $page = wooBrwAbrir('/woocommerce/view-sync-log', ['log de sincronização', 'com erro'], '[data-contract="tabela"]');

    // A execução do 98 é a mais recente: abre o detalhe da primeira linha.
    $page->script("document.querySelector('[data-contract=\"tabela\"] tbody button[aria-label=\"Ver detalhes\"]').click()");
    $detalhe = '';
    for ($i = 0; $i < 20 && $detalhe === ''; $i++) {
        $detalhe = (string) $page->script("(() => { const d = document.querySelector('[data-contract=\"detalhe\"]'); return d ? d.innerText : ''; })()");
        if ($detalhe === '') {
            $page->wait(0.1);
        }
    }
    expect($detalhe)->toContain($produto98);
    expect($detalhe)->toContain('9001');
    expect($detalhe)->toContain('#'.$this->wooMarca);
    $page->assertNoAccessibilityIssues(level: 0);

    // A busca filtra pelos registros da página. Controle: o registro do 98 é achado; o do 99 não está nela.
    $page->fill('[aria-label="Buscar nesta página"]', '#'.$this->wooMarca);
    $page->assertDontSee('Nenhuma execução com esse termo nesta página.');
    $page->fill('[aria-label="Buscar nesta página"]', $alheio);
    $page->assertSee('Nenhuma execução com esse termo nesta página.');

    $page->assertNoJavaScriptErrors()->assertNoConsoleLogs();
});

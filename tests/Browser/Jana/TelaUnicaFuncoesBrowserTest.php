<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — as funções da tela única da Jana que o E2E de render não toca
 * (`resources/js/Pages/Jana/TelaUnica.tsx`, /ia/unica).
 *
 * ── O BURACO QUE ISTO FECHA (medido em 2026-12-19) ─────────────────────────────
 * O scorecard de 2026-12-18 (memory/governance/scorecards/screens/jana-telaunica.yaml, nota 87)
 * registrou que o TelaUnicaBrowserTest prova render, axe e o painel de Ajustes, mas: (1) o Esc dele
 * é sintético (`dispatchEvent` de um KeyboardEvent), que não passa pelo caminho de tecla do
 * navegador; (2) nenhuma função nova (Artefatos, Assuntos, atalhos Alt+Shift) abre num navegador
 * de verdade. Os testes de jsdom (tests/js/jana-tela-unica.test.tsx) não têm layout nem foco real.
 *
 * ── O QUE PROVA (tecla real: `keys()` = `locator.press` do Playwright) ─────────
 *   - UC-JUNICA-24: Ajustes abre com o foco no título e a tecla Esc de verdade fecha e devolve o
 *     foco ao botão.
 *   - UC-JUNICA-54: para o dono, Artefatos abre ao lado com a lista (ou o aviso de vazio), no axe;
 *     Esc fecha e o foco volta ao botão Artefatos.
 *   - UC-JUNICA-55: o botão Conversas abre o histórico com o grupo Assuntos e o Tudo; Esc fecha e
 *     o foco volta a Conversas.
 *   - UC-JUNICA-27: Alt+Shift+A abre Ajustes e Alt+Shift+C abre as conversas, pelo teclado do
 *     navegador (Chromium do CI, Linux — não substitui conferir o Edge do Windows).
 *   - UC-JUNICA-84: Ajustes › Quem responde abre, as 6 áreas aparecem travadas em "Você" sem o
 *     Jana Pro (o tenant 98 não tem assinatura com ele) e a seção passa no axe.
 *
 * Não cobre (precisam de um registro aberto ao lado, que o tenant vazio não tem): abas na barra,
 * tocar a aba à vista e "Esconder o painel". Seguem no vitest (UC-JUNICA-62 e a nota 85).
 *
 * ── DADO ──────────────────────────────────────────────────────────────────────
 * Tenant fictício 98 (VisregEmptyTenantSeeder), usuário 98 com `Admin#98` (dono para o motor),
 * como no TelaUnicaBrowserTest. Cria uma conversa marcada com título próprio e apaga conversa e
 * mensagens no fim. Nada de valor monetário. Prefixo `jtf`: as funções do outro arquivo são `jtu`.
 *
 * ⚠️ Pest Browser não roda local (hook block-test-fora-ct100 + ADR 0108). NASCE ADVISORY no
 * visual-regression.yml; promoção = 2 verdes que EXECUTARAM, flip [W] (ADR 0336).
 */

use Illuminate\Support\Facades\DB;

const JTF_BIZ = 98;
const JTF_ADMIN = 98;
const JTF_TITULO = 'E2E-JTF conversa';

beforeEach(function () {
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => 'oimpresso_test',
    ]);
    DB::purge('mysql');

    if (! DB::table('users')->where('id', JTF_ADMIN)->where('business_id', JTF_BIZ)->exists()) {
        throw new RuntimeException('Admin do tenant 98 ausente: o VisregEmptyTenantSeeder não rodou.');
    }

    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return false; // Artefatos e Assuntos não têm chave desde 2026-12-17; o resto segue desligado.
        }
    });

    jtfLimpar();
    DB::table('jana_conversas')->insert([
        'business_id' => JTF_BIZ, 'user_id' => JTF_ADMIN, 'titulo' => JTF_TITULO, 'status' => 'ativa',
        'iniciada_em' => now()->addMinutes(2), 'created_at' => now(), 'updated_at' => now(),
    ]);
});

afterEach(function () {
    jtfLimpar();
    app()->forgetInstance(\App\Services\FeatureFlagService::class);
});

function jtfLimpar(): void
{
    $ids = DB::table('jana_conversas')->where('business_id', JTF_BIZ)->where('titulo', JTF_TITULO)->pluck('id')->all();
    if ($ids !== []) {
        DB::table('jana_mensagens')->whereIn('conversa_id', $ids)->delete();
        DB::table('jana_conversas')->whereIn('id', $ids)->delete();
    }
}

function jtfAbrir(int $largura = 1280, int $altura = 800)
{
    $page = visit('/_visreg-login/'.JTF_ADMIN.'?to='.urlencode('/ia/unica'))->resize($largura, $altura);

    return jtfEsperar($page, '[data-contract="unica-topo"]', "A tela única não montou a {$largura}px.");
}

/** Espera o seletor aparecer (até 10 s); props adiadas chegam depois da primeira pintura. */
function jtfEsperar($page, string $seletor, string $erro)
{
    $js = '!!document.querySelector('.json_encode($seletor).')';
    for ($i = 0; $i < 40; $i++) {
        if ($page->script($js) === true) {
            return $page;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException($erro);
}

function jtfFoco($page): string
{
    return (string) $page->script('(document.activeElement?.tagName ?? "") + "|" + (document.activeElement?.getAttribute("aria-label") ?? document.activeElement?.textContent ?? "")');
}

function jtfLadoAberto($page): bool
{
    return $page->script('!!document.querySelector(\'[data-contract="unica-lado"]\')') === true;
}

it('UC-JUNICA-24 · Ajustes: a tecla Esc de verdade fecha o painel e devolve o foco ao botão', function () {
    $page = jtfAbrir();
    $page->click('[role="group"][aria-label="Abrir ao lado"] button[aria-label="Ajustes"]');
    jtfEsperar($page, '[data-contract="unica-lado"]', 'Ajustes não abriu.');

    expect($page->script('document.activeElement?.tagName + "|" + document.activeElement?.textContent'))->toBe('H2|Ajustes');

    $page->keys('*:focus', 'Escape');
    $page->wait(0.2);

    expect(jtfLadoAberto($page))->toBeFalse()
        ->and(jtfFoco($page))->toBe('BUTTON|Ajustes');
});

it('UC-JUNICA-54 · Artefatos abre ao lado para o dono, no axe, e Esc devolve o foco ao botão', function () {
    $page = jtfAbrir();
    $page->click('[role="group"][aria-label="Abrir ao lado"] button[aria-label^="Artefatos"]');
    jtfEsperar($page, '[data-contract="jana-artefatos"]', 'A lista de Artefatos não chegou.');

    expect($page->script('document.activeElement?.tagName + "|" + document.activeElement?.textContent'))->toBe('H2|Artefatos');
    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);

    $page->keys('*:focus', 'Escape');
    $page->wait(0.2);

    expect(jtfLadoAberto($page))->toBeFalse()
        ->and(jtfFoco($page))->toStartWith('BUTTON|Artefatos');
});

it('UC-JUNICA-55 · Conversas abre o histórico com Assuntos e Tudo; Esc fecha e volta a Conversas', function () {
    $page = jtfAbrir();
    $page->click('header button[aria-label="Conversas"]');
    jtfEsperar($page, '[data-contract="jana-assuntos"]', 'O grupo Assuntos não apareceu nas conversas.');
    $page->wait(0.3); // o foco entra no histórico no quadro seguinte (requestAnimationFrame, TelaUnica.tsx)

    expect($page->script('[...document.querySelectorAll(\'[data-contract="jana-assuntos"] ul[aria-label="Assuntos"] button\')].map((b) => b.textContent.trim())[0]'))->toBe('Tudo')
        ->and($page->script('document.querySelector(\'[data-contract="unica-historico"]\')?.contains(document.activeElement)'))->toBeTrue();
    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);

    $page->keys('*:focus', 'Escape');
    $page->wait(0.2);

    expect($page->script('!!document.querySelector(\'[data-contract="unica-historico"]\')'))->toBeFalse()
        ->and(jtfFoco($page))->toBe('BUTTON|Conversas');
});

it('UC-JUNICA-27 · Alt+Shift+A abre Ajustes e Alt+Shift+C abre as conversas, pelo teclado do navegador', function () {
    $page = jtfAbrir();

    $page->keys('html > body', 'Alt+Shift+KeyA');
    jtfEsperar($page, '[data-contract="unica-lado"]', 'Alt+Shift+A não abriu Ajustes.');
    expect($page->script('document.querySelector(\'#jana-lado\')?.getAttribute("aria-label")'))->toBe('Ajustes');

    $page->keys('html > body', 'Alt+Shift+KeyC');
    jtfEsperar($page, '[data-contract="unica-historico"]', 'Alt+Shift+C não abriu as conversas.');

    $page->assertNoJavaScriptErrors();
});

it('UC-JUNICA-84 · Ajustes › Quem responde abre no navegador, no axe, e sem o Jana Pro fica travada em Você', function () {
    $page = jtfAbrir();
    $page->click('[role="group"][aria-label="Abrir ao lado"] button[aria-label="Ajustes"]');
    jtfEsperar($page, '[data-contract="quem-responde"]', 'A seção Quem responde não chegou em Ajustes.');

    $page->click('[data-contract="quem-responde"] summary');
    $page->wait(0.2);

    // O tenant 98 não tem assinatura com o Jana Pro: as escolhas ficam travadas e a seção diz por quê.
    expect($page->script('document.querySelector(\'[data-contract="quem-responde"]\').open'))->toBeTrue()
        ->and($page->script('document.querySelectorAll(\'[data-contract="quem-responde"] [role="combobox"]\').length'))->toBe(6)
        ->and($page->script('[...document.querySelectorAll(\'[data-contract="quem-responde"] [role="combobox"]\')].every((b) => b.disabled)'))->toBeTrue()
        ->and($page->script('document.querySelector(\'[data-testid="quem-responde-so-no-pro"]\')?.textContent ?? ""'))->toContain('Jana Pro');

    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
});

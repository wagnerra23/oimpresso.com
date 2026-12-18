<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — E2E da tela única da Jana (`resources/js/Pages/Jana/TelaUnica.tsx`, /ia/unica).
 *
 * ── O BURACO QUE ISTO FECHA (medido em 2026-12-15) ─────────────────────────────
 * A nota da tela (memory/governance/scorecards/screens/jana-telaunica.yaml, 80) saiu só de
 * leitura de código: a tela nunca tinha sido aberta num navegador de verdade por teste. Os
 * testes de jsdom (tests/js/jana-tela-unica.test.tsx) não têm layout: não medem rolagem
 * lateral, contraste nem o foco real.
 *
 * ── O QUE PROVA ───────────────────────────────────────────────────────────────
 *   - A tela abre para o dono a 1280, 1440 e 375 px, sem erro de JavaScript, sem rolagem
 *     lateral da página e sem violação axe CRITICAL ou SERIOUS (level 1).
 *   - UC-JUNICA-24: abrir Ajustes leva o foco ao título do painel; Esc fecha e devolve o foco
 *     ao botão que abriu.
 *   - UC-JUNICA-40: no celular (375 px) Ajustes abre por cima da conversa, sem rolagem lateral e
 *     no axe; "Voltar à conversa" fecha e o texto já digitado na caixa da conversa continua lá.
 *
 * ── DADO ──────────────────────────────────────────────────────────────────────
 * Tenant fictício 98 (VisregEmptyTenantSeeder): o usuário 98 tem `Admin#98`, que é o dono para
 * o motor. A tela vale para toda empresa (sem chave desde 2026-12-17); as outras chaves ficam desligadas por stub do FeatureFlagService, como no
 * SuperadminTelasAssinanteTest. O teste cria uma conversa marcada antes de abrir a tela (sem
 * ela, a tela criaria uma e geraria o resumo inicial) e apaga a conversa e as mensagens no fim.
 * Nada de valor monetário.
 *
 * ⚠️ Pest Browser não roda local (hook block-test-fora-ct100 + ADR 0108). Validado por
 * `php -l` e pelo espelho dos testes irmãos deste workflow. VALIDA NO CI.
 */

use Illuminate\Support\Facades\DB;

const JTU_BIZ = 98;
const JTU_ADMIN = 98;
const JTU_TITULO = 'E2E-JTU conversa';

beforeEach(function () {
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => 'oimpresso_test',
    ]);
    DB::purge('mysql');

    // Falha alto: tenant ausente não pode virar verde por pulo.
    if (! DB::table('users')->where('id', JTU_ADMIN)->where('business_id', JTU_BIZ)->exists()) {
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

    jtuLimpar();
    // A mais recente é a que a tela abre: as outras conversas do tenant 98 ficam como estão.
    DB::table('jana_conversas')->insert([
        'business_id' => JTU_BIZ, 'user_id' => JTU_ADMIN, 'titulo' => JTU_TITULO, 'status' => 'ativa',
        'iniciada_em' => now()->addMinute(), 'created_at' => now(), 'updated_at' => now(),
    ]);
});

afterEach(function () {
    jtuLimpar();
    app()->forgetInstance(\App\Services\FeatureFlagService::class);
});

function jtuLimpar(): void
{
    $ids = DB::table('jana_conversas')->where('business_id', JTU_BIZ)->where('titulo', JTU_TITULO)->pluck('id')->all();
    if ($ids !== []) {
        DB::table('jana_mensagens')->whereIn('conversa_id', $ids)->delete();
        DB::table('jana_conversas')->whereIn('id', $ids)->delete();
    }
}

/** Abre a tela na largura pedida e espera o React montar a barra de cima. */
function jtuAbrir(int $largura, int $altura = 800)
{
    $page = visit('/_visreg-login/'.JTU_ADMIN.'?to='.urlencode('/ia/unica'))->resize($largura, $altura);

    for ($i = 0; $i < 40; $i++) {
        if ($page->script("!!document.querySelector('[data-contract=\"unica-topo\"]')") === true) {
            return $page;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException("A tela única não montou a {$largura}px.");
}

function jtuCabe($page): string
{
    return (string) $page->script('document.documentElement.scrollWidth <= document.documentElement.clientWidth ? "cabe" : "vaza"');
}

it('UC-JUNICA-06 · abre para o dono a 1280px com a conversa, sem erro, sem rolagem lateral e no axe', function () {
    $page = jtuAbrir(1280)
        ->assertSee('Jana')
        ->assertSee(JTU_TITULO)
        ->assertNoJavaScriptErrors()
        ->assertNoAccessibilityIssues(level: 1);

    expect(jtuCabe($page))->toBe('cabe');
});

it('UC-JUNICA-06 · a 1440px abre igual, no axe', function () {
    $page = jtuAbrir(1440)->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);

    expect(jtuCabe($page))->toBe('cabe');
});

it('UC-JUNICA-07 · no celular (375px) só a conversa e o menu, sem rolagem lateral, no axe', function () {
    $page = jtuAbrir(375, 812)->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);

    expect(jtuCabe($page))->toBe('cabe')
        ->and($page->script('!!document.querySelector(\'[data-contract="unica-lado"]\')'))->toBeFalse();
});

it('UC-JUNICA-24 · Ajustes pelo teclado: o foco vai ao painel e Esc devolve ao botão', function () {
    $page = jtuAbrir(1280);
    $page->click('Ajustes');

    expect($page->script('document.activeElement?.tagName + "|" + document.activeElement?.textContent'))->toBe('H2|Ajustes');

    $page->assertNoAccessibilityIssues(level: 1);
    $page->script("document.activeElement.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true }))");
    $page->wait(0.2);

    expect($page->script('!!document.querySelector(\'[data-contract="unica-lado"]\')'))->toBeFalse()
        ->and($page->script('document.activeElement?.getAttribute("aria-label")'))->toBe('Ajustes');
});

it('UC-JUNICA-40 · no celular a tela cobre a conversa e "Voltar à conversa" guarda o que foi digitado', function () {
    $page = jtuAbrir(375, 812);
    // Digita como o React vê (setter nativo + input): a caixa é da lib do chat.
    $page->script(<<<'JS'
        (() => {
            const ta = document.querySelector('textarea');
            const set = Object.getOwnPropertyDescriptor(HTMLTextAreaElement.prototype, 'value').set;
            set.call(ta, 'rascunho do celular');
            ta.dispatchEvent(new Event('input', { bubbles: true }));
        })()
        JS);
    $page->click('header [aria-haspopup="menu"]');
    $page->wait(0.2);
    $page->click('Ajustes');
    $page->wait(0.3);

    expect($page->script('(() => { const l = document.querySelector(\'[data-contract="unica-lado"]\'); return !!l && Math.round(l.getBoundingClientRect().width) >= 370; })()'))->toBeTrue()
        ->and($page->script('!!document.querySelector(\'[data-contract="voltar-a-conversa"]\')'))->toBeTrue()
        ->and(jtuCabe($page))->toBe('cabe');
    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);

    $page->click('[data-contract="voltar-a-conversa"]');
    $page->wait(0.2);

    expect($page->script('!!document.querySelector(\'[data-contract="unica-lado"]\')'))->toBeFalse()
        ->and($page->script('document.querySelector("textarea")?.value'))->toBe('rascunho do celular');
});

<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — E2E de render + axe da tela viva `/kb` (`resources/js/Pages/kb/Index.v2.tsx`).
 *
 * ── O BURACO QUE ISTO FECHA (medido) ──────────────────────────────────────────
 * `npm run screen:files -- kb/Index.v2` (auditoria KB 2026-12-22): `e2e (Browser) ✗ nenhum
 * teste Browser cita o path`. Os UCs da tela eram provados pelo payload do controller
 * (`KbIndexV2ContractTest`) e por render de componente em jsdom
 * (`tests/js/kb-index-v2-honestidade.test.tsx`). Nenhum deles abria a tela num navegador de
 * verdade, com o AppShell, o CSS do KB e a sessão real.
 *
 * ── POR QUE NENHUM CASO DEPENDE DE DADO ───────────────────────────────────────
 * O tenant do visreg não semeia documento, trilha nem árvore de decisão. Cada caso vale com o
 * acervo vazio e continua valendo com dado: a lateral pode ter só "Tudo" (e então nenhuma
 * categoria com zero aparece, que é o que se prova); o diálogo de trilhas pode estar vazio
 * (e então diz que a empresa não tem trilha). O que reprova é dado de EXEMPLO (os títulos dos
 * MOCK_* de gráfica) aparecer na tela.
 *
 * ── ONDE RODA ─────────────────────────────────────────────────────────────────
 * CI / CT 100 apenas (Tier 0 — `memory/proibicoes.md` §Ambiente). Lane: step
 * "E2E de render + axe · KB/Index" do `visual-regression.yml`, que provê o Chromium e o
 * auth-bridge `/_visreg-login/{id}`. A permissão `jana.mcp.memory.manage` da rota chega pelo
 * papel `Admin#{business}` (`Gate::before`), o mesmo caminho dos irmãos.
 *
 * Contrato: `resources/js/Pages/kb/Index.v2.casos.md` (UC-KBV2-02 render · 08 1280px ·
 * 10 sem sucesso falso · 11 "Buscando em" · 12 categoria vazia · 15 trilhas/troubleshooter).
 */

use App\Business;
use App\User;

// Mesmo motivo do `PixelBaselineTest`: o `phpunit.xml` fixa sqlite em memória.
beforeEach(function () {
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => 'oimpresso_test',
    ]);
    \Illuminate\Support\Facades\DB::purge('mysql');
});

/** Títulos dos MOCK_* de gráfica (`_lib/mockData.ts`). Se um deles aparece, a tela mostra exemplo como real. */
const KB_TITULOS_DE_EXEMPLO = [
    'Onboarding do Balcão',
    'Manutenção semanal — Técnico',
    'Roland VS-540 não imprime',
    'HP Latex 365 — cor saindo errada',
];

/** Abre `/kb` autenticada pelo auth-bridge do visreg e espera a lista montar. */
function kbAbrir(): object
{
    $business = Business::orderBy('id')->first();
    if (! $business) {
        test()->markTestSkipped('Sem business seedado (VisregTenantSeeder não rodou).');
    }
    $admin = User::where('business_id', $business->id)->orderBy('id')->first();
    if (! $admin) {
        test()->markTestSkipped('Sem user no business seedado.');
    }

    $page = visit('/_visreg-login/' . $admin->id . '?to=' . urlencode('/kb'))->resize(1280, 800);
    for ($i = 0; $i < 40; $i++) {
        if ($page->script("!!document.querySelector('[aria-label=\"Lista de artigos\"]')") === true) {
            break;
        }
        $page->wait(0.25);
    }

    return $page;
}

/** Espera até o JS devolver `true` (o diálogo e as props adiadas chegam depois do 1º paint). */
function kbEsperar($page, string $js): bool
{
    for ($i = 0; $i < 40; $i++) {
        if ($page->script($js) === true) {
            return true;
        }
        $page->wait(0.25);
    }

    return false;
}

it('UC-KBV2-02 · /kb pinta o tri-pane do KB com a lateral, a lista e a busca', function () {
    $page = kbAbrir();

    $page->assertSee('Procedimentos Operacionais Padrão')
        ->assertPresent('[aria-label="Filtros de categoria"]')
        ->assertPresent('[aria-label="Lista de artigos"]')
        ->assertPresent('input[aria-label="Buscar SOPs"]');
    $page->assertNoAccessibilityIssues(level: 0);
});

it('UC-KBV2-08 · a 1280px a tela não tem rolagem horizontal', function () {
    $page = kbAbrir();

    expect($page->script('document.documentElement.scrollWidth <= document.documentElement.clientWidth'))
        ->toBeTrue('a 1280px a /kb rola na horizontal');
});

it('UC-KBV2-10 · o cabeçalho não oferece Perguntar ao KB nem Novo SOP (não abrem nada até a B9)', function () {
    $page = kbAbrir();

    $page->assertSee('Trilhas')
        ->assertDontSee('Perguntar ao KB')
        ->assertDontSee('Novo SOP');
});

it('UC-KBV2-11 · ao lado da busca aparece "Buscando em" com a empresa da sessão', function () {
    $page = kbAbrir();

    $rotulo = (string) $page->script("(document.querySelector('[data-testid=\"kb-buscando-em\"]') || {}).textContent || ''");
    expect($rotulo)->toStartWith('Buscando em ');
    expect(mb_strlen(trim($rotulo)))->toBeGreaterThan(mb_strlen('Buscando em'));
    // rótulo, não seletor: nenhum controle de troca de empresa dentro do KB
    expect($page->script("!!document.querySelector('main select, main [role=\"combobox\"]')"))->toBeFalse();
});

it('UC-KBV2-12 · a lateral não mostra categoria com zero documentos ("Tudo" sempre fica)', function () {
    $page = kbAbrir();

    $leitura = (string) $page->script(
        '(() => { const b = Array.from(document.querySelectorAll(\'[aria-label="Filtros de categoria"] .kb-side-btn\'));'
        . ' const n = b.map((x) => (x.lastElementChild ? x.lastElementChild.textContent : "").trim());'
        . ' return b.length + "|" + (b[0] ? b[0].innerText : "") + "|" + n.slice(1).filter((t) => t === "0").length; })()'
    );
    [$total, $primeira, $zeradas] = array_pad(explode('|', $leitura, 3), 3, '');

    expect((int) $total)->toBeGreaterThanOrEqual(1);
    expect($primeira)->toContain('Tudo');
    expect((int) $zeradas)->toBe(0, 'a lateral mostra categoria com 0 documentos');
});

it('UC-KBV2-15 · Trilhas e Troubleshooter abrem com o dado da empresa, nunca com exemplo', function () {
    $page = kbAbrir();

    $page->click('Trilhas');
    $abriu = kbEsperar($page, "(() => { const t = document.body.innerText; return t.includes('Trilhas de conhecimento') && !t.includes('Carregando…'); })()");
    expect($abriu)->toBeTrue('o diálogo de trilhas não terminou de carregar');
    foreach (KB_TITULOS_DE_EXEMPLO as $titulo) {
        $page->assertDontSee($titulo);
    }
    $page->assertNoAccessibilityIssues(level: 0);

    $page->keys('*:focus', 'Escape');
    $page->click('Troubleshooter');
    $abriu = kbEsperar($page, "(() => { const t = document.body.innerText; return t.includes('Troubleshooter — escolha o problema') && !t.includes('Carregando…'); })()");
    expect($abriu)->toBeTrue('o diálogo do troubleshooter não terminou de carregar');
    foreach (KB_TITULOS_DE_EXEMPLO as $titulo) {
        $page->assertDontSee($titulo);
    }
    $page->assertNoAccessibilityIssues(level: 0);
});

<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — E2E de render + axe das 3 telas mais usadas do Essentials/RH:
 * Painel (`/hrm/dashboard`), Licenças (`/hrm/leave`) e Tarefas (`/essentials/todo`).
 *
 * ── O BURACO QUE ISTO FECHA (medido, não suposto) ─────────────────────────────
 * Auditoria do Essentials 2026-12-22 (D20): nenhuma das 17 telas de
 * `resources/js/Pages/Essentials` tinha teste de render, de navegador ou de axe. Os 4
 * e2e do módulo (`e2e/essentials-*.spec.ts`) são `test.fixme` — nunca executaram. O Pest
 * de contrato (lane essentials-pest) lê o PAYLOAD do controller; nenhum deles prova que o
 * browser pintou a tela depois de o `<Deferred>` resolver.
 *
 * ── O QUE PROVA ───────────────────────────────────────────────────────────────
 *   - As âncoras `data-contract` de cada tela chegam ao DOM a 1280px, inclusive as que
 *     vivem DENTRO do `<Deferred>` (ler no primeiro paint é medir o skeleton, §5 2026-08-24).
 *   - A tela não caiu no estado de falha de carga (`EssentialsFalhaDeCarga`).
 *   - 0 violações axe-core CRITICAL (level 0, o piso do A11yAxeBrowserTest).
 * Nenhum caso depende de dado: lista vazia ou cheia são as duas formas aceitas.
 *
 * ── ONDE RODA ─────────────────────────────────────────────────────────────────
 * CI / CT 100 apenas (memory/proibicoes.md §Ambiente). Step "E2E de render + axe ·
 * Essentials (ADVISORY)" do `visual-regression.yml`, que provê o Chromium e o auth-bridge
 * `/_visreg-login/{id}`. Não grava nada e não captura imagem. Mesmo padrão de
 * tests/Browser/Nfse/NfseTelasRenderTest.php.
 */

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    // O `phpunit.xml` fixa sqlite em memória e o job não exporta `DB_CONNECTION`.
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => 'oimpresso_test',
    ]);
    DB::purge('mysql');
});

function essBrowserAbrir(string $rota): object
{
    $business = Business::orderBy('id')->first();
    if (! $business) {
        test()->markTestSkipped('Sem business seedado (VisregTenantSeeder não rodou).');
    }
    $admin = User::where('business_id', $business->id)->orderBy('id')->first();
    if (! $admin) {
        test()->markTestSkipped('Sem user no business seedado.');
    }

    return visit('/_visreg-login/' . $admin->id . '?to=' . urlencode($rota))->resize(1280, 800);
}

/**
 * Espera as âncoras ESTABILIZAREM e devolve a lista lida (vírgulas) + o texto da página,
 * separados por "|". Devolve o ÚLTIMO valor lido, nunca o esperado — a asserção falha
 * dizendo o que viu.
 *
 * @param  list<string>  $obrigatorias  âncoras que precisam estar todas presentes
 * @param  list<string>  $umaDelas      pelo menos uma (ex.: `tabela` ou `vazio`); [] = nenhuma
 * @return array{0: list<string>, 1: string}
 */
function essBrowserEstavel($page, array $obrigatorias, array $umaDelas = []): array
{
    $js = '(() => Array.from(document.querySelectorAll("[data-contract]"))'
        . '.map((el) => el.getAttribute("data-contract")).join(",") + "|"'
        . ' + document.body.innerText.replace(/\s+/g, " "))()';
    $ancoras = [];
    $texto = '';
    for ($i = 0; $i < 60; $i++) {
        [$lista, $texto] = array_pad(explode('|', (string) $page->script($js), 2), 2, '');
        $ancoras = array_values(array_filter(explode(',', $lista)));
        $todas = array_diff($obrigatorias, $ancoras) === [];
        $alguma = $umaDelas === [] || array_intersect($umaDelas, $ancoras) !== [];
        if ($todas && $alguma) {
            break;
        }
        $page->wait(0.1);
    }

    return [$ancoras, mb_strtolower($texto)];
}

function essBrowserSemFalha(string $texto): void
{
    // Copy do EssentialsFalhaDeCarga: a tela pintou, mas o Deferred falhou.
    expect($texto)->not->toContain('nada foi perdido. tente de novo');
}

// ── Painel ───────────────────────────────────────────────────────────────────

it('UC-PAINEL-01 · Essentials/Painel pinta cabeçalho e os KPIs depois do Deferred', function () {
    $page = essBrowserAbrir('/hrm/dashboard');
    [$ancoras, $texto] = essBrowserEstavel($page, ['cabecalho', 'kpis']);

    expect($ancoras)->toContain('cabecalho');
    expect($ancoras)->toContain('kpis');
    expect((string) $page->script('window.location.pathname'))->toBe('/hrm/dashboard');
    essBrowserSemFalha($texto);
});

it('A11Y · Essentials/Painel: 0 violações axe CRITICAL', function () {
    $page = essBrowserAbrir('/hrm/dashboard');
    essBrowserEstavel($page, ['cabecalho', 'kpis']);

    $page->assertNoAccessibilityIssues(level: 0);
});

// ── Licenças ─────────────────────────────────────────────────────────────────

it('UC-HRM-30 · Essentials/Licencas pinta cabeçalho, abas, KPIs e a lista (ou o vazio)', function () {
    $page = essBrowserAbrir('/hrm/leave');
    [$ancoras, $texto] = essBrowserEstavel($page, ['cabecalho', 'abas', 'kpis', 'toolbar'], ['tabela', 'vazio']);

    foreach (['cabecalho', 'abas', 'kpis', 'toolbar'] as $a) {
        expect($ancoras)->toContain($a);
    }
    expect(array_intersect(['tabela', 'vazio'], $ancoras))->not->toBe([]);
    expect($texto)->toContain('licenças');
    essBrowserSemFalha($texto);
});

it('A11Y · Essentials/Licencas: 0 violações axe CRITICAL', function () {
    $page = essBrowserAbrir('/hrm/leave');
    essBrowserEstavel($page, ['cabecalho', 'kpis'], ['tabela', 'vazio']);

    $page->assertNoAccessibilityIssues(level: 0);
});

// ── Tarefas ──────────────────────────────────────────────────────────────────

it('UC-ETODO-01 · Essentials/Todo/Index pinta filtros e a lista (ou o vazio)', function () {
    $page = essBrowserAbrir('/essentials/todo');
    [$ancoras, $texto] = essBrowserEstavel($page, ['toolbar', 'filtros-periodo'], ['tabela', 'vazio']);

    expect($ancoras)->toContain('toolbar');
    expect($ancoras)->toContain('filtros-periodo');
    expect(array_intersect(['tabela', 'vazio'], $ancoras))->not->toBe([]);
    expect($texto)->toContain('tarefas');
    essBrowserSemFalha($texto);
});

it('A11Y · Essentials/Todo/Index: 0 violações axe CRITICAL', function () {
    $page = essBrowserAbrir('/essentials/todo');
    essBrowserEstavel($page, ['toolbar'], ['tabela', 'vazio']);

    $page->assertNoAccessibilityIssues(level: 0);
});

<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — E2E DE RENDER da tela `Financeiro/Dre/Index` (DRE gerencial).
 *
 * ── O BURACO QUE ISTO FECHA ──────────────────────────────────────────────────
 * `node scripts/qa/screen-coverage-map.mjs --screen Financeiro/Dre/Index` (2026-12-10)
 * devolvia trio ✓ · scorecard ✓ · 7 UC citados — e `e2e (Browser) ✗ nenhum teste Browser
 * cita o path`. Os Pest de contrato (DreControllerTest, DreBalancoBalanceteTest) provam o
 * PAYLOAD; nenhum prova o que a tabela desenha, nem que o `<Deferred>` troca o skeleton
 * pelo demonstrativo.
 *
 * ── O QUE PROVA ──────────────────────────────────────────────────────────────
 *   1. `UC-DRE-01` no eixo RENDER: o demonstrativo chega (o defer volta), a tabela tem
 *      legenda, cabeçalhos de coluna e de linha, e a ÚLTIMA linha é "Resultado operacional"
 *      com destaque — em 1280 (Larissa/Eliana) e 1440, sem rolagem horizontal da página;
 *   2. `UC-DRE-10`: "Ver o mês anterior" leva ao mês anterior (?anchor) e o PDF/Excel passam a
 *      exportar ESSE mês, não o corrente;
 *   3. zero violação axe CRITICAL (level 0) na tela com o demonstrativo carregado.
 *
 * ── O QUE NÃO PROVA ──────────────────────────────────────────────────────────
 *   - VALOR: nenhuma asserção lê número. O cálculo é do DreService e está provado pelos Pest
 *     de contrato (UC-DRE-01/03/09); aqui só a forma (REGRA MESTRE: este arquivo não toca
 *     cálculo, não semeia título, não escreve no banco).
 *   - Relógio: o PHP do job visual-regression roda com `VISREG_FREEZE_CLOCK` (2026-06-11), o
 *     browser com o relógio real. Por isso o caso 2 deriva o mês esperado do href do PDF
 *     ANTES do clique, nunca de `date()`.
 *   - Tier 0 cross-tenant: provado em DreControllerTest (UC-DRE-08). Repetir aqui não traz
 *     informação nova.
 *
 * ── TENANT ──────────────────────────────────────────────────────────────────
 * `Business::orderBy('id')->first()` = biz 1 fictício do `VisregTenantSeeder` no MySQL
 * `oimpresso_test` do runner (convenção do gate visual: 1 self · 99 adversário · 98 vazio ·
 * NUNCA 4). Não semeia nada: vale com DRE zerada (aviso de plano de contas ou estado vazio)
 * e com dado.
 *
 * ── EXECUÇÃO (CT 100 / CI — nunca local: memory/proibicoes.md + ADR 0062) ────
 *   tailscale ssh root@ct100-mcp "docker exec oimpresso-staging ./vendor/bin/pest tests/Browser/Financeiro/DreIndexTest.php"
 *
 * ⚠️ HONESTIDADE (ADR 0108): NÃO rodado — Pest Browser é CI/CT-100 only. Nasce ADVISORY no
 * workflow. Só usa API já usada no repo: visit · resize · assertSee · script · wait ·
 * assertNoConsoleLogs · assertNoAccessibilityIssues.
 *
 * @see resources/js/Pages/Financeiro/Dre/Index.tsx (tela sob teste)
 * @see resources/js/Pages/Financeiro/Dre/Index.casos.md (UC-DRE-01..10)
 * @see tests/Browser/Financeiro/CobrancaIndexTest.php (harness espelhado)
 */

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;

const DREIDX_ROTA = '/financeiro/dre';

/** Estado da tabela do demonstrativo, numa string só — 'PENDENTE' enquanto o defer não voltou. */
const DREIDX_JS_TABELA = <<<'JS'
(() => {
  const t = document.querySelector('section[aria-labelledby="dre-titulo"] table');
  if (!t) return 'PENDENTE';
  const cap = (t.querySelector('caption')?.textContent || '').trim();
  const cols = t.querySelectorAll('thead th[scope="col"]').length;
  const rows = [...t.querySelectorAll('tbody tr')];
  const comTh = rows.filter((r) => r.querySelector('th[scope="row"]')).length;
  const ultima = (rows[rows.length - 1]?.querySelector('th')?.textContent || '').trim();
  return [cap ? 'CAPTION' : 'SEM-CAPTION', 'cols=' + cols, 'linhas=' + (rows.length > 0 && comTh === rows.length ? 'TODAS-COM-TH' : comTh + '/' + rows.length), 'ultima=' + ultima].join(' | ');
})()
JS;

/** Rolagem horizontal da PÁGINA (a tabela pode rolar dentro do próprio contêiner). */
const DREIDX_JS_ROLAGEM = <<<'JS'
(() => (document.documentElement.scrollWidth > window.innerWidth + 1 ? 'ROLA:' + document.documentElement.scrollWidth : 'SEM-ROLAGEM'))()
JS;

/** Mês (YYYY-MM) que o link de PDF exporta — '' quando ainda não chegou. */
const DREIDX_JS_ANCHOR_PDF = <<<'JS'
(() => {
  const a = document.querySelector('a[href^="/financeiro/dre/export-pdf"]');
  if (!a) return '';
  const m = (a.getAttribute('href') || '').match(/anchor=(\d{4}-\d{2})/);
  return m ? m[1] : 'SEM-ANCHOR';
})()
JS;

beforeEach(function () {
    // CROSS-PROCESS DB (idêntico Cobranca/Conciliacao): o browser usa o MySQL do gate.
    config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'oimpresso_test']);
    DB::purge('mysql');
});

function dreIdxAdmin(): User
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

function dreIdxAbrir(int $largura = 1280, int $altura = 800, string $rota = DREIDX_ROTA)
{
    $admin = dreIdxAdmin();

    return visit('/_visreg-login/'.$admin->id.'?to='.urlencode($rota))
        ->resize($largura, $altura)
        ->assertSee('DRE / Relatórios');
}

/** Espera a sonda devolver algo que comece com $prefixo (o defer chega numa 2ª request). */
function dreIdxEsperar($page, string $js, callable $ok, string $oque): string
{
    $ultimo = '';
    for ($i = 0; $i < 32; $i++) {
        $ultimo = (string) $page->script($js);
        if ($ok($ultimo)) {
            return $ultimo;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException("Não estabilizou: {$oque} — último '{$ultimo}'");
}

it('UC-DRE-01 · render — o demonstrativo chega com semântica de tabela e termina no Resultado operacional', function (int $w, int $h) {
    $page = dreIdxAbrir($w, $h);

    $estado = dreIdxEsperar($page, DREIDX_JS_TABELA, fn ($v) => $v !== 'PENDENTE', 'o demonstrativo deferido chegar');

    expect($estado)->toBe('CAPTION | cols=6 | linhas=TODAS-COM-TH | ultima=Resultado operacional');

    // A linha final é a destacada (fundo de tinta do tema, não oklch literal).
    expect($page->script(<<<'JS'
(() => {
  const rows = [...document.querySelectorAll('section[aria-labelledby="dre-titulo"] tbody tr')];
  const r = rows[rows.length - 1];
  if (!r) return 'SEM-LINHA';
  return r.className.includes('bg-[var(--text)]') ? 'DESTACADA' : 'SEM-DESTAQUE:' + r.className;
})()
JS))->toBe('DESTACADA');

    expect($page->script(DREIDX_JS_ROLAGEM))->toBe('SEM-ROLAGEM');

    $page->assertNoConsoleLogs();
})->with([[1280, 800], [1440, 900]]);

it('UC-DRE-10 · "Ver o mês anterior" troca o mês da tela e o export acompanha', function () {
    $page = dreIdxAbrir();

    $antes = dreIdxEsperar($page, DREIDX_JS_ANCHOR_PDF, fn ($v) => $v !== '', 'o link de PDF aparecer');
    expect($antes)->toMatch('/^\d{4}-\d{2}$/');

    [$y, $m] = array_map('intval', explode('-', $antes));
    $esperado = (new DateTimeImmutable(sprintf('%04d-%02d-01', $y, $m)))->modify('-1 month')->format('Y-m');

    // O botão de voltar mês é o 1º do cabeçalho do cartão (aria-label "Ver <mês anterior>").
    $page->script(<<<'JS'
(() => {
  const b = document.querySelector('section[aria-labelledby="dre-titulo"] button[aria-label^="Ver "]');
  if (b) b.click();
  return b ? 'CLICOU' : 'SEM-BOTAO';
})()
JS);

    dreIdxEsperar($page, DREIDX_JS_ANCHOR_PDF, fn ($v) => $v === $esperado, "o PDF exportar {$esperado}");

    expect($page->script('(() => new URLSearchParams(location.search).get("anchor") || "")()'))->toBe($esperado);
    expect($page->script(<<<'JS'
(() => {
  const a = document.querySelector('a[href^="/financeiro/dre/export-xlsx"]');
  const m = a ? (a.getAttribute('href') || '').match(/anchor=(\d{4}-\d{2})/) : null;
  return m ? m[1] : 'SEM-ANCHOR';
})()
JS))->toBe($esperado);
});

it('UC-DRE-04 · só Mês funciona; Trimestre, Ano e 12m ficam desativados e dizem "em breve"', function () {
    $page = dreIdxAbrir();
    dreIdxEsperar($page, DREIDX_JS_TABELA, fn ($v) => $v !== 'PENDENTE', 'o demonstrativo deferido chegar');

    expect($page->script(<<<'JS'
(() => {
  const g = document.querySelector('[role="group"][aria-label="Período"]');
  if (!g) return 'SEM-GRUPO';
  return [...g.querySelectorAll('button')].map((b) =>
    (b.textContent || '').trim() + ':' + (b.disabled ? 'off' : 'on') + ':' + (b.getAttribute('aria-pressed') || '-')
    + ((b.getAttribute('aria-label') || '').includes('em breve') ? ':em-breve' : '')
  ).join(' ');
})()
JS))->toBe('Mês:on:true Trimestre:off:false:em-breve Ano:off:false:em-breve 12m:off:false:em-breve');
});

it('a11y · zero violação axe CRITICAL com o demonstrativo carregado', function () {
    $page = dreIdxAbrir();
    dreIdxEsperar($page, DREIDX_JS_TABELA, fn ($v) => $v !== 'PENDENTE', 'o demonstrativo deferido chegar');

    $page->assertNoAccessibilityIssues(level: 0);
});

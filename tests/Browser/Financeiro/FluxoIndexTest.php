<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — E2E DE RENDER da tela `Financeiro/Fluxo/Index` (/financeiro/fluxo).
 *
 * ── POR QUE EXISTE (QA de tela 2026-12-10) ────────────────────────────────────
 * O contrato (`FluxoControllerTest` + `FluxoRealizadoControllerTest`, lane required do
 * Financeiro) prova as PROPS. Nada exercitava a tela RENDERIZADA — e, desde 2026-12-10, as
 * props das duas abas são `Inertia::defer`: o 1º paint traz só header + abas + esqueleto, e os
 * dados chegam numa 2ª request. A classe de defeito que só o browser vê é o "esqueleto
 * eterno" (§5 2026-09-08): verde no contrato, tela parada em produção.
 *
 * ── O QUE PROVA ────────────────────────────────────────────────────────────
 *   1. `UC-FLX-01` no eixo RENDER: a 2ª request do defer volta, o esqueleto some e os 4 KPIs
 *      do charter aparecem, em 1280 (Larissa/Eliana) e 1440, sem log de console;
 *   2. UX Target "cabe em 1280 sem scroll horizontal" — medido pelo `scrollWidth`;
 *   3. `UC-FLX-04` no eixo RENDER: trocar de aba pelo controle segmentado faz partial reload
 *      (a sentinela de `window` sobrevive), a URL ganha `tab=realizado` e o Realizado chega
 *      sem esqueleto eterno — a prop deferida pedida por nome no partial é resolvida;
 *   4. a alternativa em texto do gráfico existe: `role="img"` com `aria-label` não vazio e a
 *      tabela "Ver os N dias em tabela" abre;
 *   5. zero violação axe CRITICAL nas duas abas (`assertNoAccessibilityIssues(level: 0)`).
 *
 * ── O QUE NÃO PROVA (resíduo declarado) ──────────────────────────────────────
 *   - VALORES: este arquivo não semeia título nem baixa e não confere nenhum número. A tela
 *     mexe com dinheiro (REGRA MESTRE): os cálculos estão no `FluxoCaixaService` e no
 *     `FluxoRealizadoService` e são provados no contrato, não aqui. Independente de dado de
 *     propósito (mesma razão do CaixaIndexTest): só entram asserts que valem com o tenant
 *     vazio e continuam valendo quando ele tiver lançamentos.
 *   - Tier 0 cross-tenant: provado no contrato (UC-FLX-07). Repetir aqui não traz informação.
 *   - Se o axe acusar CRITICAL na sub-nav compartilhada (`FinanceiroAbas` /
 *     `Components/shared/PageHeaderTabs`, achado do scorecard da Cobrança em 2026-12-09), o
 *     vermelho é da sub-nav, não desta tela — e o conserto é no componente compartilhado.
 *
 * ── EXECUÇÃO (CT 100 / CI — nunca local: memory/proibicoes.md + ADR 0062) ────
 *   tailscale ssh root@ct100-mcp "docker exec oimpresso-staging ./vendor/bin/pest tests/Browser/Financeiro/FluxoIndexTest.php"
 *
 * ⚠️ HONESTIDADE (ADR 0108): NÃO rodado — Pest Browser é CI/CT-100 only. Só usa API já verde
 * no repo (`visit` · `resize` · `assertSee` · `assertNoConsoleLogs` · `script` · `wait` ·
 * `assertNoAccessibilityIssues`). Nasce ADVISORY no workflow.
 *
 * @see resources/js/Pages/Financeiro/Fluxo/Index.tsx (tela sob teste)
 * @see resources/js/Pages/Financeiro/Fluxo/Index.casos.md (UC-FLX-01..07)
 * @see tests/Browser/Financeiro/CaixaIndexTest.php (harness espelhado)
 */

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;

const FLUXO_ROTA = '/financeiro/fluxo';

/** Pronto = o esqueleto (role=status) saiu E o texto que só existe com dado chegou. */
const FLUXO_JS_PRONTO_PROJETADO = <<<'JS'
(() => {
  const main = document.querySelector('main') || document.body;
  const esqueleto = main.querySelector('[role="status"]');
  const txt = (main.textContent || '');
  if (esqueleto) return 'ESQUELETO';
  return txt.includes('Pior dia previsto') ? 'PRONTO' : 'SEM-KPI';
})()
JS;

const FLUXO_JS_PRONTO_REALIZADO = <<<'JS'
(() => {
  const main = document.querySelector('main') || document.body;
  const esqueleto = main.querySelector('[role="status"]');
  const txt = (main.textContent || '');
  if (esqueleto) return 'ESQUELETO';
  return txt.includes('Detalhe por mês') ? 'PRONTO' : 'SEM-DETALHE';
})()
JS;

/** Larguras de documento: rolagem horizontal = scrollWidth maior que a janela. */
const FLUXO_JS_SEM_ROLAGEM = <<<'JS'
(() => {
  const d = document.documentElement;
  return d.scrollWidth <= d.clientWidth ? 'CABE' : ('ROLA:' + d.scrollWidth + '>' + d.clientWidth);
})()
JS;

/** O controle segmentado da aba (Radix ToggleGroup do DS): acha o item pelo rótulo e clica. */
const FLUXO_JS_CLICAR_REALIZADO = <<<'JS'
(() => {
  const grupo = document.querySelector('[aria-label="Visão do fluxo de caixa"]');
  if (!grupo) return 'CONTROLE-AUSENTE';
  const item = [...grupo.querySelectorAll('button')]
    .find((b) => (b.textContent || '').trim().startsWith('Realizado'));
  if (!item) return 'ITEM-AUSENTE';
  window.__fluxoSentinela = 'vivo';
  item.click();
  return 'OK';
})()
JS;

/** Alternativa em texto: o gráfico tem nome, e a tabela dos dias abre. */
const FLUXO_JS_ALTERNATIVA = <<<'JS'
(() => {
  const img = document.querySelector('main [role="img"]');
  if (!img) return 'GRAFICO-SEM-ROLE';
  const nome = (img.getAttribute('aria-label') || '').trim();
  if (nome.length < 20) return 'GRAFICO-SEM-NOME';
  const det = [...document.querySelectorAll('main details')]
    .find((d) => ((d.querySelector('summary') || {}).textContent || '').includes('em tabela'));
  if (!det) return 'SEM-TABELA-ALTERNATIVA';
  det.open = true;
  const linhas = det.querySelectorAll('tbody tr').length;
  return linhas > 0 ? 'OK' : 'TABELA-VAZIA';
})()
JS;

beforeEach(function () {
    // CROSS-PROCESS DB (idêntico A11yAxe/Caixa): o browser usa MySQL (.env), o test process
    // usa sqlite :memory: (phpunit.xml) — realinha pro MESMO MySQL do gate só para resolver o
    // admin do tenant. Este arquivo NÃO escreve nada no banco.
    config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'oimpresso_test']);
    DB::purge('mysql');
});

afterEach(function () {
    // O stub da chave da moldura (UC-FLX-09) vale só para o teste que o liga.
    app()->forgetInstance(\App\Services\FeatureFlagService::class);
});

/** Admin do tenant fictício do gate (biz 1 do VisregTenantSeeder — NUNCA biz 4). */
function fluxoAdmin(): User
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

function fluxoEsperar($page, string $js, string $esperado, string $oque): void
{
    $ultimo = null;
    for ($i = 0; $i < 24; $i++) {
        $ultimo = (string) $page->script($js);
        if ($ultimo === $esperado) {
            return;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException("Não estabilizou: {$oque} — esperado '{$esperado}', último '{$ultimo}'.");
}

function fluxoAbrirTela(string $query = '', int $largura = 1280, int $altura = 800)
{
    $admin = fluxoAdmin();

    return visit('/_visreg-login/'.$admin->id.'?to='.urlencode(FLUXO_ROTA.$query))
        ->resize($largura, $altura)
        ->assertSee('Fluxo de caixa');
}

it('UC-FLX-01 · render — o defer da projeção chega, o esqueleto some e os 4 KPIs aparecem', function (int $w, int $h) {
    $page = fluxoAbrirTela('', $w, $h);
    fluxoEsperar($page, FLUXO_JS_PRONTO_PROJETADO, 'PRONTO', 'a 2ª request do defer (grupo projetado) voltar');

    $page->assertSee('Saldo hoje')
        ->assertSee('Projeção 30 dias')
        ->assertSee('Pior dia previsto')
        ->assertSee('Margem mínima')
        ->assertSee('Próximos eventos');

    $page->assertNoConsoleLogs();
})->with([[1280, 800], [1440, 900]]);

it('render — cabe em 1280 sem rolagem horizontal (UX Target do charter)', function () {
    $page = fluxoAbrirTela('', 1280, 800);
    fluxoEsperar($page, FLUXO_JS_PRONTO_PROJETADO, 'PRONTO', 'a projeção montar');

    expect((string) $page->script(FLUXO_JS_SEM_ROLAGEM))->toBe('CABE');
});

it('render — o gráfico tem alternativa em texto (nome + tabela dos dias)', function () {
    $page = fluxoAbrirTela();
    fluxoEsperar($page, FLUXO_JS_PRONTO_PROJETADO, 'PRONTO', 'a projeção montar');

    expect((string) $page->script(FLUXO_JS_ALTERNATIVA))->toBe('OK');
});

it('UC-FLX-04 · render — trocar para Realizado é partial reload e o Realizado chega', function () {
    $page = fluxoAbrirTela();
    fluxoEsperar($page, FLUXO_JS_PRONTO_PROJETADO, 'PRONTO', 'a projeção montar');

    expect((string) $page->script(FLUXO_JS_CLICAR_REALIZADO))->toBe('OK');

    fluxoEsperar(
        $page,
        "(() => (window.location.search.indexOf('tab=realizado') >= 0 ? 'SIM' : ('AINDA:' + window.location.search)))()",
        'SIM',
        'a URL ganhar tab=realizado',
    );
    fluxoEsperar($page, FLUXO_JS_PRONTO_REALIZADO, 'PRONTO', 'o Realizado chegar no partial reload');

    // A sentinela sobreviveu => foi partial reload do Inertia, não recarga da página.
    expect((string) $page->script("(() => String(window.__fluxoSentinela || 'PERDIDO'))()"))->toBe('vivo');

    $page->assertSee('Entradas')->assertSee('Saídas')->assertSee('Baixas registradas');
    $page->assertNoConsoleLogs();
});

it('UC-FLX-04 · render — deep-link ?tab=realizado carrega o Realizado pelo defer', function () {
    $page = fluxoAbrirTela('?tab=realizado');
    fluxoEsperar($page, FLUXO_JS_PRONTO_REALIZADO, 'PRONTO', 'a 2ª request do defer (grupo realizado) voltar');

    $page->assertSee('Detalhe por mês');
    $page->assertNoConsoleLogs();
});

it('a11y — zero violação axe CRITICAL nas duas abas', function (string $query, string $pronto) {
    $page = fluxoAbrirTela($query);
    fluxoEsperar($page, $pronto, 'PRONTO', 'a aba montar antes do axe');

    $page->assertNoAccessibilityIssues(level: 0);
})->with([
    'projetado' => ['', FLUXO_JS_PRONTO_PROJETADO],
    'realizado' => ['?tab=realizado', FLUXO_JS_PRONTO_REALIZADO],
]);

/**
 * UC-FLX-09 · o caixa aberto ao lado da conversa da Jana. A ficha (`CaixaAoLado`) leva para
 * `/financeiro/fluxo`; a aba "Tela" do painel abre esse endereço com `lado=1`, num quadro de
 * cerca de 576px. Desliga as outras chaves por stub (a moldura vale para toda empresa), espera a projeção montar e mede: sem
 * menu, sem rolagem lateral e nada passando da largura (tabela que rola dentro de um contêiner
 * que cabe no quadro não conta). Não semeia nada e não confere valor.
 */
function fluxoAoLado()
{
    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return false; // As chaves da Jana saíram em 2026-12-17 (decisão [W]); as outras seguem desligadas.
        }
    });
    $page = fluxoAbrirTela('?lado=1', 576, 900);
    fluxoEsperar($page, FLUXO_JS_PRONTO_PROJETADO, 'PRONTO', 'a projeção montar ao lado');

    return $page;
}

function fluxoMedirAoLado($page): array
{
    return json_decode((string) $page->script(<<<'JS'
        (() => {
          const largura = document.documentElement.clientWidth;
          const rolaPorDentro = (el) => {
            const tabela = el.closest('table');
            if (!tabela) return false;
            for (let a = tabela.parentElement; a && a !== document.body; a = a.parentElement) {
              if (getComputedStyle(a).overflowX !== 'visible') return a.getBoundingClientRect().right <= largura + 1;
            }
            return false;
          };
          const vazam = [];
          for (const el of document.querySelectorAll('body *')) {
            const r = el.getBoundingClientRect();
            if (r.width === 0 || r.right <= largura + 1) continue;
            const pai = el.parentElement?.getBoundingClientRect();
            if (pai && pai.right > largura + 1) continue;
            if (rolaPorDentro(el)) continue;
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

it('UC-FLX-09 · o caixa abre ao lado: sem menu e cabe em 576px', function () {
    $m = fluxoMedirAoLado(fluxoAoLado());

    expect($m['lado'])->toBe('1')
        ->and($m['moldura'])->toBe('lado')
        ->and($m['menu'])->toBeFalse()
        ->and($m['vazam'])->toBe([])
        ->and($m['rolagem'])->toBeFalse();
});

it('UC-FLX-09 · o caixa ao lado abre sem erro de JS e no axe', function () {
    fluxoAoLado()->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
});

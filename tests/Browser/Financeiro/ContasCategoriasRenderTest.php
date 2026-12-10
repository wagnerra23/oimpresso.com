<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — E2E de render + axe de `Financeiro/ContasBancarias/Index` e
 * `Financeiro/Categorias/Index`, com o painel de cadastro aberto.
 *
 * ── O BURACO QUE ISTO FECHA ───────────────────────────────────────────────────
 * Nenhum teste de browser citava as duas telas (`git grep -l "contas-bancarias\|financeiro/categorias"
 * tests/Browser/` só achava o manifesto `visreg-screens.json`). Desde o QA de 2026-12-10 a lista das
 * duas chega por `Inertia::defer` — o contrato Pest prova o partial reload, não que a tela pinta.
 *
 * ── O QUE PROVA, POR TELA ─────────────────────────────────────────────────────
 *   - monta para o admin do tenant do harness em 1280 (título e filtro aparecem; não caiu em 403/login);
 *   - depois da prop adiada chegar, 0 violações axe-core CRITICAL na página;
 *   - o botão primário abre o painel (Sheet) com título e descrição, e 0 axe CRITICAL com ele aberto;
 *   - Esc fecha o painel.
 *
 * ── O QUE NÃO PROVA (resíduo declarado) ──────────────────────────────────────
 *   - ESCRITA: nada é salvo. Contas mexe em dado bancário e saldo de abertura (REGRA MESTRE) — este
 *     arquivo é READ-ONLY. O que se grava é provado em UC-CTB-02/05..11 e UC-CAT-01..05.
 *   - devolução de foco e erro anunciado: medidos no harness Playwright do QA (2026-12-10) e cobertos no
 *     eixo cliente por `tests/js/financeiro-contas-categorias-paineis.test.tsx` (UC-CTB-17, UC-CAT-08).
 *   - Não cita UC: os casos aqui guardam Goals/UX Targets do charter, e pôr id onde o caso não exerce o
 *     critério inteiro seria citação por presença (LC-11).
 *
 * ── TENANT ────────────────────────────────────────────────────────────────────
 * O admin do business fictício que o VisregTenantSeeder cria no `oimpresso_test` do CI. Nunca biz=4
 * (ADR 0358). Não semeia nada.
 *
 * ── ONDE RODA ─────────────────────────────────────────────────────────────────
 * CI / CT 100 apenas (memory/proibicoes.md §Ambiente). Step "E2E de render · Financeiro/Contas e
 * Categorias (ADVISORY)" do `visual-regression.yml`. Não foi executado antes do PR.
 */

use App\Business;
use App\User;

beforeEach(function () {
    config([
        'database.default' => 'mysql',
        'database.connections.mysql.database' => 'oimpresso_test',
    ]);
    \Illuminate\Support\Facades\DB::purge('mysql');
});

function abrirTelaFinanceiroCadastro(string $rota): object
{
    $business = Business::orderBy('id')->first();
    if (! $business) {
        test()->markTestSkipped('Sem business seedado (VisregTenantSeeder não rodou).');
    }
    $admin = User::where('business_id', $business->id)->orderBy('id')->first();
    if (! $admin) {
        test()->markTestSkipped('Sem user no business seedado.');
    }

    return visit('/_visreg-login/' . $admin->id . '?to=' . urlencode($rota));
}

dataset('telas_financeiro_cadastro', [
    'ContasBancarias/Index' => ['/financeiro/contas-bancarias', 'Contas bancárias', 'Nova conta', 'Os dados de boleto ficam em'],
    'Categorias/Index' => ['/financeiro/categorias', 'Categorias', 'Nova categoria', 'Etiqueta para organizar lançamentos'],
]);

it('RENDER · monta para o admin e a lista adiada chega', function (string $rota, string $titulo, string $primario, string $descricao) {
    $page = abrirTelaFinanceiroCadastro($rota)->resize(1280, 800);

    $page->assertSee($titulo);
    expect((string) $page->script('window.location.pathname'))->toBe($rota);
    // A contagem troca "Carregando…" pelo número quando a prop adiada chega.
    $page->wait(1);
    $page->assertDontSee('Carregando contas…');
    $page->assertDontSee('Carregando categorias…');
})->with('telas_financeiro_cadastro');

it('A11Y · 0 violações axe CRITICAL na lista e com o painel aberto', function (string $rota, string $titulo, string $primario, string $descricao) {
    $page = abrirTelaFinanceiroCadastro($rota)->resize(1280, 800);
    $page->assertSee($titulo);
    $page->wait(1);
    $page->assertNoAccessibilityIssues(level: 0);

    $page->press($primario);
    $page->wait(1);
    $page->assertSee($descricao);
    $page->assertNoAccessibilityIssues(level: 0);

    // Mesma forma do TelasFabricacaoTest: o foco está preso no painel, o Esc sai do elemento ativo.
    $page->script("(() => { document.activeElement?.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape', bubbles: true })); return 'OK'; })()");
    $page->wait(1);
    $page->assertDontSee($descricao);
})->with('telas_financeiro_cadastro');

<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — cadastro, edição e extrato do cliente no navegador, cada tela com axe.
 *
 * Telas (resources/js/Pages/):
 *   'Cliente/Create'  /contacts/create?type=customer
 *   'Cliente/Edit'    /contacts/{id}/edit
 *   'Cliente/Ledger'  /contacts/ledger?contact_id={id}
 *
 * ── O BURACO QUE ISTO FECHA ───────────────────────────────────────────────────
 * Auditoria do Crm (2026-12-22), eixo de testes T-06/T-12: estas três telas não tinham teste de
 * navegador nem axe. Os UCs eram provados pelo payload Inertia (ClienteCutoverReactTest,
 * ClienteEditInertiaTest, ClienteLedgerTenantIsolationTest) e pelo Vitest do formulário; nada
 * mostrava o formulário e o extrato montando no Chromium real.
 *
 * ── O QUE PROVA (viewport 1280) ───────────────────────────────────────────────
 *   - Create · UC-CCRE-04 + UC-CCRE-05: o cadastro abre em React com o formulário desenhado
 *     (a tela em branco de 2026-11-21 era o formulário não aparecer).
 *   - Edit · UC-CEDI-01 + UC-CEDI-05: a edição do cliente do 98 abre com o nome dele no formulário.
 *   - Edit · UC-CEDI-03 [T0]: o mesmo endereço com o id de um cliente do 99 não mostra o nome dele.
 *   - Ledger · UC-CLED-07: o extrato do cliente do 98 abre em React ("Extrato — <nome>").
 *   - Ledger · UC-CLED-06 [T0]: o extrato com o id de um cliente do 99 não mostra o nome dele.
 *   - Nas telas que abrem: sem erro de JavaScript e 0 violações axe-core críticas ou sérias
 *     (`level: 1`, o mesmo piso de ClienteIndexBrowserTest).
 *
 * ── COMO ENTRA / DADO / ONDE RODA ─────────────────────────────────────────────
 * Usuário 98 do business 98 (`Admin#98`, tenant fictício, ADR 0358; nunca biz=4 nem biz=1),
 * login por `/_visreg-login`. Dois clientes marcados (98 e 99), apagados pelos ids no afterEach;
 * sem documento real nem valor em dinheiro. CI apenas: step "E2E de comportamento + axe ·
 * Cliente, cadastro, edição e extrato (ADVISORY)" do `visual-regression.yml`.
 */

use Database\Seeders\VisregEmptyTenantSeeder;
use Illuminate\Support\Facades\DB;

const CFL_BIZ = 98;
const CFL_OUTRO = 99;

beforeEach(function () {
    config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'oimpresso_test']);
    DB::purge('mysql');

    // Falha alto: tenant ausente não pode virar verde por pulo.
    if (! DB::table('users')->where('id', VisregEmptyTenantSeeder::USER_EMPTY)->where('business_id', CFL_BIZ)->exists()) {
        throw new RuntimeException('Sem o usuario 98 do business 98: o VisregEmptyTenantSeeder nao rodou.');
    }
    if (! DB::table('business')->where('id', CFL_OUTRO)->exists()) {
        throw new RuntimeException('Sem o business 99: o VisregTenantBLeakSeeder nao rodou.');
    }

    $this->cflMarca = 'CFL'.strtoupper(substr(uniqid(), -6));
    $this->cflIds = [];
    $this->cflMeu = cflCliente($this, CFL_BIZ, 'MEU');
    $this->cflAlheio = cflCliente($this, CFL_OUTRO, 'ALHEIO');
});

afterEach(function () {
    if ($this->cflIds !== []) {
        DB::table('contacts')->whereIn('id', $this->cflIds)->delete();
    }
});

function cflCliente($test, int $biz, string $sufixo): int
{
    $nome = $test->cflMarca.'-'.$sufixo;
    $id = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'is_customer' => 1, 'name' => $nome, 'first_name' => $nome,
        'mobile' => '0', 'contact_id' => 'CFL-'.uniqid(), 'contact_status' => 'active', 'is_default' => 0,
        'created_by' => (int) DB::table('business')->where('id', $biz)->value('owner_id'),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $test->cflIds[] = $id;

    return $id;
}

/**
 * Loga como o 98 em /home, navega para a rota e espera a condição JS ficar verdadeira. Devolve a
 * página; com `$exigir = false`, devolve-a mesmo sem a condição (para as provas de 404).
 */
function cflAbrir(string $rota, string $pronto, bool $exigir = true)
{
    $page = visit('/_visreg-login/'.VisregEmptyTenantSeeder::USER_EMPTY.'?to='.urlencode('/home'))->resize(1280, 900);
    $page->navigate($rota);

    for ($i = 0; $i < 60; $i++) {
        if ($page->script("!!({$pronto})") === true) {
            return $page;
        }
        $page->wait(0.25);
    }
    if ($exigir) {
        throw new RuntimeException("A tela {$rota} nao montou — condicao: {$pronto}.");
    }

    return $page;
}

/** Algum campo do formulário tem exatamente este valor (o `value` do input não sai no innerText). */
function cflCampoCom(string $valor): string
{
    return "[...document.querySelectorAll('form.cw-form-layout input')].some((e) => e.value === ".json_encode($valor).')';
}

it("UC-CCRE-04 · UC-CCRE-05 · 'Cliente/Create' abre em React com o formulário desenhado, sem violação axe crítica ou séria", function () {
    $page = cflAbrir('/contacts/create?type=customer', "document.querySelector('form.cw-form-layout input')");

    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
});

it("UC-CEDI-01 · UC-CEDI-05 · 'Cliente/Edit' abre a edição do cliente do 98 com o nome dele no formulário, sem violação axe crítica ou séria", function () {
    $page = cflAbrir('/contacts/'.$this->cflMeu.'/edit', cflCampoCom($this->cflMarca.'-MEU'));

    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
});

it("[T0] UC-CEDI-03 · 'Cliente/Edit' com o id de um cliente do 99 não mostra o nome dele", function () {
    $page = cflAbrir('/contacts/'.$this->cflAlheio.'/edit', cflCampoCom($this->cflMarca.'-ALHEIO'), exigir: false);
    $page->wait(1);
    // Logado de fato: a prova de ausência não vale se a sessão caiu no /login.
    expect((string) $page->script('location.pathname'))->not->toBe('/login');

    expect(str_contains((string) $page->script('document.documentElement.outerHTML'), $this->cflMarca.'-ALHEIO'))->toBeFalse();
    expect($page->script("!!document.querySelector('form.cw-form-layout')"))->toBeFalse();
});

it("UC-CLED-07 · 'Cliente/Ledger' abre o extrato do cliente do 98 em React, sem violação axe crítica ou séria", function () {
    $nome = json_encode('extrato — '.mb_strtolower($this->cflMarca.'-MEU'));
    $page = cflAbrir('/contacts/ledger?contact_id='.$this->cflMeu, "[...document.querySelectorAll('h1')].some((h) => h.innerText.toLowerCase().includes({$nome}))");

    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
});

it("[T0] UC-CLED-06 · 'Cliente/Ledger' com o id de um cliente do 99 não mostra o nome dele", function () {
    $page = cflAbrir('/contacts/ledger?contact_id='.$this->cflAlheio, "document.querySelector('h1')", exigir: false);
    $page->wait(1);
    // Logado de fato: a prova de ausência não vale se a sessão caiu no /login.
    expect((string) $page->script('location.pathname'))->not->toBe('/login');

    expect(str_contains((string) $page->script('document.documentElement.outerHTML'), $this->cflMarca.'-ALHEIO'))->toBeFalse();
});

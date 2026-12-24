<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — as 5 telas do dia a dia do CRM no navegador, cada uma com axe.
 *
 * Telas (Modules/Crm/Resources/js/Pages/):
 *   'Crm/Painel/Index'          /crm/dashboard
 *   'Crm/Funil/Index'           /crm/funil
 *   'Crm/Leads/Index'           /crm/leads
 *   'Crm/Acompanhamentos/Index' /crm/follow-ups
 *   'Crm/Chamadas/Index'        /crm/call-log      (atrás da flag useV2CrmChamadas)
 *
 * ── O BURACO QUE ISTO FECHA ───────────────────────────────────────────────────
 * Auditoria do Crm (2026-12-22), eixo de testes T-06/T-12: `npm run screen:files` destas cinco
 * telas não mostrava teste de navegador nem axe. Os UCs já eram provados pelo payload Inertia
 * (Modules/Crm/Tests/Feature/Crm*ContratoTest.php, lane verticais-pest); nada mostrava o
 * navegador pintando a tela depois do `<Deferred>`, nem o que o axe acha nela.
 *
 * ── O QUE PROVA (viewport 1280, o monitor do balcão) ──────────────────────────
 *   - Painel · UC-CRMPAI-03 [T0]: a fonte de lead do 98 aparece no quadro "Fontes"; a do 99 não.
 *   - Funil · UC-CRMFN-02 [T0]: o negócio do 98 aparece no quadro; o do 99 não chega ao DOM.
 *   - Leads · UC-CRMLD-03 [T0]: o lead do 98 aparece na lista; o do 99 não.
 *   - Acompanhamentos · UC-CRMACO-03 [T0]: o acompanhamento do 98 aparece; o do 99 não.
 *   - Chamadas · UC-CRMCHA-01 + UC-CRMCHA-03 [T0]: com a flag ligada a tela React abre e mostra
 *     o registro do 98; o do 99 não chega ao DOM.
 *   - Em cada tela: sem erro de JavaScript e 0 violações axe-core críticas ou sérias
 *     (`level: 1`, o mesmo piso de tests/Browser/Cliente/ClienteIndexBrowserTest.php).
 *
 * ── O QUE NÃO PROVA ──────────────────────────────────────────────────────────
 *   - Forma comparada ao protótipo (é medição design-diff, ADR 0408). Pixel: nenhum (ADR 0445).
 *   - Escrita (criar, mover, excluir): segue nos testes de contrato.
 *
 * ── COMO ENTRA ────────────────────────────────────────────────────────────────
 * Usuário 98 do business 98 (papel `Admin#98`, tenant fictício, ADR 0358; nunca biz=4 nem
 * biz=1). Login por `/_visreg-login` indo para `/home` (que popula a sessão), e a mesma aba
 * navega para a tela. Flags: stub do FeatureFlagService que só liga a chave da tela de
 * Chamadas (o mesmo desenho do CrmChamadasContratoTest); todas as outras ficam desligadas.
 *
 * ── DADO ──────────────────────────────────────────────────────────────────────
 * Cada caso grava com marcador único no 98 e no 99 e apaga pelos ids no afterEach. Nenhum dado
 * pessoal real; nenhum valor em dinheiro.
 *
 * ── ONDE RODA ─────────────────────────────────────────────────────────────────
 * CI apenas (memory/proibicoes.md §Ambiente): step "E2E de comportamento + axe · Crm, telas
 * do dia a dia (ADVISORY)" do `visual-regression.yml`.
 */

use Database\Seeders\VisregEmptyTenantSeeder;
use Illuminate\Support\Facades\DB;

const CRMB_BIZ = 98;
const CRMB_ADMIN = 98;
const CRMB_OUTRO = 99;

beforeEach(function () {
    config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'oimpresso_test']);
    DB::purge('mysql');

    // Falha alto: tenant ausente não pode virar verde por pulo.
    if (! DB::table('users')->where('id', CRMB_ADMIN)->where('business_id', CRMB_BIZ)->exists()) {
        throw new RuntimeException('Sem o usuario 98 do business 98: o VisregEmptyTenantSeeder nao rodou.');
    }
    if (! DB::table('business')->where('id', CRMB_OUTRO)->exists()) {
        throw new RuntimeException('Sem o business 99: o VisregTenantBLeakSeeder nao rodou.');
    }

    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return $flag === 'useV2CrmChamadas';
        }
    });

    $this->crmMarca = 'CRMB'.strtoupper(substr(uniqid(), -6));
    $this->crmIds = ['crm_call_logs' => [], 'crm_schedule_users' => [], 'crm_schedules' => [], 'crm_deals' => [], 'contacts' => [], 'categories' => []];
});

afterEach(function () {
    foreach (['crm_call_logs', 'crm_schedule_users', 'crm_schedules', 'crm_deals', 'contacts', 'categories'] as $tabela) {
        $ids = $this->crmIds[$tabela] ?? [];
        if ($ids !== []) {
            DB::table($tabela)->whereIn('id', $ids)->delete();
        }
    }
    app()->forgetInstance(\App\Services\FeatureFlagService::class);
});

function crmbDono(int $biz): int
{
    return $biz === CRMB_BIZ ? CRMB_ADMIN : (int) DB::table('business')->where('id', $biz)->value('owner_id');
}

function crmbGuardar($test, string $tabela, int $id): int
{
    $test->crmIds[$tabela][] = $id;

    return $id;
}

function crmbContato($test, int $biz, string $sufixo, string $tipo = 'customer', array $extra = []): int
{
    return crmbGuardar($test, 'contacts', (int) DB::table('contacts')->insertGetId(array_merge([
        'business_id' => $biz, 'type' => $tipo, 'name' => $test->crmMarca.'-'.$sufixo, 'mobile' => '0',
        'contact_id' => 'CRMB-'.uniqid(), 'contact_status' => 'active', 'created_by' => crmbDono($biz),
        'created_at' => now(), 'updated_at' => now(),
    ], $extra)));
}

/** Loga como o 98 em /home, navega para a rota e espera os marcadores. Falha dizendo o último estado. */
function crmbAbrir(string $rota, array $marcadores)
{
    $page = visit('/_visreg-login/'.VisregEmptyTenantSeeder::USER_EMPTY.'?to='.urlencode('/home'))->resize(1280, 800);
    $page->navigate($rota);

    $marcas = json_encode(array_map('mb_strtolower', $marcadores));
    $js = "(() => { const t = (document.body ? document.body.innerText : '').replace(/\\s+/g, ' ').toLowerCase();"
        ." if (/unauthorized action|sem permiss/.test(t)) return 'ERRO-403';"
        ." const falta = {$marcas}.filter((m) => !t.includes(m));"
        ." return falta.length ? 'FALTA ' + falta.join(',') : 'PRONTO'; })()";

    $ultimo = null;
    for ($i = 0; $i < 60; $i++) {
        $ultimo = (string) $page->script($js);
        if ($ultimo === 'PRONTO') {
            return $page;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException("A tela {$rota} nao estabilizou — ultimo estado: '{$ultimo}'.");
}

function crmbSemAlheio($page, string $alheio): void
{
    expect(str_contains((string) $page->script('document.documentElement.outerHTML'), $alheio))->toBeFalse();
    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
}

it("[T0] UC-CRMPAI-03 · 'Crm/Painel/Index' mostra a fonte de lead do 98 em Fontes e não a do 99, sem violação axe crítica ou séria", function () {
    foreach ([CRMB_BIZ => 'FONTE98', CRMB_OUTRO => 'FONTE99'] as $biz => $sufixo) {
        crmbGuardar($this, 'categories', (int) DB::table('categories')->insertGetId([
            'business_id' => $biz, 'name' => $this->crmMarca.'-'.$sufixo, 'category_type' => 'source',
            'parent_id' => 0, 'created_by' => crmbDono($biz), 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    $page = crmbAbrir('/crm/dashboard', ['fontes', $this->crmMarca.'-FONTE98']);

    crmbSemAlheio($page, $this->crmMarca.'-FONTE99');
});

it("[T0] UC-CRMFN-02 · 'Crm/Funil/Index' mostra o negócio do 98 no quadro e não o do 99, sem violação axe crítica ou séria", function () {
    foreach ([CRMB_BIZ => 'NEG98', CRMB_OUTRO => 'NEG99'] as $biz => $sufixo) {
        crmbGuardar($this, 'crm_deals', (int) DB::table('crm_deals')->insertGetId([
            'business_id' => $biz, 'titulo' => $this->crmMarca.'-'.$sufixo, 'stage' => 'lead',
            'valor_estimado' => 0, 'owner_user_id' => crmbDono($biz), 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    $page = crmbAbrir('/crm/funil', [$this->crmMarca.'-NEG98']);

    crmbSemAlheio($page, $this->crmMarca.'-NEG99');
});

it("[T0] UC-CRMLD-03 · 'Crm/Leads/Index' mostra o lead do 98 e não o do 99, sem violação axe crítica ou séria", function () {
    crmbContato($this, CRMB_BIZ, 'LEAD98', 'lead');
    crmbContato($this, CRMB_OUTRO, 'LEAD99', 'lead');

    $page = crmbAbrir('/crm/leads', [$this->crmMarca.'-LEAD98']);

    crmbSemAlheio($page, $this->crmMarca.'-LEAD99');
});

it("[T0] UC-CRMACO-03 · 'Crm/Acompanhamentos/Index' mostra o acompanhamento do 98 e não o do 99, sem violação axe crítica ou séria", function () {
    foreach ([CRMB_BIZ => 'ACO98', CRMB_OUTRO => 'ACO99'] as $biz => $sufixo) {
        $contato = crmbContato($this, $biz, 'C'.$sufixo);
        $agenda = crmbGuardar($this, 'crm_schedules', (int) DB::table('crm_schedules')->insertGetId([
            'business_id' => $biz, 'contact_id' => $contato, 'title' => $this->crmMarca.'-'.$sufixo,
            'status' => 'scheduled', 'start_datetime' => now(), 'end_datetime' => now()->addHour(),
            'schedule_type' => 'call', 'is_recursive' => 0, 'created_by' => crmbDono($biz),
            'created_at' => now(), 'updated_at' => now(),
        ]));
        crmbGuardar($this, 'crm_schedule_users', (int) DB::table('crm_schedule_users')->insertGetId([
            'schedule_id' => $agenda, 'user_id' => crmbDono($biz), 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    $page = crmbAbrir('/crm/follow-ups', [$this->crmMarca.'-ACO98']);

    crmbSemAlheio($page, $this->crmMarca.'-ACO99');
});

it("[T0] UC-CRMCHA-01 · UC-CRMCHA-03 · 'Crm/Chamadas/Index' abre em React com a flag e mostra só o registro do 98, sem violação axe crítica ou séria", function () {
    config(['constants.enable_crm_call_log' => true]);
    foreach ([CRMB_BIZ => 'CHA98', CRMB_OUTRO => 'CHA99'] as $biz => $sufixo) {
        $contato = crmbContato($this, $biz, $sufixo);
        crmbGuardar($this, 'crm_call_logs', (int) DB::table('crm_call_logs')->insertGetId([
            'business_id' => $biz, 'user_id' => crmbDono($biz), 'call_type' => 'outbound', 'mobile_number' => '0',
            'contact_id' => $contato, 'start_time' => now(), 'end_time' => now()->addMinutes(2), 'duration' => 120,
            'created_by' => crmbDono($biz), 'created_at' => now(), 'updated_at' => now(),
        ]));
    }

    $page = crmbAbrir('/crm/call-log', [$this->crmMarca.'-CHA98']);

    // A React traz o corpo do CRM; a Blade (flag desligada) não tem esse marcador.
    expect($page->script("!!document.querySelector('[data-contract=\"crm-chamadas\"]')"))->toBeTrue();
    crmbSemAlheio($page, $this->crmMarca.'-CHA99');
});

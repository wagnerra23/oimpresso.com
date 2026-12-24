<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — as 8 telas de gestão do CRM no navegador, cada uma com axe.
 *
 * Telas (Modules/Crm/Resources/js/Pages/):
 *   'Crm/Campanhas/Index'      /crm/campaigns           (flag useV2CrmCampanhas)
 *   'Crm/Propostas/Index'      /crm/proposals           (flag useV2CrmPropostas)
 *   'Crm/ModeloProposta/Index' /crm/proposal-template
 *   'Crm/Pedidos/Index'        /crm/order-request
 *   'Crm/Relatorios/Index'     /crm/reports             (flag useV2CrmRelatorios)
 *   'Crm/Marketplace/Index'    /crm/b2b-marketplace     (config constants.enable_b2b_marketplace)
 *   'Crm/Logins/Index'         /crm/all-contacts-login  (flag useV2CrmLogins)
 *   'Crm/Configuracoes/Index'  /crm/settings
 *
 * ── O BURACO QUE ISTO FECHA ───────────────────────────────────────────────────
 * Auditoria do Crm (2026-12-22), eixo de testes T-06/T-12: nenhuma destas telas tinha teste de
 * navegador nem axe. Os UCs eram provados só pelo payload Inertia nos testes de contrato.
 *
 * ── O QUE PROVA (viewport 1280) ───────────────────────────────────────────────
 *   - Campanhas · UC-CRMCAM-01 + UC-CRMCAM-03 [T0]: com a flag, a tela React lista a campanha do
 *     98 e não a do 99.
 *   - Propostas · UC-CRMPRO-01 + UC-CRMPRO-03 [T0]: idem com a proposta.
 *   - Modelo de proposta · UC-CRMMOD-02: o assunto do modelo do 98 aparece; o do 99 não.
 *   - Pedidos · UC-CRMPED-01: a lista abre em React ("Pedido de ordem") depois do `<Deferred>`.
 *   - Relatórios · UC-CRMREL-01 + UC-CRMREL-04 [T0]: o admin abre a tela React; "por contatos"
 *     soma o contato do 98 e não traz o do 99.
 *   - Marketplace · UC-CRMMKT-01: o admin abre a tela React.
 *   - Logins · UC-CRMLOG-02 [T0] + UC-CRMLOG-03 [T0]: o login de contato do 98 aparece, o do 99
 *     não, e o hash da senha não chega ao HTML.
 *   - Configurações · UC-CRMCFG-01: a tela abre com o cartão "Configurações do CRM".
 *   - Em cada tela: sem erro de JavaScript e 0 violações axe-core críticas ou sérias (`level: 1`).
 *
 * ── FLAGS ─────────────────────────────────────────────────────────────────────
 * As quatro chaves acima seguem desligadas em produção. Aqui elas ligam só no teste, por stub do
 * FeatureFlagService (o mesmo desenho dos Crm*ContratoTest); qualquer outra chave fica desligada.
 *
 * ── COMO ENTRA / DADO / ONDE RODA ─────────────────────────────────────────────
 * Usuário 98 do business 98 (`Admin#98`, tenant fictício, ADR 0358; nunca biz=4 nem biz=1),
 * login por `/_visreg-login`. Dado com marcador único no 98 e no 99, apagado pelos ids no
 * afterEach; sem dado pessoal real e sem valor em dinheiro. CI apenas: step "E2E de
 * comportamento + axe · Crm, telas de gestão (ADVISORY)" do `visual-regression.yml`.
 */

use Database\Seeders\VisregEmptyTenantSeeder;
use Illuminate\Support\Facades\DB;

const CRMG_BIZ = 98;
const CRMG_ADMIN = 98;
const CRMG_OUTRO = 99;
const CRMG_FLAGS = ['useV2CrmCampanhas', 'useV2CrmPropostas', 'useV2CrmRelatorios', 'useV2CrmLogins'];

beforeEach(function () {
    config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'oimpresso_test']);
    DB::purge('mysql');

    // Falha alto: tenant ausente não pode virar verde por pulo.
    if (! DB::table('users')->where('id', CRMG_ADMIN)->where('business_id', CRMG_BIZ)->exists()) {
        throw new RuntimeException('Sem o usuario 98 do business 98: o VisregEmptyTenantSeeder nao rodou.');
    }
    if (! DB::table('business')->where('id', CRMG_OUTRO)->exists()) {
        throw new RuntimeException('Sem o business 99: o VisregTenantBLeakSeeder nao rodou.');
    }

    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return in_array($flag, CRMG_FLAGS, true);
        }
    });

    $this->crmMarca = 'CRMG'.strtoupper(substr(uniqid(), -6));
    $this->crmIds = ['users' => [], 'crm_schedule_users' => [], 'crm_schedules' => [], 'crm_proposals' => [],
        'crm_proposal_templates' => [], 'crm_campaigns' => [], 'contacts' => []];
});

afterEach(function () {
    foreach (array_keys($this->crmIds) as $tabela) {
        $ids = $this->crmIds[$tabela];
        if ($ids !== []) {
            DB::table($tabela)->whereIn('id', $ids)->delete();
        }
    }
    app()->forgetInstance(\App\Services\FeatureFlagService::class);
});

function crmgDono(int $biz): int
{
    return $biz === CRMG_BIZ ? CRMG_ADMIN : (int) DB::table('business')->where('id', $biz)->value('owner_id');
}

function crmgGuardar($test, string $tabela, array $linha): int
{
    $id = (int) DB::table($tabela)->insertGetId($linha + ['created_at' => now(), 'updated_at' => now()]);
    $test->crmIds[$tabela][] = $id;

    return $id;
}

function crmgContato($test, int $biz, string $sufixo): int
{
    return crmgGuardar($test, 'contacts', [
        'business_id' => $biz, 'type' => 'customer', 'name' => $test->crmMarca.'-'.$sufixo, 'mobile' => '0',
        'contact_id' => 'CRMG-'.uniqid(), 'contact_status' => 'active', 'created_by' => crmgDono($biz),
    ]);
}

/** Loga como o 98 em /home, navega para a rota e espera os marcadores. Falha dizendo o último estado. */
function crmgAbrir(string $rota, array $marcadores)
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

/** É a tela React (o `data-contract` dela existe; a Blade não o tem) e não traz o que não deve. */
function crmgConferir($page, string $contrato, array $ausentes = []): void
{
    expect($page->script('!!document.querySelector(\'[data-contract="'.$contrato.'"]\')'))->toBeTrue();
    $html = (string) $page->script('document.documentElement.outerHTML');
    foreach ($ausentes as $ausente) {
        expect(str_contains($html, $ausente))->toBeFalse();
    }
    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
}

it("[T0] UC-CRMCAM-01 · UC-CRMCAM-03 · 'Crm/Campanhas/Index' abre em React e lista a campanha do 98, não a do 99, sem violação axe crítica ou séria", function () {
    foreach ([CRMG_BIZ => 'CAM98', CRMG_OUTRO => 'CAM99'] as $biz => $sufixo) {
        crmgGuardar($this, 'crm_campaigns', [
            'business_id' => $biz, 'name' => $this->crmMarca.'-'.$sufixo, 'campaign_type' => 'email',
            'subject' => 'Assunto E2E', 'email_body' => 'Corpo E2E', 'contact_ids' => '[]', 'created_by' => crmgDono($biz),
        ]);
    }

    crmgConferir(crmgAbrir('/crm/campaigns', [$this->crmMarca.'-CAM98']), 'crm-campanhas', [$this->crmMarca.'-CAM99']);
});

it("[T0] UC-CRMPRO-01 · UC-CRMPRO-03 · 'Crm/Propostas/Index' abre em React e lista a proposta do 98, não a do 99, sem violação axe crítica ou séria", function () {
    foreach ([CRMG_BIZ => 'PRO98', CRMG_OUTRO => 'PRO99'] as $biz => $sufixo) {
        crmgGuardar($this, 'crm_proposals', [
            'business_id' => $biz, 'contact_id' => crmgContato($this, $biz, 'C'.$sufixo),
            'subject' => $this->crmMarca.'-'.$sufixo, 'body' => 'Corpo E2E', 'sent_by' => crmgDono($biz),
        ]);
    }

    crmgConferir(crmgAbrir('/crm/proposals', [$this->crmMarca.'-PRO98']), 'crm-propostas', [$this->crmMarca.'-PRO99']);
});

it("UC-CRMMOD-02 · 'Crm/ModeloProposta/Index' mostra o modelo do 98 e não o do 99, sem violação axe crítica ou séria", function () {
    foreach ([CRMG_BIZ, CRMG_OUTRO] as $biz) {
        if (DB::table('crm_proposal_templates')->where('business_id', $biz)->exists()) {
            throw new RuntimeException("O business {$biz} já tem modelo de proposta: o teste não saberia qual a tela mostra.");
        }
    }
    foreach ([CRMG_BIZ => 'MOD98', CRMG_OUTRO => 'MOD99'] as $biz => $sufixo) {
        crmgGuardar($this, 'crm_proposal_templates', [
            'business_id' => $biz, 'subject' => $this->crmMarca.'-'.$sufixo, 'body' => 'Corpo E2E',
        ]);
    }

    crmgConferir(crmgAbrir('/crm/proposal-template', [$this->crmMarca.'-MOD98']), 'crm-modelo', [$this->crmMarca.'-MOD99']);
});

it("UC-CRMPED-01 · 'Crm/Pedidos/Index' abre em React depois do carregamento adiado, sem violação axe crítica ou séria", function () {
    $page = crmgAbrir('/crm/order-request', ['pedido de ordem']);
    // Espera o <Deferred> da lista resolver (sai o esqueleto; fica a tabela ou o vazio).
    for ($i = 0; $i < 40 && $page->script("!!document.querySelector('[data-contract=\"crm-corpo\"] .animate-pulse')") === true; $i++) {
        $page->wait(0.25);
    }

    crmgConferir($page, 'crm-pedidos');
});

it("[T0] UC-CRMREL-01 · UC-CRMREL-04 · 'Crm/Relatorios/Index' abre em React e soma por contato só o do 98, sem violação axe crítica ou séria", function () {
    foreach ([CRMG_BIZ => 'REL98', CRMG_OUTRO => 'REL99'] as $biz => $sufixo) {
        $agenda = crmgGuardar($this, 'crm_schedules', [
            'business_id' => $biz, 'contact_id' => crmgContato($this, $biz, $sufixo), 'title' => 'Acompanhamento E2E',
            'status' => 'scheduled', 'start_datetime' => now(), 'end_datetime' => now()->addHour(),
            'schedule_type' => 'call', 'is_recursive' => 0, 'created_by' => crmgDono($biz),
        ]);
        crmgGuardar($this, 'crm_schedule_users', ['schedule_id' => $agenda, 'user_id' => crmgDono($biz)]);
    }

    crmgConferir(crmgAbrir('/crm/reports', ['acompanhamentos por contatos', $this->crmMarca.'-REL98']), 'crm-rel-contato', [$this->crmMarca.'-REL99']);
});

it("UC-CRMMKT-01 · 'Crm/Marketplace/Index' abre em React para o admin, sem violação axe crítica ou séria", function () {
    config(['constants.enable_b2b_marketplace' => true]);

    crmgConferir(crmgAbrir('/crm/b2b-marketplace', ['exporters india']), 'crm-marketplace');
});

it("[T0] UC-CRMLOG-02 · UC-CRMLOG-03 · 'Crm/Logins/Index' lista o login de contato do 98, não o do 99, e nunca o hash da senha, sem violação axe crítica ou séria", function () {
    $hash = bcrypt('nao-vaza-e2e');
    foreach ([CRMG_BIZ => 'log98', CRMG_OUTRO => 'log99'] as $biz => $sufixo) {
        crmgGuardar($this, 'users', [
            'username' => strtolower($this->crmMarca).'_'.$sufixo, 'email' => strtolower($this->crmMarca).'_'.$sufixo.'@test.local',
            'password' => $hash, 'business_id' => $biz, 'crm_contact_id' => crmgContato($this, $biz, 'L'.$sufixo),
            'first_name' => 'Login', 'last_name' => 'E2E', 'user_type' => 'user_customer', 'allow_login' => 1,
        ]);
    }

    crmgConferir(
        crmgAbrir('/crm/all-contacts-login', [strtolower($this->crmMarca).'_log98']),
        'crm-logins',
        [strtolower($this->crmMarca).'_log99', $hash],
    );
});

it("UC-CRMCFG-01 · 'Crm/Configuracoes/Index' abre com o cartão de configurações, sem violação axe crítica ou séria", function () {
    crmgConferir(crmgAbrir('/crm/settings', ['configurações do crm']), 'crm-config');
});

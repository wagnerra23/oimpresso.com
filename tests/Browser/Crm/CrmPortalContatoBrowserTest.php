<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — o portal do contato (Início e Meu perfil) no navegador, logado como o
 * próprio contato, cada tela com axe.
 *
 * Telas (Modules/Crm/Resources/js/Pages/):
 *   'Crm/Portal/Painel/Index'  /contact/contact-dashboard  (flag useV2CrmPortalPainel)
 *   'Crm/Portal/Perfil/Index'  /contact/contact-profile    (flag useV2CrmPortalPerfil)
 *
 * ── O BURACO QUE ISTO FECHA ───────────────────────────────────────────────────
 * Auditoria do Crm (2026-12-22), eixo de testes T-06/T-12: o portal do contato não tinha teste de
 * navegador nem axe. Os UCs eram provados pelo payload Inertia (CrmPortalPainelContratoTest,
 * CrmPortalPerfilContratoTest); nada mostrava a casca do contato montando no navegador.
 *
 * ── O QUE PROVA (viewport 390, celular — o portal é a tela do cliente) ────────
 *   - Início · UC-CRMPO-03 + UC-CRMPO-18 [T0]: logado como contato (`user_type = user_customer`),
 *     o portal abre na casca do contato com o nome dele, sem o menu do ERP; o nome de outro
 *     contato do MESMO negócio e o de um contato do 99 não chegam ao HTML.
 *   - Meu perfil · UC-CRMPO-04 [T0]: "Meus dados" traz o nome do próprio contato, só leitura; os
 *     nomes dos outros dois contatos não chegam ao HTML.
 *   - Em cada tela: sem erro de JavaScript e 0 violações axe-core críticas ou sérias (`level: 1`).
 *
 * ── O QUE NÃO PROVA ──────────────────────────────────────────────────────────
 *   - Saldo e valores (UC-CRMPO-01): seguem no contrato, que compara os números; aqui não há
 *     venda gravada. Troca de senha (UC-CRMPO-05/20): segue no contrato.
 *
 * ── COMO ENTRA ────────────────────────────────────────────────────────────────
 * Três contatos-cliente marcados: o "meu" e um "vizinho" no business 98 (tenant fictício, ADR
 * 0358; nunca biz=4 nem biz=1) e um "alheio" no 99, cada um com o seu login de portal. O login é
 * por `/_visreg-login` com o id do usuário do contato. O pacote do tenant fictício não traz
 * `crm_module`: o ModuleUtil é trocado no container só para essa chave (o mesmo atalho dos
 * contratos do portal); as duas flags ligam por stub do FeatureFlagService.
 *
 * ── DADO / ONDE RODA ──────────────────────────────────────────────────────────
 * Contatos e logins apagados pelos ids no afterEach; nenhum dado pessoal real. CI apenas: step
 * "E2E de comportamento + axe · Crm, portal do contato (ADVISORY)" do `visual-regression.yml`.
 */

use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;

const CRMP_BIZ = 98;
const CRMP_OUTRO = 99;
const CRMP_FLAGS = ['useV2CrmPortalPainel', 'useV2CrmPortalPerfil'];

beforeEach(function () {
    config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'oimpresso_test']);
    DB::purge('mysql');

    // Falha alto: tenant ausente não pode virar verde por pulo.
    if (! DB::table('business')->where('id', CRMP_BIZ)->exists() || ! DB::table('business')->where('id', CRMP_OUTRO)->exists()) {
        throw new RuntimeException('Sem os business 98 e 99: os seeders do visual-regression nao rodaram.');
    }

    app()->instance(\App\Services\FeatureFlagService::class, new class extends \App\Services\FeatureFlagService
    {
        public function __construct() {}

        public function isOn(string $flag, array $attrs = []): bool
        {
            return in_array($flag, CRMP_FLAGS, true);
        }
    });
    app()->instance(ModuleUtil::class, new class extends ModuleUtil
    {
        public function hasThePermissionInSubscription($business_id, $permission, $callback_function = null)
        {
            return $permission === 'crm_module' ? true : parent::hasThePermissionInSubscription($business_id, $permission, $callback_function);
        }
    });

    $this->crmMarca = 'CRMP'.strtoupper(substr(uniqid(), -6));
    $this->crmIds = ['users' => [], 'contacts' => []];
    $this->crmMeu = crmpLogin($this, CRMP_BIZ, 'MEU');
    crmpLogin($this, CRMP_BIZ, 'VIZINHO');
    crmpLogin($this, CRMP_OUTRO, 'ALHEIO');
});

afterEach(function () {
    foreach (['users', 'contacts'] as $tabela) {
        if ($this->crmIds[$tabela] !== []) {
            DB::table($tabela)->whereIn('id', $this->crmIds[$tabela])->delete();
        }
    }
    app()->forgetInstance(\App\Services\FeatureFlagService::class);
    app()->forgetInstance(ModuleUtil::class);
});

/** Contato-cliente marcado + o login de portal dele (como o CrmUtil grava). Devolve o id do usuário. */
function crmpLogin($test, int $biz, string $sufixo): int
{
    $dono = (int) DB::table('business')->where('id', $biz)->value('owner_id');
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => $test->crmMarca.'-'.$sufixo, 'mobile' => '0',
        'contact_id' => 'CRMP-'.uniqid(), 'contact_status' => 'active', 'created_by' => $dono,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $test->crmIds['contacts'][] = $contato;
    $usuario = strtolower($test->crmMarca.'_'.$sufixo);
    $id = (int) DB::table('users')->insertGetId([
        'username' => $usuario, 'email' => $usuario.'@test.local', 'password' => bcrypt('nao-vaza-e2e'),
        'business_id' => $biz, 'crm_contact_id' => $contato, 'first_name' => 'Portal', 'last_name' => 'E2E',
        'user_type' => 'user_customer', 'allow_login' => 1, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $test->crmIds['users'][] = $id;

    return $id;
}

/** Loga como o contato, abre a rota e espera o `data-contract` da tela. Falha dizendo o último estado. */
function crmpAbrir(int $usuario, string $rota, string $contrato)
{
    $page = visit('/_visreg-login/'.$usuario.'?to='.urlencode($rota))->resize(390, 844);
    $js = "(() => { const t = (document.body ? document.body.innerText : '').toLowerCase();"
        ." if (/unauthorized action|sem permiss/.test(t)) return 'ERRO-403';"
        ." return document.querySelector('[data-contract=\"{$contrato}\"]') ? 'PRONTO' : 'FALTA ' + location.pathname; })()";

    $ultimo = null;
    for ($i = 0; $i < 60; $i++) {
        $ultimo = (string) $page->script($js);
        if ($ultimo === 'PRONTO') {
            return $page;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException("O portal {$rota} nao montou '{$contrato}' — ultimo estado: '{$ultimo}'.");
}

function crmpSemOsOutros($test, $page): void
{
    $html = (string) $page->script('document.documentElement.outerHTML');
    expect(str_contains($html, $test->crmMarca.'-VIZINHO'))->toBeFalse();
    expect(str_contains($html, $test->crmMarca.'-ALHEIO'))->toBeFalse();
    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
}

it("[T0] UC-CRMPO-03 · UC-CRMPO-18 · 'Crm/Portal/Painel/Index' abre na casca do contato com o nome dele e sem o de outro contato, sem violação axe crítica ou séria", function () {
    $page = crmpAbrir($this->crmMeu, '/contact/contact-dashboard', 'portal-atalhos');

    expect((string) $page->script("document.body.innerText"))->toContain($this->crmMarca.'-MEU');
    // A casca do contato não é o AppShellV2 do ERP: ela usa `.cockpit` só para os tokens, sem `data-sidebar`.
    expect($page->script("!!document.querySelector('[data-sidebar]')"))->toBeFalse();
    crmpSemOsOutros($this, $page);
});

it("[T0] UC-CRMPO-04 · 'Crm/Portal/Perfil/Index' mostra os dados do próprio contato só para leitura e nada de outro contato, sem violação axe crítica ou séria", function () {
    $page = crmpAbrir($this->crmMeu, '/contact/contact-profile', 'portal-perfil');

    $campo = json_decode((string) $page->script("JSON.stringify((() => { const e = document.getElementById('perfil-nome'); return e ? { valor: e.value, leitura: e.readOnly } : null; })())"), true);
    expect($campo)->toBe(['valor' => $this->crmMarca.'-MEU', 'leitura' => true]);
    crmpSemOsOutros($this, $page);
});

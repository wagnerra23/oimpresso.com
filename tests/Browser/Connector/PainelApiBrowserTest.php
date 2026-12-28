<?php

declare(strict_types=1);

/**
 * Pest 4 Browser — o painel da API ('Api/Index', /connector/client) no navegador, com axe.
 *
 * Tela: Modules/Connector/Resources/js/Pages/Api/Index.tsx
 *
 * O servidor já é provado por Modules/Connector/Tests/Feature/ApiClientsPanelTest.php. Aqui se prova o
 * que ele não alcança: as 5 abas desenhadas no Chromium a 1280 e 1440, no claro e no escuro, sem
 * erro de JavaScript, sem rolagem lateral e sem violação axe crítica ou séria (`level: 1`); e a
 * vida de uma credencial pela tela (criar, segredo uma vez, quem usa, trocar, excluir).
 *
 * Entra como o usuário 98 do business 98 (tenant fictício, ADR 0358; nunca biz=4), posto em
 * `constants.administrator_usernames` como em SuperadminTelasPlataformaTest: o servidor do Pest
 * Browser roda no mesmo processo. A saúde lê um arquivo temporário deste teste
 * (`connector.health_history_path`), não o da instalação.
 *
 * CI apenas: step "E2E de comportamento + axe · Connector, painel da API" do visual-regression.yml.
 */

use App\User;
use Database\Seeders\VisregEmptyTenantSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    config(['database.default' => 'mysql', 'database.connections.mysql.database' => 'oimpresso_test']);
    DB::purge('mysql');

    // Falha alto: tenant ausente não pode virar verde por pulo.
    $super = User::find(VisregEmptyTenantSeeder::USER_EMPTY);
    if (! $super || (int) $super->business_id !== VisregEmptyTenantSeeder::BIZ_EMPTY) {
        throw new RuntimeException('Sem o usuario 98 do business 98: o VisregEmptyTenantSeeder nao rodou.');
    }
    $this->temaAntes = DB::table('users')->where('id', $super->id)->value('ui_theme');
    $this->marca = 'E2E-API-'.strtoupper(substr(uniqid(), -6));
    $this->historico = sys_get_temp_dir().'/'.$this->marca.'.json';
    $execucao = fn (int $dias, int $tokens) => [
        'executado_em' => now()->subDays($dias)->toIso8601String(), 'ok' => $tokens > 0,
        'tokens_active_24h' => $tokens, 'licencas_recent_24h' => null, 'rotas_registradas' => 90,
        'issues' => $tokens > 0 ? [] : ['tokens_active_24h=0'],
        'delphi' => ['chamadas_24h' => 40, 'desvios_24h' => 1, 'taxa_desvio' => 0.025],
    ];
    file_put_contents($this->historico, json_encode([$execucao(2, 3), $execucao(1, 5), $execucao(0, 0)]));
    config([
        'constants.administrator_usernames' => $super->username,
        'connector.health_history_path' => $this->historico,
    ]);
});

afterEach(function () {
    $ids = DB::table('oauth_clients')->where('name', $this->marca)->pluck('id');
    DB::table('oauth_access_tokens')->whereIn('client_id', $ids)->delete();
    DB::table('oauth_clients')->whereIn('id', $ids)->delete();
    DB::table('users')->where('id', VisregEmptyTenantSeeder::USER_EMPTY)->update(['ui_theme' => $this->temaAntes]);
    @unlink($this->historico);
});

/** Espera a condição JS ficar verdadeira; falha dizendo qual era. */
function capiEspera($page, string $condicao)
{
    for ($i = 0; $i < 60; $i++) {
        if ($page->script("!!({$condicao})") === true) {
            return $page;
        }
        $page->wait(0.25);
    }

    throw new RuntimeException('O painel da API nao chegou em: '.$condicao.' — na tela: '
        .mb_substr((string) $page->script('document.body.innerText'), 0, 400));
}

function capiAbrir(string $aba, string $contrato, int $largura = 1280)
{
    $rota = '/connector/client'.($aba === 'clients' ? '' : "?aba={$aba}");
    $page = visit('/_visreg-login/'.VisregEmptyTenantSeeder::USER_EMPTY.'?to='.urlencode($rota))->resize($largura, 900);

    return capiEspera($page, "document.querySelector('[data-contract=\"{$contrato}\"]')");
}

/** Abre o menu da credencial e escolhe a ação. */
function capiMenu($page, string $nome, string $acao): void
{
    $page->click('[aria-label="Ações do client '.$nome.'"]');
    capiEspera($page, "document.querySelector('[role=\"menuitem\"]')");
    $page->click('[role="menuitem"]:has-text("'.$acao.'")');
}

it("UC-CONN-19 · UC-CONN-25 · UC-CONN-27 · 'Api/Index' abre cada aba sem erro, sem rolagem lateral e sem violação axe crítica ou séria", function (string $aba, string $contrato, int $largura, string $tema) {
    DB::table('users')->where('id', VisregEmptyTenantSeeder::USER_EMPTY)->update(['ui_theme' => $tema]);
    $page = capiAbrir($aba, $contrato, $largura);
    expect($page->script("document.documentElement.classList.contains('dark')"))->toBe($tema === 'dark');

    $sobra = (int) $page->script('document.documentElement.scrollWidth - document.documentElement.clientWidth');
    expect($sobra)->toBeLessThanOrEqual(0);

    $page->assertNoJavaScriptErrors()->assertNoAccessibilityIssues(level: 1);
})->with([
    'API clients' => ['clients', 'kpis'],
    'Webhooks' => ['webhooks', 'webhook-vazio'],
    'Documentação' => ['docs', 'docs-catalogo'],
    'Saúde' => ['saude', 'saude-desvios'],
    'Módulo' => ['modulo', 'modulo-estado'],
])->with([
    'claro 1280' => [1280, 'light'],
    'claro 1440' => [1440, 'light'],
    'escuro 1280' => [1280, 'dark'],
]);

it("UC-CONN-02 · UC-CONN-07 · UC-CONN-12 · UC-CONN-21 · UC-CONN-29 · 'Api/Index' leva a credencial do começo ao fim pela tela", function () {
    $marca = $this->marca;
    $credenciais = fn () => DB::table('oauth_clients')->where('name', $marca)->count();
    $page = capiAbrir('clients', 'toolbar');

    // Criar: o segredo aparece uma vez.
    $page->click('[data-contract="toolbar"] button:has-text("Criar API client")');
    capiEspera($page, "document.querySelector('#cnx-nome')");
    $page->wait(0.4);
    $page->assertNoAccessibilityIssues(level: 1);
    $page->fill('#cnx-nome', $marca);
    $page->click('[role="dialog"] button:has-text("Salvar")');
    capiEspera($page, "document.querySelector('[data-contract=\"credencial-criada\"]')");
    $segredo = (string) $page->script("document.querySelectorAll('[data-contract=\"credencial-criada\"] code')[1].innerText");
    expect(strlen($segredo))->toBe(40);

    // Abrir de novo: a credencial está na lista e o segredo não está em lugar nenhum da página.
    $page = capiAbrir('clients', 'clients-table');
    $html = (string) $page->script('document.documentElement.outerHTML');
    expect(str_contains($html, $marca))->toBeTrue()
        ->and(str_contains($html, $segredo))->toBeFalse();

    // Quem usa: um acesso aberto do próprio usuário 98.
    $id = (int) DB::table('oauth_clients')->where('name', $marca)->value('id');
    DB::table('oauth_access_tokens')->insert([
        'id' => Str::random(80), 'user_id' => VisregEmptyTenantSeeder::USER_EMPTY, 'client_id' => $id, 'scopes' => '[]',
        'revoked' => false, 'created_at' => now(), 'updated_at' => now(), 'expires_at' => now()->addDays(15),
    ]);
    $page = capiAbrir('clients', 'clients-table');
    capiMenu($page, $marca, 'Ver quem usa');
    capiEspera($page, "document.querySelectorAll('[data-contract=\"quem-usa\"] tbody tr').length === 1");
    $page->wait(0.6);
    $page->assertNoAccessibilityIssues(level: 1);

    // Trocar sem parar: a janela do sistema pergunta antes; cancelar não cria nada.
    $page = capiAbrir('clients', 'clients-table');
    capiMenu($page, $marca, 'Trocar sem parar');
    capiEspera($page, "document.querySelector('[data-contract=\"confirm-trocar\"]')");
    $page->wait(0.4);
    $page->assertNoAccessibilityIssues(level: 1);
    $page->click('[data-contract="confirm-trocar"] button:has-text("Cancelar")');
    capiEspera($page, "!document.querySelector('[data-contract=\"confirm-trocar\"]')");
    expect($credenciais())->toBe(1);

    capiMenu($page, $marca, 'Trocar sem parar');
    capiEspera($page, "document.querySelector('[data-contract=\"confirm-trocar\"]')");
    $page->click('[data-contract="confirm-trocar"] button:has-text("Criar credencial nova")');
    capiEspera($page, "document.querySelector('[data-contract=\"credencial-criada\"]')");
    expect($credenciais())->toBe(2);

    // Excluir: a confirmação diz quem perde o acesso. A nova sai antes, para sobrar uma linha com este nome.
    DB::table('oauth_clients')->where('name', $marca)->where('id', '!=', $id)->delete();
    $page = capiAbrir('clients', 'clients-table');
    capiMenu($page, $marca, 'Excluir client');
    capiEspera($page, "/Perdem o acesso na hora/.test(document.querySelector('[data-contract=\"confirm-quem-perde\"]')?.innerText ?? '')");
    $page->wait(0.4);
    $page->assertNoAccessibilityIssues(level: 1);
    $page->click('[data-contract="confirm-excluir"] button:has-text("Excluir client")');
    capiEspera($page, "!document.body.innerText.includes('{$marca}')");
    expect($credenciais())->toBe(0);

    $page->assertNoJavaScriptErrors();
});

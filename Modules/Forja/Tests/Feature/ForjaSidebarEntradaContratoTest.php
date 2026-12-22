<?php

declare(strict_types=1);

use App\System;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Forja · UC-FORJA-03 — as telas da equipe são abas do item "Chamados".
 *
 * Contrato (fonte, não o código): ADR 0507 ([W] 2026-12-22, "o módulo Forja vai se tornar
 * Chamados") e UC-FORJA-03 em Modules/Forja/Resources/js/Pages/team-mcp/Forja/Cockpit.casos.md.
 * Até essa data a Forja era item próprio do grupo PLATAFORMA (#7038).
 *
 * POR QUE O CAMINHO REAL, e não `DataController::modifyAdminMenu()` direto: o que o UC
 * promete é o que o React recebe. A requisição passa pelo `AdminSidebarMenu`, que só chama
 * o `modifyAdminMenu` de módulo INSTALADO (`ModuleUtil::getModuleData` →
 * `isModuleInstalled`), e o `ShellMenuBuilder` serializa o resultado em `shell.menu`.
 * Invocar o DataController direto pularia exatamente o portão que decide se a entry existe.
 *
 * O ESTADO DE INSTALAÇÃO É O DE PRODUÇÃO, de propósito. O `InstallController` da Forja grava
 * `system.projectmgmt_version` (fachada legacy, ADR 0088) e nunca `forja_version`. Medido em
 * produção em 2026-10-07 (HEAD 6b0cd71f8f, `php artisan tinker`, leitura apenas):
 * `system` tem `projectmgmt_version=0.1` e NÃO tem `forja_version`;
 * `ModuleUtil::isModuleInstalled('Forja')` devolve `false`. O caso abaixo monta esse mesmo
 * estado (grava a row que o installer grava, remove a que ele não grava — tudo dentro da
 * transação). Semear `forja_version` aqui deixaria o teste verde escondendo o defeito de
 * produção — é a fixture que mente (§5 2026-08-24).
 *
 * Usuário: superadmin (o `modifyAdminMenu` aceita `can('superadmin')` sem assinatura) +
 * `jana.mcp.usage.all` (o construtor do ForjaController exige pra abrir /forja).
 * Tenant fictício 98 (ADR 0358) — NUNCA biz=4. Stack exige MySQL: em sqlite PULA (LC-13).
 *
 * @see Modules\Forja\Http\Controllers\DataController::modifyAdminMenu
 * @see app/Utils/ModuleUtil.php (isModuleInstalled · getModuleData)
 */

function forjaSidebarExigeSchema(): void
{
    if (DB::connection()->getDriverName() === 'sqlite') {
        test()->markTestSkipped('SQLite-incompatível: AdminSidebarMenu + ModuleUtil exigem schema MySQL (ADR 0358).');
    }
    foreach (['users', 'permissions', 'system'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            test()->markTestSkipped("Tabela {$tabela} ausente — rode com DB_CONNECTION=mysql.");
        }
    }
}

/** Instalação como o InstallController da Forja deixa (e como produção está). */
function forjaSidebarInstalacaoDeProducao(): void
{
    if (! System::getProperty('projectmgmt_version')) {
        System::addProperty('projectmgmt_version', '0.1');
    }
    DB::table('system')->where('key', 'forja_version')->delete();
}

function forjaSidebarUsuario(): User
{
    forjaSidebarExigeSchema();

    $business = test()->seededTenant(); // biz=98 fictício (ADR 0358)
    $user = test()->usuarioComPermissoes(['jana.mcp.usage.all'], $business);
    $user->forceFill(['user_type' => 'user', 'allow_login' => 1])->save();
    $user->givePermissionTo(Permission::findOrCreate('superadmin', 'web'));
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    session(['user.business_id' => $business->id, 'business.id' => $business->id, 'user.id' => $user->id]);

    return User::findOrFail($user->id);
}

it('UC-FORJA-03 · as telas da equipe chegam ao shell.menu como abas de Chamados, e o item Forja não existe mais', function () {
    $user = forjaSidebarUsuario();
    forjaSidebarInstalacaoDeProducao();
    // Produção tem o módulo instalado (medido em 2026-12-22).
    if (! System::getProperty('vozdocliente_version')) {
        System::addProperty('vozdocliente_version', '0.1.0');
    }

    $abas = function (User $quem): array {
        $resp = $this->actingAs($quem)->get('/forja/triagem');
        $resp->assertOk();
        $menu = (array) data_get($resp->viewData('page'), 'props.shell.menu', []);
        expect($menu)->not->toBeEmpty('shell.menu chegou vazio — o assert não estaria medindo nada');
        expect(array_filter($menu, static fn ($i) => ($i['label'] ?? null) === 'Forja'))->toBe([]);

        $itens = array_values(array_filter($menu, static fn ($i) => ($i['label'] ?? null) === 'Chamados'));
        expect($itens)->toHaveCount(1, 'uma porta só para Chamados');
        expect($itens[0]['group'] ?? null)->toBe('plataforma');

        return $itens[0];
    };

    $chamados = $abas($user);
    expect($chamados['href'] ?? null)->toBe('/voz-do-cliente');
    expect(array_column($chamados['ghosts'], 'href', 'key'))->toBe([
        'entrada' => '/voz-do-cliente',
        'aprovar' => '/forja/aprovacoes',
        'andamento' => '/forja/trabalho',
        'concluidos' => '/forja/changelog',
        'planejamento' => '/forja/roadmap-gantt',
        'tecnico' => '/forja/saude',
    ]);
    foreach (array_column($chamados['ghosts'], 'href') as $href) {
        $this->actingAs($user)->get($href)->assertOk();
    }

    // Quem é do time sem ler os chamados de clientes: sem Entrada, sem Planejamento, sem Técnico.
    $doTime = test()->usuarioComPermissoes(['jana.mcp.usage.all'], test()->seededTenant());
    $doTime->forceFill(['user_type' => 'user', 'allow_login' => 1])->save();
    $doTime = $abas(User::findOrFail($doTime->id));
    expect(array_column($doTime['ghosts'], 'key'))->toBe(['aprovar', 'andamento', 'concluidos']);
    expect($doTime['href'] ?? null)->toBe('/forja/aprovacoes');
    expect($doTime)->not->toHaveKey('pendentes');
});

it('UC-MOTOR-395 · quem cuida do financeiro acha "Conferir cobranças" no grupo Finanças e a tela abre', function () {
    forjaSidebarExigeSchema();
    forjaSidebarInstalacaoDeProducao();

    $business = test()->seededTenant(); // biz=98 fictício (ADR 0358)
    // Financeiro sem ser dono nem superadmin: só a permissão que já abre os títulos a receber.
    $user = test()->usuarioComPermissoes(['financeiro.contas_receber.view'], $business);
    $user->forceFill(['user_type' => 'user', 'allow_login' => 1])->save();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    session(['user.business_id' => $business->id, 'business.id' => $business->id, 'user.id' => $user->id]);
    $user = User::findOrFail($user->id);

    $resp = $this->actingAs($user)->get('/forja/motor/conferencia');
    $resp->assertOk();

    $menu = (array) data_get($resp->viewData('page'), 'props.shell.menu', []);
    expect($menu)->not->toBeEmpty('shell.menu chegou vazio — o assert não estaria medindo nada');

    $item = array_values(array_filter($menu, static fn ($i) => ($i['label'] ?? null) === 'Conferir cobranças'));
    expect($item)->toHaveCount(1, 'o financeiro só chegava à Conferência pela URL (simulação da semana da gráfica, 2026-12-14)');
    expect($item[0]['href'] ?? null)->toBe('/forja/motor/conferencia');
    expect($item[0]['group'] ?? null)->toBe('financas');

    // "Decisões do dia" segue só do dono: o financeiro não a vê.
    $decisoes = array_filter($menu, static fn ($i) => ($i['label'] ?? null) === 'Decisões do dia');
    expect($decisoes)->toBe([]);
});

it('UC-JPAIN-38 · a aba "Decisões" da Jana é só do dono da empresa da sessão', function () {
    forjaSidebarExigeSchema();

    $business = test()->seededTenant(); // biz=98 fictício (ADR 0358)
    $pode = static fn (): bool => \Modules\Jana\Http\Controllers\DataController::podeVerDecisoes();

    // Quem usa a Jana sem ser dono não recebe a aba: a tela responderia 403.
    $user = test()->usuarioComPermissoes(['jana.access'], $business);
    $user->forceFill(['user_type' => 'user', 'allow_login' => 1])->save();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    session(['user.business_id' => $business->id]);
    $this->actingAs(User::findOrFail($user->id));
    expect($pode())->toBeFalse();

    // O mesmo usuário, agora dono da empresa.
    $papel = \Spatie\Permission\Models\Role::firstOrCreate(
        ['name' => 'Admin#'.$business->id, 'business_id' => $business->id, 'guard_name' => 'web']
    );
    $user->assignRole($papel);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs(User::findOrFail($user->id));
    expect($pode())->toBeTrue();

    // Dono da 98 não é dono da 99 (Tier 0, ADR 0093).
    session(['user.business_id' => 99]);
    expect($pode())->toBeFalse();
});

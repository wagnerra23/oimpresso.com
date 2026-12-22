<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Jana · UC-JUNICA-71 — o menu leva à tela única.
 *
 * Contrato (fonte, não o código):
 *   - resources/js/Pages/Jana/TelaUnica.casos.md UC-JUNICA-71.
 *   - Protótipo prototipo-ui/cowork/Wagner/data.jsx l.18-19: o item "Jana" abre a tela única;
 *     a versão em abas fica fora do menu (FORA_DA_NAV, l.386).
 *   - Decisão [W] 2026-12-17 sobre a tabela item → destino ("Aplicar a proposta").
 *
 * Caminho real: GET /ia/alertas passa pelo AdminSidebarMenu e o shell.menu chega serializado
 * como o React recebe (mesmo motivo do ForjaSidebarEntradaContratoTest).
 * Tenants fictícios 98 e 99 (ADR 0358) — nunca biz=4. Exige MySQL: em sqlite PULA (LC-13).
 */

function menuUnicaExigeSchema(): void
{
    if (DB::connection()->getDriverName() === 'sqlite') {
        test()->markTestSkipped('SQLite-incompatível: AdminSidebarMenu + ModuleUtil exigem schema MySQL (ADR 0358).');
    }
    foreach (['users', 'permissions', 'system', 'business'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            test()->markTestSkipped("Tabela {$tabela} ausente — rode com DB_CONNECTION=mysql.");
        }
    }
}

/** Instalação + assinatura com `jana_module`, como o AlertasContratoTest (rollback no fim). */
function menuUnicaJanaLigada(Business $business, User $user): void
{
    if (! \App\System::getProperty('jana_version')) {
        \App\System::addProperty('jana_version', (string) config('copiloto.module_version', '0.1'));
    }
    if (! class_exists(\Modules\Superadmin\Entities\Subscription::class)) {
        return;
    }
    $sub = \Modules\Superadmin\Entities\Subscription::active_subscription($business->id);
    if (! $sub) {
        $pkg = \Modules\Superadmin\Entities\Package::query()->first()
            ?: \Modules\Superadmin\Entities\Package::query()->forceCreate([
                'name' => 'Pacote de teste (Jana)', 'description' => 'fixture', 'location_count' => 0,
                'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0, 'interval' => 'months',
                'interval_count' => 1, 'trial_days' => 0, 'price' => 0, 'custom_permissions' => [],
                'created_by' => $user->id, 'is_active' => 1,
            ]);
        $sub = \Modules\Superadmin\Entities\Subscription::query()->forceCreate([
            'business_id' => $business->id, 'package_id' => $pkg->id,
            'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addMonth()->toDateString(),
            'package_price' => 0, 'package_details' => [], 'created_id' => $user->id, 'status' => 'approved',
        ]);
    }
    $detalhes = (array) ($sub->package_details ?? []);
    $detalhes['jana_module'] = 1;
    $sub->package_details = $detalhes;
    $sub->save();
}

/** Usuário do papel pedido, na empresa dada, já logado. */
function menuUnicaUsuario(string $papel, Business $business): User
{
    $user = test()->usuarioComPermissoes(['jana.access'], $business);
    $user->forceFill(['user_type' => 'user', 'allow_login' => 1])->save();

    if ($papel === 'dono') {
        $admin = Role::firstOrCreate(
            ['name' => 'Admin#' . $business->id, 'business_id' => $business->id, 'guard_name' => 'web']
        );
        $user->assignRole($admin);
    }
    if ($papel === 'superadmin') {
        $user->givePermissionTo(Permission::findOrCreate('superadmin', 'web'));
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    menuUnicaJanaLigada($business, $user);
    session(['user.business_id' => $business->id, 'business.id' => $business->id, 'user.id' => $user->id]);

    return User::findOrFail($user->id);
}

/** A entry da Jana no shell.menu, pelo caminho real. */
function menuUnicaEntry(User $user): array
{
    $resp = test()->actingAs($user)->get('/ia/alertas');
    $resp->assertOk();

    $menu = (array) data_get($resp->viewData('page'), 'props.shell.menu', []);
    expect($menu)->not->toBeEmpty('shell.menu chegou vazio — o assert não estaria medindo nada');

    $jana = collect($menu)->first(fn ($m) => ($m['group'] ?? null) === 'ia' && ! empty($m['ghosts']));
    expect($jana)->not->toBeNull('a entry da Jana não chegou ao shell.menu');

    return $jana;
}

dataset('papeis', [
    'dono da 98'        => ['dono', false],
    'funcionário da 98' => ['funcionario', false],
    'superadmin na 98'  => ['superadmin', false],
    'dono da 99'        => ['dono', true],
]);

it('UC-JUNICA-71 · o menu leva à tela única, não à conversa antiga nem a /ia', function (string $papel, bool $na99) {
    menuUnicaExigeSchema();
    $business = $na99 ? test()->seededSupportClientTenant() : test()->seededTenant();
    $jana = menuUnicaEntry(menuUnicaUsuario($papel, $business));

    // Botão principal "Conversar com Jana".
    expect($jana['primary']['href'] ?? null)->toBe('/ia/unica');

    // Item "Jana" no dropdown, e nenhum item para a conversa antiga ou para o /ia ambíguo.
    $filhos = collect($jana['children'] ?? []);
    $item = $filhos->firstWhere('href', '/ia/unica');
    expect($item)->not->toBeNull('o dropdown não tem o item da tela única')
        ->and($item['label'])->toBe('Jana');
    expect($filhos->pluck('href')->all())->not->toContain('/ia/conversa')
        ->and($filhos->pluck('href')->all())->not->toContain('/ia');

    // O href resolve para a rota da tela única.
    expect(Route::getRoutes()->match(Request::create('/ia/unica', 'GET'))->getName())->toBe('jana.unica');
})->with('papeis');

it('UC-JUNICA-71 · a aba "Painel" das telas antigas abre o Painel, e as keys seguem casadas', function (string $papel, bool $na99) {
    menuUnicaExigeSchema();
    $business = $na99 ? test()->seededSupportClientTenant() : test()->seededTenant();
    $jana = menuUnicaEntry(menuUnicaUsuario($papel, $business));

    $ghosts = collect($jana['ghosts']);
    expect($ghosts->firstWhere('key', 'dashboard')['href'] ?? null)->toBe('/ia?classico=1')
        ->and($ghosts->firstWhere('key', 'copiloto')['href'] ?? null)->toBe('/ia/conversa');

    // Keys casadas com PageHeaderTabs/JanaAreaHeader (mapActiveToGhostKey): não mudam.
    $keys = $ghosts->pluck('key')->reject(fn ($k) => in_array($k, ['decisoes', 'aprovacoes'], true))->values()->all();
    expect(array_slice($keys, 0, 5))->toBe(['dashboard', 'copiloto', 'alertas', 'acoes', 'memorias']);

    // Decisões só para o dono (e superadmin), como antes.
    if ($papel === 'funcionario') {
        expect($ghosts->contains('key', 'decisoes'))->toBeFalse();
    } elseif (Route::has('forja.motor.index')) {
        expect($ghosts->contains('key', 'decisoes'))->toBeTrue();
    }

    // Aprovações é do time da plataforma: ser dono da empresa não basta.
    expect($ghosts->contains('key', 'aprovacoes'))->toBeFalse();
})->with('papeis');

it('UC-JUNICA-71 · "Aprovações" vem logo depois de "Decisões" para quem abre a mesa da equipe', function () {
    menuUnicaExigeSchema();
    if (! Route::has('forja.aprovacoes.index')) {
        test()->markTestSkipped('Módulo Forja ausente: sem a mesa, a aba não existe.');
    }
    $user = menuUnicaUsuario('dono', test()->seededTenant());
    $user->givePermissionTo(Permission::findOrCreate('jana.mcp.usage.all', 'web'));
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    $ghosts = collect(menuUnicaEntry(User::findOrFail($user->id))['ghosts']);
    expect($ghosts->pluck('key')->take(3)->values()->all())->toBe(['dashboard', 'decisoes', 'aprovacoes'])
        ->and($ghosts->firstWhere('key', 'aprovacoes')['href'] ?? null)->toBe('/forja/aprovacoes');
});

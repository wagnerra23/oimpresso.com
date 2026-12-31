<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Inertia;
use Spatie\Permission\Models\Permission;

uses(DatabaseTransactions::class);

/**
 * UC-SHELL-39 e UC-SHELL-40 pelo caminho de verdade (sessão, menu dos módulos e middleware do Inertia).
 *
 * O navegador diz o que já tem no cabeçalho `X-Inertia-Except-Once-Props`. A prova que importa é a contrária à economia:
 * quando a permissão, a pessoa ou a empresa muda, o menu TEM de descer de novo. Tenants 98 e 99 (ADR 0358).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do UltimatePOS (MySQL).');
    }
    $this->biz = $this->seededTenant();
    config(['inertia.testing.ensure_pages_exist' => false, 'constants.administrator_usernames' => 'ninguem-'.uniqid()]);
    $this->withoutVite();
});

/** @param  list<string>  $permissoes */
function umaVezEntrar(object $test, int $empresa, array $permissoes): User
{
    foreach ($permissoes as $p) {
        Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
    }
    $user = User::factory()->create(['business_id' => $empresa]);
    $user->givePermissionTo($permissoes);
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    umaVezSessao($test, $user);

    return $user;
}

function umaVezSessao(object $test, User $user): void
{
    session(['user.business_id' => $user->business_id, 'user.id' => $user->id, 'business.id' => $user->business_id,
        'business' => ['id' => $user->business_id, 'name' => 'Teste', 'currency_symbol' => 'R$', 'time_format' => 24, 'date_format' => 'd/m/Y']]);
    $test->actingAs($user);
}

/** Uma visita do Inertia a /home. @param  list<string>  $jaTem  chaves que o navegador diz ter */
function umaVezVisita(object $test, array $jaTem = [], array $cabecalhos = []): TestResponse
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    return $test->flushHeaders()->withHeaders(array_filter([
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Except-Once-Props' => implode(',', $jaTem),
    ]) + $cabecalhos)->get('/home')->assertOk();
}

/** @return array<string, string> parte do shell => chave */
function umaVezChaves(TestResponse $r): array
{
    return collect((array) $r->json('onceProps'))->mapWithKeys(fn ($o, $chave) => [$o['prop'] => $chave])->all();
}

it('UC-SHELL-39 · a primeira visita traz o menu inteiro e a seguinte, igual, não traz de novo', function () {
    umaVezEntrar($this, (int) $this->biz->id, ['sell.view', 'product.view']);

    $primeira = umaVezVisita($this);
    expect($primeira->json('props.shell.menu'))->not->toBeEmpty()
        ->and($primeira->json('props.shell.menu_novo'))->not->toBeEmpty();
    $chaves = umaVezChaves($primeira);
    expect(array_keys($chaves))->toEqualCanonicalizing(['shell.menu', 'shell.menu_novo', 'shell.topnavs']);

    $segunda = umaVezVisita($this, array_values($chaves));
    expect($segunda->json('props.shell'))->not->toHaveKeys(['menu', 'menu_novo', 'topnavs'])
        // O que muda sozinho continua vindo em toda visita, e o navegador segue sabendo que as chaves valem.
        ->and($segunda->json('props.shell'))->toHaveKeys(['sino', 'cockpit', 'moldura'])
        ->and(umaVezChaves($segunda))->toBe($chaves)
        ->and(strlen((string) $segunda->getContent()))->toBeLessThan((int) (strlen((string) $primeira->getContent()) / 2));
});

it('UC-SHELL-39 · quem ganha ou perde uma permissão recebe o menu novo no clique seguinte', function () {
    $user = umaVezEntrar($this, (int) $this->biz->id, ['sell.view', 'product.view']);
    $antes = umaVezChaves(umaVezVisita($this));

    $user->revokePermissionTo('product.view');
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    $this->actingAs($user->fresh());
    $depois = umaVezVisita($this, array_values($antes));

    expect($depois->json('props.shell.menu'))->not->toBeNull()
        ->and((string) json_encode($depois->json('props.shell.menu')))->not->toContain('\/products"')
        ->and(umaVezChaves($depois)['shell.menu'])->not->toBe($antes['shell.menu'])
        ->and(umaVezChaves($depois)['shell.menu_novo'])->not->toBe($antes['shell.menu_novo']);
});

it('UC-SHELL-39 · outra pessoa, de outra empresa, na mesma aba, recebe o menu dela', function () {
    umaVezEntrar($this, (int) $this->biz->id, ['sell.view', 'product.view']);
    $da98 = umaVezVisita($this);
    $outra = \App\Business::find(99) ?: \App\Business::forceCreate([
        'id' => 99,
        'name' => 'Tenant ficticio 99 (cross-tenant)',
        'currency_id' => 1,
        'start_date' => now()->toDateString(),
        'default_profit_percent' => 0,
        'owner_id' => 1,
        'stop_selling_before' => 0,
        'weighing_scale_setting' => '',
        'certificado' => '',
        'officeimpresso_numerodemaquinas' => 0,
    ]);

    umaVezEntrar($this, (int) $outra->id, ['supplier.view']);
    $da99 = umaVezVisita($this, array_values(umaVezChaves($da98)));

    expect($da99->json('props.shell.menu'))->not->toBeNull()
        ->and($da99->json('props.shell.menu'))->not->toBe($da98->json('props.shell.menu'));
});

it('UC-SHELL-39 · navegador que diz ter duas versões do menu recebe a certa', function () {
    umaVezEntrar($this, (int) $this->biz->id, ['sell.view']);
    $chaves = umaVezChaves(umaVezVisita($this));

    $r = umaVezVisita($this, [...array_values($chaves), 'menu-de-outra-hora']);
    expect($r->json('props.shell'))->toHaveKey('menu')->not->toHaveKey('menu_novo');
});

it('UC-SHELL-40 · a tela adiantada não gasta o aviso de "salvo": ele aparece na tela que a pessoa abre', function () {
    umaVezEntrar($this, (int) $this->biz->id, ['sell.view']);
    Route::middleware('web')->post('/teste-grava', fn () => redirect('/home')->with('status', ['success' => 1, 'msg' => 'Salvo']));
    $this->flushHeaders()->post('/teste-grava')->assertRedirect('/home');

    expect(umaVezVisita($this, [], ['Purpose' => 'prefetch'])->json('props.flash.success'))->toBeNull()
        ->and(umaVezVisita($this)->json('props.flash.success'))->toBe('Salvo')
        ->and(umaVezVisita($this)->json('props.flash.success'))->toBeNull();
});

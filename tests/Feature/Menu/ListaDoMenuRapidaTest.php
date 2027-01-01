<?php

declare(strict_types=1);

use App\Support\Rapidez\ModulosUmaVez;
use App\Support\Rapidez\PermissoesPorNome;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Nwidart\Modules\Facades\Module;
use Nwidart\Modules\Laravel\LaravelFileRepository;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(DatabaseTransactions::class);

/**
 * UC-SHELL-41 · a lista do menu sai mais rápido e responde igual. Tenants 98 e 99 (ADR 0358).
 * O que se prova é a igualdade com o pacote e que a permissão tirada deixa de valer na hora.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do UltimatePOS (MySQL).');
    }
    $this->biz = $this->seededTenant();
    config(['constants.administrator_usernames' => 'ninguem-'.uniqid()]);
});

it('UC-SHELL-41 · toda permissão do catálogo é achada como o pacote acharia, e a que não existe não aparece', function () {
    foreach (['web', 'api'] as $guarda) {
        Permission::firstOrCreate(['name' => 'zz.mesma', 'guard_name' => $guarda]);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $nosso = app(PermissionRegistrar::class);
    expect($nosso)->toBeInstanceOf(PermissoesPorNome::class);
    $pacote = new PermissionRegistrar(app('cache'));

    $todas = $pacote->getPermissions();
    expect($todas->count())->toBeGreaterThan(1);
    $diferentes = $todas->filter(function ($p) use ($nosso, $pacote) {
        $pergunta = ['name' => $p->name, 'guard_name' => $p->guard_name];
        $a = $nosso->getPermissions($pergunta, true)->first();
        $b = $pacote->getPermissions($pergunta, true)->first();

        return $a?->getKey() !== $b?->getKey() || $a?->roles->modelKeys() !== $b?->roles->modelKeys();
    });
    expect($diferentes->pluck('name')->all())->toBe([])
        ->and($nosso->getPermissions(['name' => 'zz.nao.existe', 'guard_name' => 'web'], true))->toHaveCount(0)
        ->and($nosso->getPermissions(['guard_name' => 'web'])->count())->toBe($pacote->getPermissions(['guard_name' => 'web'])->count());
});

it('UC-SHELL-41 · permissão dada, tirada, criada e apagada vale na pergunta seguinte', function () {
    $user = User::factory()->create(['business_id' => $this->biz->id]);
    $papel = Role::create(['name' => 'Teste41#'.$this->biz->id, 'guard_name' => 'web', 'business_id' => $this->biz->id]);
    $user->assignRole($papel);
    expect($user->can('zz.nova'))->toBeFalse();

    $nova = Permission::create(['name' => 'zz.nova', 'guard_name' => 'web']);
    expect($user->fresh()->can('zz.nova'))->toBeFalse();
    $papel->givePermissionTo('zz.nova');
    expect($user->fresh()->can('zz.nova'))->toBeTrue();
    $papel->revokePermissionTo('zz.nova');
    expect($user->fresh()->can('zz.nova'))->toBeFalse();
    $user->givePermissionTo('zz.nova');
    expect($user->fresh()->can('zz.nova'))->toBeTrue();
    $nova->delete();
    expect($user->fresh()->can('zz.nova'))->toBeFalse();
});

it('UC-SHELL-41 · permissão de uma pessoa não passa para a de outra empresa', function () {
    Permission::firstOrCreate(['name' => 'zz.so98', 'guard_name' => 'web']);
    $da98 = User::factory()->create(['business_id' => $this->biz->id]);
    $da98->givePermissionTo('zz.so98');
    $da99 = User::factory()->make(['business_id' => 99]);

    expect($da98->fresh()->can('zz.so98'))->toBeTrue()->and($da99->can('zz.so98'))->toBeFalse();
});

it('UC-SHELL-41 · os módulos são os mesmos do pacote, lidos uma vez, e ligar ou desligar é visto na hora', function () {
    $pacote = new LaravelFileRepository(app(), config('modules.paths.modules'));
    expect(app('modules'))->toBeInstanceOf(ModulosUmaVez::class)
        ->and(Module::getFacadeRoot())->toBe(app('modules'))
        ->and(array_keys(Module::all()))->toBe(array_keys($pacote->all()))
        ->and(Module::toCollection()->toArray())->toEqual($pacote->toCollection()->toArray())
        ->and(Module::has('Jana'))->toBeTrue()
        ->and(Module::has('NaoExiste'))->toBeFalse()
        ->and(Module::all()['Jana'])->toBe(Module::all()['Jana']);

    $ligado = true;
    $this->mock(\Nwidart\Modules\Contracts\ActivatorInterface::class)->shouldReceive('hasStatus')->andReturnUsing(function ($m, $s) use (&$ligado) {
        return $s === $ligado;
    });
    $novo = new ModulosUmaVez(app(), config('modules.paths.modules'));
    expect($novo->allEnabled())->not->toBe([]);
    $ligado = false;
    expect($novo->allEnabled())->toBe([]);
});

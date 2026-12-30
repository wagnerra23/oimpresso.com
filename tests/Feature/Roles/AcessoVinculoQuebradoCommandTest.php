<?php

declare(strict_types=1);

use App\Providers\AuthServiceProvider;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * `acesso:vinculo-quebrado` (US-USER-007): função e permissão gravadas como `AppUser`.
 * Empresa de teste 98 x fictícia 99 (ADR 0358). Roda na lane Acessos.
 *
 * @covers-us US-USER-007
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }
    $this->empresa = (int) $this->seededTenant()->id;
    $this->papel = Role::create(['name' => 'Vinculo'.uniqid().'#'.$this->empresa, 'guard_name' => 'web', 'business_id' => $this->empresa]);
    DB::table('model_has_roles')->where('model_type', 'AppUser')->delete();
    DB::table('model_has_permissions')->where('model_type', 'AppUser')->delete();

    // O caso medido em produção: uma pessoa só com sobra e outra que perdeu o acesso a todas as lojas.
    $this->comSobra = avqPessoa($this->empresa);
    $this->semAcesso = avqPessoa($this->empresa);
    foreach ([$this->comSobra, $this->semAcesso] as $p) {
        $p->assignRole($this->papel);
        avqQuebrar($p, 'model_has_roles', 'role_id', (int) $this->papel->id);
        avqQuebrar($p, 'model_has_permissions', 'permission_id', avqPermissao('access_all_locations'));
    }
    $this->comSobra->givePermissionTo('access_all_locations');
});

function avqPessoa(int $empresa): User
{
    return User::factory()->create(['business_id' => $empresa, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user', 'email' => 'avq'.uniqid().'@exemplo.test']);
}

function avqPermissao(string $nome): int
{
    return (int) Permission::findOrCreate($nome, 'web')->id;
}

function avqQuebrar(User $p, string $tabela, string $chave, int $alvo): void
{
    DB::table($tabela)->insert([$chave => $alvo, 'model_type' => 'AppUser', 'model_id' => $p->id]);
}

/** @return list<string> todas as linhas de acesso, certas e quebradas */
function avqRetrato(): array
{
    return DB::table('model_has_roles')->get()->map(fn ($l) => 'f|'.$l->model_type.'|'.$l->model_id.'|'.$l->role_id)
        ->concat(DB::table('model_has_permissions')->get()->map(fn ($l) => 'p|'.$l->model_type.'|'.$l->model_id.'|'.$l->permission_id))->sort()->values()->all();
}

function avqRodar(int $empresa, array $opcoes = []): int
{
    return Artisan::call('acesso:vinculo-quebrado', ['empresa' => $empresa] + $opcoes);
}

it('sem --aplicar mostra o plano e não grava nada', function () {
    $antes = avqRetrato();

    expect(avqRodar($this->empresa, ['--devolver' => [$this->semAcesso->id.':access_all_locations']]))->toBe(0)
        ->and(Artisan::output())->toContain('Repetidas que saem: 3. Devolvidas: 1. Ficam como estão: 0.')->toContain('nada foi gravado')
        ->and(avqRetrato())->toBe($antes);
});

it('com --aplicar tira só as quebradas, devolve o acesso pedido e deixa registro', function () {
    expect(User::findOrFail($this->semAcesso->id)->permitted_locations($this->empresa))->not->toBe('all');
    $certas = array_values(array_filter(avqRetrato(), fn (string $l) => ! str_contains($l, '|AppUser|')));

    avqRodar($this->empresa, ['--devolver' => [$this->semAcesso->id.':access_all_locations'], '--aplicar' => true]);

    $esperado = [...$certas, 'p|'.User::class.'|'.$this->semAcesso->id.'|'.avqPermissao('access_all_locations')];
    sort($esperado);
    $depois = avqRetrato();
    sort($depois);
    expect($depois)->toBe($esperado)
        ->and(User::findOrFail($this->semAcesso->id)->permitted_locations($this->empresa))->toBe('all')
        ->and(User::findOrFail($this->comSobra->id)->permitted_locations($this->empresa))->toBe('all')
        ->and(DB::table('activity_log')->where('description', 'vinculo_de_acesso_corrigido')->where('business_id', $this->empresa)
            ->whereIn('subject_id', [$this->comSobra->id, $this->semAcesso->id])->count())->toBe(2);
});

it('sem --devolver a permissão que só existe quebrada fica como está', function () {
    avqRodar($this->empresa, ['--aplicar' => true]);

    expect(Artisan::output())->toContain('Repetidas que saem: 3. Devolvidas: 0. Ficam como estão: 1.')
        ->and(DB::table('model_has_permissions')->where('model_type', 'AppUser')->pluck('model_id')->all())->toBe([$this->semAcesso->id])
        ->and(User::findOrFail($this->semAcesso->id)->permitted_locations($this->empresa))->not->toBe('all');
});

it('rodar de novo com o mesmo pedido não muda nada', function () {
    $pedido = ['--devolver' => [$this->semAcesso->id.':access_all_locations'], '--aplicar' => true];
    avqRodar($this->empresa, $pedido);
    $depois = avqRetrato();

    expect(avqRodar($this->empresa, $pedido))->toBe(0)
        ->and(Artisan::output())->toContain('nenhum vínculo quebrado')
        ->and(avqRetrato())->toBe($depois);
});

it('não toca na outra empresa nem aceita pessoa dela', function () {
    $outra = (int) $this->seededSupportClientTenant()->id;
    $deFora = avqPessoa($outra);
    avqQuebrar($deFora, 'model_has_permissions', 'permission_id', avqPermissao('access_all_locations'));
    $antes = avqRetrato();

    expect(avqRodar($this->empresa, ['--devolver' => [$deFora->id.':access_all_locations'], '--aplicar' => true]))->toBe(1)
        ->and(avqRetrato())->toBe($antes);

    // Repetida é a que o comando apaga: a da outra empresa tem de sobrar.
    $deFora->givePermissionTo('access_all_locations');
    expect(avqRodar($this->empresa, ['--aplicar' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('Repetidas que saem: 3.')
        ->and(DB::table('model_has_permissions')->where('model_type', 'AppUser')->where('model_id', $deFora->id)->count())->toBe(1);
});

it('recusa permissão da plataforma, pedido mal escrito e empresa que não existe, sem gravar', function () {
    $daPlataforma = AuthServiceProvider::permissoesDePlataforma()[0];
    avqQuebrar($this->semAcesso, 'model_has_permissions', 'permission_id', avqPermissao($daPlataforma));
    $antes = avqRetrato();

    expect(avqRodar($this->empresa, ['--devolver' => [$this->semAcesso->id.':'.$daPlataforma], '--aplicar' => true]))->toBe(1)
        ->and(Artisan::output())->toContain('permissão da plataforma')
        ->and(avqRodar($this->empresa, ['--devolver' => ['access_all_locations'], '--aplicar' => true]))->toBe(1)
        ->and(avqRodar(999999999, ['--aplicar' => true]))->toBe(1)
        ->and(avqRetrato())->toBe($antes);
});

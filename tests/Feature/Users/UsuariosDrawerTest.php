<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Thread sistema/playbook/11 — cadastro, edição e ficha no drawer de /users (as Blades saíram).
 *
 * O drawer conversa por JSON: GET /users/create e /users/{id}/edit trazem opções e dados,
 * POST /users e PUT /users/{id} gravam, GET /users/{id} traz a ficha. O update grava só o que
 * veio no corpo — antes, campo ausente era zerado (login, contatos, comissão, RH).
 * Tenant de teste 98 x cliente fictício 99 (ADR 0358). Nunca biz=4.
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('users', 'is_cmmsn_agnt')) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->user = $this->usuarioComPermissoes(['user.view', 'user.create', 'user.update', 'user.delete'], $this->business);

    Role::firstOrCreate(['name' => 'Admin#'.$this->business->id, 'guard_name' => 'web'], ['business_id' => $this->business->id]);
    Permission::findOrCreate('access_all_locations', 'web');
    foreach (DB::table('business_locations')->where('business_id', $this->business->id)->pluck('id') as $loc) {
        Permission::findOrCreate('location.'.$loc, 'web');
    }
    if (app(\App\Utils\ModuleUtil::class)->isSuperadminInstalled() && Schema::hasTable('subscriptions')) {
        DB::table('subscriptions')->insert([
            'business_id' => $this->business->id, 'package_id' => 0, 'package_price' => 0,
            'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addDay()->toDateString(),
            'package_details' => json_encode(['user_count' => 0]), 'created_id' => $this->user->id,
            'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    $this->actingAs($this->user);
    session(['user.business_id' => $this->business->id, 'user.id' => $this->user->id, 'business.id' => $this->business->id]);
    $this->json = ['Accept' => 'application/json', 'X-Requested-With' => 'XMLHttpRequest'];
});

function usrdPapel(int $businessId, string $nome = 'Balcao'): Role
{
    return Role::create(['name' => $nome.uniqid().'#'.$businessId, 'business_id' => $businessId, 'guard_name' => 'web']);
}

function usrdCorpo(Role $papel, array $extra = []): array
{
    return array_merge([
        'surname' => '', 'first_name' => 'Drawer'.uniqid(), 'last_name' => 'Teste',
        'email' => 'usrd'.uniqid().'@exemplo.test', 'role' => $papel->id, 'is_active' => 'active',
        'allow_login' => 0, 'access_all_locations' => 'access_all_locations', 'location_permissions' => [],
        'cmmsn_percent' => '', 'max_sales_discount_percent' => '', 'bank_details' => ['bank_name' => ''],
    ], $extra);
}

test('UC-USR-11 GET /users/create em JSON traz as funções do negócio e as lojas', function () {
    $papel = usrdPapel($this->business->id);

    $r = $this->withHeaders($this->json)->get('/users/create');

    $r->assertOk();
    expect(collect($r->json('opcoes.funcoes'))->pluck('id'))->toContain((int) $papel->id);
    expect($r->json('opcoes.lojas'))->toBeArray()->not->toBeEmpty();
    expect($r->json('opcoes.rotulos.custom_field_1'))->toBeString();
});

test('UC-USR-11 POST JSON cadastra com login, senha com hash e comissão em ponto decimal', function () {
    $papel = usrdPapel($this->business->id);
    $login = 'usrd'.substr(uniqid(), -8);
    $corpo = usrdCorpo($papel, [
        'allow_login' => 1, 'username' => $login, 'password' => 'Senha#123', 'password_confirmation' => 'Senha#123',
        'cmmsn_percent' => '2.5', 'dob' => '1990-05-20',
    ]);

    $r = $this->withHeaders($this->json)->postJson('/users', $corpo);

    $r->assertOk();
    expect($r->json('success'))->toBeTrue();
    $u = \App\User::findOrFail($r->json('id'));
    expect((int) $u->business_id)->toBe((int) $this->business->id);
    expect($u->username)->toBe($login.app(\App\Utils\ModuleUtil::class)->getUsernameExtension());
    expect(Hash::check('Senha#123', $u->password))->toBeTrue();
    expect((float) $u->cmmsn_percent)->toBe(2.5);
    expect(\Carbon\Carbon::parse($u->dob)->format('Y-m-d'))->toBe('1990-05-20');
    expect($u->hasRole($papel->name))->toBeTrue();
    expect($u->permitted_locations($this->business->id))->toBe('all');
});

test('UC-USR-11 POST JSON recusa sem nome, com e-mail repetido e com login sem senha — nada é gravado', function () {
    $papel = usrdPapel($this->business->id);

    $r = $this->withHeaders($this->json)->postJson('/users', usrdCorpo($papel, ['first_name' => '']));
    $r->assertStatus(422);
    expect($r->json('msg'))->toBe('Informe o nome.');

    $r = $this->withHeaders($this->json)->postJson('/users', usrdCorpo($papel, ['email' => $this->user->email]));
    $r->assertStatus(422);
    expect($r->json('msg'))->toBe('Já existe um usuário com este e-mail.');

    $corpo = usrdCorpo($papel, ['allow_login' => 1]);
    $r = $this->withHeaders($this->json)->postJson('/users', $corpo);
    $r->assertStatus(422);
    expect(\App\User::where('first_name', $corpo['first_name'])->exists())->toBeFalse();
});

test('UC-USR-11 GET /users/{id}/edit em JSON traz o usuário no formato do formulário', function () {
    $papel = usrdPapel($this->business->id);
    $r = $this->withHeaders($this->json)->postJson('/users', usrdCorpo($papel, ['cmmsn_percent' => '3', 'contact_number' => '48999990000']));
    $id = $r->json('id');

    $e = $this->withHeaders($this->json)->get("/users/{$id}/edit");

    $e->assertOk();
    expect($e->json('usuario.id'))->toBe($id);
    expect($e->json('usuario.funcao_id'))->toBe((int) $papel->id);
    expect($e->json('usuario.campos.contact_number'))->toBe('48999990000');
    expect($e->json('usuario.campos.cmmsn_percent'))->toBe('3');
    expect($e->json('usuario.todas_lojas'))->toBeTrue();
});

test('UC-USR-11 PUT JSON só com a situação desativa e não zera login, comissão nem contatos', function () {
    $papel = usrdPapel($this->business->id);
    $contato = DB::table('contacts')->where('business_id', $this->business->id)->value('id');
    expect($contato)->not->toBeNull('o seed precisa de um contato no tenant 98 (anti-vácuo)');
    $r = $this->withHeaders($this->json)->postJson('/users', usrdCorpo($papel, [
        'allow_login' => 1, 'username' => 'usrd'.substr(uniqid(), -8), 'password' => 'Senha#123', 'password_confirmation' => 'Senha#123',
        'cmmsn_percent' => '4', 'selected_contacts' => 1, 'selected_contact_ids' => [$contato],
    ]));
    $id = $r->json('id');
    $antes = \App\User::findOrFail($id);

    $p = $this->withHeaders($this->json)->putJson("/users/{$id}", ['is_active' => 'inactive']);

    $p->assertOk();
    expect($p->json('success'))->toBeTrue();
    $u = \App\User::findOrFail($id);
    expect($u->status)->toBe('inactive');
    expect((int) $u->allow_login)->toBe(1);
    expect($u->username)->toBe($antes->username);
    expect($u->password)->toBe($antes->password);
    expect((float) $u->cmmsn_percent)->toBe(4.0);
    expect($u->contactAccess()->pluck('contacts.id')->all())->toBe([(int) $contato]);
    expect($u->hasRole($papel->name))->toBeTrue();
});

test('UC-USR-11 PUT JSON não deixa desativar a própria conta', function () {
    $r = $this->withHeaders($this->json)->putJson("/users/{$this->user->id}", ['is_active' => 'inactive']);

    $r->assertStatus(422);
    expect($r->json('msg'))->toBe('Você não pode desativar a sua própria conta.');
    expect(\App\User::findOrFail($this->user->id)->status)->toBe('active');
});

test('UC-USR-11 PUT JSON troca a loja: de todas para uma só', function () {
    $loc = DB::table('business_locations')->where('business_id', $this->business->id)->value('id');
    $papel = usrdPapel($this->business->id);
    $id = $this->withHeaders($this->json)->postJson('/users', usrdCorpo($papel))->json('id');

    $this->withHeaders($this->json)->putJson("/users/{$id}", [
        'access_all_locations' => '', 'location_permissions' => ['location.'.$loc],
    ])->assertOk();

    expect(\App\User::findOrFail($id)->permitted_locations($this->business->id))->toBe([(int) $loc]);
});

test('UC-USR-11 GET /users/{id} em JSON traz a ficha: desde, lojas, vendas/OS no nome e atividade', function () {
    $papel = usrdPapel($this->business->id);
    $id = $this->withHeaders($this->json)->postJson('/users', usrdCorpo($papel))->json('id');
    $this->withHeaders($this->json)->putJson("/users/{$id}", ['last_name' => 'Editado'])->assertOk();

    $r = $this->withHeaders($this->json)->get("/users/{$id}");

    $r->assertOk();
    expect($r->json('lojas'))->toBe('Todas as lojas');
    expect($r->json('vendas'))->toBe(0);
    expect($r->json('os'))->toBe(0);
    expect(collect($r->json('atividade'))->pluck('acao'))->toContain('Editado');
});

test('UC-USR-11 Tier 0 — edit, show e update JSON de usuário de outra empresa respondem 404', function () {
    $outro = $this->seededSupportClientTenant();
    $alheio = \App\User::factory()->create(['business_id' => $outro->id, 'status' => 'active']);

    $this->withHeaders($this->json)->get("/users/{$alheio->id}/edit")->assertNotFound();
    $this->withHeaders($this->json)->get("/users/{$alheio->id}")->assertNotFound();
    $this->withHeaders($this->json)->putJson("/users/{$alheio->id}", ['is_active' => 'inactive'])->assertNotFound();
    expect(\App\User::findOrFail($alheio->id)->status)->toBe('active');
});

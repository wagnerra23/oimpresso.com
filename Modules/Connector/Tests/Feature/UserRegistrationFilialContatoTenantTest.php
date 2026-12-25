<?php

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\Support\EstoqueFixture;
use Tests\Support\TokenPassport;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tier 0 (ADR 0093) — POST /connector/api/user-registration, filiais e contatos vindos do corpo.
 *
 * Contrato: só vale filial e contato da empresa do token. Id de outra empresa recusa o cadastro inteiro
 * ANTES de gravar. Token Passport real; tenants fictícios 98 × 99 (ADR 0358).
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    $this->seededSupportClientTenant();
    Permission::findOrCreate('access_all_locations', 'web');
    $this->filial = [98 => EstoqueFixture::locationId(98, '-REG'), 99 => EstoqueFixture::locationId(99, '-REG')];
    foreach (DB::table('business_locations')->whereIn('business_id', [98, 99])->pluck('id') as $id) {
        Permission::findOrCreate('location.'.$id, 'web');
    }
    $contato = fn (int $biz): int => (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Registro '.$biz, 'mobile' => '', 'contact_id' => 'REG'.uniqid(),
        'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->contato = [98 => $contato(98), 99 => $contato(99)];
    $this->papel = Role::create(['name' => 'Caixa'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web']);
    $this->email = 'registro-'.uniqid().'@example.com';
    $this->corpo = [
        'first_name' => 'Teste', 'email' => $this->email, 'user_type' => 'user', 'is_active' => 'active',
        'allow_login' => 0, 'role' => $this->papel->id,
    ];
    $this->token = TokenPassport::emitir($this->usuarioComPermissoes(['user.create']));
    $this->registrar = fn (array $extra) => TokenPassport::json($this, $this->token, 'POST', '/connector/api/user-registration', $extra + $this->corpo);
});

it('filial de outra empresa é recusada e nada fica gravado', function (Closure $extra) {
    $antes = DB::table('model_has_permissions')->count();

    $r = ($this->registrar)($extra($this->filial));

    expect(User::where('email', $this->email)->count())->toBe(0);
    expect(DB::table('model_has_permissions')->count())->toBe($antes);
    $r->assertStatus(422)->assertJsonValidationErrors('location_permissions');
})->with([
    'nome da permissão' => [fn (array $f) => ['location_permissions' => ['location.'.$f[99]]]],
    'junto com a própria' => [fn (array $f) => ['location_permissions' => ['location.'.$f[98], 'location.'.$f[99]]]],
    'só o id' => [fn (array $f) => ['location_permissions' => [$f[99]]]],
    'com todas as filiais ligado' => [fn (array $f) => ['access_all_locations' => 1, 'location_permissions' => [$f[99]]]],
    'permissão que não é de filial' => [fn () => ['location_permissions' => ['access_all_locations']]],
]);

it('contato de outra empresa é recusado e nada fica gravado', function () {
    $antes = DB::table('user_contact_access')->count();

    $r = ($this->registrar)(['selected_contacts' => 1, 'selected_contact_ids' => [$this->contato[98], $this->contato[99]]]);

    expect(User::where('email', $this->email)->count())->toBe(0);
    expect(DB::table('user_contact_access')->count())->toBe($antes);
    $r->assertStatus(422)->assertJsonValidationErrors('selected_contact_ids');
});

it('createUser do núcleo recusa filial e contato de outra empresa antes de criar o usuário', function () {
    $this->actingAs($this->usuarioComPermissoes([]));

    foreach ([
        ['location_permissions' => ['location.'.$this->filial[99]]],
        ['selected_contacts' => 1, 'selected_contact_ids' => [$this->contato[99]]],
    ] as $extra) {
        $recusou = false;
        try {
            app(App\Utils\Util::class)->createUser(new Illuminate\Http\Request($extra + $this->corpo));
        } catch (Illuminate\Database\Eloquent\ModelNotFoundException) {
            $recusou = true;
        }
        expect($recusou)->toBeTrue(array_key_first($extra));
        expect(User::where('email', $this->email)->count())->toBe(0);
    }
});

it('filial e contato da própria empresa são gravados (controle positivo)', function (bool $soId) {
    $filial = $this->filial[98];

    ($this->registrar)([
        'location_permissions' => [$soId ? $filial : 'location.'.$filial],
        'selected_contacts' => 1, 'selected_contact_ids' => [$this->contato[98]],
    ])->assertOk()->assertJsonPath('success', 1);

    $novo = User::where('email', $this->email)->firstOrFail();
    expect((int) $novo->business_id)->toBe(98);
    expect($novo->getDirectPermissions()->pluck('name')->all())->toBe(['location.'.$filial]);
    expect($novo->contactAccess()->pluck('contacts.id')->all())->toBe([$this->contato[98]]);
})->with(['nome da permissão' => [false], 'só o id' => [true]]);

it('sem a permissão de criar usuário a API responde 403 e nada fica gravado', function () {
    $semPermissao = TokenPassport::emitir($this->usuarioComPermissoes([]));

    TokenPassport::json($this, $semPermissao, 'POST', '/connector/api/user-registration', $this->corpo)->assertForbidden();

    expect(User::where('email', $this->email)->count())->toBe(0);
});

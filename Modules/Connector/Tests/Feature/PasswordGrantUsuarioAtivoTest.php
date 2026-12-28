<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\ClientRepository;

uses(Tests\TestCase::class);

/**
 * Auditoria do Connector, lote 4 (A8): o password grant exige o mesmo que o login web.
 *
 * Fonte do contrato: LoginController::authenticated (empresa ativa, usuário ativo,
 * allow_login). Client comum de password grant, como o do desktop — o client do app das
 * lojas tem teste próprio (AppOAuthClienteContratoTest).
 *
 * Tier 0: tenant fictício 98 (ADR 0358). Transação revertida por caso.
 */
const PGA_BIZ = 98;
const PGA_SENHA = 'senha-de-teste-pga';

function pgaUsuario(array $extra = []): User
{
    $id = DB::table('users')->insertGetId(array_merge([
        'first_name' => 'PGA teste', 'username' => 'pga_'.uniqid(), 'password' => Hash::make(PGA_SENHA),
        'business_id' => PGA_BIZ, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user',
        'created_at' => now(), 'updated_at' => now(),
    ], $extra));

    return User::findOrFail($id);
}

function pgaToken($teste, User $u, string $senha = PGA_SENHA)
{
    return $teste->postJson('/oauth/token', [
        'grant_type' => 'password',
        'client_id' => $teste->client->getKey(),
        'client_secret' => $teste->client->plainSecret,
        'username' => $u->username,
        'password' => $senha,
        'scope' => '',
    ]);
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Schema UltimatePOS + Passport exigem MySQL (ADR 0358).');
    }
    if (! file_exists(storage_path('oauth-private.key'))) {
        Artisan::call('passport:keys', ['--force' => true]);
    }
    DB::beginTransaction();
    expect(DB::table('business')->where('id', PGA_BIZ)->exists())->toBeTrue('tenant 98 ausente no seed');
    DB::table('business')->where('id', PGA_BIZ)->update(['is_active' => 1]);
    $this->client = app(ClientRepository::class)->createPasswordGrantClient('PGA teste', 'users', true);
});

afterEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        DB::rollBack();
    }
});

it('usuário ativo, com login permitido e empresa ativa, recebe token', function () {
    $r = pgaToken($this, pgaUsuario());

    $r->assertOk();
    expect($r->json('access_token'))->toBeString()->not->toBeEmpty();
});

it('usuário desligado não recebe token, com a mesma resposta de senha errada', function (array $extra) {
    $recusado = pgaToken($this, pgaUsuario($extra));
    $senhaErrada = pgaToken($this, pgaUsuario(), 'outra');

    expect($recusado->getStatusCode())->toBe(400);
    expect($recusado->json('error'))->toBe('invalid_grant');
    expect($recusado->json())->toBe($senhaErrada->json()); // não revela o motivo a quem chama
})->with([
    'status inactive' => [['status' => 'inactive']],
    'status terminated' => [['status' => 'terminated']],
    'allow_login = 0' => [['allow_login' => 0]],
]);

it('usuário de empresa inativa não recebe token', function () {
    $u = pgaUsuario();
    DB::table('business')->where('id', PGA_BIZ)->update(['is_active' => 0]);

    $r = pgaToken($this, $u);

    expect($r->getStatusCode())->toBe(400);
    expect($r->json('error'))->toBe('invalid_grant');
});

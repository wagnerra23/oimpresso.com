<?php
// @covers-us US-USER-005

declare(strict_types=1);

use App\Services\Acesso\MinhasEmpresas;
use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** Uma pessoa, dois logins: empresas de teste 98 e 99 (ADR 0358). */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('acesso_vinculos')) {
        $this->markTestSkipped('Requer o schema MySQL com acesso_vinculos.');
    }
    Cache::flush();
    config(['constants.administrator_usernames' => 'ninguem_empresas_test']);
    $this->seededTenant();
    $this->seededSupportClientTenant();
    DB::table('business')->whereIn('id', [98, 99])->update(['is_active' => 1]);
    $this->aqui = empPessoa(98);
    $this->la = empPessoa(99);
    foreach ([98, 99] as $e) {
        app(RegrasDaEmpresa::class)->salvar($e, ['varias_empresas' => true]);
    }
    $this->withoutVite();
});

function empPessoa(int $empresa, bool $dono = true): User
{
    $u = User::factory()->create(['business_id' => $empresa, 'username' => 'emp'.uniqid(), 'password' => bcrypt('Senha-'.$empresa), 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user']);
    if ($dono) {
        $u->assignRole(Role::firstOrCreate(['name' => 'Admin#'.$empresa, 'guard_name' => 'web'], ['business_id' => $empresa]));
    }

    return User::findOrFail($u->id);
}

function empEntrar($teste, User $u): void
{
    $teste->flushSession();
    $teste->actingAs($u);
    session(['user' => ['id' => $u->id, 'business_id' => $u->business_id, 'first_name' => 'X', 'language' => 'pt'], 'business.id' => $u->business_id]);
}

function empLigar($teste): void
{
    empEntrar($teste, $teste->aqui);
    $teste->postJson('/minhas-empresas', ['usuario' => $teste->la->username, 'senha' => 'Senha-99'])->assertOk()->assertJsonPath('outras.0.business_id', 99);
}

function empVenda(int $empresa, float $valor, float $pago, User $u): void
{
    $loja = (int) DB::table('business_locations')->where('business_id', $empresa)->value('id');
    $t = DB::table('transactions')->insertGetId(['business_id' => $empresa, 'location_id' => $loja ?: null, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'partial', 'transaction_date' => now(), 'final_total' => $valor, 'total_before_tax' => $valor, 'created_by' => $u->id]);
    DB::table('transaction_payments')->insert(['transaction_id' => $t, 'business_id' => $empresa, 'amount' => $pago, 'method' => 'cash', 'created_by' => $u->id]);
}

it('UC-P08 liga com a senha do outro login, troca a sessão inteira e volta', function () {
    empLigar($this);
    session(['algo_da_98' => 'sobra']);
    $antes = session()->getId();
    $this->post('/minhas-empresas/99/entrar')->assertRedirect('/home');
    $this->assertAuthenticatedAs($this->la);
    expect(session()->has('algo_da_98'))->toBeFalse()->and(session('user.business_id'))->not->toBe(98)->and(session()->getId())->not->toBe($antes);

    $nomes = collect(app(MinhasEmpresas::class)->outras($this->la))->pluck('business_id')->all();
    expect($nomes)->toBe([98]);
    $this->post('/minhas-empresas/98/entrar')->assertRedirect('/home');
    $this->assertAuthenticatedAs($this->aqui);
    $this->post('/minhas-empresas/1/entrar')->assertNotFound();
});

it('UC-P08 recusa senha errada, empresa que não liberou, a mesma empresa e login bloqueado', function () {
    empEntrar($this, $this->aqui);
    $ligar = fn (array $d) => $this->postJson('/minhas-empresas', $d + ['usuario' => $this->la->username, 'senha' => 'Senha-99']);
    $ligar(['senha' => 'errada'])->assertStatus(422);
    $ligar(['usuario' => 'nao-existe-'.uniqid()])->assertStatus(422)->assertJsonPath('errors.usuario.0', 'Usuário ou senha não conferem.');
    $ligar(['usuario' => empPessoa(98)->username, 'senha' => 'Senha-98'])->assertStatus(422);
    app(RegrasDaEmpresa::class)->salvar(99, ['varias_empresas' => false]);
    $ligar([])->assertStatus(422);
    app(RegrasDaEmpresa::class)->salvar(99, ['varias_empresas' => true]);
    $this->la->forceFill(['status' => 'inactive'])->save();
    $ligar([])->assertStatus(422);
    expect(DB::table('acesso_vinculos')->whereIn('user_id', [$this->aqui->id, $this->la->id])->count())->toBe(0);

    app(RegrasDaEmpresa::class)->salvar(98, ['varias_empresas' => false]);
    $this->getJson('/minhas-empresas')->assertNotFound();
    $ligar([])->assertNotFound();
});

it('UC-P08 a ligação cai quando a senha muda, a empresa desliga a regra ou o login é bloqueado; o suporte não troca', function () {
    empLigar($this);
    $this->withSession(['previous_user_id' => 1])->post('/minhas-empresas/99/entrar')->assertForbidden();
    $this->assertAuthenticatedAs($this->aqui);
    empEntrar($this, $this->aqui);

    app(RegrasDaEmpresa::class)->salvar(99, ['varias_empresas' => false]);
    $this->post('/minhas-empresas/99/entrar')->assertNotFound();
    app(RegrasDaEmpresa::class)->salvar(99, ['varias_empresas' => true]);
    $this->la->forceFill(['allow_login' => 0])->save();
    $this->post('/minhas-empresas/99/entrar')->assertForbidden();
    $this->assertAuthenticatedAs($this->aqui);
    $this->la->forceFill(['allow_login' => 1, 'password' => bcrypt('Outra-senha-1')])->save();
    $this->post('/minhas-empresas/99/entrar')->assertNotFound();

    // Terceiro que só sabe o número do vínculo não desliga nem entra.
    $outro = empPessoa(98);
    empEntrar($this, $outro);
    $this->deleteJson('/minhas-empresas/'.DB::table('acesso_vinculos')->where('user_id', $this->la->id)->value('id'))->assertNotFound();
});

it('UC-P08 desligar desfaz dos dois lados', function () {
    empLigar($this);
    $id = app(MinhasEmpresas::class)->outras($this->aqui)[0]['id'];
    $this->deleteJson("/minhas-empresas/{$id}")->assertOk()->assertJsonPath('outras', []);
    expect(DB::table('acesso_vinculos')->whereIn('user_id', [$this->aqui->id, $this->la->id])->count())->toBe(0);
});

it('UC-P09 soma o mês das empresas que cada login vê, e diz por que a outra ficou de fora', function () {
    foreach ([98, 99] as $e) {
        DB::table('transactions')->where('business_id', $e)->where('type', 'sell')->update(['transaction_date' => now()->subMonths(3)]);
    }
    empVenda(98, 100, 40, $this->aqui);
    empVenda(99, 50, 50, $this->la);
    empLigar($this);
    $s = $this->getJson('/minhas-empresas')->assertOk()->json('somado');
    expect((float) $s['vendido'])->toBe(150.0)->and((float) $s['a_receber'])->toBe(60.0)->and($s['linhas'])->toHaveCount(2);

    // Login de lá sem o painel: sem número e fora da soma.
    $this->la->syncRoles([]);
    $s = $this->getJson('/minhas-empresas')->json('somado');
    expect((float) $s['vendido'])->toBe(100.0)->and($s['linhas'][1]['vendido'])->toBeNull()->and($s['linhas'][1]['motivo'])->toContain('não vê o painel');
    $this->la->givePermissionTo(Permission::findOrCreate('dashboard.data', 'web'));
    app(RegrasDaEmpresa::class)->salvar(99, ['segundo_fator' => 'todos']);
    $s = $this->getJson('/minhas-empresas')->json('somado');
    expect((float) $s['vendido'])->toBe(100.0)->and($s['linhas'][1]['motivo'])->toContain('segundo fator');
});

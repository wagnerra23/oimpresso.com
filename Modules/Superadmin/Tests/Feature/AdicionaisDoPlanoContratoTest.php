<?php
// @covers-us US-SUPER-003

declare(strict_types=1);

use App\Services\Acesso\AdicionaisDoPlano;
use App\Support\Plataforma\PlanoDaJana;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;

/** Jana Pro como adicional: a empresa pede, a plataforma liga. Empresas de teste 98 e 99 (ADR 0358). Nada é cobrado. */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('plano_adicionais') || ! Schema::hasTable('subscriptions')) {
        $this->markTestSkipped('Schema MySQL com plano_adicionais ausente — rode com DB_CONNECTION=mysql.');
    }
    $this->seededTenant();
    $this->withoutVite();
    $this->withoutMiddleware([\App\Http\Middleware\CheckUserLogin::class]);
    $pessoa = function (int $biz, bool $admin): User {
        $u = User::factory()->create(['business_id' => $biz, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user', 'username' => 'adi'.uniqid()]);
        $admin && $u->assignRole(Role::firstOrCreate(['name' => 'Admin#'.$biz, 'guard_name' => 'web'], ['business_id' => $biz]));

        return User::findOrFail($u->id);
    };
    [$this->admin, $this->equipe, $this->plataforma] = [$pessoa(98, true), $pessoa(98, false), $pessoa(98, false)];
    config(['constants.administrator_usernames' => $this->plataforma->username]);
    $this->entrar = function (User $u): void {
        $this->actingAs(User::findOrFail($u->id));
        session(['user.business_id' => (int) $u->business_id, 'user.id' => $u->id, 'user' => ['id' => $u->id, 'business_id' => (int) $u->business_id], 'business.id' => (int) $u->business_id, 'business' => ['id' => (int) $u->business_id, 'name' => 'Empresa de teste']]);
    };
    // Licença em vigor, sem a Jana Pro no pacote.
    foreach ([98, 99] as $biz) {
        DB::table('subscriptions')->where('business_id', $biz)->delete();
    }
    $pacote = DB::table('packages')->value('id') ?? DB::table('packages')->insertGetId(['name' => 'Teste', 'description' => 'x', 'location_count' => 0, 'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0, 'interval' => 'months', 'interval_count' => 1, 'trial_days' => 0, 'price' => 0, 'created_by' => $this->admin->id, 'sort_order' => 1, 'is_active' => 1]);
    DB::table('subscriptions')->insert(['business_id' => 98, 'package_id' => $pacote, 'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addMonth()->toDateString(), 'package_price' => 0,
        'package_details' => json_encode(['name' => 'Teste', 'jana_module' => 1]), 'created_id' => $this->admin->id, 'status' => 'approved', 'paid_via' => 'offline', 'created_at' => now(), 'updated_at' => now()]);
    $this->pro = fn (int $biz = 98): bool => app(PlanoDaJana::class)->ehPro($biz);
    $this->pedido = fn () => DB::table('plano_adicionais')->where('business_id', 98)->orderByDesc('id')->first();
});

it('UC-PRO-08 pedir registra um pedido só, sem ligar nada; ligar é da plataforma', function () {
    ($this->entrar)($this->admin);
    $this->post('/ia/pro/pedido')->assertRedirect();
    $this->post('/ia/pro/pedido')->assertRedirect();
    expect(DB::table('plano_adicionais')->where('business_id', 98)->count())->toBe(1)->and(($this->pro)())->toBeFalse();
    $this->get('/ia/pro')->assertInertia(fn (AssertableInertia $p) => $p->where('plan', 'free')->where('pedido.situacao', 'pedido')->where('pode_pedir', true));
    $id = ($this->pedido)()->id;
    $this->post('/superadmin/adicionais/'.$id, ['acao' => 'ligar'])->assertForbidden();
    expect(($this->pro)())->toBeFalse();

    ($this->entrar)($this->plataforma);
    $this->post('/superadmin/adicionais/'.$id, ['acao' => 'ligar'])->assertSessionHasNoErrors();
    expect(($this->pro)())->toBeTrue()->and(($this->pro)(99))->toBeFalse();
    // Segundo clique não muda nada.
    $this->post('/superadmin/adicionais/'.$id, ['acao' => 'ligar'])->assertSessionHasErrors('acao');

    ($this->entrar)($this->admin);
    $this->get('/ia/pro')->assertInertia(fn (AssertableInertia $p) => $p->where('plan', 'pro'));
    // Já ligado: pedir de novo não cria pedido.
    $this->post('/ia/pro/pedido');
    expect(DB::table('plano_adicionais')->where('business_id', 98)->count())->toBe(1)
        ->and(DB::table('activity_log')->where('business_id', 98)->whereIn('description', ['adicional_pedido', 'adicional_ativo'])->count())->toBe(2);
});

it('UC-PRO-08 quem não administra a empresa não pede nem desiste', function () {
    ($this->entrar)($this->equipe);
    $this->post('/ia/pro/pedido')->assertForbidden();
    $this->delete('/ia/pro/pedido')->assertForbidden();
    expect(DB::table('plano_adicionais')->where('business_id', 98)->exists())->toBeFalse();
});

it('UC-SAASS-24 recusar e desligar pedem motivo, e a empresa lê; o que ela desistiu não liga', function () {
    $adicionais = app(AdicionaisDoPlano::class);
    $adicionais->pedir(98, 'jana_pro', (int) $this->admin->id);
    $adicionais->desistir(98, 'jana_pro');
    $desistido = ($this->pedido)()->id;
    $adicionais->pedir(98, 'jana_pro', (int) $this->admin->id);
    $aberto = ($this->pedido)()->id;

    ($this->entrar)($this->plataforma);
    $this->post('/superadmin/adicionais/'.$desistido, ['acao' => 'ligar'])->assertSessionHasErrors('acao');
    $this->post('/superadmin/adicionais/'.$aberto, ['acao' => 'recusar'])->assertSessionHasErrors('motivo');
    $this->post('/superadmin/adicionais/'.$aberto, ['acao' => 'recusar', 'motivo' => 'Pagamento não localizado.'])->assertSessionHasNoErrors();
    expect(($this->pro)())->toBeFalse()->and($adicionais->situacao(98, 'jana_pro'))->toMatchArray(['situacao' => 'recusado', 'motivo' => 'Pagamento não localizado.']);

    $adicionais->pedir(98, 'jana_pro', (int) $this->admin->id);
    $id = ($this->pedido)()->id;
    $this->post('/superadmin/adicionais/'.$id, ['acao' => 'ligar']);
    expect(collect($adicionais->daPlataforma())->firstWhere('id', (int) $id)['situacao'])->toBe('ativo');
    $this->post('/superadmin/adicionais/'.$id, ['acao' => 'desligar', 'motivo' => 'A pedido da empresa.'])->assertSessionHasNoErrors();
    expect(($this->pro)())->toBeFalse();
});

it('UC-PRO-04 sem licença em vigor, o adicional ligado não vale', function () {
    $adicionais = app(AdicionaisDoPlano::class);
    $adicionais->pedir(98, 'jana_pro', (int) $this->admin->id);
    $adicionais->decidir((int) ($this->pedido)()->id, 'ligar', (int) $this->plataforma->id, null);
    expect(($this->pro)())->toBeTrue();
    DB::table('subscriptions')->where('business_id', 98)->update(['end_date' => now()->subDay()->toDateString()]);
    expect(($this->pro)())->toBeFalse();
});

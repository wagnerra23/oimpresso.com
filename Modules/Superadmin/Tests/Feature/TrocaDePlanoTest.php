<?php
// @covers-us US-SUPER-003

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;
use Modules\Superadmin\Services\SubscriptionLifecycleService;
use Modules\Superadmin\Services\TrocaDePlano;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Troca de plano no meio do período, na empresa de teste 98 (ADR 0358). */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('subscriptions') || ! Schema::hasTable('packages')) {
        $this->markTestSkipped('Requer o schema MySQL do Superadmin.');
    }
    config(['constants.administrator_usernames' => 'ninguem_troca_test']);
    $this->travelTo(now()->setDate(2027, 3, 11)->setTime(10, 0));
    $this->seededTenant();
    if (! DB::table('system')->where('key', 'app_currency_id')->exists()) {
        DB::table('system')->insert(['key' => 'app_currency_id', 'value' => (string) DB::table('currencies')->min('id')]);
    }
    DB::table('subscriptions')->where('business_id', 98)->delete();
    $this->quem = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user']);
});

function trPacote(float $preco, array $mais = []): Package
{
    $id = DB::table('packages')->insertGetId($mais + ['name' => 'Plano '.uniqid(), 'description' => 'teste', 'location_count' => 0, 'user_count' => 0, 'product_count' => 0,
        'invoice_count' => 0, 'interval' => 'days', 'interval_count' => 30, 'trial_days' => 0, 'price' => $preco, 'created_by' => 1, 'sort_order' => 9, 'is_active' => 1,
        'is_private' => 0, 'custom_permissions' => json_encode([]), 'created_at' => now(), 'updated_at' => now()]);

    return Package::findOrFail($id);
}

/** Vigente por 30 dias, de 01 a 30/03/2027: em 11/03 sobram 20. */
function trVigente(Package $p, array $detalhes = [], ?string $via = 'offline'): Subscription
{
    return Subscription::create(['business_id' => 98, 'package_id' => $p->id, 'start_date' => '2027-03-01', 'end_date' => '2027-03-30', 'status' => 'approved', 'paid_via' => $via,
        'package_price' => $p->price, 'package_details' => $detalhes + ['name' => $p->name], 'created_id' => 1]);
}

it('UC-SAMA-09 a sobra do plano atual abate no novo, e o novo só começa na confirmação', function () {
    $antigo = trVigente(trPacote(90));
    $novo = trPacote(150);
    $servico = app(TrocaDePlano::class);
    expect($servico->simular(98, $novo))->toMatchArray(['dias' => 20, 'credito' => 60.0, 'pagar' => 90.0, 'dias_a_mais' => 0]);

    $servico->pedir(98, $novo, $this->quem->id);
    $pedido = $servico->pedir(98, $novo, $this->quem->id);
    expect(Subscription::where('business_id', 98)->waiting()->count())->toBe(1)
        ->and(Subscription::active_subscription(98)->id)->toBe($antigo->id);

    // A confirmação dois dias depois: período inteiro a partir dela, mesmo que passem outra data.
    $this->travel(2)->days();
    expect(app(SubscriptionLifecycleService::class)->approve($pedido, now()->addYear(), now()->addYears(2)))->toBeTrue();
    $vale = Subscription::active_subscription(98);
    expect($vale->id)->toBe($pedido->id)
        ->and($vale->start_date->toDateString())->toBe('2027-03-13')
        ->and($vale->end_date->toDateString())->toBe('2027-04-12')
        ->and($antigo->fresh()->end_date->toDateString())->toBe('2027-03-12')
        ->and($antigo->fresh()->status)->toBe('expired');
});

it('UC-SAMA-09 sobra maior que o preço vira dias, e teste grátis não vale dinheiro', function () {
    trVigente(trPacote(300));
    $menor = trPacote(30);
    // Sobram 200; o novo custa 30 por 30 dias, 1 por dia: 170 dias a mais.
    expect(app(TrocaDePlano::class)->simular(98, $menor))->toMatchArray(['credito' => 200.0, 'pagar' => 0.0, 'dias_a_mais' => 170]);
    $p = app(TrocaDePlano::class)->pedir(98, $menor, $this->quem->id);
    app(SubscriptionLifecycleService::class)->approve($p);
    expect($p->fresh()->end_date->toDateString())->toBe('2027-09-27');

    DB::table('subscriptions')->where('business_id', 98)->delete();
    trVigente(trPacote(300), [], null);
    expect(app(TrocaDePlano::class)->simular(98, $menor))->toMatchArray(['credito' => 0.0, 'pagar' => 30.0, 'dias_a_mais' => 0]);
});

it('UC-SAMA-10 baixar de plano mostra o limite que já passou e o módulo que sai, só a quem pode', function () {
    User::factory()->count(3)->create(['business_id' => 98, 'status' => 'active', 'user_type' => 'user']);
    trVigente(trPacote(90), ['repair_module' => 1, 'crm_module' => 1]);
    $menor = trPacote(50, ['user_count' => 1, 'custom_permissions' => json_encode(['crm_module' => 1])]);
    $conta = app(TrocaDePlano::class)->simular(98, $menor, ['repair_module' => 'Oficina', 'crm_module' => 'CRM']);
    expect($conta['perde'])->toBe(['Oficina'])->and($conta['acima'][0])->toContain('Usuários: você usa')->toContain('permite 1');

    $this->withSession(['user.business_id' => 98, 'user.id' => $this->quem->id])->actingAs($this->quem);
    $this->getJson("/subscription/{$menor->id}/troca")->assertForbidden();
    $this->postJson("/subscription/{$menor->id}/troca")->assertForbidden();
    $this->quem->givePermissionTo(Permission::findOrCreate('superadmin.access_package_subscriptions', 'web'));
    // Desligada para a empresa, a troca não existe.
    $this->getJson("/subscription/{$menor->id}/troca")->assertNotFound();
    $this->postJson("/subscription/{$menor->id}/troca")->assertNotFound();
    app(\App\Services\Acesso\RegrasDaEmpresa::class)->salvar(98, ['troca_de_plano' => true]);
    $this->getJson("/subscription/{$menor->id}/troca")->assertOk()->assertJsonPath('dias', 20)->assertJsonPath('dias_a_mais', 6);
    $this->postJson("/subscription/{$menor->id}/troca")->assertOk();
    expect(Subscription::where('business_id', 98)->waiting()->count())->toBe(1);

    // Grátis, o mesmo plano e renovação já paga não trocam; pacote privado não existe para a empresa.
    $this->getJson('/subscription/'.trPacote(0)->id.'/troca')->assertStatus(422);
    $this->getJson('/subscription/'.trPacote(50, ['is_private' => 1])->id.'/troca')->assertNotFound();
    Subscription::create(['business_id' => 98, 'package_id' => $menor->id, 'start_date' => '2027-03-31', 'end_date' => '2027-04-30', 'status' => 'approved', 'paid_via' => 'offline', 'package_price' => 1, 'package_details' => [], 'created_id' => 1]);
    $this->getJson("/subscription/{$menor->id}/troca")->assertStatus(422);
});

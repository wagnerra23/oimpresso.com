<?php
// @covers-uc UC-SIDX-44 — resources/js/Pages/Sells/Index.casos.md

declare(strict_types=1);

use App\Services\Sells\SellsCockpitAggregator;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * Os cartões do dia em Vendas: o número e a comparação com ontem saem da mesma conta, no recorte da lista.
 * Empresa de teste 98 x 99 (ADR 0358). Tudo numa data sem outras vendas, para o total ser exato.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('transactions', 'source') || ! Schema::hasTable('acesso_alcances')) {
        $this->markTestSkipped('Schema MySQL ausente: rode com DB_CONNECTION=mysql.');
    }
    $this->seededTenant();
    $this->seededSupportClientTenant();
    $this->travelTo('2031-06-10 15:00:00');
    $this->pessoa = function (array $permissoes): User {
        $u = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user', 'email' => 'dia'.uniqid().'@exemplo.test', 'username' => 'dia'.uniqid(), 'password' => Hash::make('Senha-atual-1')]);
        foreach ([...$permissoes, 'access_all_locations'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $u->assignRole(Role::create(['name' => 'Dia'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions([...$permissoes, 'access_all_locations']));

        return User::findOrFail($u->id);
    };
    $this->venda = fn (User $quem, float $valor, string $dia, string $situacao = 'paid', ?string $origem = null, array $mais = []) => DB::table('transactions')->insert($mais + [
        'business_id' => 98, 'location_id' => DB::table('business_locations')->where('business_id', 98)->value('id'), 'type' => 'sell', 'status' => 'final', 'payment_status' => $situacao, 'source' => $origem,
        'contact_id' => DB::table('contacts')->where('business_id', 98)->value('id'), 'invoice_no' => 'D'.uniqid(), 'transaction_date' => $dia.' 10:00:00', 'final_total' => $valor, 'total_before_tax' => $valor,
        'is_direct_sale' => 1, 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->ler = function (User $quem): array {
        app()->forgetScopedInstances();
        $this->actingAs($quem);
        session(['user.business_id' => 98, 'user.id' => $quem->id, 'business.id' => 98]);

        return app(SellsCockpitAggregator::class)->buildCoworkAggregates(98);
    };
});

it('UC-SIDX-44 · o dia vem inteiro do servidor: total, quantidade, pagas e origem, com a comparação sobre o mesmo total', function () {
    $ana = ($this->pessoa)(['direct_sell.view']);
    ($this->venda)($ana, 300, '2031-06-10');
    ($this->venda)($ana, 50, '2031-06-10', 'due', 'oficina');
    ($this->venda)($ana, 10, '2031-06-10', 'partial', 'online');
    ($this->venda)($ana, 200, '2031-06-09');
    // Fora do dia: orçamento, bonificação e a venda de outra empresa.
    ($this->venda)($ana, 7000, '2031-06-10', 'due', null, ['status' => 'draft']);
    ($this->venda)($ana, 7000, '2031-06-10', 'due', null, ['sub_type' => 'bonificacao']);
    ($this->venda)($ana, 7000, '2031-06-10', 'due', null, ['business_id' => 99]);

    $r = ($this->ler)($ana);
    expect($r['faturadoHojeTotal'])->toBe(360.0)
        ->and($r['hoje'])->toBe(['vendas' => 3, 'pagas' => 1, 'pagasTotal' => 300.0, 'porOrigem' => ['balcao' => 300.0, 'oficina' => 50.0, 'online' => 10.0]])
        ->and($r['deltaRevenueVsYesterday'])->toBe(80);
});

it('UC-SIDX-44 · os cartões contam as mesmas vendas que a lista da pessoa', function () {
    $dona = ($this->pessoa)(['direct_sell.view']);
    $rita = ($this->pessoa)(['view_own_sell_only']);
    ($this->venda)($dona, 900, '2031-06-10');
    ($this->venda)($dona, 900, '2031-06-09');
    ($this->venda)($rita, 100, '2031-06-10');
    ($this->venda)($rita, 50, '2031-06-09');

    foreach ([[$dona, 1000.0, 2], [$rita, 100.0, 1]] as [$quem, $total, $quantas]) {
        $r = ($this->ler)($quem);
        $lista = $this->getJson('/sells-list-json?date_from=2031-06-10&date_to=2031-06-10')->assertOk()->json('totals');
        expect([$r['faturadoHojeTotal'], $r['hoje']['vendas']])->toBe([$total, $quantas])
            ->and([(float) $lista['sum_final_total'], $lista['count']])->toBe([$total, $quantas]);
    }
    expect(($this->ler)($rita)['deltaRevenueVsYesterday'])->toBe(100)
        ->and(($this->ler)($rita)['sparkline'][28])->toBe(50.0);
});

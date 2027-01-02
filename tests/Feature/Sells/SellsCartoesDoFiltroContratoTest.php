<?php
// @covers-uc UC-SIDX-45, UC-SIDX-46 — resources/js/Pages/Sells/Index.casos.md

declare(strict_types=1);

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * "A receber" e "Notas fiscais" em Vendas: contam o filtro inteiro, com a página que for.
 * Empresa de teste 98 x 99 (ADR 0358). Tudo numa data sem outras vendas, para o total ser exato.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasColumn('transactions', 'source') || ! Schema::hasTable('nfe_emissoes')) {
        $this->markTestSkipped('Schema MySQL ausente: rode com DB_CONNECTION=mysql.');
    }
    $this->seededTenant();
    $this->seededSupportClientTenant();
    $this->travelTo('2031-06-10 15:00:00');
    $this->pessoa = function (array $permissoes): User {
        $u = User::factory()->create(['business_id' => 98, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user', 'email' => 'filtro'.uniqid().'@exemplo.test', 'username' => 'filtro'.uniqid(), 'password' => Hash::make('Senha-atual-1')]);
        foreach ([...$permissoes, 'access_all_locations'] as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $u->assignRole(Role::create(['name' => 'Filtro'.uniqid().'#98', 'business_id' => 98, 'guard_name' => 'web'])->syncPermissions([...$permissoes, 'access_all_locations']));

        return User::findOrFail($u->id);
    };
    $this->venda = fn (User $quem, float $valor, string $dia, string $situacao = 'paid', ?string $origem = null, array $mais = []) => DB::table('transactions')->insertGetId($mais + [
        'business_id' => 98, 'location_id' => DB::table('business_locations')->where('business_id', 98)->value('id'), 'type' => 'sell', 'status' => 'final', 'payment_status' => $situacao, 'source' => $origem,
        'contact_id' => DB::table('contacts')->where('business_id', 98)->value('id'), 'invoice_no' => 'D'.uniqid(), 'transaction_date' => $dia.' 10:00:00', 'final_total' => $valor, 'total_before_tax' => $valor,
        'is_direct_sale' => 1, 'created_by' => $quem->id, 'created_at' => now(), 'updated_at' => now()]);
    // A resposta da lista, cinco vendas por página, o mínimo dela: nada do que o cartão diz pode sair das linhas.
    $this->ler = function (User $quem, string $mais = ''): array {
        app()->forgetScopedInstances();
        $this->actingAs($quem);
        session(['user.business_id' => 98, 'user.id' => $quem->id, 'business.id' => 98]);
        $r = $this->getJson('/sells-list-json?per_page=5&date_from=2031-01-01&date_to=2031-12-31'.$mais)->assertOk();
        expect(count($r->json('data')))->toBeLessThanOrEqual(5);

        return $r->json('totals');
    };
    $this->nota = fn (int $venda, string $situacao, int $empresa = 98, array $mais = []) => DB::table('nfe_emissoes')->insert($mais + [
        'business_id' => $empresa, 'transaction_id' => $venda, 'modelo' => '55', 'serie' => 1, 'numero' => 900000 + $venda, 'valor_total' => 10, 'status' => $situacao, 'created_at' => now(), 'updated_at' => now()]);
});

it('UC-SIDX-45 · prazos e faixas de atraso contam todas as vendas em aberto do filtro, com a página que for', function () {
    $ana = ($this->pessoa)(['direct_sell.view']);
    $dias = fn (int $n) => ['pay_term_number' => $n, 'pay_term_type' => 'days'];
    ($this->venda)($ana, 100, '2031-06-10', 'due');                                // sem prazo: em dia, fora das faixas
    ($this->venda)($ana, 200, '2031-06-10', 'due', null, $dias(8));                // em dia
    ($this->venda)($ana, 30, '2031-06-10', 'partial', null, $dias(7));             // atrasando
    ($this->venda)($ana, 40, '2031-06-03', 'due', null, $dias(7));                 // vence hoje: atrasando
    ($this->venda)($ana, 5, '2031-05-10', 'due', null, $dias(1));                  // 30 dias de atraso
    ($this->venda)($ana, 6, '2031-05-09', 'due', null, $dias(1));                  // 31
    ($this->venda)($ana, 7, '2031-03-10', 'due', null, ['pay_term_number' => 1, 'pay_term_type' => 'months']); // 61
    ($this->venda)($ana, 9000, '2031-05-01', 'paid', null, $dias(1));
    ($this->venda)($ana, 9000, '2031-05-01', 'due', null, $dias(1) + ['sub_type' => 'bonificacao']);
    ($this->venda)($ana, 9000, '2031-05-01', 'due', null, $dias(1) + ['business_id' => 99]);

    $um = ($this->ler)($ana);
    expect($um['cartoes']['prazos'])->toBe(['em_dia' => 2, 'atrasando' => 2, 'estourado' => 3])
        ->and(array_map('floatval', $um['cartoes']['por_atraso']))->toBe(['ate_30' => 275.0, 'ate_60' => 6.0, 'mais_de_60' => 7.0])
        ->and(($this->ler)($ana, '&page=2')['cartoes'])->toBe($um['cartoes'])
        ->and(($this->ler)($ana, '&payment_status=paid')['cartoes']['prazos'])->toBe(['em_dia' => 0, 'atrasando' => 0, 'estourado' => 0]);
});

it('UC-SIDX-45 · cada faixa diz o mesmo que a linha da lista', function () {
    $ana = ($this->pessoa)(['direct_sell.view']);
    foreach ([[31, 'months'], [1, 'months'], [0, 'days'], [3, 'days'], [70, 'days'], [null, null], [5, null]] as [$n, $tipo]) {
        foreach (['2031-01-31', '2031-05-10', '2031-06-10'] as $dia) {
            ($this->venda)($ana, 10, $dia, 'due', null, ['pay_term_number' => $n, 'pay_term_type' => $tipo]);
        }
    }
    $prazos = ($this->ler)($ana)['cartoes']['prazos'];
    $linhas = collect($this->getJson('/sells-list-json?per_page=100&date_from=2031-01-01&date_to=2031-12-31')->assertOk()->json('data'))->countBy('sla_kind');
    expect($prazos)->toBe(['em_dia' => $linhas['fresh'], 'atrasando' => $linhas['warning'], 'estourado' => $linhas['overdue']])
        ->and(array_sum($prazos))->toBe(21);
});

it('UC-SIDX-45 · às 22h de Brasília quem vence hoje ainda não estourou', function () {
    $ana = ($this->pessoa)(['direct_sell.view']);
    ($this->venda)($ana, 10, '2031-06-03', 'due', null, ['pay_term_number' => 7, 'pay_term_type' => 'days']);
    $this->travelTo('2031-06-10 22:00:00');
    expect(($this->ler)($ana)['cartoes']['prazos'])->toBe(['em_dia' => 0, 'atrasando' => 1, 'estourado' => 0]);
});

it('UC-SIDX-45 · as notas contam o filtro inteiro, só da empresa e das vendas que a pessoa vê', function () {
    $dona = ($this->pessoa)(['direct_sell.view']);
    $rita = ($this->pessoa)(['view_own_sell_only']);
    foreach (['autorizada', 'autorizada', 'pendente', 'rejeitada', 'denegada', 'cancelada'] as $s) {
        ($this->nota)(($this->venda)($dona, 10, '2031-06-10'), $s);
    }
    ($this->nota)(($this->venda)($rita, 10, '2031-06-10', 'due'), 'autorizada');
    ($this->nota)(($this->venda)($dona, 10, '2031-06-10'), 'autorizada', 98, ['deleted_at' => now()]);
    ($this->nota)(($this->venda)($dona, 10, '2031-06-10', 'paid', null, ['business_id' => 99]), 'autorizada', 99);
    ($this->nota)(($this->venda)($dona, 10, '2030-06-10'), 'autorizada');

    expect(($this->ler)($dona)['cartoes']['notas'])->toBe(['autorizadas' => 3, 'processando' => 1, 'rejeitadas' => 2])
        ->and(($this->ler)($rita)['cartoes'])->toMatchArray(['prazos' => ['em_dia' => 1, 'atrasando' => 0, 'estourado' => 0], 'notas' => ['autorizadas' => 1, 'processando' => 0, 'rejeitadas' => 0]]);
});

it('UC-SIDX-45 · rascunhos não trazem prazo nem nota', function () {
    $ana = ($this->pessoa)(['direct_sell.view', 'draft.view_all']);
    ($this->venda)($ana, 10, '2031-06-10', 'due', null, ['status' => 'draft']);
    expect(($this->ler)($ana, '&status=draft'))->not->toHaveKey('cartoes');
});

it('UC-SIDX-46 · o número da aba é o de vendas que ela traz, em qualquer aba e página', function () {
    $dona = ($this->pessoa)(['direct_sell.view']);
    $rita = ($this->pessoa)(['view_own_sell_only']);
    foreach ([['paid', 'autorizada'], ['paid', 'autorizada'], ['paid', 'cancelada'], ['paid', null], ['due', 'autorizada'], ['due', null], ['due', null], ['due', 'rejeitada'], ['partial', null], ['partial', 'autorizada']] as [$pago, $nota]) {
        $id = ($this->venda)($dona, 10, '2031-06-10', $pago);
        $nota && ($this->nota)($id, $nota);
    }
    ($this->venda)($rita, 10, '2031-06-10', 'due');
    ($this->venda)($dona, 10, '2031-06-10', 'due', null, ['sub_type' => 'bonificacao']); // não cobra: em Todas, e não em Pendente
    ($this->nota)(($this->venda)($dona, 10, '2031-06-10', 'due', null, ['business_id' => 99]), 'autorizada', 99);
    ($this->nota)(($this->venda)($dona, 10, '2030-06-10', 'due'), 'cancelada');

    $esperado = ['todas' => 12, 'paga' => 4, 'pendente' => 7, 'faturada' => 4, 'cancelada' => 1];
    foreach (['todas' => '', 'paga' => '&payment_status=paid', 'pendente' => '&payment_status=open', 'faturada' => '&fiscal_status=autorizada', 'cancelada' => '&fiscal_status=cancelada'] as $aba => $filtro) {
        $t = ($this->ler)($dona, $filtro);
        expect($t['cartoes']['abas'])->toBe($esperado)->and($t['count'])->toBe($esperado[$aba]);
    }
    expect(($this->ler)($dona, '&page=2')['cartoes']['abas'])->toBe($esperado)
        ->and(($this->ler)($rita)['cartoes']['abas'])->toBe(['todas' => 1, 'paga' => 0, 'pendente' => 1, 'faturada' => 0, 'cancelada' => 0]);
});

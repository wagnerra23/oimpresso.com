<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Passport;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;
use Tests\Support\TokenPassport;

/**
 * Venda dividida entre vendedoras e venda feita em outra loja (chave `venda_dividida`).
 *
 * CONTA À MÃO (Ana é da loja A, com 5%; Bia é da B, com 10%):
 *   venda 1, na A, 100,00 da Ana · venda 2, na A, 200,00 dividida Ana 70% / Bia 30% · venda 3, na B, 50,00 da Ana
 *   Ana: 100 + 140 + 50 = 290,00 → 14,50      Bia: 60,00 → 6,00      soma 350,00 = as três vendas
 *   Sem a divisão: Ana 350,00 → 17,50 · Bia 0. Ana em outra loja: 50,00. Bia em outra loja: 60,00.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->a = EstoqueFixture::locationId($this->biz, '-DIV-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-DIV-B-'.uniqid());
    $this->ana = Lojas::daLoja($this->usuarioComPermissoes(['sell.create'], $this->empresa), [$this->a]);
    $this->bia = Lojas::daLoja($this->usuarioComPermissoes(['sell.create'], $this->empresa), [$this->b]);
    $this->ana->forceFill(['cmmsn_percent' => 5, 'first_name' => 'Ana'])->save();
    $this->bia->forceFill(['cmmsn_percent' => 10, 'first_name' => 'Bia'])->save();
    $permissoes = ['commission_agent.manage', 'commission_agent.view', 'essentials.access_sales_target', 'essentials.create_payroll', 'essentials.view_all_payroll', 'sales_representative.view'];
    $this->gerenteA = Lojas::daLoja($this->usuarioComPermissoes($permissoes, $this->empresa), [$this->a]);
    $this->gerenteB = Lojas::daLoja($this->usuarioComPermissoes($permissoes, $this->empresa), [$this->b]);
    $peca = EstoqueFixture::singleProduct($this->biz);
    $this->vender = function (int $loja, float $valor, int $quem) use ($peca): int {
        $id = EstoqueFixture::saleWithLine($peca, 0, $loja, 1, $valor)['transaction_id'];
        DB::table('transactions')->where('id', $id)->update(['commission_agent' => $quem, 'invoice_no' => 'DIV-'.uniqid(), 'transaction_date' => now()->startOfMonth()->addHours(10)]);

        return $id;
    };
    $this->v1 = ($this->vender)($this->a, 100, (int) $this->ana->id);
    $this->v2 = ($this->vender)($this->a, 200, (int) $this->ana->id);
    $this->v3 = ($this->vender)($this->b, 50, (int) $this->ana->id);
    app(RegrasDaLoja::class)->definir($this->biz, 'venda_dividida', true);
    $this->dividir = fn (int $venda, array $partes) => $this->postJson("/loja/vendas-divididas/{$venda}", ['partes' => array_map(fn ($id, $pct) => ['id' => $id, 'pct' => $pct], array_keys($partes), $partes)]);
    $this->meio = [(int) $this->ana->id => 70, (int) $this->bia->id => 30];
    /** [base, comissão] do relatório de vendedora. */
    $this->comissao = function ($gerente, $quem): array {
        Lojas::entrar($this, $gerente);
        $r = $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->get('/reports/sales-representative-total-commission?'.http_build_query(['commission_agent' => $quem->id,
            'start_date' => now()->startOfMonth()->toDateString(), 'end_date' => now()->endOfMonth()->toDateString()]))->assertOk()->json();

        return [round((float) $r['total_sales_with_commission'], 2), round((float) $r['total_commission'], 2)];
    };
});

it('UC-VLOJ-425 · a venda dividida paga a cada uma a sua parte, no relatório, no app e nas metas', function () {
    Lojas::entrar($this, $this->gerenteA);
    ($this->dividir)($this->v2, $this->meio)->assertOk();
    expect(($this->comissao)($this->gerenteA, $this->ana))->toBe([290.0, 14.5])->and(($this->comissao)($this->gerenteA, $this->bia))->toBe([60.0, 6.0]);

    TokenPassport::chaves();
    Passport::actingAs($this->usuarioComPermissoes(['commission_agent.view', 'sales_representative.view', 'access_all_locations'], $this->empresa), [], 'api');
    $app = collect($this->getJson('/api/app/relatorios?aba=comissoes')->assertOk()->json('comissoes.vendedores'))->keyBy('id');
    expect([(float) $app[$this->ana->id]['vendido'], (float) $app[$this->bia->id]['vendido']])->toBe([290.0, 60.0]);

    app(RegrasDaLoja::class)->definir($this->biz, 'metas_da_loja', true);
    Lojas::entrar($this, $this->gerenteA);
    $metas = [];
    $this->get('/loja/metas')->assertInertia(function ($p) use (&$metas) {
        $metas = $p->toArray()['props']['painel'];
    });
    $por = array_column($metas['vendedoras'], null, 'id');
    expect([(float) $por[$this->ana->id]['vendido'], (float) $por[$this->bia->id]['vendido']])->toBe([240.0, 60.0]) // só a loja A
        ->and([(float) $por[$this->ana->id]['vendas'], (float) $por[$this->bia->id]['vendas']])->toBe([1.7, 0.3])
        ->and([(float) $metas['total']['vendido'], (int) $metas['total']['vendas']])->toBe([300.0, 2]); // a soma das partes é a venda

    // Desligada, volta a ser tudo da vendedora da venda.
    app(RegrasDaLoja::class)->definir($this->biz, 'venda_dividida', false);
    expect(($this->comissao)($this->gerenteA, $this->ana))->toBe([300.0, 15.0])->and(($this->comissao)($this->gerenteA, $this->bia))->toBe([0.0, 0.0]);
});

it('UC-VLOJ-426 · venda feita em outra loja entra na comissão e na folha da vendedora, e a tela mostra quanto foi', function () {
    // A gerente da A não vê a loja B, mas a venda da Ana lá entra na comissão dela. Filtrando a loja, vale o filtro.
    expect(($this->comissao)($this->gerenteA, $this->ana))->toBe([350.0, 17.5]);
    ($this->dividir)($this->v2, $this->meio)->assertOk();
    $props = [];
    $this->get('/loja/vendas-divididas')->assertInertia(function ($p) use (&$props) {
        $props = $p->component('Loja/VendaDividida/Index')->toArray()['props'];
    });
    $por = array_column($props['vendedoras'], null, 'id');
    expect([(float) $por[$this->ana->id]['vendido'], (float) $por[$this->ana->id]['em_outra_loja']])->toBe([290.0, 50.0])
        ->and([(float) $por[$this->bia->id]['vendido'], (float) $por[$this->bia->id]['em_outra_loja']])->toBe([60.0, 60.0])
        ->and(array_column($props['vendas'], 'id'))->toContain($this->v1, $this->v2, $this->v3);

    // A gerente da B vê a venda da A em que a Bia entrou, e não a outra venda da A.
    Lojas::entrar($this, $this->gerenteB);
    $this->get('/loja/vendas-divididas')->assertInertia(function ($p) use (&$props) {
        $props = $p->toArray()['props'];
    });
    expect(array_column($props['vendas'], 'id'))->toContain($this->v2, $this->v3)->not->toContain($this->v1);

    $folha = function ($quem): float {
        Lojas::entrar($this, $this->usuarioComPermissoes(['essentials.create_payroll', 'essentials.crud_all_payroll', 'essentials.view_all_payroll', 'access_all_locations'], $this->empresa));
        $a = $this->get('/hrm/payroll/create?'.http_build_query(['month_year' => now()->format('m/Y'), 'employee_ids' => [(int) $quem->id], 'primary_work_location' => '']))
            ->assertOk()->viewData('payrolls')[$quem->id]['allowances'] ?? [];

        return round((float) array_sum($a['allowance_amounts'] ?? []), 2);
    };
    expect($folha($this->ana))->toBe(14.5)->and($folha($this->bia))->toBe(6.0);
});

it('UC-VLOJ-427 · as partes somam 100%, a folha feita trava, e trocar a vendedora na venda desfaz a divisão', function () {
    Lojas::entrar($this, $this->gerenteA);
    ($this->dividir)($this->v2, [(int) $this->ana->id => 70, (int) $this->bia->id => 20])->assertStatus(422);
    $this->postJson("/loja/vendas-divididas/{$this->v2}", ['partes' => [['id' => $this->ana->id, 'pct' => 50], ['id' => $this->ana->id, 'pct' => 50]]])->assertStatus(422);
    expect(DB::table('loja_venda_vendedoras')->where('transaction_id', $this->v2)->exists())->toBeFalse();

    ($this->dividir)($this->v2, [(int) $this->ana->id => 30, (int) $this->bia->id => 70])->assertOk();
    expect((int) DB::table('transactions')->where('id', $this->v2)->value('commission_agent'))->toBe((int) $this->bia->id); // a de maior parte
    App\Transaction::find($this->v2)->update(['commission_agent' => $this->gerenteA->id]);
    expect(DB::table('loja_venda_vendedoras')->where('transaction_id', $this->v2)->exists())->toBeFalse();

    // Uma só com 100% desfaz a divisão.
    ($this->dividir)($this->v2, $this->meio)->assertOk();
    ($this->dividir)($this->v2, [(int) $this->ana->id => 100])->assertOk();
    expect(DB::table('loja_venda_vendedoras')->where('transaction_id', $this->v2)->exists())->toBeFalse();

    DB::table('transactions')->insert(['business_id' => $this->biz, 'type' => 'payroll', 'status' => 'final', 'expense_for' => $this->bia->id, 'transaction_date' => now()->startOfMonth(),
        'final_total' => 1, 'created_by' => $this->gerenteA->id, 'created_at' => now(), 'updated_at' => now()]);
    ($this->dividir)($this->v2, $this->meio)->assertStatus(422);
});

it('UC-VLOJ-428 · [T0] vendedora não divide; pessoa e venda de outra empresa são recusadas; desligada, 404', function () {
    Lojas::entrar($this, $this->ana);
    ($this->dividir)($this->v2, $this->meio)->assertForbidden();
    $vizinha = $this->seededSupportClientTenant();
    $deFora = $this->usuarioComPermissoes(['commission_agent.manage', 'access_all_locations'], $vizinha);
    Lojas::entrar($this, $this->gerenteA);
    ($this->dividir)($this->v2, [(int) $this->ana->id => 50, (int) $deFora->id => 50])->assertStatus(422);
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'venda_dividida', true);
    Lojas::entrar($this, $deFora);
    ($this->dividir)($this->v2, [(int) $deFora->id => 100])->assertNotFound();
    // Venda de loja que não é da gerente, sem ninguém da equipe dela.
    $alheia = ($this->vender)($this->b, 10, (int) $this->bia->id);
    Lojas::entrar($this, $this->gerenteA);
    ($this->dividir)($alheia, [(int) $this->bia->id => 100])->assertNotFound();
    app(RegrasDaLoja::class)->definir($this->biz, 'venda_dividida', false);
    $this->get('/loja/vendas-divididas')->assertNotFound();
});

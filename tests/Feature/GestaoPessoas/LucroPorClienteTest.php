<?php

declare(strict_types=1);
// @covers-us US-ESS-016

use App\Services\Gestao\LucroPorCliente;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\GestaoFixture as G;

uses(DatabaseTransactions::class);

/** Lucro por cliente: receita menos o vendido, as horas e o custo direto, com o prejuízo à vista. */
beforeEach(function () {
    G::relogio('2026-11-20 09:00:00');
    $this->t = $this->seededTenant();
    $this->biz = (int) $this->t->id;
    G::ligar($this->biz, 'lucro_cliente');
    $this->dono = $this->usuarioComPermissoes(['profit_loss_report.view', 'essentials.view_all_payroll', 'access_all_locations'], $this->t);
    $this->actingAs($this->dono);
    $this->a = G::cliente($this->biz, 'Cliente A');
    $this->b = G::cliente($this->biz, 'Cliente B');
    $this->nov = [CarbonImmutable::parse('2026-11-01'), CarbonImmutable::parse('2026-11-30')];
});
afterEach(fn () => G::relogio(null));

function lucroDe(object $t, int $cliente): array
{
    return collect(app(LucroPorCliente::class)->noPeriodo($t->biz, ...$t->nov)['clientes'])->firstWhere('id', $cliente);
}

it('UC-LCLI-01: a receita do cliente desconta devolução e desconto, e a tela só abre com a permissão', function () {
    G::venda($this->biz, 200, '2026-11-05', null, ['contact_id' => $this->a, 'discount_type' => 'percentage', 'discount_amount' => 10]);
    $v = G::venda($this->biz, 100, '2026-11-06', null, ['contact_id' => $this->a]);
    DB::table('transaction_sell_lines')->where('transaction_id', $v)->update(['quantity_returned' => 1]);
    G::venda($this->biz, 999, '2026-10-31', null, ['contact_id' => $this->a]);

    expect(lucroDe($this, $this->a)['receita'])->toEqual(180.0);
    $this->get('/gestao/lucro-por-cliente?de=2026-11-01&ate=2026-11-30')->assertOk();
    $this->actingAs(G::pessoa($this->biz, 'Sem acesso'))->get('/gestao/lucro-por-cliente')->assertForbidden();
});

it('UC-LCLI-02: horas e custo direto saem do lucro, e o cliente no prejuízo aparece marcado', function () {
    $p = G::pessoa($this->biz, 'Caio', null, 2200);
    G::venda($this->biz, 100, '2026-11-05', null, ['contact_id' => $this->a]);
    $this->post('/gestao/lucro-por-cliente/encargos', ['encargos_pct' => 100, 'provisao' => false, 'horas_mes' => 220])->assertSessionHasNoErrors(); // hora = 20
    $this->actingAs($p)->post('/gestao/lucro-por-cliente/horas', ['contact_id' => $this->a, 'data' => '2026-11-10', 'minutos' => 180])->assertSessionHasNoErrors();
    $this->actingAs($this->dono)->post('/gestao/lucro-por-cliente/custos', ['contact_id' => $this->a, 'data' => '2026-09-15', 'descricao' => 'Servidor', 'valor' => 50, 'repete' => true])->assertSessionHasNoErrors();

    $c = lucroDe($this, $this->a);
    expect($c['custo_horas'])->toEqual(60.0)->and($c['custos_diretos'])->toEqual(50.0)->and($c['lucro'])->toEqual(-10.0)->and($c['prejuizo'])->toBeTrue();
});

it('UC-LCLI-03: mensalidade entra na receita uma vez, fora a cancelada', function () {
    foreach (['paid' => 300, 'canceled' => 500] as $s => $v) {
        DB::table('rb_invoices')->insert(['business_id' => $this->biz, 'contact_id' => $this->b, 'valor' => $v, 'status' => $s, 'vencimento' => '2026-11-10', 'numero_documento' => 'T' . uniqid(), 'created_at' => now()]);
    }
    expect(lucroDe($this, $this->b)['receita'])->toEqual(300.0)->and(lucroDe($this, $this->b)['mensalidade'])->toEqual(300.0);
});

it('UC-LCLI-04: mostra quanto da receita vem dos maiores e quais clientes fazem 80% do lucro', function () {
    G::venda($this->biz, 850, '2026-11-05', null, ['contact_id' => $this->a]);
    G::venda($this->biz, 150, '2026-11-05', null, ['contact_id' => $this->b]);
    $r = app(LucroPorCliente::class)->noPeriodo($this->biz, ...$this->nov);
    $so = collect($r['clientes'])->whereIn('id', [$this->a, $this->b]);

    expect($so->firstWhere('id', $this->a)['nos_80'])->toBeTrue()->and($so->firstWhere('id', $this->b)['nos_80'])->toBeFalse()
        ->and($so->firstWhere('id', $this->a)['participacao_pct'])->toEqual(85.0)->and($r['oitenta_pct'])->toBe(1)->and($r['maiores']['pct'])->toEqual(100.0);
});

it('UC-LCLI-05: um cliente mês a mês mostra o reajuste do contrato, e contrato novo não é reajuste', function () {
    $fatura = fn (int $k, string $d, float $v) => DB::table('rb_invoices')->insert(['business_id' => $this->biz, 'contact_id' => $this->b, 'subscription_id' => $k, 'valor' => $v, 'status' => 'paid', 'vencimento' => $d, 'numero_documento' => 'T' . uniqid(), 'created_at' => now()]);
    $contrato = fn () => DB::table('rb_subscriptions')->insertGetId(['business_id' => $this->biz, 'contact_id' => $this->b, 'status' => 'active', 'start_date' => '2026-09-01', 'next_due_date' => '2026-12-10', 'created_at' => now()]);
    [$um, $dois] = [$contrato(), $contrato()];
    $fatura($um, '2026-09-10', 100);
    $fatura($um, '2026-10-10', 100);
    $fatura($um, '2026-11-10', 110);
    $fatura($dois, '2026-11-15', 300); // o segundo contrato entra em novembro
    $l = app(LucroPorCliente::class);
    $s = collect($l->noTempo($this->biz, $this->b, CarbonImmutable::parse('2026-11-30'), 3));
    $k = collect($l->contratosNoTempo($this->biz, $this->b, CarbonImmutable::parse('2026-11-30'), 3))->keyBy('id');
    expect($s->pluck('receita')->all())->toEqual([100.0, 100.0, 410.0])
        ->and(collect($k[$um]['meses'])->last()['reajuste_pct'])->toEqual(10.0)->and(collect($k[$dois]['meses'])->last()['reajuste_pct'])->toBeNull();
});

it('UC-LCLI-06: lucro por vendedor soma as vendas de cada um', function () {
    $v = G::pessoa($this->biz, 'Vera');
    G::venda($this->biz, 100, '2026-11-05', $v->id);
    G::venda($this->biz, 40, '2026-11-06', $v->id);
    expect(collect(app(LucroPorCliente::class)->porVendedor($this->biz, ...$this->nov))->firstWhere('id', $v->id)['receita'])->toEqual(140.0);
});

it('UC-LCLI-07: cliente e custo da empresa vizinha não entram', function () {
    $outra = (int) \App\Business::where('id', '!=', $this->biz)->orderByDesc('id')->value('id');
    $dela = G::cliente($outra, 'Vizinho');
    $this->post('/gestao/lucro-por-cliente/custos', ['contact_id' => $dela, 'data' => '2026-11-15', 'descricao' => 'x', 'valor' => 50])->assertSessionHasErrors('contact_id');
    DB::table('gestao_custos_cliente')->insert(['business_id' => $outra, 'contact_id' => $dela, 'data' => '2026-11-02', 'descricao' => 'x', 'valor' => 9, 'criado_por' => $this->dono->id]);
    expect(collect(app(LucroPorCliente::class)->noPeriodo($this->biz, ...$this->nov)['clientes'])->pluck('id'))->not->toContain($dela);
});

it('UC-LCLI-08: a planilha traz os mesmos números da tela', function () {
    G::venda($this->biz, 1234.5, '2026-11-05', null, ['contact_id' => $this->a]);
    $csv = $this->get('/gestao/lucro-por-cliente/csv?de=2026-11-01&ate=2026-11-30')->assertOk()->getContent();
    expect($csv)->toContain('Cliente A;1234,50;0,00;0,00;0;0,00;0,00;1234,50');
});

it('UC-LCLI-09: as horas anotadas no atendimento também entram no custo do cliente', function () {
    if (! \Illuminate\Support\Facades\Schema::hasTable('whatsapp_apontamentos')) {
        $this->markTestSkipped('O atendimento ainda não anota horas nesta versão.');
    }
    $p = G::pessoa($this->biz, 'Caio', null, 2200);
    DB::table('whatsapp_apontamentos')->insert([
        ['business_id' => $this->biz, 'atendimento_id' => 1, 'contact_id' => $this->a, 'user_id' => $p->id, 'dia' => '2026-11-10', 'minutos' => 60],
        ['business_id' => $this->biz, 'atendimento_id' => 1, 'contact_id' => $this->a, 'user_id' => $p->id, 'dia' => '2026-10-10', 'minutos' => 60],
        ['business_id' => 99, 'atendimento_id' => 1, 'contact_id' => $this->a, 'user_id' => $p->id, 'dia' => '2026-11-10', 'minutos' => 60],
    ]);
    DB::table('gestao_horas')->insert(['business_id' => $this->biz, 'contact_id' => $this->a, 'user_id' => $p->id, 'data' => '2026-11-11', 'minutos' => 30, 'created_at' => now()]);
    expect(lucroDe($this, $this->a)['minutos'])->toBe(90);
});

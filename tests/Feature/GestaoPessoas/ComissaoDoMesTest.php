<?php

declare(strict_types=1);
// @covers-us US-ESS-016

use App\Services\Gestao\ComissaoDoMes;
use App\Services\Gestao\FuncoesDaGestao;
use App\User;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

/**
 * Comissão do mês: cada venda na linha dela, soma que fecha no centavo, mês fechado que não muda e
 * uma conta a pagar por pessoa. Dados fictícios; vizinho = segunda empresa semeada.
 */
beforeEach(function () {
    Carbon::setTestNow('2026-12-10 09:00:00');
    CarbonImmutable::setTestNow('2026-12-10 09:00:00');
    $this->t = $this->seededTenant();
    $this->biz = (int) $this->t->id;
    $this->ana = User::factory()->create(['business_id' => $this->biz, 'cmmsn_percent' => 10, 'first_name' => 'Ana', 'last_name' => 'Teste']);
    $this->bia = User::factory()->create(['business_id' => $this->biz, 'cmmsn_percent' => 5, 'first_name' => 'Bia', 'last_name' => 'Teste']);
    app(FuncoesDaGestao::class)->mudar($this->biz, ['comissao' => true]);
    DB::table('commission_rules')->where('business_id', $this->biz)->delete();
    $this->chefe = $this->usuarioComPermissoes(['sales_representative.view', 'commission_agent.manage', 'business_settings.access', 'access_all_locations'], $this->t);
    $this->actingAs($this->chefe);
});

afterEach(function () {
    Carbon::setTestNow();
    CarbonImmutable::setTestNow();
});

function comissaoVenda(object $t, float $valor, string $quando, ?int $vendedor, array $extra = []): object
{
    $p = EstoqueFixture::singleProduct($t->biz, false);
    $v = EstoqueFixture::saleWithLine($p, 0, EstoqueFixture::locationId($t->biz), 1, $valor);
    DB::table('transactions')->where('id', $v['transaction_id'])->update($extra + ['transaction_date' => "{$quando} 10:00:00", 'created_at' => "{$quando} 10:00:00", 'commission_agent' => $vendedor, 'type' => 'sell', 'status' => 'final']);

    return (object) ['id' => (int) $v['transaction_id'], 'produto' => (int) DB::table('transaction_sell_lines')->where('transaction_id', $v['transaction_id'])->value('product_id')];
}

function comissaoDe(object $t, int $userId, string $mes): array
{
    $m = app(ComissaoDoMes::class)->doMes($t->biz, CarbonImmutable::parse("{$mes}-01"));

    return collect($m['pessoas'])->firstWhere('user_id', $userId) ?? ['total' => 0.0, 'base' => 0.0, 'linhas' => [], 'fechado' => false];
}

it('UC-COMI-01: desligada, a tela não existe; ligada, lista cada venda e o total é a soma das linhas', function () {
    comissaoVenda($this, 33.33, '2026-11-05', $this->ana->id);
    comissaoVenda($this, 33.33, '2026-11-06', $this->ana->id);
    comissaoVenda($this, 33.34, '2026-11-30', $this->ana->id);

    $r = $this->get('/gestao/comissao?mes=2026-11')->assertOk();
    $p = collect($r->viewData('page')['props']['comissao']['pessoas'])->firstWhere('user_id', $this->ana->id);
    expect($p['linhas'])->toHaveCount(3)
        ->and($p['total'])->toEqual(9.99)
        ->and(round(array_sum(array_column($p['linhas'], 'comissao')), 2))->toEqual($p['total']);

    app(FuncoesDaGestao::class)->mudar($this->biz, ['comissao' => false]);
    $this->get('/gestao/comissao?mes=2026-11')->assertNotFound();
});

it('UC-COMI-02: quem vende vê só a própria comissão, na tela e na planilha, e não fecha o mês', function () {
    comissaoVenda($this, 100, '2026-11-05', $this->ana->id);
    comissaoVenda($this, 900, '2026-11-05', $this->bia->id);
    $this->actingAs($this->ana);

    $r = $this->get('/gestao/comissao?mes=2026-11')->assertOk();
    expect(collect($r->viewData('page')['props']['comissao']['pessoas'])->pluck('user_id')->all())->toBe([$this->ana->id])
        ->and($r->viewData('page')['props']['regras'])->toBeNull();
    $csv = $this->get('/gestao/comissao/csv?mes=2026-11')->assertOk()->getContent();
    expect($csv)->toContain('Ana Teste')->not->toContain('Bia Teste');
    $this->post('/gestao/comissao/fechar', ['mes' => '2026-11'])->assertForbidden();
});

it('UC-COMI-03: fechar grava o valor, gera uma conta a pagar por pessoa e repetir não duplica', function () {
    comissaoVenda($this, 200, '2026-11-05', $this->ana->id);
    $antes = DB::table('transactions')->where('business_id', $this->biz)->where('type', 'expense')->count();

    $this->post('/gestao/comissao/fechar', ['mes' => '2026-11'])->assertSessionHasNoErrors();
    $this->post('/gestao/comissao/fechar', ['mes' => '2026-11'])->assertSessionHasNoErrors();

    $f = DB::table('gestao_comissao_fechamentos')->where('business_id', $this->biz)->where('user_id', $this->ana->id)->get();
    expect($f)->toHaveCount(1)->and((float) $f[0]->total)->toEqual(20.0);
    $conta = DB::table('transactions')->where('id', $f[0]->transaction_id)->first();
    expect((float) $conta->final_total)->toEqual(20.0)->and($conta->payment_status)->toBe('due')->and((int) $conta->expense_for)->toBe($this->ana->id)
        ->and(DB::table('transactions')->where('business_id', $this->biz)->where('type', 'expense')->count())->toBe($antes + 1);
});

it('UC-COMI-04: depois de fechado o mês não muda; a devolução desconta no mês seguinte com o percentual pago', function () {
    $v = comissaoVenda($this, 200, '2026-11-05', $this->ana->id);
    app(ComissaoDoMes::class)->fechar($this->biz, CarbonImmutable::parse('2026-11-01'), $this->chefe->id);
    $this->ana->update(['cmmsn_percent' => 50]);
    DB::table('transaction_sell_lines')->where('transaction_id', $v->id)->update(['quantity_returned' => 1]);

    expect(comissaoDe($this, $this->ana->id, '2026-11')['total'])->toEqual(20.0);
    $dez = comissaoDe($this, $this->ana->id, '2026-12');
    expect($dez['total'])->toEqual(-20.0)->and($dez['linhas'][0]['tipo'])->toBe('acerto')->and($dez['linhas'][0]['venda_id'])->toBe($v->id);

    // Descontado uma vez só: com dezembro fechado, janeiro não desconta de novo a venda, só carrega o saldo devedor.
    Carbon::setTestNow('2027-01-10'); CarbonImmutable::setTestNow('2027-01-10');
    app(ComissaoDoMes::class)->fechar($this->biz, CarbonImmutable::parse('2026-12-01'), $this->chefe->id);
    $jan = comissaoDe($this, $this->ana->id, '2027-01');
    expect(collect($jan['linhas'])->pluck('tipo')->all())->toBe(['ajuste'])->and($jan['total'])->toEqual(-20.0)
        ->and(DB::table('gestao_comissao_fechamentos')->where('user_id', $this->ana->id)->where('mes', '2026-12-01')->value('transaction_id'))->toBeNull();
});

// Fecha novembro e devolve o que cada um ganhou em dezembro, já descontado o que ele tinha.
function comissaoSoDeDezembro(object $t, int ...$ids): array
{
    return array_map(fn (int $u) => comissaoDe($t, $u, '2026-12')['total'], $ids);
}

it('UC-COMI-15: devolução e aumento depois de fechar chegam também ao responsável e ao parceiro, uma vez', function () {
    app(FuncoesDaGestao::class)->mudar($this->biz, ['comissao_por_regra' => true]);
    $cliente = Tests\Support\GestaoFixture::cliente($this->biz, 'Cliente Indicado');
    $parceiro = User::factory()->create(['business_id' => $this->biz, 'cmmsn_percent' => 0]);
    $setor = Tests\Support\GestaoFixture::categoria($this->biz, 'Vendas');
    DB::table('users')->where('id', $this->ana->id)->update(['essentials_department_id' => $setor]);
    Tests\Support\GestaoFixture::responsavel($this->biz, $setor, $this->bia->id);
    $regra = fn (array $r) => DB::table('commission_rules')->insert($r + ['business_id' => $this->biz, 'escopo' => 'vendedor', 'tipo' => 'percentual', 'ativo' => 1, 'created_at' => '2026-10-01', 'updated_at' => now()]);
    $regra(['papel' => 'gerente', 'user_id' => $this->bia->id, 'valor' => 2]);
    $regra(['papel' => 'parceiro', 'user_id' => $parceiro->id, 'contact_id' => $cliente, 'valor' => 3]);
    $volta = comissaoVenda($this, 1000, '2026-11-05', $this->ana->id, ['contact_id' => $cliente]);
    $cresce = comissaoVenda($this, 500, '2026-11-06', $this->ana->id, ['contact_id' => $cliente]);
    app(ComissaoDoMes::class)->fechar($this->biz, CarbonImmutable::parse('2026-11-01'), $this->chefe->id);
    expect(comissaoSoDeDezembro($this, $this->ana->id, $this->bia->id, $parceiro->id))->toEqual([0.0, 0.0, 0.0]);

    DB::table('transaction_sell_lines')->where('transaction_id', $volta->id)->update(['quantity_returned' => 1]);
    expect(comissaoSoDeDezembro($this, $this->ana->id, $this->bia->id, $parceiro->id))->toEqual([-100.0, -20.0, -30.0]);

    DB::table('transaction_sell_lines')->where('transaction_id', $cresce->id)->update(['quantity' => 3]);
    expect(comissaoSoDeDezembro($this, $this->ana->id, $this->bia->id, $parceiro->id))->toEqual([0.0, 0.0, 0.0]) // -1000 + 1000
        ->and(collect(comissaoDe($this, $this->bia->id, '2026-12')['linhas'])->pluck('comissao')->sort()->values()->all())->toEqual([-20.0, 20.0]);

    // Mudar a regra depois não refaz o que já foi pago, e o acerto fechado em dezembro não volta em janeiro.
    app(\App\Services\Sells\RegrasDeComissao::class)->salvar($this->biz, ['sem_desconto' => true]);
    DB::table('transactions')->where('id', $cresce->id)->update(['discount_type' => 'percentage', 'discount_amount' => 10]);
    expect(comissaoSoDeDezembro($this, $this->ana->id))->toEqual([0.0]);
    Carbon::setTestNow('2027-01-10'); CarbonImmutable::setTestNow('2027-01-10');
    app(ComissaoDoMes::class)->fechar($this->biz, CarbonImmutable::parse('2026-12-01'), $this->chefe->id);
    expect(comissaoDe($this, $this->ana->id, '2027-01')['linhas'])->toBe([])->and(comissaoDe($this, $parceiro->id, '2027-01')['linhas'])->toBe([]);
});

it('UC-COMI-16: venda lançada depois de fechar ganha a faixa que o mês alcança com ela, e só no primeiro mês aberto', function () {
    app(FuncoesDaGestao::class)->mudar($this->biz, ['comissao_por_regra' => true]);
    DB::table('gestao_comissao_faixas')->insert(['business_id' => $this->biz, 'user_id' => $this->ana->id, 'a_partir_de' => 2000, 'percentual' => 20]);
    comissaoVenda($this, 2000, '2026-11-05', $this->ana->id);
    app(ComissaoDoMes::class)->fechar($this->biz, CarbonImmutable::parse('2026-11-01'), $this->chefe->id);
    comissaoVenda($this, 1000, '2026-11-20', $this->ana->id, ['created_at' => '2026-12-11 08:00:00']);

    $dez = comissaoDe($this, $this->ana->id, '2026-12');
    expect($dez['total'])->toEqual(200.0)->and($dez['linhas'][0]['tipo'])->toBe('atrasada')
        ->and(comissaoDe($this, $this->ana->id, '2027-01')['total'])->toEqual(0.0);
});

it('UC-COMI-17: mensalidade devolvida depois de fechar desconta, e a baixada depois paga', function () {
    app(FuncoesDaGestao::class)->mudar($this->biz, ['comissao_por_regra' => true]);
    $cliente = Tests\Support\GestaoFixture::cliente($this->biz, 'Cliente Mensal');
    DB::table('commission_rules')->insert(['business_id' => $this->biz, 'papel' => 'parceiro', 'user_id' => $this->bia->id, 'contact_id' => $cliente, 'escopo' => 'vendedor', 'tipo' => 'percentual', 'valor' => 10, 'ativo' => 1, 'created_at' => '2026-10-01']);
    $sub = DB::table('rb_invoices')->where('business_id', $this->biz)->value('subscription_id');
    $fatura = fn (string $n, string $st, ?string $pago) => (int) DB::table('rb_invoices')->insertGetId(['business_id' => $this->biz, 'contact_id' => $cliente, 'subscription_id' => $sub, 'numero_documento' => $n, 'valor' => 200, 'vencimento' => '2026-11-10', 'status' => $st, 'pago_em' => $pago, 'created_at' => now(), 'updated_at' => now()]);
    $paga = $fatura('T-1', 'paid', '2026-11-04 10:00:00');
    $aberta = $fatura('T-2', 'open', null);
    $antes = comissaoSoDeDezembro($this, $this->bia->id)[0];
    app(ComissaoDoMes::class)->fechar($this->biz, CarbonImmutable::parse('2026-11-01'), $this->chefe->id);
    expect(comissaoSoDeDezembro($this, $this->bia->id)[0])->toEqual($antes);

    DB::table('rb_invoices')->where('id', $paga)->update(['status' => 'refunded']);
    expect(round(comissaoSoDeDezembro($this, $this->bia->id)[0] - $antes, 2))->toEqual(-20.0);
    DB::table('rb_invoices')->where('id', $aberta)->update(['status' => 'paid', 'pago_em' => '2026-11-28 10:00:00']);
    expect(round(comissaoSoDeDezembro($this, $this->bia->id)[0] - $antes, 2))->toEqual(0.0);
});

it('UC-COMI-18: por dinheiro recebido, o pagamento lançado tarde com data do mês fechado também paga', function () {
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['cmmsn_calculation_type' => 'payment_received'])]);
    $v = comissaoVenda($this, 100, '2026-11-05', $this->ana->id, ['final_total' => 100]);
    DB::table('transaction_payments')->where('transaction_id', $v->id)->delete();
    $paga = fn (float $valor, string $criado) => DB::table('transaction_payments')->insert(['transaction_id' => $v->id, 'business_id' => $this->biz, 'amount' => $valor, 'method' => 'cash', 'paid_on' => '2026-11-10 09:00:00', 'is_return' => 0, 'created_by' => $this->chefe->id, 'created_at' => $criado]);
    $paga(40, '2026-11-10');
    app(ComissaoDoMes::class)->fechar($this->biz, CarbonImmutable::parse('2026-11-01'), $this->chefe->id);
    $paga(60, '2026-12-12');
    expect(comissaoSoDeDezembro($this, $this->ana->id))->toEqual([6.0]);
});

it('UC-COMI-05: venda lançada com data de mês fechado entra no mês aberto, uma vez', function () {
    comissaoVenda($this, 200, '2026-11-05', $this->ana->id);
    app(ComissaoDoMes::class)->fechar($this->biz, CarbonImmutable::parse('2026-11-01'), $this->chefe->id);
    comissaoVenda($this, 70, '2026-11-20', $this->ana->id, ['created_at' => '2026-12-11 08:00:00']);

    expect(comissaoDe($this, $this->ana->id, '2026-11')['total'])->toEqual(20.0)
        ->and(comissaoDe($this, $this->ana->id, '2026-12')['total'])->toEqual(7.0);
});

it('UC-COMI-06: regra do produto e da categoria vencem o percentual da pessoa, em porcentagem ou valor por unidade', function () {
    $a = comissaoVenda($this, 100, '2026-11-05', $this->ana->id);
    $b = comissaoVenda($this, 100, '2026-11-06', $this->ana->id);
    comissaoVenda($this, 100, '2026-11-07', $this->ana->id);
    $cat = DB::table('categories')->insertGetId(['name' => 'Serviços', 'business_id' => $this->biz, 'parent_id' => 0, 'category_type' => 'product', 'created_by' => $this->chefe->id, 'created_at' => now()]);
    DB::table('products')->where('id', $b->produto)->update(['category_id' => $cat]);
    $this->post('/gestao/comissao/regras', ['papel' => 'vendedor', 'escopo' => 'produto', 'product_id' => $a->produto, 'tipo' => 'valor', 'valor' => 7])->assertSessionHasNoErrors();
    $this->post('/gestao/comissao/regras', ['papel' => 'vendedor', 'escopo' => 'categoria', 'category_id' => $cat, 'tipo' => 'percentual', 'valor' => 3])->assertSessionHasNoErrors();

    // A escolha continua desligada: nada muda.
    expect(comissaoDe($this, $this->ana->id, '2026-11')['total'])->toEqual(30.0);
    app(FuncoesDaGestao::class)->mudar($this->biz, ['comissao_por_regra' => true]);
    expect(comissaoDe($this, $this->ana->id, '2026-11')['total'])->toEqual(20.0); // 7 + 3 + 10
});

it('UC-COMI-07: quem passa da faixa ganha o percentual maior sobre o mês', function () {
    comissaoVenda($this, 1000, '2026-11-05', $this->ana->id);
    comissaoVenda($this, 1000, '2026-11-05', $this->bia->id);
    $this->post('/gestao/comissao/regras', ['papel' => 'faixa', 'a_partir_de' => 1000, 'valor' => 12, 'user_id' => $this->ana->id])->assertSessionHasNoErrors();
    $this->post('/gestao/comissao/regras', ['papel' => 'faixa', 'a_partir_de' => 1000.01, 'valor' => 20])->assertSessionHasNoErrors();

    expect(comissaoDe($this, $this->ana->id, '2026-11')['total'])->toEqual(0.0 + 100.0); // desligada
    app(FuncoesDaGestao::class)->mudar($this->biz, ['comissao_por_regra' => true]);
    expect(comissaoDe($this, $this->ana->id, '2026-11')['total'])->toEqual(120.0)
        ->and(comissaoDe($this, $this->bia->id, '2026-11')['total'])->toEqual(50.0);
});

it('UC-COMI-08: na mesma venda ganham quem vendeu, o responsável do setor e o parceiro que indicou', function () {
    app(FuncoesDaGestao::class)->mudar($this->biz, ['comissao_por_regra' => true]);
    $v = comissaoVenda($this, 1000, '2026-11-05', $this->ana->id);
    $cliente = (int) DB::table('transactions')->where('id', $v->id)->value('contact_id') ?: DB::table('contacts')->where('business_id', $this->biz)->value('id');
    DB::table('transactions')->where('id', $v->id)->update(['contact_id' => $cliente]);
    $parceiro = User::factory()->create(['business_id' => $this->biz, 'cmmsn_percent' => 0]);
    $setor = DB::table('categories')->insertGetId(['name' => 'Vendas', 'business_id' => $this->biz, 'parent_id' => 0, 'category_type' => 'hrm_department', 'created_by' => $this->chefe->id, 'created_at' => now()]);
    DB::table('users')->where('id', $this->ana->id)->update(['essentials_department_id' => $setor]);
    DB::table('gestao_setor_responsaveis')->insert(['business_id' => $this->biz, 'setor_id' => $setor, 'user_id' => $this->bia->id]);
    $this->post('/gestao/comissao/regras', ['papel' => 'gerente', 'user_id' => $this->bia->id, 'valor' => 2])->assertSessionHasNoErrors();
    $this->post('/gestao/comissao/regras', ['papel' => 'parceiro', 'user_id' => $parceiro->id, 'contact_id' => $cliente, 'valor' => 3])->assertSessionHasNoErrors();

    expect(comissaoDe($this, $this->ana->id, '2026-11')['total'])->toEqual(100.0)
        ->and(comissaoDe($this, $this->bia->id, '2026-11')['total'])->toEqual(20.0)
        ->and(comissaoDe($this, $parceiro->id, '2026-11')['total'])->toEqual(30.0);
});

it('UC-COMI-09: contestação vai para outra pessoa, a resposta tem motivo e o ajuste entra na conta', function () {
    comissaoVenda($this, 100, '2026-11-05', $this->ana->id);
    $this->actingAs($this->ana)->post('/gestao/comissao/contestar', ['mes' => '2026-11', 'motivo' => 'Faltou a venda do dia 12'])->assertSessionHasNoErrors();
    $id = DB::table('gestao_comissao_ajustes')->where('user_id', $this->ana->id)->value('id');

    $this->actingAs($this->chefe)->post('/gestao/comissao/fechar', ['mes' => '2026-11'])->assertSessionHasErrors('gestao'); // pedido sem resposta
    $this->post("/gestao/comissao/contestar/{$id}", ['aceita' => true, 'valor' => 15, 'resposta' => 'Conferido'])->assertSessionHasNoErrors();
    expect(comissaoDe($this, $this->ana->id, '2026-11')['total'])->toEqual(25.0);

    $this->post('/gestao/comissao/fechar', ['mes' => '2026-11'])->assertSessionHasNoErrors();
    $this->post('/gestao/comissao/ajustes', ['mes' => '2026-11', 'user_id' => $this->ana->id, 'valor' => -4, 'motivo' => 'Pago a mais'])->assertSessionHasNoErrors();
    expect(comissaoDe($this, $this->ana->id, '2026-11')['total'])->toEqual(25.0)
        ->and(comissaoDe($this, $this->ana->id, '2026-12')['total'])->toEqual(-4.0);
});

it('UC-COMI-10: por dinheiro recebido, a mensalidade paga gera comissão no mês em que entrou', function () {
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['cmmsn_calculation_type' => 'payment_received'])]);
    $v = comissaoVenda($this, 100, '2026-10-05', $this->ana->id, ['final_total' => 100]);
    DB::table('transaction_payments')->where('transaction_id', $v->id)->delete();
    foreach (['2026-10-05' => 40, '2026-11-05' => 60] as $dia => $valor) {
        DB::table('transaction_payments')->insert(['transaction_id' => $v->id, 'business_id' => $this->biz, 'amount' => $valor, 'method' => 'cash', 'paid_on' => "{$dia} 09:00:00", 'is_return' => 0, 'created_by' => $this->chefe->id, 'created_at' => "{$dia} 09:00:00"]);
    }

    expect(comissaoDe($this, $this->ana->id, '2026-10')['total'])->toEqual(4.0)
        ->and(comissaoDe($this, $this->ana->id, '2026-11')['total'])->toEqual(6.0);
});

it('UC-COMI-11: a empresa vizinha não aparece, nem na regra nem no ajuste', function () {
    $outra = \App\Business::where('id', '!=', $this->biz)->orderByDesc('id')->firstOrFail();
    $dela = User::factory()->create(['business_id' => $outra->id]);
    $this->post('/gestao/comissao/ajustes', ['mes' => '2026-11', 'user_id' => $dela->id, 'valor' => 10, 'motivo' => 'x'])->assertSessionHasErrors('gestao');
    $this->post('/gestao/comissao/regras', ['papel' => 'gerente', 'user_id' => $dela->id, 'valor' => 2])->assertSessionHasErrors('user_id');
    $id = DB::table('gestao_comissao_ajustes')->insertGetId(['business_id' => $outra->id, 'user_id' => $dela->id, 'mes' => '2026-11-01', 'motivo' => 'x', 'situacao' => 'pedido', 'criado_por' => $dela->id]);
    $this->post("/gestao/comissao/contestar/{$id}", ['aceita' => true, 'valor' => 5, 'resposta' => 'x'])->assertSessionHasErrors('gestao');
    expect(DB::table('gestao_comissao_ajustes')->where('id', $id)->value('situacao'))->toBe('pedido');
});

it('UC-COMI-12: com a venda dividida, a soma das partes fecha no centavo com a venda inteira', function () {
    app(\App\Services\Sells\RegrasDeComissao::class)->salvar($this->biz, ['divide' => true]);
    $v = comissaoVenda($this, 100.01, '2026-11-05', $this->ana->id, ['commission_split' => json_encode(['mecanico_id' => $this->ana->id, 'mecanico_pct' => 50, 'balcao_id' => $this->bia->id, 'balcao_pct' => 50])]);
    $m = app(ComissaoDoMes::class)->doMes($this->biz, CarbonImmutable::parse('2026-11-01'));
    $linhas = collect($m['pessoas'])->flatMap(fn ($p) => $p['linhas'])->where('venda_id', $v->id);
    expect($linhas)->toHaveCount(2)->and(round((float) $linhas->sum('base'), 2))->toEqual(100.01);
});

it('UC-COMI-19: a divisão da loja vale na comissão do mês e no relatório, e vence a da oficina na mesma venda', function () {
    app(\App\Services\Sells\RegrasDeComissao::class)->salvar($this->biz, ['divide' => true]);
    $v = comissaoVenda($this, 100, '2026-11-05', $this->ana->id, ['commission_split' => json_encode(['mecanico_id' => $this->ana->id, 'mecanico_pct' => 50, 'balcao_id' => $this->bia->id, 'balcao_pct' => 50])]);
    foreach ([[$this->ana->id, 70], [$this->bia->id, 30]] as [$quem, $pct]) {
        DB::table('loja_venda_vendedoras')->insert(['business_id' => $this->biz, 'transaction_id' => $v->id, 'user_id' => $quem, 'pct' => $pct, 'created_by' => $this->chefe->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    $bases = fn () => [comissaoDe($this, $this->ana->id, '2026-11')['base'], comissaoDe($this, $this->bia->id, '2026-11')['base']];
    $relatorio = fn (int $quem) => (float) app(\App\Utils\TransactionUtil::class)->getTotalSellCommission($this->biz, '2026-11-01', '2026-11-30', null, $quem)['total_sales_with_commission'];

    expect($bases())->toEqual([50.0, 50.0])->and([$relatorio($this->ana->id), $relatorio($this->bia->id)])->toEqual([50.0, 50.0]);
    app(\App\Services\Loja\RegrasDaLoja::class)->definir($this->biz, 'venda_dividida', true);
    expect($bases())->toEqual([70.0, 30.0])->and([$relatorio($this->ana->id), $relatorio($this->bia->id)])->toEqual([70.0, 30.0]);
});

it('UC-COMI-13: mensalidade paga dá comissão a quem tem regra para o cliente, no mês em que ele pagou', function () {
    app(FuncoesDaGestao::class)->mudar($this->biz, ['comissao_por_regra' => true]);
    $cliente = Tests\Support\GestaoFixture::cliente($this->biz, 'Cliente Mensal');
    $this->post('/gestao/comissao/regras', ['papel' => 'parceiro', 'user_id' => $this->bia->id, 'contact_id' => $cliente, 'valor' => 10])->assertSessionHasNoErrors();
    $antes = comissaoDe($this, $this->bia->id, '2026-11')['total'] ?? 0;
    $sub = DB::table('rb_invoices')->where('business_id', $this->biz)->value('subscription_id');
    $fatura = fn (string $n, string $st, ?string $pago) => DB::table('rb_invoices')->insert(['business_id' => $this->biz, 'contact_id' => $cliente, 'subscription_id' => $sub, 'numero_documento' => $n, 'valor' => 200, 'vencimento' => '2026-10-10', 'status' => $st, 'pago_em' => $pago, 'created_at' => now(), 'updated_at' => now()]);
    $fatura('T-1', 'paid', '2026-11-04 10:00:00');
    $fatura('T-2', 'open', null);
    $fatura('T-3', 'paid', '2026-10-30 10:00:00');

    expect(round(comissaoDe($this, $this->bia->id, '2026-11')['total'] - $antes, 2))->toEqual(20.0);
    app(FuncoesDaGestao::class)->mudar($this->biz, ['comissao_por_regra' => false]);
    expect(comissaoDe($this, $this->bia->id, '2026-11')['total'] ?? 0)->toEqual($antes);
});

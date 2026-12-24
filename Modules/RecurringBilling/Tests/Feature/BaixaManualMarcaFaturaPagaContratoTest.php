<?php

declare(strict_types=1);

// @covers-us US-RB-066

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Modules\Financeiro\Events\TituloQuitacaoMudou;
use Modules\RecurringBilling\Events\InvoicePaid;
use Modules\RecurringBilling\Listeners\MarcarFaturaPagaDoTitulo;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class);

/**
 * US-RB-066 — mensalidade recebida fora do banco (dinheiro, Pix direto): a baixa manual do título
 * `recurring:{fatura}` marca a fatura paga e solta o `InvoicePaid` uma vez; o estorno reabre.
 *
 * A baixa e o estorno passam pela rota real do app (`FinanceiroLancamentoAcoesController`), que
 * salva o model `Titulo` — o ponto único de onde sai o `TituloQuitacaoMudou`.
 *
 * REGRA MESTRE (valor) — dois caminhos que fecham no mesmo número: (a) o que o título registra
 * (soma das baixas e aberto zerado) e (b) o que a fatura e o evento dizem que entrou.
 * Tenant 98, vizinho 99 (ADR 0358). Transação desfeita no fim.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do RecurringBilling e do Financeiro (MySQL).');
    }
    if (! Schema::hasColumn('fin_titulos', 'origem_chave') || ! Schema::hasTable('app_idempotencia')) {
        $this->markTestSkipped('Schema do Financeiro incompleto — rode migrate.');
    }
    if (! file_exists(storage_path('oauth-public.key'))) {
        \Illuminate\Support\Facades\Artisan::call('passport:keys', ['--force' => true]);
    }

    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinho = (int) $this->seededSupportClientTenant()->id;
    config(['recurringbilling.titulo_no_financeiro' => true, 'app.saas_owner_business_id' => 1]);

    $perms = ['financeiro.access', 'financeiro.contas_receber.baixar'];
    foreach ($perms as $p) {
        Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
    }
    $mu = Mockery::mock(ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $perm) => $perm === 'financeiro_module');
    app()->instance(ModuleUtil::class, $mu);

    $uid = DB::table('users')->insertGetId(['first_name' => 'RB066', 'username' => 'rb066_'.uniqid(), 'password' => 'x',
        'business_id' => $this->biz, 'created_at' => now(), 'updated_at' => now()]);
    $this->eu = User::findOrFail($uid);
    $this->eu->givePermissionTo($perms);
    Passport::actingAs($this->eu, [], 'api');

    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer',
        'name' => 'Empresa cliente '.uniqid(), 'mobile' => '', 'contact_id' => 'RB066-'.uniqid(),
        'created_by' => $uid, 'created_at' => now(), 'updated_at' => now()]);
    $sub = (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $this->biz, 'plan_id' => null,
        'contact_id' => $contato, 'status' => 'active', 'start_date' => '2031-05-10', 'next_due_date' => '2031-06-10',
        'billing_anchor_date' => '2031-06-10',
        'metadata' => json_encode(['valor' => '312.45', 'ciclo' => 'mensal']), 'created_at' => now(), 'updated_at' => now()]);

    app(InvoiceGeneratorService::class)->run($this->biz, '2031-06-10', false, 0, [$sub]);
    $this->faturaId = (int) DB::table('rb_invoices')->where('business_id', $this->biz)->where('subscription_id', $sub)->value('id');
    $this->fatura = fn () => DB::table('rb_invoices')->where('id', $this->faturaId)->first();
    $this->tituloId = (int) DB::table('fin_titulos')->where('business_id', $this->biz)
        ->where('origem', 'recurring')->where('origem_id', $this->faturaId)->value('id');
    $this->titulo = fn () => DB::table('fin_titulos')->where('id', $this->tituloId)->first();
    $this->hoje = now()->toDateString();
    $this->acao = fn (string $acao, array $corpo = []) => $this->json('POST',
        "/api/app/financeiro/lancamentos/{$this->tituloId}/{$acao}", $corpo, ['Idempotency-Key' => (string) Str::uuid()]);
    $this->baixar = fn (string $valor) => ($this->acao)('baixar', ['pago_em' => $this->hoje, 'conta_id' => null,
        'forma_pagamento' => 'Dinheiro', 'valor_pago' => (float) $valor, 'vencimento_restante' => '2031-07-10']);

    // Conta quantas vezes o InvoicePaid sai, sem tirar os ouvintes reais (a baixa automática do título).
    $this->pagas = [];
    Event::listen(InvoicePaid::class, function (InvoicePaid $e) {
        $this->pagas[] = $e;
    });
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

it('UC-RB066-01 · baixa total em dinheiro: a fatura fica paga e o InvoicePaid sai uma vez com o valor baixado', function () {
    expect($this->tituloId)->toBeGreaterThan(0)
        ->and(($this->fatura)()->status)->toBe('open');

    ($this->baixar)('312.45')->assertOk();

    $t = ($this->titulo)();
    $baixas = DB::table('fin_titulo_baixas')->where('titulo_id', $this->tituloId)->get();
    $f = ($this->fatura)();
    // (a) o título: quitado, aberto zero, uma baixa de 312,45
    expect($t->status)->toBe('quitado')
        ->and(number_format((float) $t->valor_aberto, 2, '.', ''))->toBe('0.00')
        ->and($baixas)->toHaveCount(1)
        ->and(number_format((float) $baixas[0]->valor_baixa, 2, '.', ''))->toBe('312.45');
    // (b) a fatura e o evento: paga hoje, InvoicePaid uma vez com 312,45
    expect($f->status)->toBe('paid')
        ->and(substr((string) $f->pago_em, 0, 10))->toBe($this->hoje)
        ->and(number_format((float) $f->valor, 2, '.', ''))->toBe('312.45')
        ->and($this->pagas)->toHaveCount(1)
        ->and($this->pagas[0]->invoiceRef)->toBe((string) $f->numero_documento)
        ->and(number_format($this->pagas[0]->valor, 2, '.', ''))->toBe('312.45')
        ->and($this->pagas[0]->paidAt)->toBe($this->hoje);
});

it('UC-RB066-02 · sem laço: o InvoicePaid da baixa manual não baixa o título de novo', function () {
    ($this->baixar)('312.45')->assertOk();

    expect(DB::table('fin_titulo_baixas')->where('titulo_id', $this->tituloId)->count())->toBe(1)
        ->and($this->pagas)->toHaveCount(1)
        ->and(number_format((float) ($this->titulo)()->valor_aberto, 2, '.', ''))->toBe('0.00');
});

it('UC-RB066-03 · estorno da baixa reabre a fatura (aberta, sem data de pagamento) e não solta outro InvoicePaid', function () {
    ($this->baixar)('312.45')->assertOk();
    expect(($this->fatura)()->status)->toBe('paid');

    ($this->acao)('estornar')->assertOk();

    $f = ($this->fatura)();
    $t = ($this->titulo)();
    expect($f->status)->toBe('open')
        ->and($f->pago_em)->toBeNull()
        ->and($t->status)->toBe('aberto')
        ->and(number_format((float) $t->valor_aberto, 2, '.', ''))->toBe('312.45')
        // líquido das baixas volta a zero (baixa + estorno)
        ->and(number_format((float) DB::table('fin_titulo_baixas')->where('titulo_id', $this->tituloId)->sum('valor_baixa'), 2, '.', ''))->toBe('0.00')
        ->and($this->pagas)->toHaveCount(1);
});

it('UC-RB066-04 · título quitado com menos que a fatura (parcial): a fatura segue aberta e nenhum InvoicePaid sai', function () {
    // A trava de valor do listener: o app deixa ESTE título quitado com o que foi pago (300,00) e manda
    // o resto para um novo. O caminho inteiro, com as duas partes, está no UC-RB066-08.
    $r = app(MarcarFaturaPagaDoTitulo::class)->marcarPaga(new TituloQuitacaoMudou(
        $this->biz, $this->tituloId, 'recurring', $this->faturaId, 'recurring:'.$this->faturaId, true, 30000, $this->hoje));
    expect($r)->toBe('valor_insuficiente');

    // Um centavo abaixo também não marca; o valor exato marca.
    expect(app(MarcarFaturaPagaDoTitulo::class)->marcarPaga(new TituloQuitacaoMudou(
        $this->biz, $this->tituloId, 'recurring', $this->faturaId, 'recurring:'.$this->faturaId, true, 31244, $this->hoje)))->toBe('valor_insuficiente');

    expect(($this->fatura)()->status)->toBe('open')
        ->and(($this->fatura)()->pago_em)->toBeNull()
        ->and($this->pagas)->toHaveCount(0);

    expect(app(MarcarFaturaPagaDoTitulo::class)->marcarPaga(new TituloQuitacaoMudou(
        $this->biz, $this->tituloId, 'recurring', $this->faturaId, 'recurring:'.$this->faturaId, true, 31245, $this->hoje)))->toBe('paga')
        ->and($this->pagas)->toHaveCount(1);
});

it('UC-RB066-05 · fatura paga pelo banco: a baixa automática quita o título e a fatura não recebe 2º InvoicePaid', function () {
    DB::table('rb_invoices')->where('id', $this->faturaId)->update(['status' => 'paid', 'pago_em' => now()]);
    $contaAccount = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Conta RB066',
        'account_number' => '066', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    $conta = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz, 'account_id' => $contaAccount,
        'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '1',
        'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
        'beneficiario_razao_social' => 'Teste', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('rb_invoices')->where('id', $this->faturaId)->update(['conta_bancaria_id' => $conta]);

    event(new InvoicePaid($this->biz, (string) ($this->fatura)()->numero_documento, 312.45, $this->hoje));

    expect(($this->titulo)()->status)->toBe('quitado')
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $this->tituloId)->count())->toBe(1)
        ->and($this->pagas)->toHaveCount(1)
        ->and(($this->fatura)()->status)->toBe('paid');
});

it('UC-RB066-06 · Tier 0: aviso de título da empresa 99 com a mesma origem não toca a fatura da 98', function () {
    $r = app(MarcarFaturaPagaDoTitulo::class)->marcarPaga(new TituloQuitacaoMudou(
        $this->vizinho, 1, 'recurring', $this->faturaId, 'recurring:'.$this->faturaId, true, 31245, $this->hoje));

    expect($r)->toBe('ignorado')
        ->and(($this->fatura)()->status)->toBe('open')
        ->and($this->pagas)->toHaveCount(0);
});

it('UC-RB066-07 · título legado (origem recurring sem origem_chave) ou da empresa dona do SaaS não marca fatura nenhuma', function () {
    $l = app(MarcarFaturaPagaDoTitulo::class);
    // Legado do Delphi: origem_id coincide com o id da fatura, mas origem_chave é nula.
    expect($l->marcarPaga(new TituloQuitacaoMudou($this->biz, $this->tituloId, 'recurring', $this->faturaId, null, true, 31245, $this->hoje)))->toBe('ignorado')
        // origem_chave de outra fatura
        ->and($l->marcarPaga(new TituloQuitacaoMudou($this->biz, $this->tituloId, 'recurring', $this->faturaId, 'recurring:'.($this->faturaId + 1), true, 31245, $this->hoje)))->toBe('ignorado');

    config(['app.saas_owner_business_id' => $this->biz]);
    expect($l->marcarPaga(new TituloQuitacaoMudou($this->biz, $this->tituloId, 'recurring', $this->faturaId, 'recurring:'.$this->faturaId, true, 31245, $this->hoje)))->toBe('ignorado');

    expect(($this->fatura)()->status)->toBe('open')
        ->and($this->pagas)->toHaveCount(0);
});

it('UC-RB066-08 · recebida em duas partes pelo app: a fatura só fica paga na segunda, uma vez e com a soma; estorno reabre', function () {
    $r = ($this->baixar)('300.00')->assertOk()->json();
    $resto = (int) $r['restante']['id'];

    // (a) o Financeiro: 300,00 recebidos, 12,45 a receber, sem repetir a origem da fatura.
    expect(number_format((float) DB::table('fin_titulo_baixas')->where('titulo_id', $this->tituloId)->sum('valor_baixa'), 2, '.', ''))->toBe('300.00')
        ->and(number_format((float) DB::table('fin_titulos')->where('id', $resto)->value('valor_aberto'), 2, '.', ''))->toBe('12.45')
        ->and(DB::table('fin_titulos')->where('id', $resto)->value('origem_chave'))->toBeNull()
        ->and(DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_chave', 'recurring:'.$this->faturaId)->count())->toBe(1);
    // (b) a fatura: segue aberta, nada anunciado.
    expect(($this->fatura)()->status)->toBe('open')->and($this->pagas)->toHaveCount(0);

    $acao = fn (string $nome, array $corpo = []) => $this->json('POST', "/api/app/financeiro/lancamentos/{$resto}/{$nome}", $corpo, ['Idempotency-Key' => (string) Str::uuid()]);
    $acao('baixar', ['pago_em' => $this->hoje, 'valor_pago' => 12.45])->assertOk();
    expect(($this->fatura)()->status)->toBe('paid')
        ->and($this->pagas)->toHaveCount(1)
        ->and(number_format($this->pagas[0]->valor, 2, '.', ''))->toBe('312.45');
    // O InvoicePaid não baixa de novo: continuam só as duas partes.
    expect(DB::table('fin_titulo_baixas')->whereIn('titulo_id', [$this->tituloId, $resto])->count())->toBe(2);

    $acao('estornar')->assertOk();
    expect(($this->fatura)()->status)->toBe('open')->and($this->pagas)->toHaveCount(1);
});

<?php

declare(strict_types=1);

// @covers-us US-RB-058

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Listeners\BaixarTituloDaFaturaRecorrente;
use Modules\RecurringBilling\Events\InvoicePaid;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;

uses(Tests\TestCase::class);

/**
 * US-RB-058 (item aberto) — fatura recorrente paga baixa o título `recurring:{fatura}` no Financeiro.
 *
 * Valor por dois caminhos: o que o evento diz que entrou e o que fica no título (baixa + aberto).
 * Tenant 98, vizinho 99 (ADR 0358). Transação desfeita no fim.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do RecurringBilling e do Financeiro (MySQL).');
    }
    if (! Schema::hasColumn('fin_titulos', 'origem_chave')) {
        $this->markTestSkipped('fin_titulos.origem_chave ausente — rode migrate.');
    }

    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinho = (int) $this->seededSupportClientTenant()->id;
    config(['recurringbilling.titulo_no_financeiro' => true, 'app.saas_owner_business_id' => 1]);

    $autor = (int) DB::table('users')->where('business_id', $this->biz)->orderBy('id')->value('id');
    $account = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Conta RB teste',
        'account_number' => '881', 'created_by' => $autor, 'created_at' => now(), 'updated_at' => now()]);
    $this->conta = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz,
        'account_id' => $account, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '1',
        'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
        'beneficiario_razao_social' => 'Teste', 'created_at' => now(), 'updated_at' => now()]);
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer',
        'name' => 'Empresa cliente '.uniqid(), 'mobile' => '', 'contact_id' => 'FPB-'.uniqid(),
        'created_by' => $autor, 'created_at' => now(), 'updated_at' => now()]);
    $sub = (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $this->biz, 'plan_id' => null,
        'contact_id' => $contato, 'status' => 'active', 'start_date' => '2031-05-10', 'next_due_date' => '2031-06-10',
        'billing_anchor_date' => '2031-06-10', 'conta_bancaria_id' => $this->conta,
        'metadata' => json_encode(['valor' => '312.45', 'ciclo' => 'mensal']), 'created_at' => now(), 'updated_at' => now()]);

    app(InvoiceGeneratorService::class)->run($this->biz, '2031-06-10', false, 0, [$sub]);
    $this->fatura = DB::table('rb_invoices')->where('business_id', $this->biz)->where('subscription_id', $sub)->first();
    $this->titulo = fn () => DB::table('fin_titulos')->where('business_id', $this->biz)
        ->where('origem', 'recurring')->where('origem_id', $this->fatura->id)->first();
    $this->baixas = fn () => DB::table('fin_titulo_baixas')->where('titulo_id', ($this->titulo)()->id)->get();
    $this->paga = fn (float $valor, ?int $biz = null) => event(new InvoicePaid(
        $biz ?? $this->biz, (string) $this->fatura->numero_documento, $valor, '2031-06-09'));
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

it('fatura paga pelo valor quita o título com uma baixa do mesmo valor, na conta da fatura', function () {
    expect(($this->titulo)()->status)->toBe('aberto');

    ($this->paga)(312.45);

    $t = ($this->titulo)();
    $b = ($this->baixas)();
    expect($b)->toHaveCount(1)
        ->and($t->status)->toBe('quitado')
        ->and(number_format((float) $b[0]->valor_baixa, 2, '.', ''))->toBe('312.45')   // caminho 1: a baixa
        ->and(number_format((float) $b[0]->juros, 2, '.', ''))->toBe('0.00')
        ->and(number_format((float) $t->valor_aberto, 2, '.', ''))->toBe('0.00')       // caminho 2: o título
        ->and(number_format((float) $t->valor_total - (float) $b[0]->valor_baixa, 2, '.', ''))->toBe('0.00')
        ->and((int) $b[0]->conta_bancaria_id)->toBe($this->conta)
        ->and(substr((string) $b[0]->data_baixa, 0, 10))->toBe('2031-06-09')
        ->and($b[0]->idempotency_key)->toBe(BaixarTituloDaFaturaRecorrente::chave((int) $this->fatura->id));
});

it('pago a mais (atraso): o principal quita o título e o excedente vira juros', function () {
    ($this->paga)(320.00);

    $b = ($this->baixas)();
    expect($b)->toHaveCount(1)
        ->and(number_format((float) $b[0]->valor_baixa, 2, '.', ''))->toBe('312.45')
        ->and(number_format((float) $b[0]->juros, 2, '.', ''))->toBe('7.55')
        ->and(($this->titulo)()->status)->toBe('quitado');
});

it('pago a menos: baixa parcial e o restante segue em aberto', function () {
    ($this->paga)(300.00);

    $t = ($this->titulo)();
    expect(number_format((float) ($this->baixas)()[0]->valor_baixa, 2, '.', ''))->toBe('300.00')
        ->and(number_format((float) $t->valor_aberto, 2, '.', ''))->toBe('12.45')
        ->and($t->status)->toBe('aberto');
});

it('o mesmo aviso duas vezes não baixa duas vezes', function () {
    ($this->paga)(312.45);
    ($this->paga)(312.45);

    expect(($this->baixas)())->toHaveCount(1)
        ->and(app(BaixarTituloDaFaturaRecorrente::class)->baixar(new InvoicePaid(
            $this->biz, (string) $this->fatura->numero_documento, 312.45, '2031-06-09')))->toBe('ja_baixado');
});

it('Tier 0: o aviso de outra empresa com o mesmo número de fatura não toca o título', function () {
    $antes = DB::table('fin_titulo_baixas')->where('business_id', $this->vizinho)->count();

    ($this->paga)(312.45, $this->vizinho);

    expect(($this->baixas)())->toHaveCount(0)
        ->and(($this->titulo)()->status)->toBe('aberto')
        ->and(DB::table('fin_titulo_baixas')->where('business_id', $this->vizinho)->count())->toBe($antes);
});

it('fatura sem título (flag desligada na geração) não baixa nada', function () {
    DB::table('fin_titulos')->where('id', ($this->titulo)()->id)->update(['origem' => 'manual']);

    expect(app(BaixarTituloDaFaturaRecorrente::class)->baixar(new InvoicePaid(
        $this->biz, (string) $this->fatura->numero_documento, 312.45, '2031-06-09')))->toBe('sem_titulo')
        ->and(DB::table('fin_titulo_baixas')->where('business_id', $this->biz)
            ->where('idempotency_key', BaixarTituloDaFaturaRecorrente::chave((int) $this->fatura->id))->exists())->toBeFalse();
});

it('sem conta bancária resolvida o título fica aberto e marcado, sem baixa', function () {
    DB::table('rb_invoices')->where('id', $this->fatura->id)->update(['conta_bancaria_id' => null]);

    ($this->paga)(312.45);

    $t = ($this->titulo)();
    expect(($this->baixas)())->toHaveCount(0)
        ->and($t->status)->toBe('aberto')
        ->and(number_format((float) $t->valor_aberto, 2, '.', ''))->toBe('312.45')
        ->and(json_decode((string) $t->metadata, true)['fatura_paga']['sem_conta'] ?? null)->toBeTrue();
});

it('título já cancelado: o pagamento não reabre nem baixa', function () {
    DB::table('fin_titulos')->where('id', ($this->titulo)()->id)->update(['status' => 'cancelado']);

    ($this->paga)(312.45);

    expect(($this->baixas)())->toHaveCount(0)->and(($this->titulo)()->status)->toBe('cancelado');
});

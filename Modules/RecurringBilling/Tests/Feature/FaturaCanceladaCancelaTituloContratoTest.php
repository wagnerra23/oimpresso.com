<?php

declare(strict_types=1);

// @covers-us US-RB-058

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\Titulo;
use Modules\RecurringBilling\Events\InvoicePaid;
use Modules\RecurringBilling\Services\AssinaturaCobrancaService;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;

uses(Tests\TestCase::class);

/**
 * US-RB-058 (item aberto) — fatura recorrente cancelada cancela o título `recurring:{fatura}`.
 *
 * Passa pelo cancelamento real (`AssinaturaCobrancaService::cancelInvoice`, fatura sem gateway).
 * Título com baixa ativa não se cancela (decisão [W] 2026-12-10). Tenant 98, vizinho 99.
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
    $account = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Conta RB cancel',
        'account_number' => '882', 'created_by' => $autor, 'created_at' => now(), 'updated_at' => now()]);
    $conta = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz,
        'account_id' => $account, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '1',
        'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
        'beneficiario_razao_social' => 'Teste', 'created_at' => now(), 'updated_at' => now()]);
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer',
        'name' => 'Empresa cliente '.uniqid(), 'mobile' => '', 'contact_id' => 'FCT-'.uniqid(),
        'created_by' => $autor, 'created_at' => now(), 'updated_at' => now()]);
    $this->sub = (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $this->biz, 'plan_id' => null,
        'contact_id' => $contato, 'status' => 'active', 'start_date' => '2031-05-10', 'next_due_date' => '2031-06-10',
        'billing_anchor_date' => '2031-06-10', 'conta_bancaria_id' => $conta,
        'metadata' => json_encode(['valor' => '312.45', 'ciclo' => 'mensal']), 'created_at' => now(), 'updated_at' => now()]);

    $this->gerar = function () {
        app(InvoiceGeneratorService::class)->run($this->biz, '2031-06-10', false, 0, [$this->sub]);

        return DB::table('rb_invoices')->where('business_id', $this->biz)->where('subscription_id', $this->sub)->first();
    };
    $this->titulo = fn (int $faturaId) => DB::table('fin_titulos')->where('business_id', $this->biz)
        ->where('origem', 'recurring')->where('origem_id', $faturaId)->first();
    $this->cancelar = fn (int $faturaId) => app(AssinaturaCobrancaService::class)
        ->cancelInvoice($this->biz, $faturaId, 'cliente desistiu');
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

it('fatura cancelada cancela o título dela, sem mexer no valor', function () {
    $fatura = ($this->gerar)();
    expect(($this->titulo)((int) $fatura->id)->status)->toBe('aberto');

    $r = ($this->cancelar)((int) $fatura->id);

    $t = ($this->titulo)((int) $fatura->id);
    expect($r['ok'])->toBeTrue()
        ->and(DB::table('rb_invoices')->where('id', $fatura->id)->value('status'))->toBe('canceled')
        ->and($t->status)->toBe('cancelado')
        ->and(number_format((float) $t->valor_total, 2, '.', ''))->toBe('312.45')
        ->and(number_format((float) $t->valor_aberto, 2, '.', ''))->toBe('312.45')
        ->and(json_decode((string) $t->metadata, true)['motivo_cancelamento'] ?? '')->toContain('cliente desistiu');
});

it('título com pagamento registrado não é cancelado: fica aberto e marcado', function () {
    $fatura = ($this->gerar)();
    event(new InvoicePaid($this->biz, (string) $fatura->numero_documento, 300.00, '2031-06-09')); // baixa parcial

    ($this->cancelar)((int) $fatura->id);

    $t = ($this->titulo)((int) $fatura->id);
    expect($t->status)->toBe('aberto')
        ->and(number_format((float) $t->valor_aberto, 2, '.', ''))->toBe('12.45')
        ->and(json_decode((string) $t->metadata, true)['fatura_cancelada']['bloqueio'] ?? null)->toBe(Titulo::MSG_CANCELAR_COM_BAIXA);
});

it('Tier 0: o título do vizinho com o mesmo id de fatura não é tocado', function () {
    $fatura = ($this->gerar)();
    $autorVizinho = (int) DB::table('users')->where('business_id', $this->vizinho)->orderBy('id')->value('id');
    $doVizinho = Titulo::create(['business_id' => $this->vizinho, 'numero' => 'FCT-'.bin2hex(random_bytes(3)),
        'tipo' => 'receber', 'status' => 'aberto', 'cliente_descricao' => 'Vizinho', 'valor_total' => 50.0,
        'valor_aberto' => 50.0, 'moeda' => 'BRL', 'emissao' => '2031-06-01', 'vencimento' => '2031-06-10',
        'competencia_mes' => '2031-06', 'origem' => 'recurring', 'origem_id' => (int) $fatura->id,
        'created_by' => $autorVizinho]);

    ($this->cancelar)((int) $fatura->id);

    expect(($this->titulo)((int) $fatura->id)->status)->toBe('cancelado')
        ->and(DB::table('fin_titulos')->where('id', $doVizinho->id)->value('status'))->toBe('aberto');
});

it('fatura sem título (flag desligada) cancela como sempre', function () {
    config(['recurringbilling.titulo_no_financeiro' => false]);
    $fatura = ($this->gerar)();

    $r = ($this->cancelar)((int) $fatura->id);

    expect($r['ok'])->toBeTrue()
        ->and(($this->titulo)((int) $fatura->id))->toBeNull()
        ->and(DB::table('rb_invoices')->where('id', $fatura->id)->value('status'))->toBe('canceled');
});

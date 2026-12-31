<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\Officeimpresso\Services\SituacaoPagamento;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;

/**
 * O mesmo cliente não paga a mensalidade por dois caminhos: o contrato na Recorrência e a cobrança do fim do teste.
 *
 * Três papéis: 98 cobra as mensalidades, 99 é a empresa-cliente (ADR 0358), e a credencial Pix é da operadora, que o comando fixa
 * na 1: aqui ela é uma linha de mentira, dentro da transação desfeita. O gateway é falso e nada sai para fora.
 *
 * @covers-us US-RB-086
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('rb_subscriptions') || ! Schema::hasTable('payment_gateway_credentials')) {
        $this->markTestSkipped('Precisa do MySQL com as mensalidades e os gateways migrados.');
    }
    Http::preventStrayRequests();
    $this->cobra = (int) $this->seededTenant()->id;
    $this->cliente = (int) $this->seededSupportClientTenant()->id;
    config(['officeimpresso.mensalidade_business_id' => $this->cobra]);
    $this->cnpj = '12345678000195';
    DB::table('business')->where('id', $this->cliente)->update(['cnpj' => $this->cnpj]);
    DB::table('subscriptions')->where('business_id', $this->cliente)->delete();

    $conta = (int) DB::table('accounts')->insertGetId(['business_id' => 1, 'name' => 'Conta de mentira', 'account_number' => '0', 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('payment_gateway_credentials')->updateOrInsert(['business_id' => 1, 'gateway_key' => 'bcb_pix', 'ambiente' => 'sandbox'], ['ativo' => 1, 'conta_bancaria_id' => $conta, 'created_at' => now(), 'updated_at' => now()]);
    $pacote = (int) DB::table('packages')->insertGetId(['name' => 'Pacote do teste', 'description' => 'x', 'location_count' => 0, 'user_count' => 0, 'product_count' => 0, 'invoice_count' => 0, 'interval' => 'months',
        'interval_count' => 1, 'trial_days' => 1, 'price' => 100, 'custom_permissions' => '[]', 'created_by' => 1, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
    // A assinatura que nasce sozinha no cadastro da empresa (BusinessAutoSubscriptionObserver), com o teste já vencido.
    $this->sub = (int) DB::table('subscriptions')->insertGetId(['business_id' => $this->cliente, 'package_id' => $pacote, 'paid_via' => 'paymentgateway_pix_automatico', 'trial_end_date' => now()->subDay()->toDateString(),
        'status' => 'waiting', 'package_price' => 100, 'package_details' => '[]', 'created_id' => 1, 'created_at' => now(), 'updated_at' => now()]);

    $this->contrato = function (string $documento, string $situacao = 'active', ?int $empresa = null): int {
        $empresa ??= $this->cobra;
        $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $empresa, 'type' => 'customer', 'name' => 'Cliente de mentira', 'mobile' => '0', 'tax_number' => $documento, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $empresa, 'contact_id' => $contato, 'status' => $situacao, 'start_date' => today()->toDateString(), 'next_due_date' => today()->toDateString(),
            'billing_anchor_date' => today()->toDateString(), 'payment_method' => 'boleto', 'metadata' => json_encode(['valor' => '100.00', 'ciclo' => 'mensal']), 'created_at' => now(), 'updated_at' => now()]);
    };
});

it('UC-EMP-29 · quem tem contrato de mensalidade recebe uma cobrança só, mesmo com o teste do cadastro vencido', function () {
    $contrato = ($this->contrato)(vsprintf('%s%s.%s%s%s.%s%s%s/%s%s%s%s-%s%s', str_split($this->cnpj))); // o CNPJ casa pelos dígitos
    $gateway = Mockery::mock(PaymentGatewayContract::class);
    $gateway->shouldReceive('for')->andReturnSelf();
    $gateway->shouldNotReceive('emitirPixAutomatico');
    app()->instance(PaymentGatewayContract::class, $gateway);

    foreach ([1, 2] as $vez) { // as duas rotinas da noite, e a noite seguinte repetida
        app(InvoiceGeneratorService::class)->run($this->cobra, today()->toDateString(), somenteSubscriptions: [$contrato]);
        $this->artisan('paymentgateway:emit-trial-expired')->expectsOutputToContain("Sub #{$this->sub} biz={$this->cliente}: já paga a mensalidade por contrato — skip");
    }

    expect(DB::table('rb_invoices')->where('subscription_id', $contrato)->count())->toBe(1)
        ->and((float) DB::table('rb_invoices')->where('subscription_id', $contrato)->sum('valor'))->toBe(100.0)
        ->and(DB::table('subscriptions')->where('id', $this->sub)->value('payment_transaction_id'))->toBeNull();
});

it('UC-EMP-30 · sem contrato valendo, o fim do teste continua sendo cobrado', function (?string $documento, string $situacao) {
    $documento === null || ($this->contrato)($documento, $situacao);

    expect(app(SituacaoPagamento::class)->temContrato($this->cliente))->toBeFalse();
    $this->artisan('paymentgateway:emit-trial-expired', ['--dry-run' => true])->expectsOutputToContain("Sub #{$this->sub} biz={$this->cliente}: WOULD emit");
})->with(['nenhum contrato' => [null, 'active'], 'contrato cancelado' => ['12345678000195', 'canceled'], 'contrato de outro CNPJ' => ['98765432000198', 'active']]);

it('UC-EMP-31 · contrato pausado ou em atraso conta, e o de uma empresa qualquer que não cobra mensalidade não conta', function () {
    $tem = fn () => app(SituacaoPagamento::class)->temContrato($this->cliente);
    ($this->contrato)($this->cnpj, 'active', $this->cliente); // a própria empresa-cliente vendendo para o mesmo CNPJ
    expect($tem())->toBeFalse();
    $id = ($this->contrato)($this->cnpj, 'past_due');
    expect($tem())->toBeTrue();
    DB::table('rb_subscriptions')->where('id', $id)->update(['status' => 'paused']);
    expect($tem())->toBeTrue();

    ($this->contrato)('', 'active');
    DB::table('business')->where('id', $this->cliente)->update(['cnpj' => null]); // sem CNPJ não há como saber
    expect($tem())->toBeFalse();
});

it('UC-EMP-32 · contrato que nasce depois da cobrança do fim do teste: nenhuma outra cobrança do teste sai, nem no mês seguinte', function () {
    $gateway = Mockery::mock(PaymentGatewayContract::class);
    $gateway->shouldReceive('for')->andReturnSelf();
    $gateway->shouldReceive('emitirPixAutomatico')->once()->andReturnUsing(function (EmitirCobrancaInput $i) {
        $id = (int) DB::table('cobrancas')->insertGetId(['business_id' => $i->businessId, 'gateway_external_id' => 'rec-'.uniqid(), 'tipo' => 'pix_recv', 'status' => 'emitida', 'valor_centavos' => $i->valorCentavos,
            'vencimento' => $i->vencimento->format('Y-m-d'), 'descricao' => 'Fim do teste', 'origem_type' => $i->origemType, 'origem_id' => $i->origemId, 'idempotency_key' => $i->idempotencyKey, 'created_at' => now(), 'updated_at' => now()]);

        return new CobrancaEmitidaResult($id, 'rec', 'pix_recv', new DateTimeImmutable());
    });
    app()->instance(PaymentGatewayContract::class, $gateway);
    $doTeste = fn () => DB::table('cobrancas')->where('origem_type', 'subscription_license')->where('origem_id', $this->sub);

    $this->travelTo(today()->startOfMonth()->addDays(9)->setTime(8, 0));
    DB::table('subscriptions')->where('id', $this->sub)->update(['trial_end_date' => now()->subDay()->toDateString()]);
    $this->artisan('paymentgateway:emit-trial-expired')->assertExitCode(0);
    expect($doTeste()->count())->toBe(1);

    $contrato = ($this->contrato)($this->cnpj);
    foreach ([1, 2] as $vez) {
        app(InvoiceGeneratorService::class)->run($this->cobra, today()->toDateString(), somenteSubscriptions: [$contrato]);
        $this->artisan('paymentgateway:emit-trial-expired')->assertExitCode(0);
    }
    $this->travelTo(now()->addMonthNoOverflow());
    $this->artisan('paymentgateway:emit-trial-expired')->expectsOutputToContain("Sub #{$this->sub} biz={$this->cliente}: já paga a mensalidade por contrato — skip");

    // A cobrança que saiu antes do contrato segue aberta: cancelar sozinha é decisão pendente, por isso não é afirmada aqui.
    expect($doTeste()->count())->toBe(1)->and((int) $doTeste()->value('valor_centavos'))->toBe(10000)
        ->and(DB::table('rb_invoices')->where('subscription_id', $contrato)->count())->toBe(1);
});

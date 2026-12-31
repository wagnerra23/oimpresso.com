<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\Officeimpresso\Services\SituacaoPagamento;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\ReconciliarCobrancaService;
use Modules\RecurringBilling\Models\Subscription;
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
    // A cobrança que já tinha saído cai na rodada seguinte, uma vez só (UC-EMP-33 prova o pedido ao banco).
    $gateway->shouldReceive('cancelar')->once()->andReturnUsing(fn (Cobranca $c) => $c->update(['status' => 'cancelada']));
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

    expect($doTeste()->count())->toBe(1)->and($doTeste()->value('status'))->toBe('cancelada')
        ->and(DB::table('rb_invoices')->where('subscription_id', $contrato)->count())->toBe(1);
});

/**
 * O contrato nasce depois da cobrança do fim do teste (decisão [W] 2026-12-31): aberta cai no banco, paga fica como está e a
 * equipe é avisada. O banco é simulado por HTTP, com o driver de verdade.
 */
function cenarioDoTeste(object $t): void
{
    $t->banco = (object) ['situacao' => 'CRIADA', 'cancelamento' => 200];
    $t->pedidos = new ArrayObject();
    Http::fake(function (Request $r) use ($t) {
        if (str_contains($r->url(), '/oauth/')) {
            return Http::response(['access_token' => 'tk'], 200);
        }
        if ($r->method() === 'PATCH') {
            $t->pedidos[] = [basename($r->url()), $r['status']];

            return Http::response([], $t->banco->cancelamento);
        }

        return Http::response(['status' => $t->banco->situacao], 200);
    });
    // SUPERADMIN: a credencial de mentira da operadora, dentro da transação desfeita.
    $t->cred = PaymentGatewayCredential::withoutGlobalScopes()->where('business_id', 1)->where('gateway_key', 'bcb_pix')->where('ambiente', 'sandbox')->firstOrFail();
    $t->cred->update(['config_json' => ['client_id' => 'x', 'client_secret' => 'x', 'base_url' => 'https://psp.fake.local']]);

    $t->cobrancaDoTeste = fn (string $status = 'emitida', array $mais = []): int => (int) DB::table('cobrancas')->insertGetId($mais + ['business_id' => 1, 'payment_gateway_credential_id' => $t->cred->id,
        'gateway_external_id' => 'RR'.uniqid(), 'tipo' => 'pix_recv', 'status' => $status, 'valor_centavos' => 10000, 'vencimento' => today()->addDays(7)->toDateString(), 'descricao' => 'Fim do teste',
        'origem_type' => 'subscription_license', 'origem_id' => $t->sub, 'idempotency_key' => 'onda5b-sub-'.$t->sub.'-'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    // O contrato pelo caminho de verdade: o model, como o funil, a tela e a planilha fazem.
    $t->contratoNasce = function (?string $documento = null, string $situacao = 'active', ?int $empresa = null) use ($t): Subscription {
        $empresa ??= $t->cobra;
        $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $empresa, 'type' => 'customer', 'name' => 'Cliente de mentira', 'mobile' => '0', 'tax_number' => $documento ?? $t->cnpj, 'created_by' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return Subscription::query()->create(['business_id' => $empresa, 'contact_id' => $contato, 'status' => $situacao, 'start_date' => today(), 'next_due_date' => today(), 'billing_anchor_date' => today(),
            'payment_method' => 'boleto', 'metadata' => ['valor' => '100.00', 'ciclo' => 'mensal']]);
    };
    $t->status = fn (int $id): string => (string) DB::table('cobrancas')->where('id', $id)->value('status');
    $t->avisos = fn () => DB::table('mcp_alertas_eventos')->where('tipo', 'cobranca_teste_e_contrato');
}

it('UC-EMP-33 [V0] contrato nasce com a cobrança do teste em aberto: ela cai no banco e o cliente fica devendo 100,00, não 200,00', function (string $status) {
    cenarioDoTeste($this);
    $id = ($this->cobrancaDoTeste)($status);
    $externo = DB::table('cobrancas')->where('id', $id)->value('gateway_external_id');

    $contrato = ($this->contratoNasce)();
    app(InvoiceGeneratorService::class)->run($this->cobra, today()->toDateString(), somenteSubscriptions: [(int) $contrato->id]);

    expect(($this->status)($id))->toBe('cancelada')
        ->and($this->pedidos->getArrayCopy())->toBe([[$externo, 'CANCELADA']]);

    // Dois caminhos: somar o que segue aberto, e tirar do total emitido o que foi cancelado.
    $fatura = (int) round(100 * (float) DB::table('rb_invoices')->where('subscription_id', $contrato->id)->sum('valor'));
    $doTeste = fn () => DB::table('cobrancas')->where('origem_type', 'subscription_license')->where('origem_id', $this->sub);
    $aberto = $fatura + (int) $doTeste()->whereIn('status', ['pending', 'emitida', 'vencida'])->sum('valor_centavos');
    $emitidoMenosCancelado = $fatura + (int) $doTeste()->sum('valor_centavos') - (int) $doTeste()->where('status', 'cancelada')->sum('valor_centavos');
    expect($aberto)->toBe(10000)->and($emitidoMenosCancelado)->toBe(10000);

    $this->artisan('paymentgateway:emit-trial-expired');
    expect($this->pedidos)->toHaveCount(1); // a rodada da manhã não pede de novo
})->with(['emitida', 'vencida', 'pending']);

it('UC-EMP-34 [V0] a cobrança do teste cancelada é paga mesmo assim: vira pagamento sem destino, uma vez, e a licença não muda', function () {
    cenarioDoTeste($this);
    $id = ($this->cobrancaDoTeste)();
    ($this->contratoNasce)();
    expect(($this->status)($id))->toBe('cancelada');

    foreach ([1, 2] as $vez) {
        // SUPERADMIN: aviso do banco, sem sessão; a cobrança é da operadora.
        app(ReconciliarCobrancaService::class)->marcarPaga(Cobranca::withoutGlobalScopes()->findOrFail($id), 1, 10000, new DateTimeImmutable());
    }

    $pendencias = DB::table('fin_pagamentos_sem_destino')->where('business_id', 1)->where('cobranca_id', $id);
    expect($pendencias->count())->toBe(1)->and((float) $pendencias->sum('valor_pago'))->toBe(100.0)
        ->and((int) DB::table('cobrancas')->where('id', $id)->value('valor_pago_centavos'))->toBe(10000)
        ->and(DB::table('subscriptions')->where('id', $this->sub)->value('status'))->toBe('waiting');

    $this->artisan('paymentgateway:emit-trial-expired');
    expect(($this->avisos)()->count())->toBe(0); // já está na fila de decisão: não avisa de novo por outro caminho
});

it('UC-EMP-35 [V0] cobrança do teste já paga: nada muda nela, nenhum pedido de cancelar, e a equipe é avisada uma vez', function (string $status, string $noBanco) {
    cenarioDoTeste($this);
    $this->banco->situacao = $noBanco;
    $id = ($this->cobrancaDoTeste)($status, $status === 'paga' ? ['valor_pago_centavos' => 10000, 'paga_em' => now()] : []);
    $antes = (array) DB::table('cobrancas')->where('id', $id)->first();

    ($this->contratoNasce)();
    $this->artisan('paymentgateway:emit-trial-expired');

    $aviso = ($this->avisos)()->get();
    expect((array) DB::table('cobrancas')->where('id', $id)->first())->toBe($antes)
        ->and($this->pedidos)->toHaveCount(0)
        ->and($aviso)->toHaveCount(1)
        ->and($aviso[0]->business_id)->toBeNull() // aviso com empresa dona poderia aparecer para o cliente
        ->and($aviso[0]->descricao)->toContain("#{$id}")->not->toContain($this->cnpj)->not->toContain('100,00');
})->with(['paga aqui' => ['paga', 'CONCLUIDA'], 'paga só no banco' => ['emitida', 'CONCLUIDA']]);

it('UC-EMP-36 [V0] banco fora do ar: o contrato nasce, a cobrança segue em aberto e a rodada da manhã cancela', function () {
    cenarioDoTeste($this);
    $id = ($this->cobrancaDoTeste)();
    $this->banco->cancelamento = 503;
    Queue::fake();
    $contrato = ($this->contratoNasce)();
    expect($contrato->exists)->toBeTrue();
    Queue::assertPushedOn('paymentgateway', \Modules\PaymentGateway\Jobs\CancelarCobrancaDoTesteJob::class);

    $job = new \Modules\PaymentGateway\Jobs\CancelarCobrancaDoTesteJob($this->cobra, (int) $contrato->contact_id);
    expect(fn () => app()->call([$job, 'handle']))->toThrow(RuntimeException::class);
    expect(($this->status)($id))->toBe('emitida');

    $this->banco->cancelamento = 200;
    $this->artisan('paymentgateway:emit-trial-expired', ['--dry-run' => true]);
    expect(($this->status)($id))->toBe('emitida');
    $this->artisan('paymentgateway:emit-trial-expired')->assertExitCode(0);
    expect(($this->status)($id))->toBe('cancelada');
});

it('UC-EMP-37 [T0] o que não é a cobrança do teste deste cliente continua como estava', function (Closure $nasce) {
    cenarioDoTeste($this);
    $id = ($this->cobrancaDoTeste)('emitida', $nasce($this) ?? []);

    $this->artisan('paymentgateway:emit-trial-expired');
    expect(($this->status)($id))->toBe('emitida')->and($this->pedidos)->toHaveCount(0)->and(($this->avisos)()->count())->toBe(0);
})->with([
    'contrato de outro CNPJ' => [function (object $t) { ($t->contratoNasce)('98765432000198'); }],
    'contrato que já nasce cancelado' => [function (object $t) { ($t->contratoNasce)(null, 'canceled'); }],
    'contrato de empresa que não cobra mensalidade' => [function (object $t) { ($t->contratoNasce)(null, 'active', $t->cliente); }],
    'compra que o cliente fez na tela' => [function (object $t) { ($t->contratoNasce)(); return ['idempotency_key' => 'onda5-sub-'.$t->sub]; }],
]);

it('UC-EMP-38 a contagem mostra quem tem as duas, só com números de identificação, e não muda nada', function () {
    cenarioDoTeste($this);
    Queue::fake();
    $aberta = ($this->cobrancaDoTeste)();
    $paga = ($this->cobrancaDoTeste)('paga');
    ($this->cobrancaDoTeste)('emitida', ['idempotency_key' => 'onda5-sub-'.$this->sub]);
    $foto = fn () => [DB::table('cobrancas')->orderBy('id')->get()->toJson(), DB::table('mcp_alertas_eventos')->count(), DB::table('rb_subscriptions')->count()];
    $contar = function (): array {
        Illuminate\Support\Facades\Artisan::call('paymentgateway:teste-e-contrato', ['--json' => true]);
        $texto = Illuminate\Support\Facades\Artisan::output();
        expect($texto)->not->toContain($this->cnpj)->not->toContain('Cliente de mentira')->not->toContain('10000');

        return json_decode($texto, true, flags: JSON_THROW_ON_ERROR);
    };
    $sem = $contar();
    ($this->contratoNasce)();
    $antes = $foto();
    $com = $contar();

    expect(array_column($sem['lista'], 'cobranca'))->not->toContain($aberta)
        ->and($com['clientes_com_as_duas'] - $sem['clientes_com_as_duas'])->toBe(1) // um cliente, com três cobranças
        ->and($com['em_aberto'] - $sem['em_aberto'])->toBe(1)
        ->and($com['pagas'] - $sem['pagas'])->toBe(1)
        ->and($com['compras_na_tela'] - $sem['compras_na_tela'])->toBe(1)
        ->and(array_column($com['lista'], 'cobranca'))->toContain($aberta, $paga)
        ->and($foto())->toBe($antes);
    Http::assertNothingSent();
});

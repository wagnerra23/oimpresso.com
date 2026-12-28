<?php

declare(strict_types=1);

// @covers-us US-RB-071

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Events\CobrancaVencida;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;
use Modules\Superadmin\Listeners\OnCobrancaPagaUpdateSubscription;
use Modules\Superadmin\Listeners\OnCobrancaVencidaBloqueaSubscription;
use Modules\Superadmin\Services\SubscriptionLifecycleService;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** UC-SAASS-19 — quem foi bloqueado por atraso e paga volta a usar. Pagador fictício: tenant 99. */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do Superadmin (MySQL).');
    }
    $this->pagador = (int) $this->seededSupportClientTenant()->id;
    $pacote = Package::create(['name' => 'Ficticio '.uniqid(), 'description' => 'x', 'location_count' => 1, 'user_count' => 5, 'product_count' => 1,
        'invoice_count' => 1, 'interval' => 'months', 'interval_count' => 1, 'trial_days' => 0, 'price' => 10, 'is_active' => 1, 'sort_order' => 999,
        'is_private' => 0, 'is_one_time' => 0]);
    $this->licenca = fn (string $status): Subscription => Subscription::create(['business_id' => $this->pagador, 'package_id' => $pacote->id,
        'paid_via' => 'paymentgateway_boleto', 'start_date' => '2026-01-01', 'end_date' => '2026-02-01', 'trial_end_date' => null, 'status' => $status,
        'package_price' => 10, 'package_details' => ['name' => 'Ficticio'], 'created_id' => 1]);
    $this->atrasa = fn (Subscription $s) => (new OnCobrancaVencidaBloqueaSubscription())->handle(new CobrancaVencida(cobrancaId: 9999201, businessId: 1,
        diasVencido: 5, vencimentoOriginal: new DateTimeImmutable('2026-02-01'), occurredAt: new DateTimeImmutable(),
        origemType: 'subscription_license', origemId: $s->id));
    $this->paga = fn (Subscription $s) => (new OnCobrancaPagaUpdateSubscription())->handle(new CobrancaPaga(cobrancaId: 9999202, businessId: 1,
        valorPagoCentavos: 1000, pagaEm: new DateTimeImmutable(), formaPagamento: 'boleto', occurredAt: new DateTimeImmutable(), payerCpfCnpj: null,
        origemType: 'subscription_license', origemId: $s->id));
    $this->bloqueado = fn (): bool => (bool) DB::table('business')->where('id', $this->pagador)->value('officeimpresso_bloqueado');
});

it('UC-SAASS-19 · bloqueado por atraso que paga volta a usar, com a licença aprovada a partir de hoje', function () {
    $s = ($this->licenca)('approved');
    ($this->atrasa)($s);
    expect(($this->bloqueado)())->toBeTrue()->and($s->fresh()->status)->toBe('declined');

    ($this->paga)($s);

    expect(($this->bloqueado)())->toBeFalse()->and($s->fresh()->status)->toBe('approved')
        ->and($s->fresh()->start_date->toDateString())->toBe(now()->toDateString())
        ->and($s->fresh()->end_date->isFuture())->toBeTrue();
});

it('UC-SAASS-19 · o pagamento não ressuscita licença cancelada, e o botão Aprovar segue recusando a negada', function () {
    $cancelada = ($this->licenca)('cancelled');
    ($this->paga)($cancelada);
    expect($cancelada->fresh()->status)->toBe('cancelled');

    $negada = ($this->licenca)('declined');
    expect(app(SubscriptionLifecycleService::class)->approve($negada))->toBeFalse()->and($negada->fresh()->status)->toBe('declined');
});

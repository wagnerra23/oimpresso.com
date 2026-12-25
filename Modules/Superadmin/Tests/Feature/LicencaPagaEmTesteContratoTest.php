<?php

declare(strict_types=1);

// @covers-us US-RB-075

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;
use Modules\Superadmin\Listeners\OnCobrancaPagaUpdateSubscription;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** UC-SAASS-20 e 21 — empresa em teste usa os módulos, e a mensalidade seguinte estende a licença. Valem para a licença nova; a de antes só com a chave. */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do Superadmin (MySQL).');
    }
    Carbon::setTestNow('2031-01-10 09:00:00');
    $this->biz = (int) $this->seededSupportClientTenant()->id;
    DB::table('subscriptions')->where('business_id', $this->biz)->delete();
    $pacote = Package::create(['name' => 'Ficticio '.uniqid(), 'description' => 'x', 'location_count' => 1, 'user_count' => 5, 'product_count' => 1, 'invoice_count' => 1, 'interval' => 'months',
        'interval_count' => 1, 'trial_days' => 15, 'price' => 10, 'is_active' => 1, 'sort_order' => 999, 'is_private' => 0, 'is_one_time' => 0]);
    $this->licenca = fn (array $x): Subscription => Subscription::create($x + ['business_id' => $this->biz, 'package_id' => $pacote->id, 'paid_via' => 'paymentgateway_pix_automatico', 'start_date' => null,
        'end_date' => null, 'trial_end_date' => '2031-01-25', 'status' => 'waiting', 'package_price' => 10, 'package_details' => ['name' => 'Ficticio', 'recurringbilling_module' => 1], 'created_id' => 1]);
    $this->paga = fn (Subscription $s, int $cobranca, int $centavos = 1000) => (new OnCobrancaPagaUpdateSubscription())->handle(new CobrancaPaga(cobrancaId: $cobranca, businessId: 1, valorPagoCentavos: $centavos,
        pagaEm: new DateTimeImmutable(), formaPagamento: 'pix', occurredAt: new DateTimeImmutable(), payerCpfCnpj: null, origemType: 'subscription_license', origemId: $s->id));
    $this->fim = fn (): ?string => ($d = DB::table('subscriptions')->where('business_id', $this->biz)->where('status', 'approved')->max('end_date')) === null ? null : substr((string) $d, 0, 10);
});
afterEach(fn () => Carbon::setTestNow());

it('UC-SAASS-20 · empresa nova em teste usa os módulos do pacote até o fim do teste; a de antes, só com a chave', function () {
    $antiga = ($this->licenca)(['regras_novas' => null]);
    $tem = fn (): bool => (int) (\Modules\Superadmin\Services\LicencaDaEmpresa::vigente($this->biz)?->package_details['recurringbilling_module'] ?? 0) === 1;
    expect($tem())->toBeFalse();
    config(['superadmin_licencas.teste_com_modulos' => true]);
    expect($tem())->toBeTrue();
    config(['superadmin_licencas.teste_com_modulos' => false]);
    $antiga->delete();
    ($this->licenca)([]);
    expect($tem())->toBeTrue();
    Carbon::setTestNow('2031-01-26 09:00:00');
    expect($tem())->toBeFalse();
});

it('UC-SAASS-21 · a mensalidade seguinte, paga, estende a licença uma vez; valor diferente não conta; a de antes, só com a chave', function () {
    $antiga = ($this->licenca)(['regras_novas' => null]);
    ($this->paga)($antiga, 9999311);
    ($this->paga)($antiga, 9999312);
    expect(($this->fim)())->toBe('2031-02-10');
    $antiga->delete();
    DB::table('subscriptions')->where('business_id', $this->biz)->delete();

    $s = ($this->licenca)([]);
    ($this->paga)($s, 9999301);
    expect(($this->fim)())->toBe('2031-02-10');
    ($this->paga)($s, 9999301);
    ($this->paga)($s, 9999303, 500);
    expect(($this->fim)())->toBe('2031-02-10');
    ($this->paga)($s, 9999302);
    ($this->paga)($s, 9999302);
    $periodos = DB::table('subscriptions')->where('business_id', $this->biz)->orderBy('id')->get(['start_date', 'end_date'])->map(fn ($p) => [substr((string) $p->start_date, 0, 10), substr((string) $p->end_date, 0, 10)])->all();
    expect($periodos)->toHaveCount(2)->and($periodos[0])->toBe(['2031-01-10', '2031-02-10'])->and($periodos[1][1])->toBeGreaterThanOrEqual('2031-03-10');
});

// @covers-us US-RB-079
it('UC-SAASS-22 · dois pagamentos diferentes no mesmo instante dão dois períodos seguidos, e não dois iguais', function () {
    $s = ($this->licenca)([]);
    ($this->paga)($s, 9999401);
    // O outro pagamento grava o período dele enquanto este espera a vez de travar a empresa.
    $outro = false;
    DB::listen(function ($q) use (&$outro, $s): void {
        if (! $outro && str_contains($q->sql, 'for update') && str_contains($q->sql, '`business`')) {
            $outro = true;
            DB::table('subscriptions')->insert((array) DB::table('subscriptions')->where('id', $s->id)->select(['business_id', 'package_id', 'package_price', 'package_details', 'created_id', 'status', 'paid_via'])->first()
                + ['start_date' => '2031-02-11', 'end_date' => '2031-03-11', 'payment_transaction_id' => '9999402', 'regras_novas' => 1]);
        }
    });
    ($this->paga)($s->fresh(), 9999403);
    expect($outro)->toBeTrue()->and(($this->fim)())->toBe('2031-04-12');
});

// @covers-us US-RB-075
it('UC-SAASS-23 · empresa em teste vende, cadastra e vê o período: o limite do plano conta desde o início do teste', function () {
    $s = ($this->licenca)(['package_details' => ['name' => 'Ficticio', 'location_count' => 50, 'user_count' => 500, 'product_count' => 1, 'invoice_count' => 1]]);
    DB::table('system')->updateOrInsert(['key' => 'superadmin_version'], ['value' => '1.0']);
    $util = new \App\Utils\ModuleUtil();
    foreach (['locations', 'users', 'products', 'invoices'] as $tipo) {
        expect($util->isQuotaAvailable($tipo, $this->biz))->toBeTrue($tipo);
    }
    expect($util->isQuotaAvailable('products', $this->biz, 1))->toBeFalse();
    $vigente = \Modules\Superadmin\Services\LicencaDaEmpresa::vigente($this->biz);
    expect($util->getResourceCount($this->biz, $vigente))->toBeArray()
        ->and([$vigente->start_date->toDateString(), $vigente->end_date->toDateString()])->toBe(['2031-01-10', '2031-01-25']);

    // As datas são só para contar e mostrar: gravar outra coisa na licença não a transforma em paga.
    $vigente->package_details = ['name' => 'Ficticio', 'novo_module' => 1];
    $vigente->save();
    $gravada = DB::table('subscriptions')->find($s->id);
    expect([$gravada->start_date, $gravada->end_date, $gravada->status])->toBe([null, null, 'waiting'])->and($gravada->package_details)->toContain('novo_module');
});

// @covers-us US-SUPER-003
it('UC-SAMA-13 · cancelada vale até o último dia pago; por falta de pagamento, ou cancelada antes da regra, não', function () {
    $servico = app(\Modules\Superadmin\Services\SubscriptionLifecycleService::class);
    $vigente = fn (): ?int => \Modules\Superadmin\Services\LicencaDaEmpresa::vigente($this->biz)?->id;
    $paga = ['status' => 'approved', 'start_date' => '2031-01-01', 'end_date' => '2031-01-31', 'trial_end_date' => null];

    $s = ($this->licenca)($paga);
    expect($servico->cancel($s, 'preco'))->toBeTrue()->and($s->fresh()->status)->toBe('cancelled')->and($vigente())->toBe($s->id);
    expect(app(\App\Contracts\Acesso\PlanoDaEmpresa::class)->limites($this->biz))->not->toBe([]);
    Carbon::setTestNow('2031-01-31 23:00:00');
    expect($vigente())->toBe($s->id);
    Carbon::setTestNow('2031-02-01 00:10:00');
    expect($vigente())->toBeNull();

    Carbon::setTestNow('2031-01-10 09:00:00');
    $nova = ($this->licenca)($paga);
    expect($vigente())->toBe($nova->id);
    $nova->forceDelete();
    $s->forceDelete();

    $deve = ($this->licenca)($paga);
    $servico->cancel($deve, 'inadimplencia');
    expect($vigente())->toBeNull();
    // A que já não valia não volta a valer por ter sido cancelada com outro motivo.
    foreach (['declined', 'waiting'] as $situacao) {
        $parada = ($this->licenca)(['status' => $situacao] + $paga);
        expect($servico->cancel($parada, 'sem_uso'))->toBeTrue()->and($vigente())->toBeNull($situacao);
        $parada->forceDelete();
    }
    ($this->licenca)(['status' => 'cancelled'] + $paga);
    expect($vigente())->toBeNull();
});

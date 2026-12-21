<?php

declare(strict_types=1);
// Cobre UC-RBSUB-19 (resources/js/Pages/RecurringBilling/Index.casos.md · CU-RB-04).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\RecurringBilling\Http\Controllers\RecurringBillingController;
use Modules\RecurringBilling\Http\Presenters\SubscriptionIndexPresenter;
use Modules\RecurringBilling\Http\Requests\UpdateAssinaturaRequest;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Repositories\SubscriptionRepository;
use Modules\RecurringBilling\Services\AssinaturaCobrancaService;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Licenças do Office Impresso contratadas na assinatura (decisão [W] 2026-12-21).
 * Contrato: rb_subscriptions.licencas_contratadas, null = não informado. Não é cobrança:
 * gravar só as licenças não passa pelo serviço de cobrança e não muda metadata.valor.
 * Tenant 98 contra o 99 (ADR 0358), nunca o 4. ⚠️ SKIP fora do MySQL: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do RecurringBilling (MySQL).');
    }
    $this->biz = $this->seededTenant();
    $this->b99 = $this->seededSupportClientTenant();
    $this->user = $this->usuarioComPermissoes(['recurringbilling.subscriptions.manage'], $this->biz);
    $this->actingAs($this->user);
    session(['user.business_id' => (int) $this->biz->id, 'user.id' => $this->user->id, 'business.id' => (int) $this->biz->id]);
});

function licAssinatura(int $biz, string $status = 'active'): int
{
    $owner = (int) DB::table('business')->where('id', $biz)->value('owner_id');
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer',
        'name' => 'Cliente LIC '.uniqid(), 'mobile' => '', 'contact_id' => 'LIC-'.uniqid(),
        'created_by' => $owner, 'created_at' => now(), 'updated_at' => now()]);

    return (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $biz, 'plan_id' => null,
        'contact_id' => $contato, 'status' => $status, 'start_date' => '2031-03-01',
        'next_due_date' => '2031-04-01', 'billing_anchor_date' => '2031-04-01', 'payment_method' => 'boleto',
        'canceled_at' => $status === 'canceled' ? now() : null,
        'metadata' => json_encode(['valor' => 187.43, 'ciclo' => 'mensal']),
        'created_at' => now(), 'updated_at' => now()]);
}

function licUpdate(int $id, array $dados)
{
    $r = UpdateAssinaturaRequest::create("/recurring-billing/{$id}", 'PUT', $dados, [], [], ['HTTP_ACCEPT' => 'application/json']);
    $r->setUserResolver(fn () => auth()->user());
    $r->setRedirector(app('redirect'));
    $r->setContainer(app())->validateResolved();

    return (new RecurringBillingController(new SubscriptionRepository()))
        ->update($r, $id, app(AssinaturaCobrancaService::class));
}

function licLinha(int $id): object
{
    return DB::table('rb_subscriptions')->where('id', $id)->first(['licencas_contratadas', 'metadata']);
}

it('UC-RBSUB-19 · editar só as licenças grava o número sem mexer no valor', function () {
    $id = licAssinatura((int) $this->biz->id);

    $resp = licUpdate($id, ['licencas_contratadas' => 5]);

    $linha = licLinha($id);
    expect($resp->getStatusCode())->toBe(200)
        ->and((int) $linha->licencas_contratadas)->toBe(5)
        ->and((string) json_decode((string) $linha->metadata, true)['valor'])->toBe('187.43');
});

it('UC-RBSUB-19 · campo vazio volta para não informado (null)', function () {
    $id = licAssinatura((int) $this->biz->id);
    DB::table('rb_subscriptions')->where('id', $id)->update(['licencas_contratadas' => 3]);

    licUpdate($id, ['licencas_contratadas' => null]);

    expect(licLinha($id)->licencas_contratadas)->toBeNull();
});

it('UC-RBSUB-19 · licenças junto com valor gravam os dois', function () {
    $id = licAssinatura((int) $this->biz->id);

    licUpdate($id, ['valor' => 210.5, 'ciclo' => 'mensal', 'forma_pagamento' => 'boleto', 'licencas_contratadas' => 7]);

    $linha = licLinha($id);
    expect((int) $linha->licencas_contratadas)->toBe(7)
        ->and((string) json_decode((string) $linha->metadata, true)['valor'])->toBe('210.5');
});

it('UC-RBSUB-19 · zero, negativo e fracionado são recusados', function (mixed $valor) {
    $id = licAssinatura((int) $this->biz->id);

    expect(fn () => licUpdate($id, ['licencas_contratadas' => $valor]))->toThrow(ValidationException::class);
    expect(licLinha($id)->licencas_contratadas)->toBeNull();
})->with([0, -2, 2.5]);

it('UC-RBSUB-19 · assinatura cancelada recusa com 422', function () {
    $id = licAssinatura((int) $this->biz->id, 'canceled');

    $resp = licUpdate($id, ['licencas_contratadas' => 4]);

    expect($resp->getStatusCode())->toBe(422)
        ->and(licLinha($id)->licencas_contratadas)->toBeNull();
});

it('UC-RBSUB-19 · assinatura de outra empresa dá 404 e não grava', function () {
    $alheia = licAssinatura((int) $this->b99->id);

    try {
        licUpdate($alheia, ['licencas_contratadas' => 9]);
        $status = 200;
    } catch (HttpException $e) {
        $status = $e->getStatusCode();
    }

    expect($status)->toBe(404)
        ->and(licLinha($alheia)->licencas_contratadas)->toBeNull();
});

it('UC-RBSUB-19 · a linha da carteira devolve licencas, null quando não informado', function () {
    $com = licAssinatura((int) $this->biz->id);
    $sem = licAssinatura((int) $this->biz->id);
    DB::table('rb_subscriptions')->where('id', $com)->update(['licencas_contratadas' => 6]);

    $linha = fn (int $id) => SubscriptionIndexPresenter::toListRow(Subscription::withoutGlobalScopes()->findOrFail($id)); // SUPERADMIN: teste lê a linha crua

    expect($linha($com)['licencas'])->toBe(6)
        ->and($linha($sem)['licencas'])->toBeNull();
});

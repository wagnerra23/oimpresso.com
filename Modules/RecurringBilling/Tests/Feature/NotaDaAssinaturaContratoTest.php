<?php

declare(strict_types=1);
// Cobre UC-RBSUB-13 (resources/js/Pages/RecurringBilling/Index.casos.md · CU-RB-02 / CU-RB-04).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\RecurringBilling\Http\Controllers\RecurringBillingController;
use Modules\RecurringBilling\Http\Presenters\SubscriptionIndexPresenter;
use Modules\RecurringBilling\Http\Requests\StoreAssinaturaRequest;
use Modules\RecurringBilling\Http\Requests\UpdateAssinaturaRequest;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Repositories\SubscriptionRepository;
use Modules\RecurringBilling\Services\AssinaturaCobrancaService;
use Symfony\Component\HttpKernel\Exception\HttpException;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Nota fiscal configurada na própria assinatura (pedido [E] 2026-12-18 — como no Asaas).
 * Contrato: rb_subscriptions.metadata.nota = {tipo: nfse|nfe|none, servico, descricao};
 * chave ausente = herda do plano. Este chip só GRAVA e MOSTRA; a emissão lê a chave em outro lugar.
 *
 * VALOR: a nota não mexe em valor — `metadata.valor` igual antes e depois em todo caso de edição.
 * Tenant 98 contra o 99 (ADR 0358), nunca o 4. ⚠️ SKIP fora do MySQL: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do RecurringBilling (MySQL).');
    }
    $this->biz = $this->seededTenant();
    $this->b99 = $this->seededSupportClientTenant();
    $this->user = $this->usuarioComPermissoes(['recurringbilling.subscriptions.manage'], $this->biz);
    ndaComoEmpresa($this->user, (int) $this->biz->id);
});

function ndaComoEmpresa($user, int $biz): void
{
    test()->actingAs($user);
    session(['user.business_id' => $biz, 'user.id' => $user->id, 'business.id' => $biz]);
}

function ndaContato(int $biz): int
{
    $owner = (int) DB::table('business')->where('id', $biz)->value('owner_id');

    return (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer',
        'name' => 'Cliente NDA '.uniqid(), 'mobile' => '', 'contact_id' => 'NDA-'.uniqid(),
        'created_by' => $owner, 'created_at' => now(), 'updated_at' => now()]);
}

function ndaAssinatura(int $biz, ?int $plano = null, array $meta = []): int
{
    return (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $biz, 'plan_id' => $plano,
        'contact_id' => ndaContato($biz), 'status' => 'active', 'start_date' => '2031-03-01',
        'next_due_date' => '2031-04-01', 'billing_anchor_date' => '2031-04-01', 'payment_method' => 'boleto',
        'metadata' => json_encode(['valor' => 187.43, 'ciclo' => 'mensal'] + $meta),
        'created_at' => now(), 'updated_at' => now()]);
}

function ndaMeta(int $id): array
{
    return json_decode((string) DB::table('rb_subscriptions')->where('id', $id)->value('metadata'), true);
}

function ndaStoreRequest(array $dados): StoreAssinaturaRequest
{
    $r = StoreAssinaturaRequest::create('/recurring-billing', 'POST', $dados);
    $r->setUserResolver(fn () => auth()->user());
    $r->setRedirector(app('redirect'));
    $r->setContainer(app())->validateResolved();

    return $r;
}

function ndaUpdate(int $id, array $dados)
{
    $r = UpdateAssinaturaRequest::create("/recurring-billing/{$id}", 'PUT', $dados, [], [], ['HTTP_ACCEPT' => 'application/json']);
    $r->setUserResolver(fn () => auth()->user());
    $r->setRedirector(app('redirect'));
    $r->setContainer(app())->validateResolved();

    return (new RecurringBillingController(new SubscriptionRepository()))
        ->update($r, $id, app(AssinaturaCobrancaService::class));
}

function ndaDadosNova(int $contato, array $extra = []): array
{
    return ['contact_id' => $contato, 'plan_id' => null, 'valor' => 187.43, 'ciclo' => 'mensal',
        'data_proxima_cobranca' => Carbon::today()->addDays(5)->toDateString(), 'gateway' => 'inter',
        'forma_pagamento' => 'boleto'] + $extra;
}

it('UC-RBSUB-13 · nova assinatura com NFS-e grava metadata.nota no contrato', function () {
    $contato = ndaContato((int) $this->biz->id);

    (new RecurringBillingController(new SubscriptionRepository()))->store(ndaStoreRequest(ndaDadosNova($contato, [
        'nota' => ['tipo' => 'nfse', 'servico' => ' 17.14 ', 'descricao' => 'Mensalidade {mes}/{ano} — {cliente}'],
    ])));

    $sub = DB::table('rb_subscriptions')->where('business_id', $this->biz->id)->where('contact_id', $contato)->first();
    $meta = json_decode((string) $sub->metadata, true);
    expect($meta['nota'])->toBe(['tipo' => 'nfse', 'servico' => '17.14', 'descricao' => 'Mensalidade {mes}/{ano} — {cliente}'])
        ->and((string) $meta['valor'])->toBe('187.43');
});

it('UC-RBSUB-13 · nova assinatura sem nota não grava a chave (herda do plano)', function () {
    $contato = ndaContato((int) $this->biz->id);

    (new RecurringBillingController(new SubscriptionRepository()))->store(ndaStoreRequest(ndaDadosNova($contato, [
        'nota' => ['tipo' => null, 'servico' => null, 'descricao' => null],
    ])));

    $meta = json_decode((string) DB::table('rb_subscriptions')->where('business_id', $this->biz->id)
        ->where('contact_id', $contato)->value('metadata'), true);
    expect($meta)->not->toHaveKey('nota');
});

it('UC-RBSUB-13 · NFS-e sem código do serviço é recusada, na criação e na edição', function () {
    $contato = ndaContato((int) $this->biz->id);

    expect(fn () => ndaStoreRequest(ndaDadosNova($contato, ['nota' => ['tipo' => 'nfse', 'servico' => '']])))
        ->toThrow(ValidationException::class);
    expect(DB::table('rb_subscriptions')->where('contact_id', $contato)->count())->toBe(0);

    $id = ndaAssinatura((int) $this->biz->id);
    try {
        ndaUpdate($id, ['nota' => ['tipo' => 'nfse']]);
        $this->fail('a edição aceitou NFS-e sem código do serviço');
    } catch (ValidationException $e) {
        expect($e->errors())->toHaveKey('nota.servico');
    }
    expect(ndaMeta($id))->not->toHaveKey('nota');
});

it('UC-RBSUB-13 · tipo fora do contrato e código fora do formato LC 116 são recusados', function () {
    $contato = ndaContato((int) $this->biz->id);

    expect(fn () => ndaStoreRequest(ndaDadosNova($contato, ['nota' => ['tipo' => 'nfce']])))
        ->toThrow(ValidationException::class);
    expect(fn () => ndaStoreRequest(ndaDadosNova($contato, ['nota' => ['tipo' => 'nfse', 'servico' => 'abc']])))
        ->toThrow(ValidationException::class);
});

it('UC-RBSUB-13 · editar só a nota grava sem mexer no valor; NF-e descarta o código do serviço', function () {
    $id = ndaAssinatura((int) $this->biz->id);

    $resp = ndaUpdate($id, ['nota' => ['tipo' => 'nfe', 'servico' => '17.14', 'descricao' => 'Reposição {mes}']]);

    expect($resp->getStatusCode())->toBe(200);
    $meta = ndaMeta($id);
    expect($meta['nota'])->toBe(['tipo' => 'nfe', 'servico' => null, 'descricao' => 'Reposição {mes}'])
        ->and($meta['valor'])->toBe(187.43);
});

it('UC-RBSUB-13 · herdar do plano remove a chave nota', function () {
    $id = ndaAssinatura((int) $this->biz->id, null, ['nota' => ['tipo' => 'nfse', 'servico' => '17.14', 'descricao' => null]]);

    ndaUpdate($id, ['nota' => ['tipo' => null]]);

    $meta = ndaMeta($id);
    expect($meta)->not->toHaveKey('nota')
        ->and($meta['valor'])->toBe(187.43);
});

it('UC-RBSUB-13 · editar valor e nota juntos grava os dois', function () {
    $id = ndaAssinatura((int) $this->biz->id);

    ndaUpdate($id, ['valor' => 200.00, 'ciclo' => 'mensal', 'forma_pagamento' => 'boleto',
        'nota' => ['tipo' => 'none', 'descricao' => 'ignorada']]);

    $meta = ndaMeta($id);
    expect((float) $meta['valor'])->toBe(200.0)
        ->and($meta['nota'])->toBe(['tipo' => 'none', 'servico' => null, 'descricao' => null]);
});

it('UC-RBSUB-13 · Tier 0: a empresa 99 não altera a nota da assinatura da 98', function () {
    $id = ndaAssinatura((int) $this->biz->id, null, ['nota' => ['tipo' => 'nfse', 'servico' => '17.14', 'descricao' => null]]);
    $u99 = $this->usuarioComPermissoes(['recurringbilling.subscriptions.manage'], $this->b99);
    ndaComoEmpresa($u99, (int) $this->b99->id);

    try {
        ndaUpdate($id, ['nota' => ['tipo' => null]]);
        $this->fail('a empresa 99 alcançou a assinatura da 98');
    } catch (HttpException $e) {
        expect($e->getStatusCode())->toBe(404);
    }

    expect(ndaMeta($id)['nota'])->toBe(['tipo' => 'nfse', 'servico' => '17.14', 'descricao' => null]);
});

it('UC-RBSUB-13 · o drawer mostra o tipo efetivo: o da assinatura vence o do plano, e sem nota herda', function () {
    $plano = (int) DB::table('rb_plans')->insertGetId(['business_id' => $this->biz->id, 'name' => 'Plano NDA '.uniqid(),
        'slug' => 'nda-'.uniqid(), 'valor' => '100.00', 'ciclo' => 'monthly', 'fiscal_type' => 'nfe',
        'created_at' => now(), 'updated_at' => now()]);
    $herda = ndaAssinatura((int) $this->biz->id, $plano);
    $propria = ndaAssinatura((int) $this->biz->id, $plano, ['nota' => ['tipo' => 'nfse', 'servico' => '17.14', 'descricao' => null]]);
    $semPlano = ndaAssinatura((int) $this->biz->id);

    // SUPERADMIN: o teste lê a assinatura do tenant dado.
    $linha = fn (int $id) => SubscriptionIndexPresenter::toDrawerPayload(
        Subscription::withoutGlobalScopes()->where('business_id', $this->biz->id)->findOrFail($id)
    )['fiscal'];

    expect($linha($herda))->toMatchArray(['type' => 'nfe', 'origem' => 'plano', 'nota' => null, 'plano_type' => 'nfe'])
        ->and($linha($propria))->toMatchArray(['type' => 'nfse', 'origem' => 'assinatura', 'servico' => '17.14', 'plano_type' => 'nfe'])
        ->and($linha($semPlano))->toMatchArray(['type' => 'none', 'origem' => 'nenhum', 'plano_type' => null]);
});

<?php
// @covers-us US-RB-064

declare(strict_types=1);
// Cobre UC-RBSUB-06 (resources/js/Pages/RecurringBilling/Index.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Http\Presenters\SubscriptionIndexPresenter;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\AssinaturaCobrancaService;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-RB-064 · trocar a forma de pagamento da assinatura (boleto ↔ Pix ↔ cartão) vale para a lista e
 * fica na trilha com de → para.
 *
 * Defeito que o teste prende: a criação grava a forma só na coluna `payment_method` (que a lista lê) e a
 * edição gravava só em `metadata.forma_pagamento`, lendo a forma atual de lá (vazia → "boleto"). Uma
 * assinatura em cartão não conseguia voltar para boleto ("nada mudou"), e a troca para Pix não aparecia
 * na lista.
 *
 * VALOR: a troca de forma não mexe em valor — `metadata.valor` igual antes e depois. Tenant 98 contra o
 * 99 (ADR 0358), nunca o 4. ⚠️ SKIP fora do MySQL: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do RecurringBilling (MySQL).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
});

/** Assinatura criada como o `store()` cria: forma só na coluna, metadata sem `forma_pagamento`. */
function tfpAssinatura(int $biz, string $metodo): int
{
    $owner = (int) DB::table('business')->where('id', $biz)->value('owner_id');
    $contato = DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer',
        'name' => 'Cliente TFP '.uniqid(), 'mobile' => '', 'contact_id' => 'TFP-'.uniqid(),
        'created_by' => $owner, 'created_at' => now(), 'updated_at' => now()]);

    return (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $biz, 'plan_id' => null,
        'contact_id' => $contato, 'status' => 'active', 'start_date' => '2031-03-01', 'next_due_date' => '2031-04-01',
        'billing_anchor_date' => '2031-04-01', 'payment_method' => $metodo,
        'metadata' => json_encode(['valor' => 187.43, 'ciclo' => 'mensal']), 'created_at' => now(), 'updated_at' => now()]);
}

function tfpLinha(int $biz, int $id): array
{
    // SUPERADMIN: o teste lê a assinatura do tenant dado, sem sessão.
    return SubscriptionIndexPresenter::toListRow(Subscription::withoutGlobalScopes()->where('business_id', $biz)->findOrFail($id));
}

it('UC-RBSUB-06 · assinatura em cartão volta para boleto, e a lista mostra boleto', function () {
    $id = tfpAssinatura($this->b98, 'card');

    $r = app(AssinaturaCobrancaService::class)->atualizarCobrancaAssinatura($this->b98, $id, ['forma_pagamento' => 'boleto']);

    expect($r['ok'])->toBeTrue()
        ->and($r['skipped'] ?? null)->toBeNull()
        ->and(DB::table('rb_subscriptions')->where('id', $id)->value('payment_method'))->toBe('boleto')
        ->and(tfpLinha($this->b98, $id)['method'])->toBe('boleto');
});

it('UC-RBSUB-06 · boleto para Pix grava a coluna e o metadata, sem mexer no valor, e a trilha guarda de → para', function () {
    $id = tfpAssinatura($this->b98, 'boleto');

    $r = app(AssinaturaCobrancaService::class)->atualizarCobrancaAssinatura($this->b98, $id, ['forma_pagamento' => 'pix']);

    expect($r['ok'])->toBeTrue();
    $sub = DB::table('rb_subscriptions')->where('id', $id)->first();
    $meta = json_decode((string) $sub->metadata, true);
    expect($sub->payment_method)->toBe('pix')
        ->and($meta['forma_pagamento'])->toBe('pix')
        ->and($meta['valor'])->toBe(187.43);

    $log = DB::table('activity_log')->where('log_name', 'recurringbilling.subscription')
        ->where('subject_id', $id)->orderByDesc('id')->first();
    expect($log)->not->toBeNull();
    $props = json_decode((string) $log->properties, true);
    expect($props['old']['payment_method'] ?? null)->toBe('boleto')
        ->and($props['attributes']['payment_method'] ?? null)->toBe('pix');
});

it('UC-RBSUB-06 · Tier 0: a empresa vizinha não troca a forma da assinatura de outra', function () {
    $id = tfpAssinatura($this->b98, 'boleto');

    $r = app(AssinaturaCobrancaService::class)->atualizarCobrancaAssinatura($this->b99, $id, ['forma_pagamento' => 'pix']);

    expect($r['ok'])->toBeFalse()
        ->and($r['http_status'])->toBe(404)
        ->and(DB::table('rb_subscriptions')->where('id', $id)->value('payment_method'))->toBe('boleto');
});

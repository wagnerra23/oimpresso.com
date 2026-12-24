<?php

declare(strict_types=1);
// Cobre UC-RBSUB-05 e UC-RBSUB-21..23 no schema REAL (resources/js/Pages/RecurringBilling/Index.casos.md · US-RB-002).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Http\Controllers\RecurringBillingController;
use Modules\RecurringBilling\Http\Presenters\SubscriptionIndexPresenter;
use Modules\RecurringBilling\Http\Requests\StoreAssinaturaRequest;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Repositories\SubscriptionRepository;
use Modules\RecurringBilling\Services\AssinaturaCobrancaService;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;
use Modules\RecurringBilling\Support\CicloDaAssinatura;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * O remédio (a) do UC-RBSUB-05 ([W] 2026-10-19, #9606) faz o gerador faturar a assinatura sem
 * plano pelo valor negociado. Os testes dele (`PlanoSemFaturaContratoTest`) e os do `store()`
 * (`Wave21NewSubscriptionTest`) montam um schema sintético com `plan_id` NULÁVEL — mas na
 * migration e em produção (medido 2026-10-26) a coluna é `NOT NULL`: o `store()` estourava ao
 * gravar `plan_id = null`, e a assinatura negociada nem chegava a existir. Este teste roda no
 * schema real.
 *
 * VALOR — dois caminhos: o `metadata.valor` gravado pelo `store()` e o `valor` da fatura que o
 * gerador cria a partir dele (187,43 nos dois; nenhum plano da 98 tem esse valor).
 * Tenant 98 (ADR 0358). NUNCA biz=4. ⚠️ SKIP fora do MySQL: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do RecurringBilling (MySQL).');
    }
    $this->biz = $this->seededTenant();
    $this->user = $this->usuarioComPermissoes(['recurringbilling.access', 'recurringbilling.subscriptions.manage'], $this->biz);
    $this->actingAs($this->user);
    session(['user.business_id' => $this->biz->id, 'user.id' => $this->user->id, 'business.id' => $this->biz->id]);
});

it('UC-RBSUB-05 · assinatura com valor negociado é criada sem plano e o gerador a fatura pelo valor dela', function () {
    $contato = DB::table('contacts')->insertGetId(['business_id' => $this->biz->id, 'type' => 'customer',
        'name' => 'Cliente negociado '.uniqid(), 'mobile' => '', 'contact_id' => 'RBN-'.uniqid(),
        'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    // Pré-condição: nenhum plano mensal da 98 tem esse valor — o store() não acha plano.
    expect(DB::table('rb_plans')->where('business_id', $this->biz->id)->where('ciclo', 'monthly')
        ->where('valor', '187.43')->count())->toBe(0);

    $vencimento = Carbon::today()->addDays(2)->toDateString();
    $request = StoreAssinaturaRequest::create('/recurring-billing', 'POST', [
        'contact_id' => $contato, 'plan_id' => null, 'valor' => 187.43, 'ciclo' => 'mensal',
        'data_proxima_cobranca' => $vencimento, 'gateway' => 'inter', 'forma_pagamento' => 'boleto',
        'descricao' => 'Mensalidade negociada',
    ]);
    $request->setUserResolver(fn () => auth()->user());
    $request->setContainer(app())->validateResolved();

    (new RecurringBillingController(new SubscriptionRepository()))->store($request);

    $sub = DB::table('rb_subscriptions')->where('business_id', $this->biz->id)->where('contact_id', $contato)->first();
    expect($sub)->not->toBeNull()
        ->and($sub->plan_id)->toBeNull();
    $meta = json_decode((string) $sub->metadata, true);
    expect((string) $meta['valor'])->toBe('187.43'); // caminho 1

    app(InvoiceGeneratorService::class)->run($this->biz->id, $vencimento);

    $fatura = DB::table('rb_invoices')->where('business_id', $this->biz->id)->where('subscription_id', $sub->id)->first();
    expect($fatura)->not->toBeNull()
        ->and((string) $fatura->valor)->toBe('187.43') // caminho 2
        ->and((int) $fatura->contact_id)->toBe($contato);
});

/** Assinatura com plano mensal de 100,00 e o que a tela gravou por cima (`$meta`). */
function rbsAssinatura($t, array $meta, array $extra = [], string $cicloDoPlano = 'monthly'): Subscription
{
    $contato = DB::table('contacts')->insertGetId(['business_id' => $t->biz->id, 'type' => 'customer', 'name' => 'Cliente RBS '.uniqid(),
        'mobile' => '', 'contact_id' => 'RBS-'.uniqid(), 'created_by' => $t->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $plano = DB::table('rb_plans')->insertGetId(['business_id' => $t->biz->id, 'name' => 'Plano '.uniqid(), 'slug' => 'p-'.uniqid(),
        'valor' => '100.00', 'ciclo' => $cicloDoPlano, 'created_at' => now(), 'updated_at' => now()]);

    return Subscription::findOrFail(DB::table('rb_subscriptions')->insertGetId(array_merge(['business_id' => $t->biz->id, 'plan_id' => $plano,
        'contact_id' => $contato, 'status' => 'active', 'payment_method' => 'boleto', 'start_date' => '2031-01-31',
        'next_due_date' => '2031-04-10', 'billing_anchor_date' => '2031-01-31', 'metadata' => json_encode($meta),
        'created_at' => now(), 'updated_at' => now()], $extra)));
}

it('UC-RBSUB-21 · salvar a edição sem mudar o ciclo não pula a cobrança, e trocar o ciclo mantém o próximo vencimento', function () {
    $sub = rbsAssinatura($this, []); // plano "monthly"; a tela manda "mensal"
    $salvar = fn (array $d) => app(AssinaturaCobrancaService::class)->atualizarCobrancaAssinatura($this->biz->id, $sub->id, $d);

    expect($salvar(['valor' => 100.00, 'ciclo' => 'mensal', 'forma_pagamento' => 'boleto'])['skipped'] ?? null)->toBe('no_changes');
    expect($salvar(['valor' => 120.00, 'ciclo' => 'mensal'])['ok'])->toBeTrue();
    expect($sub->refresh()->next_due_date->toDateString())->toBe('2031-04-10');

    expect($salvar(['ciclo' => 'anual'])['ok'])->toBeTrue();
    expect($sub->refresh()->next_due_date->toDateString())->toBe('2031-04-10')
        ->and($sub->metadata['ciclo'])->toBe('anual');
});

it('UC-RBSUB-21 · a anual sem plano continua anual na tela', function () {
    $sub = rbsAssinatura($this, ['valor' => 1200.0, 'ciclo' => 'anual'], ['plan_id' => null]);
    expect(CicloDaAssinatura::de($sub))->toBe('anual')
        ->and(CicloDaAssinatura::doPlano('anual'))->toBe('yearly')
        ->and(CicloDaAssinatura::doPlano('mensal'))->toBe('monthly')
        ->and(CicloDaAssinatura::doPlano('quinzenal'))->toBeNull();
    expect(SubscriptionIndexPresenter::toListRow($sub)['plan_cycle'])->toBe('anual');
});

it('UC-RBSUB-22 · reativar mantém o dia do cliente e não cobra o que venceu na pausa, a não ser que peçam', function () {
    Carbon::setTestNow('2031-04-15 10:00:00');
    $pausada = fn (string $vence, array $meta = ['ciclo' => 'mensal']) => rbsAssinatura($this, $meta, ['status' => 'paused', 'next_due_date' => $vence]);
    $reativar = fn (Subscription $s, array $d = []) => $this->withSession(['user.business_id' => $this->biz->id, 'user.id' => $this->user->id, 'business.id' => $this->biz->id])
        ->postJson("/recurring-billing/{$s->id}/reativar", $d)->assertOk()->assertJsonPath('ok', true);
    $vence = fn (Subscription $s) => $s->refresh()->next_due_date->toDateString();

    $parada = $pausada('2031-01-31'); // jan, fev e mar parados; dia 31 → 30/04, e não 28
    $reativar($parada);
    expect($vence($parada))->toBe('2031-04-30')->and($parada->status)->toBe('active');
    app(InvoiceGeneratorService::class)->run($this->biz->id, '2031-04-15');
    expect(DB::table('rb_invoices')->where('subscription_id', $parada->id)->count())->toBe(0);

    $futura = $pausada('2031-05-10');
    $reativar($futura);
    expect($vence($futura))->toBe('2031-05-10');

    $anual = $pausada('2030-06-05', ['ciclo' => 'anual']);
    $reativar($anual);
    expect($vence($anual))->toBe('2031-06-05');

    $cobrar = $pausada('2031-02-10');
    $reativar($cobrar, ['cobrar_parados' => true]);
    expect($vence($cobrar))->toBe('2031-02-10');
    Carbon::setTestNow();
});

it('UC-RBSUB-23 [V0] · valor da assinatura diferente do plano: a fatura só muda com a chave ligada, e a conferência lista sem gravar', function () {
    // À mão: plano 100,00 mensal; a tela mostra 130,55.
    $a = rbsAssinatura($this, ['valor' => 130.55, 'ciclo' => 'mensal']);
    $b = rbsAssinatura($this, ['valor' => 130.55, 'ciclo' => 'mensal']);
    $igual = rbsAssinatura($this, ['valor' => 100.0, 'ciclo' => 'mensal']);
    $parada = rbsAssinatura($this, [], ['status' => 'paused', 'next_due_date' => Carbon::today()->subDays(40)->toDateString()]);
    $faturaDe = fn (Subscription $s) => DB::table('rb_invoices')->where('subscription_id', $s->id)->value('valor');

    $antes = DB::table('rb_subscriptions')->where('business_id', $this->biz->id)->orderBy('id')->get()->toJson();
    expect(Artisan::call('rb:conferir-assinaturas', ['--business' => (string) $this->biz->id]))->toBe(0);
    $saida = Artisan::output();
    expect($saida)->toMatch('/\\| '.$a->id.' +\\| active +\\| 100,00 +\\| mensal +\\| 130,55 +\\| mensal/')
        ->and($saida)->not->toMatch('/\\| '.$igual->id.' +\\|/')
        ->and($saida)->toMatch('/\\| '.$parada->id.' +\\|/')
        ->and(DB::table('rb_subscriptions')->where('business_id', $this->biz->id)->orderBy('id')->get()->toJson())->toBe($antes);

    DB::table('rb_subscriptions')->where('id', $b->id)->update(['next_due_date' => '2031-05-10']);
    app(InvoiceGeneratorService::class)->run($this->biz->id, '2031-04-10');
    expect((string) $faturaDe($a))->toBe('100.00')->and($faturaDe($b))->toBeNull();

    config(['recurringbilling.fatura_usa_valor_da_assinatura' => true]);
    app(InvoiceGeneratorService::class)->run($this->biz->id, '2031-05-10');
    expect((string) $faturaDe($b))->toBe('130.55');
});

<?php

declare(strict_types=1);

// @covers-us US-RB-070

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * UC-RBSUB-24 e UC-RBPNE-04 — o que já saiu para o cliente quando o contrato acaba, e quem a troca de preço
 * do plano alcança. Schema real, pelas rotas da tela. Tenant 98, vizinho 99; fatura sem gateway: nada vai ao banco.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do RecurringBilling (MySQL).');
    }
    Carbon::setTestNow('2031-05-05 10:00:00');
    $this->biz = $this->seededTenant();
    $user = $this->usuarioComPermissoes(['recurringbilling.access', 'recurringbilling.subscriptions.manage',
        'recurringbilling.subscriptions.cancel', 'recurringbilling.plans.manage'], $this->biz);
    $this->actingAs($user)->withSession(['user.business_id' => $this->biz->id, 'user.id' => $user->id, 'business.id' => $this->biz->id]);

    $this->contrato = function (int $biz, ?int $plano = null, string $status = 'active') use ($user): int {
        $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => 'Ficticio '.uniqid(),
            'mobile' => '', 'contact_id' => 'CAF-'.uniqid(), 'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now()]);

        return (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $biz, 'plan_id' => $plano, 'contact_id' => $contato,
            'status' => $status, 'start_date' => '2031-01-10', 'next_due_date' => '2031-06-10', 'billing_anchor_date' => '2031-01-10',
            'metadata' => json_encode(['valor' => '10.00', 'ciclo' => 'mensal']), 'created_at' => now(), 'updated_at' => now()]);
    };
    $this->fatura = fn (int $biz, int $sub, string $venc, string $status = 'open'): int => (int) DB::table('rb_invoices')->insertGetId([
        'business_id' => $biz, 'subscription_id' => $sub, 'contact_id' => DB::table('rb_subscriptions')->where('id', $sub)->value('contact_id'),
        'numero_documento' => 'CAF-'.uniqid(), 'valor' => '10.00', 'status' => $status, 'vencimento' => $venc, 'created_at' => now(), 'updated_at' => now()]);
    $this->status = fn (int $fatura): string => (string) DB::table('rb_invoices')->where('id', $fatura)->value('status');
});
afterEach(fn () => Carbon::setTestNow());

it('UC-RBSUB-24 · cancelar pedindo para cancelar as faturas a vencer: a futura sai, a vencida e a paga ficam', function () {
    $sub = ($this->contrato)((int) $this->biz->id);
    $vencida = ($this->fatura)((int) $this->biz->id, $sub, '2031-04-10');
    $hoje = ($this->fatura)((int) $this->biz->id, $sub, '2031-05-05');
    $futura = ($this->fatura)((int) $this->biz->id, $sub, '2031-05-10');
    $paga = ($this->fatura)((int) $this->biz->id, $sub, '2031-05-09', 'paid');
    $outro = ($this->contrato)((int) $this->biz->id);
    $deOutro = ($this->fatura)((int) $this->biz->id, $outro, '2031-05-10');

    $r = $this->postJson("/recurring-billing/{$sub}/cancelar", ['churn_reason' => 'preço', 'faturas_a_vencer' => 'cancelar'])->assertOk();

    expect(($this->status)($futura))->toBe('canceled')->and(($this->status)($hoje))->toBe('canceled')
        ->and(($this->status)($vencida))->toBe('open')->and(($this->status)($paga))->toBe('paid')->and(($this->status)($deOutro))->toBe('open')
        ->and(array_column($r->json('faturas_abertas'), 'situacao'))->toBe(['vencida', 'cancelada', 'cancelada'])
        ->and($r->json('message'))->toContain('2 faturas a vencer foram canceladas.')->toContain('1 fatura vencida segue em aberto.');
});

it('UC-RBSUB-24 · quem mantém, ou não diz nada, é avisado do que segue em cobrança', function (array $escolha) {
    $sub = ($this->contrato)((int) $this->biz->id);
    $futura = ($this->fatura)((int) $this->biz->id, $sub, '2031-05-10');

    $r = $this->postJson("/recurring-billing/{$sub}/cancelar", ['churn_reason' => 'outro'] + $escolha)->assertOk();

    expect(($this->status)($futura))->toBe('open')
        ->and($r->json('message'))->toContain('1 fatura ainda vai vencer e segue em cobrança.');
})->with(['manter' => [['faturas_a_vencer' => 'manter']], 'sem dizer' => [[]]]);

it('UC-RBSUB-24 · contrato de outra empresa: 404 e a fatura dela não muda', function () {
    $vizinho = (int) $this->seededSupportClientTenant()->id;
    $sub = ($this->contrato)($vizinho);
    $futura = ($this->fatura)($vizinho, $sub, '2031-05-10');

    $this->postJson("/recurring-billing/{$sub}/cancelar", ['churn_reason' => 'outro', 'faturas_a_vencer' => 'cancelar'])->assertNotFound();

    expect(($this->status)($futura))->toBe('open')
        ->and(DB::table('rb_subscriptions')->where('id', $sub)->value('status'))->toBe('active');
});

it('UC-RBSUB-24 · pela tela a resposta é redirecionamento com a mensagem, não JSON cru', function () {
    $sub = ($this->contrato)((int) $this->biz->id);
    $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    $r = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => $versao, 'X-Requested-With' => 'XMLHttpRequest',
        'Accept' => 'text/html, application/xhtml+xml'])->post("/recurring-billing/{$sub}/cancelar", ['churn_reason' => 'outro']);

    expect($r->getStatusCode())->toBeIn([302, 303])->and(session('success'))->toContain('cancelada');
});

it('UC-RBPNE-04 · trocar o preço do plano diz quantos contratos muda e só grava com o aceite', function () {
    $plano = (int) DB::table('rb_plans')->insertGetId(['business_id' => $this->biz->id, 'name' => 'Ficticio', 'slug' => 'p-'.uniqid(),
        'valor' => '10.00', 'ciclo' => 'monthly', 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $slug = (string) DB::table('rb_plans')->where('id', $plano)->value('slug');
    ($this->contrato)((int) $this->biz->id, $plano);
    ($this->contrato)((int) $this->biz->id, $plano, 'paused');
    ($this->contrato)((int) $this->biz->id, $plano, 'canceled');
    $novo = ['name' => 'Ficticio', 'slug' => $slug, 'valor' => 12.5, 'ciclo' => 'monthly'];
    $valor = fn () => (string) DB::table('rb_plans')->where('id', $plano)->value('valor');

    $r = $this->putJson("/recurring-billing/planos/{$plano}", $novo)->assertStatus(422);
    expect($r->json('errors.confirmar_contratos.0'))->toStartWith('2 contratos deste plano')->and($valor())->toBe('10.00');

    // Sem mexer em valor nem ciclo, nada a confirmar.
    $this->put("/recurring-billing/planos/{$plano}", ['name' => 'Outro nome', 'valor' => 10] + $novo)->assertSessionHasNoErrors();
    expect($valor())->toBe('10.00');

    $this->put("/recurring-billing/planos/{$plano}", $novo + ['confirmar_contratos' => true])->assertSessionHasNoErrors();
    expect($valor())->toBe('12.50');
});

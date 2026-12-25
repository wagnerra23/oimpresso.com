<?php

declare(strict_types=1);

// @covers-us US-RB-078

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Tests\Feature\Concerns\ContratoFicticio;

uses(Tests\TestCase::class, DatabaseTransactions::class, ContratoFicticio::class);

/** UC-RBCTR-49..51 — as regras decididas valem para o contrato novo; o de antes só é contado, nunca mudado. */
beforeEach(function () {
    $this->prepararCarteira();
    $u = $this->usuarioComPermissoes(['recurringbilling.access', 'recurringbilling.subscriptions.manage', 'recurringbilling.plans.manage'], $this->seededTenant());
    $this->actingAs($u)->withSession(['user.business_id' => $this->biz, 'user.id' => $u->id, 'business.id' => $this->biz]);
    $this->criar = function (int $plano, float $valor): Subscription {
        $c = $this->cliente();
        $this->post('/recurring-billing', ['contact_id' => $c, 'plan_id' => $plano, 'valor' => $valor, 'ciclo' => 'mensal', 'data_proxima_cobranca' => '2031-01-20', 'gateway' => 'inter', 'forma_pagamento' => 'boleto'])->assertSessionHasNoErrors();

        return Subscription::query()->where('contact_id', $c)->firstOrFail();
    };
});
afterEach(fn () => Carbon::setTestNow());

it('UC-RBCTR-49 · o plano muda de preço: o contrato novo segue com o dele, o de antes segue o plano, e o aviso conta só o de antes', function () {
    $plano = $this->plano(['valor' => '171.13']);
    $antigo = $this->contrato(['plan_id' => $plano]);
    $novo = ($this->criar)($plano, 171.13);
    expect($novo->plan_id)->toBe($plano)->and($novo->preco_proprio)->toBeTrue()->and($antigo->preco_proprio)->toBeNull();

    $p = (array) DB::table('rb_plans')->find($plano);
    $r = $this->put("/recurring-billing/planos/{$plano}", ['name' => $p['name'], 'valor' => 200, 'ciclo' => 'monthly']);
    $r->assertSessionHasErrors(['confirmar_contratos' => '1 contrato deste plano passa a ser cobrado pelo valor e ciclo novos na próxima fatura.']);

    DB::table('rb_plans')->where('id', $plano)->update(['valor' => '200.00']);
    $this->gerar('2031-01-20');
    expect($this->faturas($novo))->toBe([['2031-01-20', '171.13']])->and($this->faturas($antigo))->toBe([['2031-01-20', '200.00']]);
});

it('UC-RBCTR-49 · contrato criado sem valor pela integração guarda o preço do plano daquele dia', function () {
    $plano = $this->plano(['valor' => '90.00', 'ciclo' => 'yearly']);
    $s = Subscription::create(['business_id' => $this->biz, 'plan_id' => $plano, 'contact_id' => $this->cliente(), 'status' => 'active', 'start_date' => '2031-01-10', 'next_due_date' => '2031-01-20', 'billing_anchor_date' => '2031-01-20', 'payment_method' => 'boleto']);
    expect($s->metadata)->toMatchArray(['valor' => '90.00', 'ciclo' => 'anual']);
    DB::table('rb_plans')->where('id', $plano)->update(['valor' => '95.00', 'ciclo' => 'monthly']);
    expect($this->contratos()->mensalidade($s->fresh()))->toBe(9000);
});

it('UC-RBCTR-50 · contrato novo nasce com IPCA e aniversário em um ano; bloqueio e reajuste seguem desligados, com 15 e 3 dias', function () {
    $s = ($this->criar)($this->plano(['valor' => '171.17']), 171.17);
    expect([$s->reajuste_indice, $s->reajuste_em->toDateString()])->toBe(['ipca', '2032-01-10']);
    $f = app(FuncoesDaMensalidade::class);
    expect([$f->ligada($this->biz, 'reajuste'), $f->ligada($this->biz, 'bloqueio'), $f->parametro($this->biz, 'dias_para_bloquear'), $f->parametro($this->biz, 'dias_de_confianca')])->toBe([false, false, 15.0, 3.0]);
});

it('UC-RBCTR-51 · conta o que já existia e mudaria, por empresa, sem gravar nada', function () {
    $divergente = $this->contrato(['metadata' => '{"valor":"80.00","ciclo":"mensal"}']);
    $igual = $this->contrato(['reajuste_indice' => 'igpm']);
    $cancelado = $this->contrato(['status' => 'canceled']);
    $aVencer = $this->fatura($cancelado, '2031-01-20');
    $this->contrato(['metadata' => '{"valor":"70.00","ciclo":"mensal"}'], $this->vizinho);
    $foto = fn () => [DB::table('rb_subscriptions')->orderBy('id')->get()->toJson(), DB::table('rb_invoices')->orderBy('id')->get()->toJson(), DB::table('business')->orderBy('id')->get()->toJson(), DB::table('subscriptions')->orderBy('id')->get()->toJson()];
    $antes = $foto();
    expect(Artisan::call('rb:regras-novas', ['--business' => $this->biz]))->toBe(0);
    $saida = Artisan::output();
    expect($foto())->toBe($antes);
    $linha = fn (string $regra) => array_map('trim', explode('|', (string) collect(explode("\n", $saida))->first(fn ($l) => str_contains($l, $regra))));
    expect(array_slice($linha('próprio preço'), 2, 3))->toBe([(string) $this->biz, '1', (string) $divergente->id])
        ->and($linha('sem índice')[3])->toBe('1')
        ->and(array_slice($linha('já cancelado'), 3, 2))->toBe(['1', (string) $aVencer])
        ->and($saida)->not->toContain('Cliente ficticio')->and($igual->fresh()->preco_proprio)->toBeNull();
});

<?php

declare(strict_types=1);

// @covers-us US-RB-058

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;

uses(Tests\TestCase::class);

/**
 * US-RB-058 — a fatura recorrente da empresa cliente vira conta a receber no Financeiro,
 * pela porta pública dele (CriaTituloAReceber, US-FIN-085), nunca escrevendo em fin_titulos.
 *
 * Valor conferido por dois caminhos: o que a assinatura negociou (metadata.valor 312,45) e o
 * que o título grava. Tenant 98, vizinho 99 (ADR 0358). Transação desfeita no fim.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do RecurringBilling e do Financeiro (MySQL).');
    }
    if (! Schema::hasColumn('fin_titulos', 'origem_chave')) {
        $this->markTestSkipped('fin_titulos.origem_chave ausente — rode migrate.');
    }

    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinho = (int) $this->seededSupportClientTenant()->id;
    config(['recurringbilling.titulo_no_financeiro' => true, 'app.saas_owner_business_id' => 1]);
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

/** Assinatura mensal de valor negociado vencendo em 2031-06-10. Devolve [assinatura, contato]. */
function fvtAssinatura(int $biz): array
{
    $autor = (int) DB::table('users')->where('business_id', $biz)->orderBy('id')->value('id');
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer',
        'name' => 'Empresa cliente '.uniqid(), 'mobile' => '', 'contact_id' => 'FVT-'.uniqid(),
        'created_by' => $autor, 'created_at' => now(), 'updated_at' => now()]);
    $sub = (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $biz, 'plan_id' => null,
        'contact_id' => $contato, 'status' => 'active', 'start_date' => '2031-05-10', 'next_due_date' => '2031-06-10',
        'billing_anchor_date' => '2031-06-10', 'metadata' => json_encode(['valor' => '312.45', 'ciclo' => 'mensal']),
        'created_at' => now(), 'updated_at' => now()]);

    return [$sub, $contato];
}

function fvtGerar(int $biz, int $sub): array
{
    return app(InvoiceGeneratorService::class)->run($biz, '2031-06-10', false, 0, [$sub]);
}

it('a fatura gerada vira título a receber aberto, do contato, com valor e vencimento da fatura', function () {
    [$sub, $contato] = fvtAssinatura($this->biz);

    $stats = fvtGerar($this->biz, $sub);

    $fatura = DB::table('rb_invoices')->where('business_id', $this->biz)->where('subscription_id', $sub)->first();
    expect($stats['generated'])->toBe(1)->and($fatura)->not->toBeNull();

    $titulos = DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_chave', 'recurring:'.$fatura->id)->get();
    expect($titulos)->toHaveCount(1);
    $t = $titulos->first();
    expect($t->tipo)->toBe('receber')
        ->and($t->status)->toBe('aberto')
        ->and($t->origem)->toBe('recurring')
        ->and((int) $t->origem_id)->toBe((int) $fatura->id)
        ->and((int) $t->cliente_id)->toBe($contato)
        ->and((string) $fatura->valor)->toBe('312.45')            // caminho 1: a fatura
        ->and(round((float) $t->valor_total, 2))->toBe(312.45)     // caminho 2: o título
        ->and(round((float) $t->valor_aberto, 2))->toBe(312.45)
        ->and(substr((string) $t->vencimento, 0, 10))->toBe('2031-06-10')
        ->and($t->competencia_mes)->toBe('2031-06')
        ->and(str_contains((string) $t->cliente_descricao, (string) $fatura->numero_documento))->toBeTrue();
});

it('a descrição do título começa pelo nome do cliente, para a lista do Financeiro mostrar e achar quem deve', function () {
    [$sub, $contato] = fvtAssinatura($this->biz);
    $nome = (string) DB::table('contacts')->where('business_id', $this->biz)->where('id', $contato)->value('name');

    fvtGerar($this->biz, $sub);

    $fatura = DB::table('rb_invoices')->where('business_id', $this->biz)->where('subscription_id', $sub)->first();
    $descricao = (string) DB::table('fin_titulos')->where('business_id', $this->biz)
        ->where('origem_chave', 'recurring:'.$fatura->id)->value('cliente_descricao');

    expect(str_starts_with($descricao, $nome.' · '))->toBeTrue()
        ->and(str_ends_with($descricao, ' · '.$fatura->numero_documento))->toBeTrue();
});

it('rodar o gerador de novo não duplica nem a fatura nem o título', function () {
    [$sub] = fvtAssinatura($this->biz);
    fvtGerar($this->biz, $sub);
    DB::table('rb_subscriptions')->where('id', $sub)->update(['next_due_date' => '2031-06-10']);

    fvtGerar($this->biz, $sub);

    $faturas = DB::table('rb_invoices')->where('business_id', $this->biz)->where('subscription_id', $sub)->pluck('id');
    expect($faturas)->toHaveCount(1)
        ->and(DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'recurring')
            ->where('origem_id', $faturas->first())->count())->toBe(1);
});

it('Tier 0: o título nasce na empresa da fatura e o vizinho não ganha nada', function () {
    [$sub] = fvtAssinatura($this->biz);
    $antesVizinho = DB::table('fin_titulos')->where('business_id', $this->vizinho)->count();

    fvtGerar($this->biz, $sub);

    $fatura = DB::table('rb_invoices')->where('subscription_id', $sub)->first();
    expect(DB::table('fin_titulos')->where('origem_chave', 'recurring:'.$fatura->id)->pluck('business_id')->all())
        ->toBe([$this->biz])
        ->and(DB::table('fin_titulos')->where('business_id', $this->vizinho)->count())->toBe($antesVizinho);
});

it('desligado (default) a fatura sai como sempre e nenhum título é lançado', function () {
    config(['recurringbilling.titulo_no_financeiro' => false]);
    [$sub] = fvtAssinatura($this->biz);

    fvtGerar($this->biz, $sub);

    $fatura = DB::table('rb_invoices')->where('subscription_id', $sub)->first();
    expect($fatura)->not->toBeNull()
        ->and(DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_chave', 'recurring:'.$fatura->id)->exists())->toBeFalse();
});

it('na empresa dona do SaaS não lança: lá a cobrança paga já vira título PG-', function () {
    config(['app.saas_owner_business_id' => $this->biz]);
    [$sub] = fvtAssinatura($this->biz);

    fvtGerar($this->biz, $sub);

    $fatura = DB::table('rb_invoices')->where('subscription_id', $sub)->first();
    expect($fatura)->not->toBeNull()
        ->and(DB::table('fin_titulos')->where('origem_chave', 'recurring:'.$fatura->id)->exists())->toBeFalse();
});

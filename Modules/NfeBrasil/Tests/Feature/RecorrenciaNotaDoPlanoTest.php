<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Listeners\EmitirNFeAoReceberPagamento;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\NfeService;
use Modules\RecurringBilling\Events\InvoicePaid;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Plan;
use Modules\RecurringBilling\Models\Subscription;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * UC-FNFE-82 · US-FIN-091 CU-BJ-13 — Recorrência: a nota sai conforme o campo "Nota fiscal" do plano.
 *
 * A recorrência não cria venda: cada ciclo é uma FATURA (rb_invoices). Quando a fatura é paga
 * (InvoicePaid), a NF-e sai se o plano estiver marcado com nota (fiscal_type = 'nfe').
 * Plano "Sem nota" ('none') e plano de serviço ('nfse') não emitem NF-e de produto.
 * Decisão [W] 2026-12-11: "se tiver marcado o envio de nota deveria tirar a nota e enviar".
 *
 * O ENVIO (DANFE + XML ao e-mail do cliente da fatura) é o listener EnviarDanfePorEmail,
 * disparado pela autorização — coberto em EnviarDanfePorEmailTest.
 *
 * Tenant 98 (ADR 0358). Tudo dentro de transação revertida.
 */

beforeEach(function () {
    foreach (['rb_plans', 'rb_subscriptions', 'rb_invoices', 'contacts', 'nfe_business_configs'] as $t) {
        if (! Schema::hasTable($t)) {
            test()->markTestSkipped("Tabela {$t} ausente — rode as migrations.");
        }
    }
    config(['nfebrasil.auto_emission_on_invoice_paid' => true]);
});

afterEach(function () {
    config(['nfebrasil.auto_emission_on_invoice_paid' => false]);
    \Mockery::close();
});

/** Cria plano → assinatura → fatura paga no tenant 98 e devolve o numero_documento. */
function rnpFaturaPagaDoPlano(int $biz, ?string $fiscalType): string
{
    NfeBusinessConfig::updateOrCreate(['business_id' => $biz], ['auto_emission_enabled' => true, 'tributacao_default' => ['ncm_default' => '49111090']]);

    $userId = DB::table('users')->where('business_id', $biz)->value('id');
    if (! $userId) {
        test()->markTestSkipped("Empresa {$biz} sem usuário no seed — o contato precisa de created_by.");
    }

    $contactId = DB::table('contacts')->insertGetId([
        'business_id' => $biz,
        'created_by'  => $userId,
        'type'        => 'customer',
        'name'        => 'Cliente Recorrência UC-FNFE-82',
        'email'       => 'cliente-recorrencia@example.test',
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);

    $subscriptionId = null;
    if ($fiscalType !== null) {
        $plan = Plan::create([
            'business_id' => $biz,
            'name'        => 'Plano UC-FNFE-82 ' . $fiscalType,
            'slug'        => 'plano-ucfnfe82-' . $fiscalType . '-' . uniqid(),
            'valor'       => 100.00,
            'ciclo'       => 'monthly',
            'ativo'       => true,
            'fiscal_type' => $fiscalType,
        ]);
        $subscriptionId = Subscription::create([
            'business_id'   => $biz,
            'plan_id'       => $plan->id,
            'contact_id'    => $contactId,
            'status'        => 'active',
            'start_date'    => now()->toDateString(),
            'next_due_date' => now()->addMonth()->toDateString(),
        ])->id;
    }

    $numero = 'RB-UCFNFE82-' . uniqid();
    Invoice::create([
        'business_id'      => $biz,
        'subscription_id'  => $subscriptionId,
        'contact_id'       => $contactId,
        'numero_documento' => $numero,
        'valor'            => 100.00,
        'status'           => 'paid',
        'vencimento'       => now()->toDateString(),
        'pago_em'          => now(),
    ]);

    return $numero;
}

function rnpPagar(int $biz, string $numero, NfeService $svc): void
{
    (new EmitirNFeAoReceberPagamento($svc))->handle(new InvoicePaid(
        businessId: $biz, invoiceRef: $numero, valor: 100.00, paidAt: now()->toDateString(),
    ));
}

it('UC-FNFE-82 · fatura paga de plano marcado com nota (nfe) emite a NF-e da própria fatura', function () {
    $biz = (int) test()->seededTenant()->id;
    $numero = rnpFaturaPagaDoPlano($biz, 'nfe');

    $emissao = new NfeEmissao(['business_id' => $biz, 'status' => 'autorizada']);
    $svc = \Mockery::mock(NfeService::class);
    $svc->shouldReceive('emitirParaInvoice')->once()
        ->with(\Mockery::on(fn ($i) => $i->numero_documento === $numero && (int) $i->business_id === $biz))
        ->andReturn($emissao);

    rnpPagar($biz, $numero, $svc);
});

it('UC-FNFE-82 · plano "Sem nota" (none) não emite nota quando a fatura é paga', function () {
    $biz = (int) test()->seededTenant()->id;
    $numero = rnpFaturaPagaDoPlano($biz, 'none');

    $svc = \Mockery::mock(NfeService::class);
    $svc->shouldNotReceive('emitirParaInvoice');

    rnpPagar($biz, $numero, $svc);
});

it('UC-FNFE-82 · plano de serviço (nfse) não emite NF-e de produto', function () {
    $biz = (int) test()->seededTenant()->id;
    $numero = rnpFaturaPagaDoPlano($biz, 'nfse');

    $svc = \Mockery::mock(NfeService::class);
    $svc->shouldNotReceive('emitirParaInvoice');

    rnpPagar($biz, $numero, $svc);
});

it('UC-FNFE-82 · fatura avulsa (sem assinatura/plano) segue emitindo como antes', function () {
    $biz = (int) test()->seededTenant()->id;
    $numero = rnpFaturaPagaDoPlano($biz, null);

    $svc = \Mockery::mock(NfeService::class);
    $svc->shouldReceive('emitirParaInvoice')->once()
        ->andReturn(new NfeEmissao(['business_id' => $biz, 'status' => 'autorizada']));

    rnpPagar($biz, $numero, $svc);
});

it('UC-FNFE-82 · [T0] fatura paga de outra empresa (99) não é achada pelo evento da 98 — nenhuma nota sai', function () {
    $biz = (int) test()->seededTenant()->id;
    $numeroDa99 = rnpFaturaPagaDoPlano(99, 'nfe');

    $svc = \Mockery::mock(NfeService::class);
    $svc->shouldNotReceive('emitirParaInvoice');

    // O evento chega com a empresa 98, mas o documento é da 99.
    rnpPagar($biz, $numeroDa99, $svc);
});

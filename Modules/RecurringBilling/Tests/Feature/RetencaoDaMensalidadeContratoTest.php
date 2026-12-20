<?php

declare(strict_types=1);

// @covers-us US-RB-058

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\RetencaoNfseTituloService;
use Modules\RecurringBilling\Jobs\ProcessAsaasWebhookJob;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;
use Modules\RecurringBilling\Services\RetencaoDaFatura;

uses(Tests\TestCase::class);

/**
 * Decisão [W] 2026-12-18 (memory/sessions/2026-12-18-rb-nfse-retencoes.md, itens 4 e 5): cliente que
 * retém IR e PIS/COFINS/CSLL paga a mensalidade pelo LÍQUIDO, e o título mostra bruto/retido/líquido.
 *
 * REGRA MESTRE — valor, conta à mão (mensalidade 1.000,00, IR 1,5%, PIS/COFINS/CSLL 4,65%):
 *   IR 15,00 · PIS 6,50 · COFINS 30,00 · CSLL 10,00 → retido 61,50 · líquido 938,50
 *   2º caminho: 1.000,00 × (1 − 0,015 − 0,0465) = 1.000,00 × 0,9385 = 938,50
 * Tenant 98, vizinho 99 (ADR 0358). Transação desfeita no fim.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Schema real do RecurringBilling e do Financeiro (MySQL).');
    }
    if (! Schema::hasColumn('fin_titulos', 'origem_chave') || ! Schema::hasTable('nfe_business_configs')) {
        $this->markTestSkipped('fin_titulos.origem_chave ou nfe_business_configs ausente — rode migrate.');
    }

    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinho = (int) $this->seededSupportClientTenant()->id;
    config(['recurringbilling.titulo_no_financeiro' => true, 'app.saas_owner_business_id' => 1]);

    $agora = now();
    DB::table('nfe_business_configs')->whereIn('business_id', [$this->biz, $this->vizinho])->delete();
    DB::table('nfe_business_configs')->insert([
        ['business_id' => $this->biz, 'regime' => 'lucro_presumido', 'tributacao_default' => '{}', 'created_at' => $agora, 'updated_at' => $agora],
        ['business_id' => $this->vizinho, 'regime' => 'simples', 'tributacao_default' => '{}', 'created_at' => $agora, 'updated_at' => $agora],
    ]);

    $autor = (int) DB::table('users')->where('business_id', $this->biz)->orderBy('id')->value('id');
    $account = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Conta RB retenção',
        'account_number' => '882', 'created_by' => $autor, 'created_at' => $agora, 'updated_at' => $agora]);
    $this->conta = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz,
        'account_id' => $account, 'banco_codigo' => '077', 'agencia' => '0001', 'carteira' => '1',
        'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
        'beneficiario_razao_social' => 'Teste', 'created_at' => $agora, 'updated_at' => $agora]);
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $this->biz, 'type' => 'customer',
        'name' => 'Escritório cliente '.uniqid(), 'mobile' => '', 'contact_id' => 'RET-'.uniqid(),
        'created_by' => $autor, 'created_at' => $agora, 'updated_at' => $agora]);

    $this->gerar = function (array $retencoes) use ($contato, $agora): ?object {
        $sub = (int) DB::table('rb_subscriptions')->insertGetId(['business_id' => $this->biz, 'plan_id' => null,
            'contact_id' => $contato, 'status' => 'active', 'start_date' => '2031-05-10', 'next_due_date' => '2031-06-10',
            'billing_anchor_date' => '2031-06-10', 'conta_bancaria_id' => $this->conta,
            'metadata' => json_encode(['valor' => '1000.00', 'ciclo' => 'mensal'] + $retencoes),
            'created_at' => $agora, 'updated_at' => $agora]);
        app(InvoiceGeneratorService::class)->run($this->biz, '2031-06-10', false, 0, [$sub]);

        return DB::table('rb_invoices')->where('business_id', $this->biz)->where('subscription_id', $sub)->first();
    };
    $this->titulo = fn (int $faturaId) => DB::table('fin_titulos')->where('business_id', $this->biz)
        ->where('origem', 'recurring')->where('origem_id', $faturaId)->first();
    $this->asaasPaga = fn (object $fatura, string $valor) => (new ProcessAsaasWebhookJob($this->biz, 'evt_ret_'.uniqid(),
        'PAYMENT_RECEIVED', ['externalReference' => $fatura->numero_documento, 'value' => $valor, 'paymentDate' => '2031-06-09']))
        ->onPaymentReceived();
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

const RET_MARCADA = ['retencoes' => ['ir_percentual' => '1.50', 'pis_cofins_csll' => true]];

it('a fatura guarda o bruto e congela a retenção; o que se cobra é o líquido (dois caminhos)', function () {
    $fatura = ($this->gerar)(RET_MARCADA);
    $ret = json_decode((string) $fatura->metadata, true)['retencao'];

    expect((string) $fatura->valor)->toBe('1000.00')
        ->and([$ret['ir'], $ret['pis'], $ret['cofins'], $ret['csll'], $ret['total'], $ret['liquido']])
        ->toBe([1500, 650, 3000, 1000, 6150, 93850])
        ->and(RetencaoDaFatura::aCobrarCentavos((string) $fatura->valor, $fatura->metadata))->toBe(93850)
        ->and(93850)->toBe((int) round(1000.00 * (1 - 0.015 - 0.0465) * 100)); // 2º caminho
});

it('o título nasce no bruto e mostra bruto / retido / líquido', function () {
    $fatura = ($this->gerar)(RET_MARCADA);
    $t = ($this->titulo)((int) $fatura->id);
    $meta = json_decode((string) $t->metadata, true);

    expect((float) $t->valor_total)->toBe(1000.0)
        ->and((float) $t->valor_aberto)->toBe(1000.0)
        ->and($meta['retencao_nfse']['estado'])->toBe('pendente')
        ->and(app(RetencaoNfseTituloService::class)->valoresDoTitulo($t->valor_total, $meta))
        ->toBe(['bruto' => 100000, 'retido' => 6150, 'liquido' => 93850]);
});

it('pagamento do líquido quita a fatura e o título: baixa de retenção 61,50 + pagamento 938,50', function () {
    $fatura = ($this->gerar)(RET_MARCADA);

    expect(($this->asaasPaga)($fatura, '938.49'))->toBe('valor_insuficiente');
    expect(($this->asaasPaga)($fatura, '938.50'))->toBe('paga');

    $t = ($this->titulo)((int) $fatura->id);
    $baixas = DB::table('fin_titulo_baixas')->where('titulo_id', $t->id)->orderBy('id')->get();
    expect(DB::table('rb_invoices')->where('id', $fatura->id)->value('status'))->toBe('paid')
        ->and($t->status)->toBe('quitado')
        ->and((float) $t->valor_aberto)->toBe(0.0)
        ->and($baixas)->toHaveCount(2)
        ->and($baixas[0]->meio_pagamento)->toBe('retencao')
        ->and($baixas[1]->meio_pagamento)->not->toBe('retencao')
        ->and(number_format((float) $baixas[0]->valor_baixa, 2, '.', ''))->toBe('61.50')
        ->and(number_format((float) $baixas[1]->valor_baixa, 2, '.', ''))->toBe('938.50')
        ->and(round((float) $baixas->sum('valor_baixa'), 2))->toBe(1000.0) // 61,50 + 938,50 = bruto
        ->and(json_decode((string) $t->metadata, true)['retencao_nfse']['estado'])->toBe('lancado');

    // Entrega repetida do mesmo aviso não lança a retenção de novo.
    expect(($this->asaasPaga)($fatura, '938.50'))->toBe('ja_paga')
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $t->id)->count())->toBe(2);
});

it('assinatura sem retenção segue igual: cobra o bruto e o título não ganha registro', function () {
    $fatura = ($this->gerar)([]);
    $meta = json_decode((string) $fatura->metadata, true);

    expect($meta)->not->toHaveKey('retencao')
        ->and(RetencaoDaFatura::aCobrarCentavos((string) $fatura->valor, $fatura->metadata))->toBe(100000)
        ->and(json_decode((string) ($this->titulo)((int) $fatura->id)->metadata, true))->not->toHaveKey('retencao_nfse');
});

it('Tier 0: o regime vem da própria empresa — a 99 no Simples não retém PIS/COFINS/CSLL, só o IR marcado', function () {
    $svc = app(RetencaoDaFatura::class);

    $r98 = $svc->calcular($this->biz, RET_MARCADA, 100000);
    $r99 = $svc->calcular($this->vizinho, RET_MARCADA, 100000);

    expect($r98['total'])->toBe(6150)
        ->and([$r99['ir'], $r99['pis'], $r99['cofins'], $r99['csll'], $r99['total']])->toBe([1500, 0, 0, 0, 1500])
        ->and($r99['aviso'])->not->toBeNull();
});

it('percentual fora do formato não é adivinhado: a assinatura não fatura', function () {
    expect(fn () => app(RetencaoDaFatura::class)->calcular($this->biz, ['retencoes' => ['ir_percentual' => '1,5']], 100000))
        ->toThrow(InvalidArgumentException::class);

    $fatura = ($this->gerar)(['retencoes' => ['ir_percentual' => '1,5']]);
    expect($fatura)->toBeNull();
});

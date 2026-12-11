<?php
// @covers-us US-PCP-025 (UC-PCLIB-08: a cobrança paga chega à venda uma vez, inteira ou nada)

declare(strict_types=1);

use App\TransactionPayment;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\ReconciliarCobrancaService;

uses(DatabaseTransactions::class);

/**
 * Ponte PaymentGateway → venda, pela porta de entrada real (ReconciliarCobrancaService::marcarPaga,
 * usada pelo aviso do banco e pela consulta). Auditoria de integridade entre módulos, 2026-12-11:
 * memory/sessions/2026-12-11-auditoria-integridade-pontes-entre-modulos.md (ponte B).
 *
 * O teste vizinho (RetornoDoBancoPagamentoNaVendaContratoTest) chama o listener direto. Este cobre
 * o que só aparece com o serviço e os listeners reais juntos:
 *  - o mesmo aviso duas vezes dispara o evento uma vez só;
 *  - a empresa vizinha (99) não é marcada nem paga;
 *  - um listener que falha depois do pagamento desfaz tudo (cobrança volta a não paga e a venda
 *    fica sem pagamento), que é o que o docblock do marcarPaga promete;
 *  - o valor que chega na venda é o que saiu da cobrança, conferido por dois caminhos.
 *
 * Tenant 98 × 99 (ADR 0358). NUNCA biz=4. Tudo dentro da transação desfeita do DatabaseTransactions.
 *
 * VALOR — números à mão: venda 1.000,00 · cobrança paga 30.050 centavos.
 *   caminho 1: o amount gravado é '300.50' (string, sem float);
 *   caminho 2: o MySQL soma transaction_payments em DECIMAL e compara com valor_pago_centavos/100.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS.');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->user = $this->usuarioComPermissoes(['sell.view'], $this->seededTenant());
    config(['paymentgateway.lancar_pagamento_na_venda' => true, 'app.saas_owner_business_id' => 1]);

    $this->venda = fn (int $biz) => DB::table('transactions')->insertGetId(['business_id' => $biz, 'type' => 'sell',
        'status' => 'final', 'payment_status' => 'due', 'contact_id' => 1, 'invoice_no' => 'PGA-'.uniqid(), 'transaction_date' => now(),
        'total_before_tax' => '1000.00', 'final_total' => '1000.00', 'created_by' => $this->user->id,
        'created_at' => now(), 'updated_at' => now()]);
    $this->cobranca = fn (int $biz, int $vendaId) => Cobranca::withoutGlobalScopes()->findOrFail(DB::table('cobrancas')->insertGetId([
        'business_id' => $biz, 'tipo' => 'boleto', 'status' => 'emitida', 'valor_centavos' => 30050,
        'vencimento' => now()->toDateString(), 'contact_id' => 1, 'descricao' => 'Ponte atômica',
        'idempotency_key' => uniqid('pga', true), 'origem_type' => 'sale', 'origem_id' => $vendaId,
        'created_at' => now(), 'updated_at' => now()]));
    $this->pagamentos = fn (int $tx) => TransactionPayment::query()->withoutGlobalScopes()->where('transaction_id', $tx)->get();
    $this->status = fn (int $cobId) => DB::table('cobrancas')->where('id', $cobId)->value('status');
    $this->servico = app(ReconciliarCobrancaService::class);
});

it('o mesmo aviso duas vezes: o evento sai uma vez e a venda recebe um pagamento', function () {
    $disparos = 0;
    Event::listen(CobrancaPaga::class, function () use (&$disparos) {
        $disparos++;
    });
    $tx = ($this->venda)($this->b98);
    $cob = ($this->cobranca)($this->b98, $tx);

    $primeiro = $this->servico->marcarPaga($cob, $this->b98, 30050, new DateTimeImmutable(), 'boleto');
    $segundo = $this->servico->marcarPaga(Cobranca::withoutGlobalScopes()->find($cob->id), $this->b98, 30050, new DateTimeImmutable(), 'boleto');

    expect($primeiro)->toBeTrue()
        ->and($segundo)->toBeFalse()
        ->and($disparos)->toBe(1)
        ->and(($this->pagamentos)($tx))->toHaveCount(1);
});

it('[T0] a empresa 98 não marca nem paga a cobrança da 99', function () {
    $tx99 = ($this->venda)($this->b99);
    $cob99 = ($this->cobranca)($this->b99, $tx99);

    $marcou = $this->servico->marcarPaga($cob99, $this->b98, 30050, new DateTimeImmutable(), 'boleto');

    expect($marcou)->toBeFalse()
        ->and(($this->status)($cob99->id))->toBe('emitida')
        ->and(($this->pagamentos)($tx99))->toHaveCount(0);
});

it('listener que falha depois do pagamento desfaz tudo: cobrança volta e a venda fica sem pagamento', function () {
    $tx = ($this->venda)($this->b98);
    $cob = ($this->cobranca)($this->b98, $tx);
    // Registrado depois dos listeners dos módulos: roda quando o pagamento da venda já foi gravado.
    Event::listen(CobrancaPaga::class, function () {
        throw new RuntimeException('falha simulada no meio da ponte');
    });

    expect(fn () => $this->servico->marcarPaga($cob, $this->b98, 30050, new DateTimeImmutable(), 'boleto'))
        ->toThrow(RuntimeException::class, 'falha simulada no meio da ponte');

    expect(($this->status)($cob->id))->toBe('emitida')
        ->and(($this->pagamentos)($tx))->toHaveCount(0)
        ->and(DB::table('transactions')->where('id', $tx)->value('payment_status'))->toBe('due');
});

it('o valor que chega na venda é o que saiu da cobrança (dois caminhos)', function () {
    $tx = ($this->venda)($this->b98);
    $cob = ($this->cobranca)($this->b98, $tx);

    $this->servico->marcarPaga($cob, $this->b98, 30050, new DateTimeImmutable(), 'boleto');

    $p = ($this->pagamentos)($tx);
    expect($p)->toHaveCount(1)
        ->and(number_format((float) $p[0]->amount, 2, '.', ''))->toBe('300.50')
        ->and($p[0]->transaction_no)->toBe('PG-COB-'.$cob->id);
    // Caminho 2: o MySQL compara em DECIMAL a soma dos pagamentos com os centavos pagos.
    $confere = DB::selectOne(
        'SELECT (SELECT SUM(tp.amount) FROM transaction_payments tp WHERE tp.transaction_id = ? AND tp.business_id = ?)
                = (c.valor_pago_centavos / 100) AS ok
         FROM cobrancas c WHERE c.id = ?',
        [$tx, $this->b98, $cob->id],
    );
    expect((int) $confere->ok)->toBe(1);
});

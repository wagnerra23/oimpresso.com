<?php

declare(strict_types=1);

// @covers-us US-RB-076

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Connector\Entities\WebhookDestino;
use Modules\RecurringBilling\Events\InvoicePaid;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Tests\Feature\Concerns\ContratoFicticio;

uses(Tests\TestCase::class, DatabaseTransactions::class, ContratoFicticio::class);

/** US-RB-076 — contrato e fatura da mensalidade avisam outro sistema: uma vez, só a empresa dona, sem dado pessoal. */
beforeEach(function () {
    Queue::fake();
    $this->prepararCarteira();
    $this->destino = fn (int $biz, array $eventos) => WebhookDestino::withoutGlobalScopes() // SUPERADMIN: o teste grava nas duas empresas.
        ->create(['business_id' => $biz, 'url' => 'https://destino.exemplo.com.br/x', 'segredo' => 'segredo', 'eventos' => $eventos]);
    $this->avisos = fn (int $biz) => DB::table('connector_webhook_entregas')->where('business_id', $biz)->orderBy('id')->pluck('evento')->all();
});
afterEach(fn () => Carbon::setTestNow());

it('US-RB-076 · contrato criado e cancelado, fatura gerada e paga: um aviso de cada, sem nome nem documento', function () {
    $s0 = $this->contrato();
    $this->gerar('2031-01-20');
    expect(($this->avisos)($this->biz))->toBe([]);

    ($this->destino)($this->biz, ['contrato.criado', 'contrato.cancelado', 'fatura.gerada', 'fatura.paga']);
    ($this->destino)($this->vizinho, ['fatura.paga']);
    $s = $s0->replicate();
    $s->fill(['next_due_date' => '2031-01-20'])->save();
    $this->gerar('2031-01-20');
    $f = Invoice::query()->where('business_id', $this->biz)->where('subscription_id', $s->id)->firstOrFail();
    // O aviso do banco grava direto na tabela e solta o InvoicePaid, às vezes duas vezes.
    DB::table('rb_invoices')->where('id', $f->id)->update(['status' => 'paid', 'pago_em' => '2031-01-20']);
    foreach ([1, 2] as $_) { InvoicePaid::dispatch($this->biz, (string) $f->numero_documento, 100.0, '2031-01-20'); }
    $s->fresh()->update(['status' => 'canceled']);
    $s->fresh()->update(['churn_reason' => 'outro']);

    expect(($this->avisos)($this->biz))->toBe(['contrato.criado', 'fatura.gerada', 'fatura.paga', 'contrato.cancelado'])->and(($this->avisos)($this->vizinho))->toBe([]);
    $corpo = DB::table('connector_webhook_entregas')->where('business_id', $this->biz)->where('evento', 'fatura.paga')->value('payload');
    expect(json_decode((string) $corpo, true)['dados'])->toEqual(['fatura_id' => $f->id, 'contrato_id' => $s->id, 'numero' => $f->numero_documento, 'vencimento' => '2031-01-20', 'total' => '100.00', 'situacao' => 'paid']);
});

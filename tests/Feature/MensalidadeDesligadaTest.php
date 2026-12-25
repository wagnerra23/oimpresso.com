<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Modules\RecurringBilling\Services\FuncoesDaMensalidade;
use Modules\RecurringBilling\Tests\Feature\Concerns\ContratoFicticio;
use Tests\Support\NadaMuda;

uses(DatabaseTransactions::class, NadaMuda::class, ContratoFicticio::class);

/**
 * As funções dos contratos da mensalidade nascem desligadas, e desligadas não mandam mensagem nem gravam nada,
 * mesmo com as rotinas da agenda rodando. Empresas fictícias 98 e 99 (ADR 0358).
 */
beforeEach(function () {
    $this->semAjustes();
    $this->prepararCarteira();
    // Teste grátis que já acabou, contrato vencido que renova e fatura atrasada.
    $this->teste = $this->contrato(['status' => 'trialing', 'trial_ends_at' => '2031-01-05']);
    $atrasado = $this->contrato(['renovacao' => 'automatica', 'vigencia_fim' => '2030-12-31']);
    $this->fatura($atrasado, '2030-11-20');
});
afterEach(fn () => Carbon::setTestNow());

it('empresa sem ajuste nenhum começa com a mensalidade inteira desligada', function () {
    expect(array_filter(app(FuncoesDaMensalidade::class)->todas(98)))->toBe([])
        ->and(config('superadmin_licencas.teste_com_modulos'))->toBeFalse()
        ->and(config('superadmin_licencas.renovar_com_pagamento'))->toBeFalse()
        ->and(config('despesa_fixa.business_ids'))->toBe([]);
});

it('com tudo desligado, as rotinas da agenda não mandam mensagem nem mudam dado, mesmo com teste grátis acabado, contrato a renovar e fatura vencida', function () {
    $this->rodarSemMudarNada(['rb:contratos-do-dia', 'pos:generateRecurringExpense --ligadas']);
});

it('controle: o mesmo teste grátis vira contrato que cobra quando a empresa liga a função, então o teste de cima enxerga mudança', function () {
    $this->ligar(['teste_gratis']);
    $this->artisan('rb:contratos-do-dia')->assertSuccessful();
    expect($this->teste->fresh()->status)->toBe('active');
});

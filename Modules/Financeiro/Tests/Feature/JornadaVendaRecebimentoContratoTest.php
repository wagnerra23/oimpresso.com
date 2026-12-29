<?php

declare(strict_types=1);

use App\Transaction;
use App\TransactionPayment;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\CaixaMovimento;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\RegrasDreDaEmpresa;
use Tests\Support\EstoqueFixture;

/**
 * Jornada venda a prazo → recebimento, pelo CAMINHO REAL da tela de venda.
 *
 * O TransactionPaymentController@store faz DOIS passos: cria o TransactionPayment e, logo
 * depois, chama TransactionUtil::updatePaymentStatus(), que grava `payment_status` na venda.
 * O UC-F02 (RetencaoLoopE2ETest) para no primeiro passo; o usuário nunca vê esse estado
 * intermediário. Aqui os dois passos rodam, e o título é lido no estado final:
 *   - chave D2 desligada (ADR 0482, comportamento antigo) → venda paga = título cancelado,
 *     e a baixa e a entrada no caixa continuam lá;
 *   - chave D2 ligada → título quitado;
 *   - pagamento parcial → título parcial com o aberto certo, nas duas chaves.
 *
 * Tenant 98 (ADR 0358), período 2099-06, transação desfeita (fin_titulos não aceita delete).
 * Casos: UC-FJV-01..06 em resources/js/Pages/Financeiro/Unificado/Index.casos.md.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Financeiro usa schema MySQL (fin_titulos ausente).');
    }

    $this->bizId = (int) $this->seededTenant()->id;
    $this->local = EstoqueFixture::locationId($this->bizId, '-FJV-'.uniqid());
    $this->userId = EstoqueFixture::userId($this->bizId);
});

/** Venda final a prazo (30 dias), ainda sem pagamento: como a tela de venda grava. */
function fjvVendaAPrazo(int $biz, int $local, int $userId, float $total): Transaction
{
    return Transaction::create([
        'business_id' => $biz,
        'location_id' => $local,
        'type' => 'sell',
        'status' => 'final',
        'payment_status' => 'due',
        'pay_term_number' => 30,
        'pay_term_type' => 'days',
        'contact_id' => null,
        'invoice_no' => 'FJV-'.Str::random(8),
        'transaction_date' => '2099-06-10 10:00:00',
        'total_before_tax' => $total,
        'final_total' => $total,
        'created_by' => $userId,
    ]);
}

/** Os dois passos do TransactionPaymentController@store: pagamento + payment_status da venda. */
function fjvReceber(Transaction $tx, int $userId, float $valor): TransactionPayment
{
    $tp = TransactionPayment::create([
        'transaction_id' => $tx->id,
        'business_id' => $tx->business_id,
        'amount' => $valor,
        'method' => 'bank_transfer',
        'paid_on' => '2099-06-20 10:00:00',
        'created_by' => $userId,
    ]);

    app(TransactionUtil::class)->updatePaymentStatus($tx->id, $tx->final_total);

    return $tp;
}

function fjvTitulo(Transaction $tx): ?Titulo
{
    // SUPERADMIN: leitura do teste por business_id explícito
    return Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)
        ->where('business_id', $tx->business_id)->where('origem', 'venda')
        ->where('origem_id', $tx->id)->whereNull('parcela_numero')->first();
}

/** Soma das baixas do título: o segundo caminho do valor (Regra Mestre). */
function fjvSomaBaixas(Titulo $t): float
{
    // SUPERADMIN: leitura do teste por business_id explícito
    return (float) TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)
        ->where('business_id', $t->business_id)->where('titulo_id', $t->id)->sum('valor_baixa');
}

function fjvEntradaNoCaixa(TransactionPayment $tp, int $biz): ?CaixaMovimento
{
    // SUPERADMIN: leitura do teste por business_id explícito
    $baixa = TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)
        ->where('business_id', $biz)->where('transaction_payment_id', $tp->id)->first();

    return $baixa === null ? null : CaixaMovimento::query()->withoutGlobalScope(BusinessScopeImpl::class)
        ->where('business_id', $biz)->where('origem_tipo', 'titulo_baixa')
        ->where('origem_id', $baixa->id)->first();
}

test('UC-FJV-01 chave D2 desligada: venda a prazo recebida pelo caminho real termina com título cancelado, baixa e caixa preservados', function () {
    RegrasDreDaEmpresa::definir($this->bizId, 'd2', false);

    $tx = fjvVendaAPrazo($this->bizId, $this->local, $this->userId, 800.00);
    expect(fjvTitulo($tx)?->status)->toBe('aberto');

    $tp = fjvReceber($tx, $this->userId, 800.00);

    expect($tx->fresh()->payment_status)->toBe('paid');
    $titulo = fjvTitulo($tx);
    expect($titulo)->not->toBeNull();
    expect($titulo->status)->toBe('cancelado');
    expect(fjvSomaBaixas($titulo))->toBe(800.0);
    expect(fjvEntradaNoCaixa($tp, $this->bizId)?->tipo)->toBe('entrada');
});

test('UC-FJV-02 chave D2 ligada: venda a prazo recebida pelo caminho real termina com título quitado', function () {
    RegrasDreDaEmpresa::definir($this->bizId, 'd2', true);

    $tx = fjvVendaAPrazo($this->bizId, $this->local, $this->userId, 800.00);
    $tp = fjvReceber($tx, $this->userId, 800.00);

    expect($tx->fresh()->payment_status)->toBe('paid');
    $titulo = fjvTitulo($tx);
    expect($titulo)->not->toBeNull();
    expect($titulo->status)->toBe('quitado');
    // Dois caminhos do mesmo valor: o aberto gravado e o bruto menos as baixas.
    expect((float) $titulo->valor_aberto)->toBe(0.0);
    expect((float) $titulo->valor_total - fjvSomaBaixas($titulo))->toBe(0.0);
    expect(fjvEntradaNoCaixa($tp, $this->bizId)?->tipo)->toBe('entrada');
});

test('UC-FJV-03 pagamento parcial pelo caminho real deixa o título parcial com o aberto certo, nas duas chaves', function () {
    foreach ([false, true] as $d2) {
        RegrasDreDaEmpresa::definir($this->bizId, 'd2', $d2);

        $tx = fjvVendaAPrazo($this->bizId, $this->local, $this->userId, 1000.00);
        fjvReceber($tx, $this->userId, 400.00);

        expect($tx->fresh()->payment_status)->toBe('partial');
        $titulo = fjvTitulo($tx);
        expect($titulo?->status)->toBe('parcial');
        // Dois caminhos: o aberto gravado e o bruto menos as baixas.
        expect((float) $titulo->valor_aberto)->toBe(600.0);
        expect((float) $titulo->valor_total - fjvSomaBaixas($titulo))->toBe(600.0);
    }
});

/**
 * Como o SellPosController@store grava a venda que já sai com uma parte paga: a transação nasce
 * com `payment_status` vazio (nenhum título), o pagamento entra (o observer não acha título) e só
 * depois a venda vira `partial`, que cria o título. Os três passos, nesta ordem.
 */
function fjvVendaGravadaComEntrada(int $biz, int $local, int $userId, float $total, float $entrada): array
{
    $tx = Transaction::create([
        'business_id' => $biz,
        'location_id' => $local,
        'type' => 'sell',
        'status' => 'final',
        'payment_status' => null,
        'contact_id' => null,
        'invoice_no' => 'FJV-'.Str::random(8),
        'transaction_date' => '2099-06-10 10:00:00',
        'total_before_tax' => $total,
        'final_total' => $total,
        'created_by' => $userId,
    ]);
    $semTituloAntesDoPagamento = fjvTitulo($tx) === null;

    $tp = TransactionPayment::create([
        'transaction_id' => $tx->id,
        'business_id' => $tx->business_id,
        'amount' => $entrada,
        'method' => 'cash',
        'paid_on' => '2099-06-10 10:00:00',
        'created_by' => $userId,
    ]);

    app(TransactionUtil::class)->updatePaymentStatus($tx->id, $tx->final_total);

    return [$tx, $tp, $semTituloAntesDoPagamento];
}

test('UC-FJV-04 venda gravada já com uma parte paga: o pago da hora vira baixa e o título fica parcial, nas duas chaves', function () {
    foreach ([false, true] as $d2) {
        RegrasDreDaEmpresa::definir($this->bizId, 'd2', $d2);

        [$tx, $tp, $semTituloAntesDoPagamento] = fjvVendaGravadaComEntrada($this->bizId, $this->local, $this->userId, 156.23, 50.00);

        // A ordem do core é a que causava o defeito: o pagamento entra antes de existir título.
        expect($semTituloAntesDoPagamento)->toBeTrue();
        expect($tx->fresh()->payment_status)->toBe('partial');

        $titulo = fjvTitulo($tx);
        expect($titulo?->status)->toBe('parcial');
        // Dois caminhos do mesmo valor: o aberto gravado e o bruto menos as baixas.
        expect((float) $titulo->valor_aberto)->toBe(106.23);
        expect(round((float) $titulo->valor_total - fjvSomaBaixas($titulo), 2))->toBe(106.23);
        expect(fjvEntradaNoCaixa($tp, $this->bizId)?->tipo)->toBe('entrada');

        // Re-sincronizar não baixa de novo o mesmo pagamento.
        app(\Modules\Financeiro\Services\TituloAutoService::class)->sincronizarDeTransacao($tx->fresh());
        expect(fjvSomaBaixas(fjvTitulo($tx)))->toBe(50.0);
    }
});

test('UC-FJV-05 pagamento que não cabe no aberto não é baixado por cima de baixa sem vínculo (compensação de devolução)', function () {
    $tx = fjvVendaAPrazo($this->bizId, $this->local, $this->userId, 100.00);
    $titulo = fjvTitulo($tx);

    // Título já baixado em 70,00 por outro caminho, sem vínculo com pagamento da venda.
    // SUPERADMIN: escrita do teste por business_id explícito
    TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)->create([
        'business_id' => $this->bizId,
        'titulo_id' => $titulo->id,
        'valor_baixa' => 70.00,
        'data_baixa' => '2099-06-15',
        'meio_pagamento' => 'compensacao',
        'idempotency_key' => 'fjv05_'.Str::random(8),
        'created_by' => $this->userId,
    ]);
    app(\Modules\Financeiro\Services\TituloAutoService::class)->recalcularTitulo($titulo->fresh());
    expect((float) fjvTitulo($tx)->valor_aberto)->toBe(30.0);

    // Pagamento de 60,00 gravado sem o observer (como nas vendas antigas): não tem baixa.
    $tp = TransactionPayment::withoutEvents(fn () => TransactionPayment::create([
        'transaction_id' => $tx->id,
        'business_id' => $tx->business_id,
        'amount' => 60.00,
        'method' => 'cash',
        'paid_on' => '2099-06-20 10:00:00',
        'created_by' => $this->userId,
    ]));
    // Pagamento zerado (existe em produção): também não vira baixa.
    TransactionPayment::withoutEvents(fn () => TransactionPayment::create([
        'transaction_id' => $tx->id,
        'business_id' => $tx->business_id,
        'amount' => 0,
        'method' => 'cash',
        'paid_on' => '2099-06-20 10:00:00',
        'created_by' => $this->userId,
    ]));
    app(TransactionUtil::class)->updatePaymentStatus($tx->id, $tx->final_total);
    app(\Modules\Financeiro\Services\TituloAutoService::class)->sincronizarDeTransacao($tx->fresh());

    $titulo = fjvTitulo($tx);
    // SUPERADMIN: leitura do teste por business_id explícito
    expect(TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)
        ->where('business_id', $this->bizId)->where('titulo_id', $titulo->id)->count())->toBe(1);
    // 60,00 não cabe nos 30,00 em aberto: nada é baixado, o título e o caixa não contam dinheiro em dobro.
    expect(fjvSomaBaixas($titulo))->toBe(70.0);
    expect((float) $titulo->valor_aberto)->toBe(30.0);
    expect(fjvEntradaNoCaixa($tp, $this->bizId))->toBeNull();
});

/** Venda antiga: título a receber já existe e o pagamento foi gravado sem baixa (antes da correção). */
function fjvVendaAntigaSemBaixa(int $biz, int $local, int $userId, float $total, float $pago): array
{
    $tx = fjvVendaAPrazo($biz, $local, $userId, $total);
    $tp = TransactionPayment::withoutEvents(fn () => TransactionPayment::create([
        'transaction_id' => $tx->id,
        'business_id' => $biz,
        'amount' => $pago,
        'method' => 'card',
        'paid_on' => '2099-06-20 10:00:00',
        'created_by' => $userId,
    ]));
    // payment_status gravado direto, como ficou nas vendas antigas: sem re-sincronizar o título.
    Transaction::withoutEvents(fn () => $tx->forceFill(['payment_status' => 'partial'])->save());

    return [$tx, $tp];
}

test('UC-FJV-06 comando simula por padrão, grava só com --apply, não repete e não toca outra empresa', function () {
    [$tx, $tp] = fjvVendaAntigaSemBaixa($this->bizId, $this->local, $this->userId, 300.00, 120.00);
    expect((float) fjvTitulo($tx)->valor_aberto)->toBe(300.0);

    // Mesma situação na empresa adversária (99), quando ela existe neste banco.
    $outra = null;
    if (\App\Business::query()->whereKey(99)->exists()) {
        [$outra] = fjvVendaAntigaSemBaixa(99, EstoqueFixture::locationId(99, '-FJV6-'.uniqid()), EstoqueFixture::userId(99), 300.00, 120.00);
    }

    // Simulação: mostra o antes → depois e não grava nada.
    $this->artisan('financeiro:baixar-pagamentos-sem-baixa', ['--business' => $this->bizId, '--transacao' => [$tx->id]])
        ->expectsOutputToContain('1 pagamento(s) a baixar')
        ->assertExitCode(0);
    expect(fjvSomaBaixas(fjvTitulo($tx)))->toBe(0.0);
    expect((float) fjvTitulo($tx)->valor_aberto)->toBe(300.0);

    // --apply: baixa o pagamento, aberto pelos dois caminhos, entrada no caixa.
    $this->artisan('financeiro:baixar-pagamentos-sem-baixa', ['--business' => $this->bizId, '--transacao' => [$tx->id], '--apply' => true])
        ->assertExitCode(0);
    $titulo = fjvTitulo($tx);
    expect($titulo->status)->toBe('parcial');
    expect((float) $titulo->valor_aberto)->toBe(180.0);
    expect((float) $titulo->valor_total - fjvSomaBaixas($titulo))->toBe(180.0);
    expect(fjvEntradaNoCaixa($tp, $this->bizId)?->tipo)->toBe('entrada');

    // Rodar de novo não duplica.
    $this->artisan('financeiro:baixar-pagamentos-sem-baixa', ['--business' => $this->bizId, '--transacao' => [$tx->id], '--apply' => true])
        ->expectsOutputToContain('Nenhuma transação')
        ->assertExitCode(0);
    expect(fjvSomaBaixas(fjvTitulo($tx)))->toBe(120.0);

    // A outra empresa ficou como estava.
    if ($outra !== null) {
        expect(fjvSomaBaixas(fjvTitulo($outra)))->toBe(0.0);
        expect((float) fjvTitulo($outra)->valor_aberto)->toBe(300.0);
    }
});

test('UC-FJV-06 comando sem --business recusa', function () {
    $this->artisan('financeiro:baixar-pagamentos-sem-baixa')->assertExitCode(1);
});

<?php

declare(strict_types=1);

use App\Services\Sells\PlanoDeParcelasDaVenda;
use App\Services\Sells\PlanoDeParcelasInvalido;
use App\Transaction;
use App\TransactionPayment;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\TituloAutoService;

// TestCase vem do tests/Pest.php (pasta Feature); declarar de novo derruba a suíte inteira.
uses(DatabaseTransactions::class, \Tests\Support\WithSeededTenant::class);

/**
 * UC-V436 — o plano de parcelas A RECEBER da Venda V3 vira um título por parcela no Financeiro.
 *
 * ⚠️ REGRA MESTRE de valor: cada cenário confere o dinheiro por DOIS caminhos independentes —
 * (a) a soma dos títulos vivos da venda no banco, (b) a conta do core (final_total − pago líquido)
 * mais o literal escrito à mão. Tenant 98 (ADR 0358); tudo numa transação desfeita no fim
 * (`fin_titulos` não aceita delete).
 *
 * @covers-us US-SELL-086
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Financeiro usa schema MySQL.');
    }

    $biz = $this->seededTenant();
    $this->bizId = (int) $biz->id;
    $this->userId = (int) (User::where('business_id', $this->bizId)->value('id') ?? 0);
    if ($this->userId === 0) {
        $this->markTestSkipped('Sem usuário no tenant de teste.');
    }
    $this->locationId = DB::table('business_locations')->where('business_id', $this->bizId)->value('id');
});

function planoVenda(int $biz, int $userId, ?int $locationId, float $total): Transaction
{
    return Transaction::create([
        'business_id' => $biz,
        'location_id' => $locationId,
        'type' => 'sell',
        'status' => 'final',
        'payment_status' => 'due',
        'contact_id' => null,
        'invoice_no' => 'ZZ-V436-' . Str::random(8),
        'transaction_date' => '2031-03-10 10:00:00',
        'total_before_tax' => $total,
        'final_total' => $total,
        'created_by' => $userId,
    ]);
}

/** @return \Illuminate\Support\Collection<int, Titulo> */
function planoTitulosVivos(Transaction $tx)
{
    return Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)
        ->where('business_id', $tx->business_id)->where('origem', 'venda')->where('origem_id', $tx->id)
        ->where('status', '!=', 'cancelado')->orderByRaw('parcela_numero IS NOT NULL, parcela_numero')->get();
}

function planoCentavos(mixed $v): int
{
    return (int) round(((float) $v) * 100);
}

/** Caminho (b): a conta do core — final_total − Σ pagamentos líquidos de troco, em centavos. */
function planoAbertoPeloCore(Transaction $tx): int
{
    $pago = (float) DB::table('transaction_payments')->where('transaction_id', $tx->id)
        ->selectRaw('COALESCE(SUM(IF(is_return = 0, amount, -1 * amount)), 0) as p')->value('p');

    return planoCentavos($tx->final_total) - planoCentavos($pago);
}

it('UC-V436 venda de 100,00 em 3 parcelas a receber vira 3 títulos que somam 100,00, sem perder centavo', function () {
    $tx = planoVenda($this->bizId, $this->userId, $this->locationId, 100.00);

    app(PlanoDeParcelasDaVenda::class)->gravar($tx, [
        ['valor' => '33.34', 'vencimento' => '2031-04-10', 'forma_pagamento' => 'boleto'],
        ['valor' => '33.33', 'vencimento' => '2031-05-10', 'forma_pagamento' => 'boleto'],
        ['valor' => '33.33', 'vencimento' => '2031-06-10', 'forma_pagamento' => 'pix'],
    ]);

    $t = planoTitulosVivos($tx);
    expect($t)->toHaveCount(3);
    // Literal escrito à mão.
    expect($t->map(fn ($x) => planoCentavos($x->valor_total))->all())->toBe([3334, 3333, 3333]);
    expect($t->map(fn ($x) => substr((string) $x->vencimento, 0, 10))->all())->toBe(['2031-04-10', '2031-05-10', '2031-06-10']);
    expect($t->pluck('forma_pagamento')->all())->toBe(['boleto', 'boleto', 'pix']);
    expect($t[0]->parcela_numero)->toBeNull();
    expect($t->slice(1)->map(fn ($x) => [(int) $x->parcela_numero, (int) $x->parcela_total, (int) $x->titulo_pai_id])->values()->all())
        ->toBe([[2, 3, (int) $t[0]->id], [3, 3, (int) $t[0]->id]]);
    // Caminho (a) — banco — × caminho (b) — core.
    expect($t->sum(fn ($x) => planoCentavos($x->valor_aberto)))->toBe(planoAbertoPeloCore($tx))->toBe(10000);
});

it('UC-V436 a parcela recebida na venda fica no título da venda e o plano cobre só o resto', function () {
    $tx = planoVenda($this->bizId, $this->userId, $this->locationId, 100.00);
    TransactionPayment::create([
        'transaction_id' => $tx->id, 'business_id' => $tx->business_id, 'amount' => 40.00,
        'method' => 'cash', 'paid_on' => '2031-03-10 10:00:00', 'created_by' => $this->userId,
    ]);
    $tx->payment_status = 'partial';
    $tx->save();

    app(PlanoDeParcelasDaVenda::class)->gravar($tx->fresh(), [
        ['valor' => '30.00', 'vencimento' => '2031-04-10', 'forma_pagamento' => 'boleto'],
        ['valor' => '30.00', 'vencimento' => '2031-05-10', 'forma_pagamento' => 'boleto'],
    ]);

    $t = planoTitulosVivos($tx);
    // Título da venda = pago 40 + 1ª parcela 30; filho = 2ª parcela 30. Bruto soma o total da venda.
    expect($t->map(fn ($x) => planoCentavos($x->valor_total))->all())->toBe([7000, 3000]);
    expect($t->sum(fn ($x) => planoCentavos($x->valor_total)))->toBe(10000);
    // O aberto: (a) bruto − baixas de cada título × (b) a conta do core = 60,00.
    $porBaixas = $t->sum(fn ($x) => planoCentavos($x->valor_total)
        - planoCentavos(DB::table('fin_titulo_baixas')->where('titulo_id', $x->id)->sum('valor_baixa')));
    expect($porBaixas)->toBe(planoAbertoPeloCore($tx->fresh()))->toBe(6000);
});

it('UC-V436 plano que não fecha no total recusa e não grava nada', function () {
    $tx = planoVenda($this->bizId, $this->userId, $this->locationId, 100.00);

    expect(fn () => app(PlanoDeParcelasDaVenda::class)->gravar($tx, [
        ['valor' => '50.00', 'vencimento' => '2031-04-10', 'forma_pagamento' => 'boleto'],
        ['valor' => '49.99', 'vencimento' => '2031-05-10', 'forma_pagamento' => 'boleto'],
    ]))->toThrow(PlanoDeParcelasInvalido::class, 'não fecha no total');

    expect(PlanoDeParcelasDaVenda::daVenda($this->bizId, (int) $tx->id))->toBe([]);
    expect(planoTitulosVivos($tx)->map(fn ($x) => planoCentavos($x->valor_total))->all())->toBe([10000]);
});

it('UC-V436 recusa valor com vírgula, forma fora do Financeiro e conta que não é da empresa', function () {
    $tx = planoVenda($this->bizId, $this->userId, $this->locationId, 100.00);
    $grava = fn (array $p) => fn () => app(PlanoDeParcelasDaVenda::class)->gravar($tx, [$p]);

    expect($grava(['valor' => '100,00', 'vencimento' => '2031-04-10', 'forma_pagamento' => 'boleto']))
        ->toThrow(PlanoDeParcelasInvalido::class, 'valor inválido');
    expect($grava(['valor' => '100.00', 'vencimento' => '2031-04-10', 'forma_pagamento' => 'fiado']))
        ->toThrow(PlanoDeParcelasInvalido::class, 'forma de pagamento');
    expect($grava(['valor' => '100.00', 'vencimento' => '2031-02-31', 'forma_pagamento' => 'boleto']))
        ->toThrow(PlanoDeParcelasInvalido::class, 'vencimento inválido');
    $outra = DB::table('fin_contas_bancarias')->where('business_id', '!=', $this->bizId)->value('id') ?? 2147483646;
    expect($grava(['valor' => '100.00', 'vencimento' => '2031-04-10', 'forma_pagamento' => 'boleto', 'conta_bancaria_id' => $outra]))
        ->toThrow(PlanoDeParcelasInvalido::class, 'conta de destino');
});

it('UC-V436 venda que muda de total depois volta ao título único e cancela as parcelas sem baixa', function () {
    $tx = planoVenda($this->bizId, $this->userId, $this->locationId, 100.00);
    app(PlanoDeParcelasDaVenda::class)->gravar($tx, [
        ['valor' => '50.00', 'vencimento' => '2031-04-10', 'forma_pagamento' => 'boleto'],
        ['valor' => '50.00', 'vencimento' => '2031-05-10', 'forma_pagamento' => 'boleto'],
    ]);

    $tx->final_total = 120.00;
    $tx->save(); // o TransactionObserver re-sincroniza

    $t = planoTitulosVivos($tx);
    expect($t->map(fn ($x) => planoCentavos($x->valor_total))->all())->toBe([12000]);
    expect($t->sum(fn ($x) => planoCentavos($x->valor_aberto)))->toBe(planoAbertoPeloCore($tx->fresh()));
});

it('UC-V436 cancelar o título da venda cancela as parcelas do plano junto', function () {
    $tx = planoVenda($this->bizId, $this->userId, $this->locationId, 90.00);
    app(PlanoDeParcelasDaVenda::class)->gravar($tx, [
        ['valor' => '30.00', 'vencimento' => '2031-04-10', 'forma_pagamento' => 'boleto'],
        ['valor' => '30.00', 'vencimento' => '2031-05-10', 'forma_pagamento' => 'boleto'],
        ['valor' => '30.00', 'vencimento' => '2031-06-10', 'forma_pagamento' => 'boleto'],
    ]);

    app(TituloAutoService::class)->cancelarSeExistir($tx, 'venda excluida');

    expect(planoTitulosVivos($tx))->toHaveCount(0);
});

it('UC-V436 venda sem plano segue com o título único de sempre', function () {
    $tx = planoVenda($this->bizId, $this->userId, $this->locationId, 100.00);
    app(PlanoDeParcelasDaVenda::class)->gravar($tx, null);
    app(PlanoDeParcelasDaVenda::class)->gravar($tx, []);

    $t = planoTitulosVivos($tx);
    expect($t)->toHaveCount(1);
    expect(planoCentavos($t[0]->valor_total))->toBe(10000);
    expect($t[0]->forma_pagamento)->toBeNull();
});

it('UC-V436 as formas aceitas pelo núcleo são as mesmas do título do Financeiro', function () {
    expect(PlanoDeParcelasDaVenda::FORMAS_ACEITAS)->toBe(Titulo::FORMAS_PAGAMENTO);
});

/**
 * Revisão do [L] no #12891: pagamento que chega DEPOIS da venda abate as parcelas, não desfaz o
 * plano. Venda de 156,23 em 52,08 · 52,08 · 52,07, todas a receber.
 */
function planoDeTres(object $t): Transaction
{
    $tx = planoVenda($t->bizId, $t->userId, $t->locationId, 156.23);
    app(PlanoDeParcelasDaVenda::class)->gravar($tx, [
        ['valor' => '52.08', 'vencimento' => '2031-04-10', 'forma_pagamento' => 'boleto'],
        ['valor' => '52.08', 'vencimento' => '2031-05-10', 'forma_pagamento' => 'boleto'],
        ['valor' => '52.07', 'vencimento' => '2031-06-10', 'forma_pagamento' => 'boleto'],
    ]);

    return $tx;
}

function planoPagaNaVenda(Transaction $tx, float $valor, int $userId): TransactionPayment
{
    $tp = TransactionPayment::create([
        'transaction_id' => $tx->id, 'business_id' => $tx->business_id, 'amount' => $valor,
        'method' => 'cash', 'paid_on' => '2031-04-01 10:00:00', 'created_by' => $userId,
    ]);
    $tx->payment_status = 'partial';
    $tx->save(); // o core muda o payment_status depois do pagamento; o observer re-sincroniza

    return $tp;
}

/** Aberto de cada título vivo = bruto − Σ baixas dele, em centavos. */
function planoAbertos(Transaction $tx): array
{
    return planoTitulosVivos($tx)->map(fn ($x) => planoCentavos($x->valor_total)
        - planoCentavos(DB::table('fin_titulo_baixas')->where('titulo_id', $x->id)->sum('valor_baixa')))->all();
}

it('UC-V436 a 1ª parcela paga pela tela da venda quita o título da venda e mantém as outras com seus vencimentos', function () {
    $tx = planoDeTres($this);
    planoPagaNaVenda($tx, 52.08, $this->userId);

    $t = planoTitulosVivos($tx);
    expect($t->map(fn ($x) => planoCentavos($x->valor_total))->all())->toBe([5208, 5208, 5207]);
    expect($t->slice(1)->map(fn ($x) => substr((string) $x->vencimento, 0, 10))->values()->all())->toBe(['2031-05-10', '2031-06-10']);
    // (a) banco × (b) core × literal à mão (156,23 − 52,08).
    expect(planoAbertos($tx))->toBe([0, 5208, 5207]);
    expect(array_sum(planoAbertos($tx)))->toBe(planoAbertoPeloCore($tx->fresh()))->toBe(10415);
});

it('UC-V436 2ª parcela baixada no Financeiro e depois a 1ª pela venda: falta só a 3ª', function () {
    $tx = planoDeTres($this);
    $filho2 = planoTitulosVivos($tx)->firstWhere('parcela_numero', 2);
    TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)->create([
        'business_id' => $tx->business_id, 'titulo_id' => $filho2->id, 'valor_baixa' => 52.08,
        'data_baixa' => '2031-05-10', 'meio_pagamento' => 'pix',
        'idempotency_key' => 'zz-v436-' . Str::random(12), 'created_by' => $this->userId,
    ]);
    app(TituloAutoService::class)->recalcularTitulo($filho2->fresh());

    planoPagaNaVenda($tx, 52.08, $this->userId);

    // Antes da revisão: o título da venda voltava a 156,23 e os vivos somavam 208,31.
    $t = planoTitulosVivos($tx);
    expect($t->sum(fn ($x) => planoCentavos($x->valor_total)))->toBe(15623);
    expect($t->map(fn ($x) => planoCentavos($x->valor_total))->all())->toBe([5208, 5208, 5207]);
    // Literal à mão: 156,23 − 52,08 (Financeiro) − 52,08 (venda) = 52,07.
    expect(planoAbertos($tx))->toBe([0, 0, 5207]);
});

it('UC-V436 pagamento na venda maior que a 1ª parcela abate a seguinte, e o estorno devolve o plano', function () {
    $tx = planoDeTres($this);
    $tp = planoPagaNaVenda($tx, 100.00, $this->userId);

    // 100,00 = 52,08 (1ª) + 47,92 da 2ª, que fica com 4,16.
    expect(planoTitulosVivos($tx)->map(fn ($x) => planoCentavos($x->valor_total))->all())->toBe([10000, 416, 5207]);
    expect(array_sum(planoAbertos($tx)))->toBe(planoAbertoPeloCore($tx->fresh()))->toBe(5623);

    $tp->delete(); // estorno do pagamento
    $tx->payment_status = 'due';
    $tx->save();

    expect(planoTitulosVivos($tx)->map(fn ($x) => planoCentavos($x->valor_total))->all())->toBe([5208, 5208, 5207]);
    expect(array_sum(planoAbertos($tx)))->toBe(planoAbertoPeloCore($tx->fresh()))->toBe(15623);
});

it('UC-V436 na ordem real do core (pagamento antes do título) o pago da hora maior que a 1ª parcela entra no título e abate a seguinte', function () {
    // O core grava a venda com payment_status vazio (nenhum título), grava o pagamento (o observer
    // não acha título e não baixa) e só então marca partial, que cria o título (UC-FJV-04). Se o
    // plano reduzisse o título da venda à 1ª parcela ANTES do replay, os 100,00 "não caberiam" em
    // 52,08 e ficariam fora do Financeiro.
    $tx = Transaction::create([
        'business_id' => $this->bizId, 'location_id' => $this->locationId, 'type' => 'sell',
        'status' => 'final', 'payment_status' => null, 'contact_id' => null,
        'invoice_no' => 'ZZ-V436-' . Str::random(8), 'transaction_date' => '2031-03-10 10:00:00',
        'total_before_tax' => 156.23, 'final_total' => 156.23, 'created_by' => $this->userId,
    ]);
    app(PlanoDeParcelasDaVenda::class)->gravar($tx, [
        ['valor' => '52.08', 'vencimento' => '2031-04-10', 'forma_pagamento' => 'boleto'],
        ['valor' => '52.08', 'vencimento' => '2031-05-10', 'forma_pagamento' => 'boleto'],
        ['valor' => '52.07', 'vencimento' => '2031-06-10', 'forma_pagamento' => 'boleto'],
    ]);
    TransactionPayment::create([
        'transaction_id' => $tx->id, 'business_id' => $tx->business_id, 'amount' => 100.00,
        'method' => 'cash', 'paid_on' => '2031-03-10 10:00:00', 'created_by' => $this->userId,
    ]);
    app(\App\Utils\TransactionUtil::class)->updatePaymentStatus($tx->id, $tx->final_total);
    expect($tx->fresh()->payment_status)->toBe('partial');

    // Literal à mão, o mesmo do caso acima: 100,00 = 52,08 + 47,92 da 2ª, que fica com 4,16.
    expect(planoTitulosVivos($tx)->map(fn ($x) => planoCentavos($x->valor_total))->all())->toBe([10000, 416, 5207]);
    expect(planoAbertos($tx))->toBe([0, 416, 5207]);
    expect(array_sum(planoAbertos($tx)))->toBe(planoAbertoPeloCore($tx->fresh()))->toBe(5623);
});

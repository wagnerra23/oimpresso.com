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

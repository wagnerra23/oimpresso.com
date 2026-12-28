<?php

declare(strict_types=1);
// Cobre UC-VLOJ-760, 761 e 762 (Desfazer só com o crediário ligado, e a gaveta que contava o dinheiro duas vezes).

use App\CashRegister;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;
use Tests\Support\CenarioDeLojas as Lojas;

/**
 * CONTA À MÃO
 *   Desfazer: venda de 100; recebe 40 no Financeiro (faltam 60), desfaz (faltam 100), recebe 100 na venda → falta 0, uma conta só.
 *   Gaveta: 100 vencida ontem com multa de 3% = 103,00 na mão. Com qualquer uma das duas funções ligada, a gaveta espera 103,00, uma vez.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos') || ! Schema::hasTable('fin_recursos')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    $this->regras = app(RegrasDaLoja::class);
    $this->financeiro = fn (string $recurso) => DB::table('fin_recursos')->updateOrInsert(['business_id' => $this->loja->biz, 'recurso' => $recurso], ['ligado' => true, 'created_at' => now(), 'updated_at' => now()]);
    $this->caixa = $this->usuarioComPermissoes(['sell.create', 'sell.view', 'direct_sell.view', 'sell.payments', 'delete_sell_payment', 'purchase.payments', 'delete_purchase_payment', 'access_all_locations'], $this->loja->empresa);
    $this->loja->como($this->caixa);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Gaveta');
    $this->abrirTurno = fn () => CashRegister::create(['business_id' => $this->loja->biz, 'location_id' => $this->loja->loc, 'user_id' => $this->caixa->id, 'status' => 'open']);
    /** Entradas menos saídas em dinheiro, linha a linha, no turno. */
    $this->gaveta = fn (): float => round((float) DB::table('cash_register_transactions as m')->join('cash_registers as t', 't.id', '=', 'm.cash_register_id')->where('t.user_id', $this->caixa->id)
        ->where('m.pay_method', 'cash')->selectRaw("COALESCE(SUM(IF(m.type = 'credit', m.amount, -1 * m.amount)), 0) as v")->value('v'), 2);
    $this->naVenda = fn (int $venda, float $valor) => $this->postJson("/sells/{$venda}/quick-payment", ['amount' => $valor, 'method' => 'cash'])->assertOk();
    $this->emPagamentos = fn (int $venda, float $valor) => $this->post('/payments', ['transaction_id' => $venda, 'amount' => number_format($valor, 2, ',', ''), 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')])->assertSessionHas('status.success', true);
    $this->naFicha = fn (int $venda, float $valor) => $this->loja->receberDivida($this->cliente, number_format($valor, 2, ',', ''))->assertSessionHas('status.success', true);
    $this->apagarDaConta = function (int $conta): void {
        $id = (int) DB::table('transaction_payments')->where('transaction_id', $conta)->max('id');
        $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/payments/{$id}")->assertOk()->assertJsonPath('success', true);
        $this->flushHeaders();
    };
});

it('UC-VLOJ-760 · só com o crediário ligado, desfazer 40 de 100 devolve tudo a uma conta só, e receber os 100 na venda não deixa dívida', function (string $lado) {
    $this->regras->definir($this->loja->biz, 'crediario', true);
    $venda = $this->loja->vender($this->cliente, 100);
    $this->loja->receberNoFinanceiro($venda, 40);
    $pai = (int) $this->loja->titulo($venda)->id;
    $pedaco = (int) DB::table('fin_titulos')->where('titulo_pai_id', $pai)->value('id');
    expect($this->loja->aberto($venda))->toBe(60.0);

    $this->loja->como($this->loja->gerente);
    $this->post("/financeiro/unificado/{$pedaco}/estornar", ['motivo' => 'recebido na conta errada'])->assertSessionHasNoErrors();
    $vivos = fn () => DB::table('fin_titulos')->where('cliente_id', $this->cliente)->whereIn('status', ['aberto', 'parcial'])->pluck('valor_aberto')->map(fn ($v) => (float) $v)->all();
    expect($vivos())->toBe([100.0])->and($this->loja->situacao($venda))->toBe('due')
        ->and((float) DB::table('fin_titulos')->where('id', $pai)->value('valor_total'))->toBe(100.0);

    $this->loja->como($this->caixa);
    $lado === 'venda' ? ($this->naVenda)($venda, 100) : ($this->naFicha)($venda, 100);
    expect($vivos())->toBe([])->and($this->loja->situacao($venda))->toBe('paid');
    // Segundo caminho: tudo o que entrou menos o que foi desfeito = 40 − 40 + 100.
    expect((float) DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('t.cliente_id', $this->cliente)->sum('b.valor_baixa'))->toBe(100.0);
})->with(['venda', 'ficha']);

it('UC-VLOJ-761 · o que se recebe em dinheiro entra na gaveta uma vez, com a multa, em toda combinação das duas funções', function (bool $crediario, bool $gaveta, string $porta, bool $multa) {
    if ($crediario) {
        $this->regras->definir($this->loja->biz, 'crediario', true);
    }
    if ($gaveta) {
        ($this->financeiro)('gaveta_completa');
    }
    if ($multa) {
        $this->regras->definir($this->loja->biz, 'juros_no_crediario', true);
        $this->regras->definir($this->loja->biz, 'crediario_multa_pct', 3);
    }
    $venda = $this->loja->venderVencida($this->cliente, 100, 1);
    ($this->abrirTurno)();
    $entra = $multa ? 103.0 : 100.0;
    ($this->{$porta})($venda, $entra);
    expect($this->loja->situacao($venda))->toBe('paid')->and(($this->gaveta)())->toBe($crediario || $gaveta ? $entra : 0.0);

    ($this->apagarDaConta)($venda); // apagar tira só o que tinha posto
    expect($this->loja->situacao($venda))->toBe('due')->and(($this->gaveta)())->toBe(0.0);
})->with([[false, false], [true, false], [false, true], [true, true]])->with(['naVenda', 'emPagamentos', 'naFicha'])->with(['sem multa' => false, 'com multa' => true]);

it('UC-VLOJ-762 · o que passa da dívida na ficha também entra uma vez, e a conta paga ao fornecedor segue saindo uma vez', function (bool $crediario, bool $multa) {
    ($this->financeiro)('gaveta_completa');
    if ($crediario) {
        $this->regras->definir($this->loja->biz, 'crediario', true);
    }
    if ($multa) {
        $this->regras->definir($this->loja->biz, 'juros_no_crediario', true);
        $this->regras->definir($this->loja->biz, 'crediario_multa_pct', 3);
    }
    $venda = $this->loja->venderVencida($this->cliente, 100, 1);
    ($this->abrirTurno)();
    ($this->naFicha)($venda, 150); // 100 (ou 103) da dívida e o resto vira saldo da cliente
    expect(($this->gaveta)())->toBe(150.0)->and((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'))->toBe($multa ? 47.0 : 50.0);

    // Fornecedor: 30,00 pagos na compra e 20,00 pela ficha → 150 − 30 − 20 = 100. Apagar o da compra devolve 30.
    $fornecedor = Lojas::contato($this->loja->biz, (int) $this->caixa->id, 'supplier');
    $compra = fn (float $v): int => (int) DB::table('transactions')->insertGetId(['business_id' => $this->loja->biz, 'location_id' => $this->loja->loc, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'due', 'contact_id' => $fornecedor,
        'transaction_date' => now()->subDay(), 'final_total' => $v, 'total_before_tax' => $v, 'ref_no' => 'GAV-'.uniqid(), 'created_by' => $this->caixa->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $paga = $compra(30);
    ($this->emPagamentos)($paga, 30);
    expect(($this->gaveta)())->toBe(120.0);
    $compra(20);
    $this->post('/payments/pay-contact-due', ['contact_id' => $fornecedor, 'due_payment_type' => 'purchase', 'amount' => '20,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')])->assertSessionHas('status.success', true);
    expect(($this->gaveta)())->toBe(100.0);
    ($this->apagarDaConta)($paga);
    expect(($this->gaveta)())->toBe(130.0);
})->with([[true, false], [true, true], [false, false], [false, true]]);

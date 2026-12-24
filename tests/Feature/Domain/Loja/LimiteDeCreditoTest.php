<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * O limite de crédito olha o que a cliente deve HOJE: o recebido no Financeiro e o devolvido saem da conta.
 *
 * CONTA À MÃO (limite 200,00)
 *   UC-04  deve 160 · nova de 100 → 260 > 200: recusa · recebe 60 no Financeiro → 100 + 100 = 200: passa
 *          (agora deve 200) · recebe os 100 que faltavam da 1ª → deve 100 · nova de 100 → 200: passa · mais 1 → 201: recusa
 *   UC-05  comprou 180 a prazo e devolveu tudo sem levar dinheiro → deve 0 · nova de 200 → 200: passa
 *          comprou 180 a prazo, devolveu e LEVOU 180 em dinheiro → segue devendo 180 · nova de 100 → 280: recusa
 *   UC-06  deve 200 · paga 50 na venda (o Financeiro espelha 50) · recebe 30 no Financeiro → deve 120
 *          nova de 80 → 200: passa · com 81 → 201: recusa. Contado em dobro, daria 70 e deixaria passar 130.
 *   UC-613 sem a chave, a conta de sempre: total das vendas menos o pago NA VENDA. Deve 160, recebe 60 no Financeiro
 *          → segue 160 na conta: nova de 40 → 200: passa · 40,01 → 200,01: recusa · paga 50 na venda → 110: passa 90, recusa
 *          90,01 · devolve a peça de 160 (a conta de sempre ignora a devolução) → segue 110: passa 90, recusa 90,01
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    app(RegrasDaLoja::class)->definir((int) $this->loja->biz, 'limite_de_credito', true);
    $this->loja->como($this->loja->vendedora);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Limite', ['credit_limit' => 200]);
    /** A mesma conferência que o caixa faz, sem gravar a venda. */
    $this->passa = fn (float $valor) => app(TransactionUtil::class)->isCustomerCreditLimitExeeded(
        ['status' => 'final', 'contact_id' => $this->cliente, 'final_total' => $valor], null, false) === false;
});

it('UC-VLOJ-04 · a cliente que quitou no Financeiro volta a comprar a prazo', function () {
    $primeira = $this->loja->vender($this->cliente, 160);
    expect($primeira)->toBeGreaterThan(0);
    expect($this->loja->vender($this->cliente, 100))->toBe(0)
        ->and((string) session('status.msg'))->toContain('200,00');

    $this->loja->receberNoFinanceiro($primeira, 60);
    expect($this->loja->aberto($primeira))->toBe(100.0);
    $segunda = $this->loja->vender($this->cliente, 100);
    expect($segunda)->toBeGreaterThan(0, 'recebeu 60 no Financeiro e o caixa seguiu recusando');

    $this->loja->receberNoFinanceiro($primeira, 100);
    expect($this->loja->situacao($primeira))->toBe('paid');
    expect($this->loja->vender($this->cliente, 100))->toBeGreaterThan(0)
        ->and($this->loja->vender($this->cliente, 1))->toBe(0);

    // Segundo caminho: o limite usado é o que o Financeiro mostra em aberto para a cliente.
    expect((float) DB::table('fin_titulos')->where('cliente_id', $this->cliente)->where('tipo', 'receber')
        ->whereIn('status', ['aberto', 'parcial'])->sum('valor_aberto'))->toBe(200.0);
});

it('UC-VLOJ-05 · a peça devolvida libera o limite; a devolução paga em dinheiro, não', function () {
    $venda = $this->loja->vender($this->cliente, 180);
    expect(($this->passa)(200))->toBeFalse();
    $this->loja->devolver($venda)->assertOk();
    expect(($this->passa)(200))->toBeTrue()->and(($this->passa)(200.01))->toBeFalse();

    // Outra cliente: devolveu e levou o dinheiro, então a venda dela continua por pagar.
    $this->cliente = $this->loja->cliente('Cliente Fictícia Reembolso', ['credit_limit' => 200]);
    $venda = $this->loja->vender($this->cliente, 180);
    $this->loja->devolverEReembolsar($venda);
    expect(($this->passa)(100))->toBeFalse()->and(($this->passa)(20))->toBeTrue();
});

it('UC-VLOJ-06 · pagamento na venda e recebimento no Financeiro não contam em dobro, e a vizinha não entra', function () {
    $venda = $this->loja->vender($this->cliente, 200);
    $this->post('/payments', ['transaction_id' => $venda, 'amount' => '50,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);
    expect($this->loja->aberto($venda))->toBe(150.0);
    $this->loja->receberNoFinanceiro($venda, 30);
    expect($this->loja->aberto($venda))->toBe(120.0);

    // [T0] título solto da vizinha com o mesmo número de venda e de cliente não abate nem soma.
    DB::table('fin_titulos')->insert(['business_id' => $this->loja->vizinha->id, 'numero' => 'VLOJ-99', 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_id' => $this->cliente, 'valor_total' => 500, 'valor_aberto' => 500, 'moeda' => 'BRL', 'emissao' => now(), 'vencimento' => now(),
        'competencia_mes' => now()->format('Y-m'), 'origem' => 'venda', 'origem_id' => $venda, 'created_by' => $this->loja->gerente->id,
        'created_at' => now(), 'updated_at' => now()]);

    expect(($this->passa)(80))->toBeTrue()->and(($this->passa)(81))->toBeFalse();
    // Venda paga na hora não ocupa limite nenhum.
    expect($this->loja->vender($this->cliente, 500, ['cash' => 500]))->toBeGreaterThan(0);
});

it('UC-VLOJ-613 · sem a chave, a venda a prazo passa e é recusada exatamente como antes', function () {
    app(RegrasDaLoja::class)->definir((int) $this->loja->biz, 'limite_de_credito', null);
    app(RegrasDaLoja::class)->definir((int) $this->loja->vizinha->id, 'limite_de_credito', true); // [T0]
    // A conta de antes deste pacote, copiada: soma das vendas finais menos os pagamentos lançados nelas.
    $deAntes = fn (): float => (float) DB::table('transactions as t')->where('t.contact_id', $this->cliente)->where('t.type', 'sell')->where('t.status', 'final')
        ->selectRaw('SUM(t.final_total) - COALESCE(SUM((SELECT SUM(IF(is_return = 1, -1 * amount, amount)) FROM transaction_payments p WHERE p.transaction_id = t.id)), 0) as devido')->value('devido');
    $cabeAte = function (float $quanto, float $devido) use ($deAntes) {
        expect($deAntes())->toBe($devido)->and(($this->passa)($quanto))->toBeTrue()->and(($this->passa)($quanto + 0.01))->toBeFalse();
    };

    $venda = $this->loja->vender($this->cliente, 160);
    $cabeAte(40, 160.0);
    $this->loja->receberNoFinanceiro($venda, 60);
    $cabeAte(40, 160.0);
    expect($this->loja->vender($this->cliente, 41))->toBe(0)->and((string) session('status.msg'))->toContain('200,00');

    $this->post('/payments', ['transaction_id' => $venda, 'amount' => '50,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);
    $cabeAte(90, 110.0);
    $this->loja->devolver($venda)->assertOk();
    $cabeAte(90, 110.0);

    // Sem limite no cadastro, e à vista, nunca é recusada.
    expect($this->loja->vender($this->cliente, 500, ['cash' => 500]))->toBeGreaterThan(0);
    DB::table('contacts')->where('id', $this->cliente)->update(['credit_limit' => null]);
    expect(($this->passa)(99999))->toBeTrue();
});

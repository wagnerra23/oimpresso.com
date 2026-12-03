<?php

declare(strict_types=1);

// @covers-us CU-DEV-03 CU-DEV-04 CU-DEV-05

use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

/**
 * Contrato da DEVOLUÇÃO de venda — o que ainda não tinha dono.
 *
 * ⚠️ ESCOPO — leia antes de somar caso aqui. A *reintegração* de saldo já é contrato de
 * `UC-EST-03` (EstoqueDevolucaoVendaTest) e `UC-EST-04` (EstoqueDevolucaoVestuarioTest).
 * Este arquivo cobre SÓ o delta: a forma de upsert, o cálculo do valor e a exclusão.
 *
 *   CU-DEV-03 `[E0]` — 2ª devolução pelo total SOMA numa ocorrência nova; diminuir é recusado (ADR 0465)
 *   CU-DEV-04 `[V0]` — valor da devolução não infla com desconto percentual (vetor num_uf)
 *   CU-DEV-05 `[E0]` — excluir a devolução devolve o estoque ao estado anterior
 *
 * ─────────────────────────────────────────────────────────────────────────────
 * ANTI-VÁCUO
 * ─────────────────────────────────────────────────────────────────────────────
 * Cada contrato roda com um estado inicial ASSERTADO antes da ação. Um teste que só
 * afirma o estado final passaria verde por motivo errado (linha não encontrada, produto
 * sem saldo, devolução que nem gravou). Aqui o "antes" é medido, não assumido.
 * (proibicoes.md §5 2026-07-24 — "verde por não-execução")
 *
 * CU-DEV-03 mudou com a ADR 0465 (onda 1, passo 2), aprovada pelo [W] em 2026-12-02 (REGRA MESTRE:
 * três caminhos comparados + tabela antes→depois na própria ADR). Antes, a 2ª devolução atribuía a
 * quantidade e substituía a 1ª; agora cada aumento vira uma ocorrência e o acumulado é a soma.
 *
 * @see app/Utils/TransactionUtil.php::addSellReturn (6081-6192)
 * @see memory/requisitos/Sells/CASOS-USO-DEVOLUCAO.md
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente — rode na lane MySQL (estoque-pest) ou CT 100.');
    }

    $this->biz = EstoqueFixture::businessId();
    $this->userId = EstoqueFixture::userId($this->biz);
    session(['user.business_id' => $this->biz]);

    $this->devolver = function (array $venda, $quantidade, array $extra = [], bool $ufNumber = false) {
        $input = array_merge([
            'transaction_id' => $venda['transaction_id'],
            'discount_type' => 'fixed',
            'discount_amount' => 0,
            'products' => [[
                'sell_line_id' => $venda['sell_line_id'],
                'quantity' => $quantidade,
                'unit_price_inc_tax' => 20.0,
            ]],
        ], $extra);

        return app(TransactionUtil::class)->addSellReturn($input, $this->biz, $this->userId, $ufNumber);
    };

    $this->contarDevolucoes = fn (int $vendaId) => (int) DB::table('transactions')
        ->where('type', 'sell_return')
        ->where('return_parent_id', $vendaId)
        ->count();
});

/*
 * CU-DEV-03, depois da ADR 0465 (onda 1, passo 2): o caminho "total por linha" não substitui mais.
 *
 *   venda 5 un · estoque pós-venda 5
 *   1ª chamada, total 3  → quantity_returned 3 · estoque 8 · 1 sell_return · 1 ocorrência (3)
 *   2ª chamada, total 2  → RECUSADA (diminuir é cancelar a ocorrência) · nada muda (3 · 8)
 *   3ª chamada, total 5  → +2 numa ocorrência nova · quantity_returned 5 · estoque 10 · 1 sell_return
 *   Antes, a 2ª chamada atribuía 2 e o estoque caía para 7: a primeira devolução sumia.
 */
it('CU-DEV-03 · segunda devolução pelo total: aumentar soma numa ocorrência nova, diminuir é recusado', function () {
    $loc = EstoqueFixture::locationId($this->biz);
    $produto = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($produto, 0, $loc, 5.0); // saldo pós-venda de 5
    $venda = EstoqueFixture::saleWithLine($produto, 0, $loc, 5.0);
    $ocorrencias = fn () => DB::table('devolucao_ocorrencias')
        ->where('business_id', $this->biz)
        ->where('origem_transaction_id', $venda['transaction_id'])
        ->whereNull('cancelada_em')
        ->count();
    $devolvido = fn () => (float) DB::table('transaction_sell_lines')->where('id', $venda['sell_line_id'])->value('quantity_returned');

    // ANTES — medido, não assumido.
    expect(($this->contarDevolucoes)($venda['transaction_id']))->toBe(0);

    // 1ª: total 3.
    ($this->devolver)($venda, 3.0);
    expect(EstoqueFixture::currentStock($produto, 0, $loc))->toBe(8.0)
        ->and($devolvido())->toBe(3.0)
        ->and(($this->contarDevolucoes)($venda['transaction_id']))->toBe(1)
        ->and($ocorrencias())->toBe(1);

    // 2ª: total 2 — diminuir é recusado e nada muda.
    expect(fn () => ($this->devolver)($venda, 2.0))
        ->toThrow(\App\Exceptions\SellReturnExceedsSold::class, 'não pode diminuir');
    expect(EstoqueFixture::currentStock($produto, 0, $loc))->toBe(8.0)
        ->and($devolvido())->toBe(3.0)
        ->and($ocorrencias())->toBe(1);

    // 3ª: total 5 — soma mais 2 numa ocorrência nova; o sell_return continua um só.
    ($this->devolver)($venda, 5.0);
    expect(EstoqueFixture::currentStock($produto, 0, $loc))->toBe(10.0)
        ->and($devolvido())->toBe(5.0)
        ->and(($this->contarDevolucoes)($venda['transaction_id']))->toBe(1)
        ->and($ocorrencias())->toBe(2);
});

it('CU-DEV-04 · valor da devolução não infla com desconto percentual (num_uf, vetor do incidente 2026-06-05)', function () {
    $loc = EstoqueFixture::locationId($this->biz);
    $produto = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($produto, 0, $loc, 5.0);
    $venda = EstoqueFixture::saleWithLine($produto, 0, $loc, 5.0, 227.90);

    // Caminho pt-BR REAL: o form manda string com vírgula e `$uf_number = true` parseia.
    $devolucao = ($this->devolver)($venda, '1', [
        'discount_type' => 'percentage',
        'discount_amount' => '10,05',
        'products' => [[
            'sell_line_id' => $venda['sell_line_id'],
            'quantity' => '1',
            'unit_price_inc_tax' => '227,90',
        ]],
    ], true);

    expect((float) $devolucao->total_before_tax)->toBe(227.90);

    // O invariante que o incidente violou: desconto REDUZ, nunca infla ~x100k.
    expect((float) $devolucao->final_total)
        ->toBeLessThanOrEqual((float) $devolucao->total_before_tax)
        ->and((float) $devolucao->final_total)->toBeGreaterThan(0.0)
        ->and(round((float) $devolucao->final_total, 5))->toBe(204.99605);
});

it('CU-DEV-05 · excluir a devolução devolve o estoque ao estado anterior', function () {
    $loc = EstoqueFixture::locationId($this->biz);
    $produto = EstoqueFixture::singleProduct($this->biz);
    EstoqueFixture::setStock($produto, 0, $loc, 5.0);
    $venda = EstoqueFixture::saleWithLine($produto, 0, $loc, 5.0);

    $devolucao = ($this->devolver)($venda, 3.0);
    expect(EstoqueFixture::currentStock($produto, 0, $loc))->toBe(8.0);

    // O CHOKEPOINT REAL — SellReturnController@destroy, via HTTP. Replicar aqui a lógica
    // dele (quantity_returned=0 + updateProductQuantity) faria um teste da CÓPIA: passaria
    // verde com o controller quebrado. (proibicoes.md §5 2026-08-14)
    $usuario = \App\User::find($this->userId);
    \Spatie\Permission\Models\Permission::firstOrCreate(['name' => 'access_sell_return', 'guard_name' => 'web']);
    $usuario->givePermissionTo('access_sell_return');

    // `Util::num_f` lê `session('currency')[...]` sem fallback (Util.php:116-117), e o destroy
    // o chama. Em produção quem popula é o middleware SetSessionData; num request de teste a
    // sessão nasce vazia, `num_f` estoura e o `catch` do controller devolve um genérico
    // "algo deu errado" — que pareceria defeito do produto e é sessão incompleta. Semear via
    // withSession() replica produção SÓ neste request (no beforeEach global, quebra os outros
    // dois casos, que não passam por HTTP).
    $resposta = $this->actingAs($usuario)
        ->withSession([
            'user.business_id' => $this->biz,
            'currency' => ['thousand_separator' => '.', 'decimal_separator' => ',', 'symbol' => 'R$', 'code' => 'BRL'],
            'business.currency_precision' => 2,
            'business.quantity_precision' => 2,
        ])
        ->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])
        ->deleteJson("/sell-return/{$devolucao->id}");

    $resposta->assertOk()->assertJson(['success' => 1]);

    expect(EstoqueFixture::currentStock($produto, 0, $loc))
        ->toBe(5.0, 'excluir a devolucao reverte o credito de estoque')
        ->and(($this->contarDevolucoes)($venda['transaction_id']))
        ->toBe(0, 'o sell_return sai da base');
});

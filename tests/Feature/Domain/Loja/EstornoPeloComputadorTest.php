<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * Desfazer o recebimento pela Visão Unificada (POST /financeiro/unificado/{id}/estornar), com a regra do app.
 *
 * CONTA À MÃO
 *   UC-150  100 recebidos e desfeitos → baixas 100 − 100 = 0; em aberto 100; venda volta a `due`
 *   UC-151  100 vencida com 110 recebidos (2% + 8%): o Recebido do mês sobe 110 e volta ao que era
 *   UC-152  recebe 60 da mesma (50 de principal): desfeito, faltam 50 + 50 = 100 numa conta só, e a multa volta a valer (110)
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    app(RegrasDaLoja::class)->definir($this->loja->biz, 'crediario', true);
    $this->loja->como($this->loja->vendedora);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Estorno');
    $this->estornar = function (int $titulo, string $motivo = 'recebido na conta errada') {
        $this->loja->como($this->loja->gerente);

        return $this->post("/financeiro/unificado/{$titulo}/estornar", ['motivo' => $motivo]);
    };
    /** [principal, multa + juros] líquidos de estorno, em todos os títulos da cliente. */
    $this->liquido = fn () => array_map('floatval', (array) DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')
        ->where('t.cliente_id', $this->cliente)->selectRaw('SUM(b.valor_baixa) AS principal, SUM(b.multa + b.juros) AS acrescimo')->first());
    $this->recebidoNoMes = function (): float {
        $this->loja->como($this->loja->gerente);
        $v = null;
        $this->get('/financeiro/unificado?data_campo=pagamento')->assertInertia(function ($p) use (&$v) { $v = $p->toArray()['props']['kpis']['recebido']['valor']; });

        return (float) $v;
    };
});

it('UC-VLOJ-150 · desfaz o recebimento com motivo: volta a receber, a venda volta a dever e nada é apagado', function () {
    $venda = $this->loja->vender($this->cliente, 100);
    $id = $this->loja->titulo($venda)->id;
    $this->loja->receberNoFinanceiro($venda, 100);
    expect($this->loja->situacao($venda))->toBe('paid');

    ($this->estornar)($id, 'x')->assertSessionHasErrors('motivo');
    ($this->estornar)($id)->assertSessionHas('success', 'Recebimento desfeito: o lançamento voltou a receber.');
    expect([$this->loja->titulo($venda)->status, $this->loja->aberto($venda), $this->loja->situacao($venda)])->toBe(['aberto', 100.0, 'due']);
    // Segundo caminho: as duas linhas continuam no livro e somam zero; o histórico guarda o motivo.
    expect(DB::table('fin_titulo_baixas')->where('titulo_id', $id)->count())->toBe(2)->and(($this->liquido)())->toBe(['principal' => 0.0, 'acrescimo' => 0.0]);
    expect((string) DB::table('activity_log')->where('log_name', 'financeiro.app')->where('subject_id', $id)->orderByDesc('id')->value('description'))->toContain('Motivo: recebido na conta errada');

    ($this->estornar)($id)->assertSessionHasErrors(['motivo' => 'Este lançamento ainda não foi recebido.']); // repetir não estorna de novo
    expect(($this->liquido)()['principal'])->toBe(0.0);
    $this->loja->receberNoFinanceiro($venda, 100); // e dá para receber de novo
    expect($this->loja->situacao($venda))->toBe('paid');
});

it('UC-VLOJ-151 · desfazer um recebimento com multa e juros tira os 110 do Recebido, não só os 100', function () {
    foreach (['juros_no_crediario' => true, 'crediario_multa_pct' => 2, 'crediario_juros_mes_pct' => 8] as $regra => $v) {
        app(RegrasDaLoja::class)->definir($this->loja->biz, $regra, $v);
    }
    $venda = $this->loja->venderVencida($this->cliente, 100, 30);
    $antes = ($this->recebidoNoMes)();
    $this->loja->receberNoFinanceiro($venda, 110);
    expect(round(($this->recebidoNoMes)() - $antes, 2))->toBe(110.0);

    ($this->estornar)($this->loja->titulo($venda)->id)->assertSessionHasNoErrors();
    expect(round(($this->recebidoNoMes)() - $antes, 2))->toBe(0.0)->and(($this->liquido)())->toBe(['principal' => 0.0, 'acrescimo' => 0.0]);
});

it('UC-VLOJ-152 · desfazer uma parte recebida: o pedaço volta para a conta e a multa da parcela volta a valer', function () {
    foreach (['juros_no_crediario' => true, 'crediario_multa_pct' => 2, 'crediario_juros_mes_pct' => 8] as $regra => $v) {
        app(RegrasDaLoja::class)->definir($this->loja->biz, $regra, $v);
    }
    $venda = $this->loja->venderVencida($this->cliente, 100, 30);
    $pai = $this->loja->titulo($venda)->id;
    $this->loja->receberNoFinanceiro($venda, 60);
    $pedaco = (int) DB::table('fin_titulos')->where('titulo_pai_id', $pai)->value('id');

    ($this->estornar)($pedaco)->assertSessionHasNoErrors();
    $abertos = DB::table('fin_titulos')->where('cliente_id', $this->cliente)->where('status', 'aberto')->pluck('valor_aberto')->map(fn ($v) => (float) $v)->all();
    // Uma conta só: o pedaço solto seguia cobrável depois de a venda ser paga inteira por outra tela (US-FIN-107).
    expect($abertos)->toBe([100.0])->and(DB::table('fin_titulos')->where('id', $pedaco)->value('status'))->toBe('cancelado')->and($this->loja->situacao($venda))->toBe('due');
    // Devido de novo: 2,00 de multa e 8,00 de juros → os 110 do começo.
    $this->loja->como($this->loja->gerente);
    $this->post("/financeiro/unificado/{$pai}/baixar", ['valor_baixa' => 110, 'conta_bancaria_id' => $this->loja->contaBancaria()])->assertSessionHasNoErrors();
    expect(($this->liquido)())->toBe(['principal' => 100.0, 'acrescimo' => 10.0])->and($this->loja->situacao($venda))->toBe('paid');
});

it('UC-VLOJ-153 · [T0] sem permissão, de outra empresa, paga na venda ou agrupada: não desfaz por aqui', function () {
    $venda = $this->loja->vender($this->cliente, 100);
    $id = $this->loja->titulo($venda)->id;
    $this->loja->receberNoFinanceiro($venda, 100);

    $this->loja->como($this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->loja->empresa));
    $this->post("/financeiro/unificado/{$id}/estornar", ['motivo' => 'sem permissão'])->assertForbidden();
    $this->loja->como($this->usuarioComPermissoes(['financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $this->loja->vizinha));
    $this->post("/financeiro/unificado/{$id}/estornar", ['motivo' => 'vizinha'])->assertNotFound();
    expect($this->loja->situacao($venda))->toBe('paid');

    // Parcelas agrupadas: reabrir a de origem deixaria a dívida duas vezes, nela e na parcela nova.
    $this->loja->como($this->loja->vendedora);
    [$a, $b] = [$this->loja->titulo($this->loja->vender($this->cliente, 30))->id, $this->loja->titulo($this->loja->vender($this->cliente, 40))->id];
    app(\Modules\Financeiro\Services\AgrupamentoDeTitulos::class)->agrupar($this->loja->biz, [$a, $b], (int) $this->loja->gerente->id);
    ($this->estornar)($a)->assertSessionHasErrors('motivo');
    expect((float) DB::table('fin_titulos')->where('cliente_id', $this->cliente)->whereIn('status', ['aberto', 'parcial'])->sum('valor_aberto'))->toBe(70.0);
});

it('UC-VLOJ-241 · desfaz só o dinheiro: o que foi abatido por devolução ou desconto continua abatido', function (string $meio) {
    $venda = $this->loja->vender($this->cliente, 100);
    $t = $this->loja->titulo($venda);
    // 30,00 abatidos sem dinheiro, como a devolução e o desconto concedido gravam.
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->loja->biz, 'titulo_id' => $t->id, 'conta_bancaria_id' => $this->loja->contaBancaria(), 'valor_baixa' => 30,
        'juros' => 0, 'multa' => 0, 'desconto' => 0, 'data_baixa' => now()->toDateString(), 'meio_pagamento' => $meio, 'idempotency_key' => 'vloj241_'.uniqid(),
        'created_by' => $this->loja->gerente->id, 'created_at' => now()]);
    DB::table('fin_titulos')->where('id', $t->id)->update(['valor_aberto' => 70, 'status' => 'parcial']);
    $this->loja->receberNoFinanceiro($venda, 70);
    expect($this->loja->titulo($venda)->status)->toBe('quitado');

    ($this->estornar)($t->id)->assertSessionHasNoErrors();
    $depois = $this->loja->titulo($venda);
    // 100 − 30 = 70 a receber de novo; antes voltavam os 100 e a cliente devia o que já tinha devolvido.
    expect([(float) $depois->valor_total, (float) $depois->valor_aberto, $depois->status])->toBe([100.0, 70.0, 'parcial'])
        ->and(($this->liquido)()['principal'])->toBe(30.0);
    $this->loja->receberNoFinanceiro($venda, 70);
    expect($this->loja->titulo($venda)->status)->toBe('quitado')->and(($this->liquido)()['principal'])->toBe(100.0);
})->with(['compensacao', 'desconto']);

it('UC-VLOJ-241 · quitado só por abatimento não tem dinheiro para desfazer', function () {
    $venda = $this->loja->vender($this->cliente, 100);
    $t = $this->loja->titulo($venda);
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->loja->biz, 'titulo_id' => $t->id, 'conta_bancaria_id' => $this->loja->contaBancaria(), 'valor_baixa' => 100,
        'juros' => 0, 'multa' => 0, 'desconto' => 0, 'data_baixa' => now()->toDateString(), 'meio_pagamento' => 'compensacao', 'idempotency_key' => 'vloj241_'.uniqid(),
        'created_by' => $this->loja->gerente->id, 'created_at' => now()]);
    DB::table('fin_titulos')->where('id', $t->id)->update(['valor_aberto' => 0, 'status' => 'quitado']);
    ($this->estornar)($t->id)->assertSessionHasErrors('motivo');
    expect((float) $this->loja->titulo($venda)->valor_aberto)->toBe(0.0);
});

it('UC-VLOJ-617 · sem a chave, a Visão Unificada não desfaz recebimento, e o botão de receber propõe a parcela do mesmo jeito', function () {
    app(RegrasDaLoja::class)->definir($this->loja->biz, 'crediario', null);
    $venda = $this->loja->vender($this->cliente, 100);
    $this->loja->parcelar($venda, [[5, 40.0], [35, 60.0]]);
    $receber = fn () => app(\App\Services\Sells\RecebimentoDaVenda::class)->recebivel($this->loja->biz, $venda);
    // UC-SH-30: o botão recebe só a 1ª parcela, então o campo propõe os 40,00 dela, e não os 100,00, também sem a chave.
    expect($receber()['valor_a_cobrar'])->toBe(40.0)->and($receber()['valor_aberto'])->toBe(100.0);

    $this->loja->receberNoFinanceiro($venda, 40);
    $id = $this->loja->titulo($venda)->id;
    ($this->estornar)($id)->assertNotFound();
    expect(($this->liquido)()['principal'])->toBe(40.0);
    $this->get('/financeiro/unificado')->assertInertia(fn ($p) => $p->where('podeEstornar', null)->etc());

    app(RegrasDaLoja::class)->definir($this->loja->biz, 'crediario', true);
    ($this->estornar)($id)->assertSessionHasNoErrors();
    expect(($this->liquido)()['principal'])->toBe(0.0)->and($receber()['valor_a_cobrar'])->toBe(40.0);
});

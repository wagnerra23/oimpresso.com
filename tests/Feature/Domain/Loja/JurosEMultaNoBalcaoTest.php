<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * Multa e juros ao receber a parcela vencida (POST /financeiro/unificado/{id}/baixar, chave `juros_no_crediario`).
 *
 * CONTA À MÃO (multa 2%, juros 8% ao mês, por dia sobre mês de 30 dias)
 *   UC-139  100,00 vencida há 30 dias → multa 2,00 + juros 100 × 8% × 30/30 = 8,00 → devido 110,00
 *   UC-141  250,00 há 11 dias, juros de 1,99% → multa 5,00 + 250 × 0,0199 × 11/30 = 1,824 → 1,82 → 256,82
 *   UC-142  os mesmos 110,00: recebe 60 → 2 de multa, 8 de juros, 50 de principal; faltam 50.
 *           15 dias depois: 50 × 8% × 15/30 = 2,00 de juros, sem multa de novo → 52,00 quita. Total 112,00
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    $this->loja->como($this->loja->vendedora);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Juros');
    $this->ligar = function (int|float $multa = 2, int|float $juros = 8): void {
        foreach (['juros_no_crediario' => true, 'crediario_multa_pct' => $multa, 'crediario_juros_mes_pct' => $juros] as $regra => $v) {
            app(RegrasDaLoja::class)->definir($this->loja->biz, $regra, $v);
        }
    };
    $this->receber = function (int $titulo, float|null $valor, array $extra = []) {
        $this->loja->como($this->loja->gerente);

        return $this->post("/financeiro/unificado/{$titulo}/baixar", $extra + ['valor_baixa' => $valor, 'meio_pagamento' => 'dinheiro', 'conta_bancaria_id' => $this->loja->contaBancaria()]);
    };
    /** [principal, multa, juros] de cada baixa dos títulos da cliente. */
    $this->baixas = fn () => DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('t.cliente_id', $this->cliente)
        ->orderBy('b.id')->get(['b.valor_baixa', 'b.multa', 'b.juros'])->map(fn ($b) => [(float) $b->valor_baixa, (float) $b->multa, (float) $b->juros])->all();
    /** O "Recebido" do mês como o Financeiro mostra no alto da tela. */
    $this->recebidoNoMes = function (): float {
        $this->loja->como($this->loja->gerente);
        $v = null;
        $this->get('/financeiro/unificado?data_campo=pagamento')->assertOk()->assertInertia(function ($p) use (&$v) {
            $v = $p->toArray()['props']['kpis']['recebido']['valor'];
        });

        return (float) $v;
    };
});

it('UC-VLOJ-139 · receber 110 de um título de 100 vencido grava 100 no título e 10 de multa e juros', function () {
    ($this->ligar)();
    $venda = $this->loja->venderVencida($this->cliente, 100, 30);
    $antes = ($this->recebidoNoMes)();

    ($this->receber)($this->loja->titulo($venda)->id, 110)->assertSessionHasNoErrors()->assertSessionHas('success', 'Recebimento confirmado. Multa e juros: R$ 10,00');

    expect(($this->baixas)())->toBe([[100.0, 2.0, 8.0]]);
    expect([$this->loja->titulo($venda)->status, $this->loja->aberto($venda), $this->loja->situacao($venda)])->toBe(['quitado', 0.0, 'paid']);
    // Segundo caminho: o Recebido do mês sobe os 110 que entraram no caixa.
    expect(round(($this->recebidoNoMes)() - $antes, 2))->toBe(110.0);
});

it('UC-VLOJ-140 · com a chave desligada segue como antes: 110 grava 100, sem acréscimo, e a tela não recebe nada', function () {
    $venda = $this->loja->venderVencida($this->cliente, 100, 30);
    ($this->receber)($this->loja->titulo($venda)->id, 110)->assertSessionHas('success', 'Recebimento confirmado em R$ 100,00, o que estava em aberto. Os R$ 10,00 a mais não foram lançados');
    expect(($this->baixas)())->toBe([[100.0, 0.0, 0.0]]);

    $prop = function () {
        $v = 'ausente';
        $this->get('/financeiro/unificado')->assertInertia(function ($p) use (&$v) {
            $v = $p->toArray()['props']['acrescimoPorAtraso'];
        });

        return $v;
    };
    expect($prop())->toBeNull();
    ($this->ligar)(2, 1.99);
    expect($prop())->toBe(['multa_pct' => 2, 'juros_mes_pct' => 1.99, 'pode_dispensar' => false]);
});

it('UC-VLOJ-141 · percentual com 2 casas pelo comando, juros por dia, e o que passa do devido é recusado, não cortado', function () {
    $biz = $this->loja->biz;
    $this->artisan("loja:regras {$biz} --ligar=juros_no_crediario")->assertSuccessful();
    $this->artisan("loja:regras {$biz} --ligar=crediario_multa_pct --valor=2")->assertSuccessful();
    $this->artisan("loja:regras {$biz} --ligar=crediario_juros_mes_pct --valor=1,99")->assertSuccessful();
    expect(app(RegrasDaLoja::class)->valor($biz, 'crediario_juros_mes_pct'))->toBe(1.99);
    $venda = $this->loja->venderVencida($this->cliente, 250, 11);
    $id = $this->loja->titulo($venda)->id;

    ($this->receber)($id, 256.83)->assertSessionHasErrors(['valor_baixa' => 'O valor passa do devido: R$ 250,00 + R$ 5,00 de multa + R$ 1,82 de juros = R$ 256,82.']);
    ($this->receber)($id, null)->assertSessionHasErrors('valor_baixa'); // sem valor não supõe que o acréscimo foi cobrado
    expect(($this->baixas)())->toBe([]);
    ($this->receber)($id, 256.82)->assertSessionHasNoErrors();
    expect(($this->baixas)())->toBe([[250.0, 5.0, 1.82]]);

    // Em dia não tem acréscimo: 101 de 100 é recusado, 100 quita.
    $emDia = $this->loja->titulo((function () { $this->loja->como($this->loja->vendedora); return $this->loja->vender($this->cliente, 100); })())->id;
    ($this->receber)($emDia, 101)->assertSessionHasErrors(['valor_baixa' => 'O valor passa do que falta receber: R$ 100,00.']);
    ($this->receber)($emDia, 100)->assertSessionHasNoErrors();
});

it('UC-VLOJ-142 · em partes paga primeiro multa e juros, e o resto não paga multa de novo', function () {
    ($this->ligar)();
    $venda = $this->loja->venderVencida($this->cliente, 100, 30);
    $id = $this->loja->titulo($venda)->id;

    ($this->receber)($id, 60)->assertSessionHasNoErrors();
    expect(($this->baixas)())->toBe([[50.0, 2.0, 8.0]])->and($this->loja->aberto($venda))->toBe(50.0)->and($this->loja->situacao($venda))->toBe('partial');
    ($this->receber)($id, 50.01)->assertSessionHasErrors('valor_baixa'); // no mesmo dia faltam só os 50

    $this->travel(15)->days();
    ($this->receber)($id, 52)->assertSessionHasNoErrors();
    expect(($this->baixas)())->toBe([[50.0, 2.0, 8.0], [50.0, 0.0, 2.0]])->and($this->loja->situacao($venda))->toBe('paid');
    // Segundo caminho: tudo o que entrou = venda + acréscimos = 60 + 52.
    expect(array_sum(array_map('array_sum', ($this->baixas)())))->toBe(112.0);
});

it('UC-VLOJ-143 · dispensar multa e juros só com permissão, e a baixa guarda quanto foi dispensado', function () {
    ($this->ligar)();
    $venda = $this->loja->venderVencida($this->cliente, 100, 30);
    $id = $this->loja->titulo($venda)->id;

    ($this->receber)($id, 100, ['dispensar_acrescimo' => 1])->assertForbidden();
    expect(($this->baixas)())->toBe([]);

    $chefe = $this->usuarioComPermissoes(['financeiro.contas_receber.view', 'financeiro.contas_receber.baixar', 'financeiro.juros.dispensar'], $this->loja->empresa);
    $this->loja->como($chefe);
    $this->post("/financeiro/unificado/{$id}/baixar", ['valor_baixa' => 100, 'dispensar_acrescimo' => 1, 'conta_bancaria_id' => $this->loja->contaBancaria()])->assertSessionHasNoErrors();
    expect(($this->baixas)())->toBe([[100.0, 0.0, 0.0]]);
    expect((string) DB::table('fin_titulo_baixas')->where('titulo_id', $id)->value('observacoes'))->toContain('multa e juros dispensados: R$ 10,00');
});

it('UC-VLOJ-144 · o lote deixa a vencida com acréscimo de fora, e a gaveta da venda propõe o valor com multa e juros', function () {
    ($this->ligar)();
    $vencida = $this->loja->venderVencida($this->cliente, 100, 30);
    $emDia = $this->loja->vender($this->cliente, 70);
    app(RegrasDaLoja::class)->definir($this->loja->vizinha->id, 'juros_no_crediario', null); // [T0] a chave é só desta empresa
    expect(app(\App\Services\Loja\AcrescimoPorAtraso::class)->taxas($this->loja->vizinha->id))->toBeNull();

    $proposto = app(\App\Services\Sells\RecebimentoDaVenda::class)->recebivel($this->loja->biz, $vencida);
    expect([$proposto['valor_aberto'], $proposto['valor_a_cobrar']])->toBe([100.0, 110.0]);

    $this->loja->contaBancaria();
    $this->loja->como($this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->loja->empresa));
    $this->post('/financeiro/unificado/bulk', ['action' => 'baixar', 'ids' => [$this->loja->titulo($vencida)->id, $this->loja->titulo($emDia)->id]])
        ->assertSessionHas('success', '1 baixas em lote confirmadas (R$ 70,00). 1 vencido tem multa e juros: receba um a um.');
    expect([$this->loja->aberto($vencida), $this->loja->aberto($emDia)])->toBe([100.0, 0.0]);
});

<?php

declare(strict_types=1);

use App\Services\Loja\DividaDoCliente;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\ConferenciaDoDinheiro;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * Renegociar parcelas em aberto (POST /financeiro/unificado/renegociar, chave `crediario`).
 *
 * CONTA À MÃO — novas = saldo antigo + acréscimo − desconto − entrada
 *   UC-154  80,00 + 40,00 = 120,00 · + 10,00 de juros − 30,00 de entrada = 100,00 em 3 → 33,33 + 33,33 + 33,34
 *   UC-155  120,00 − 20,00 de desconto = 100,00 em 2 × 50,00; pagas as duas, as vendas ficam pagas (100 em dinheiro)
 *   UC-156  desfeito antes de pagar: volta a 80,00 + 40,00 e nada do acordo fica de pé
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulo_renegociacoes')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro e renegociação ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    app(RegrasDaLoja::class)->definir($this->loja->biz, 'crediario', true);
    $this->caixa = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar', 'financeiro.juros.dispensar'], $this->loja->empresa);
    $this->loja->como($this->loja->vendedora);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Acordo');
    $this->a = $this->loja->vender($this->cliente, 80);
    $this->b = $this->loja->vender($this->cliente, 40);
    $this->velhas = [(int) $this->loja->titulo($this->a)->id, (int) $this->loja->titulo($this->b)->id];

    $this->renegociar = function (array $termos, ?array $ids = null) {
        $this->loja->como($this->caixa);

        return $this->post('/financeiro/unificado/renegociar', $termos + ['ids' => $ids ?? $this->velhas, 'parcelas' => 2, 'primeiro' => now()->addMonth()->toDateString(),
            'conta_bancaria_id' => $this->loja->contaBancaria(), 'meio_pagamento' => 'dinheiro']);
    };
    $this->abertas = fn () => DB::table('fin_titulos')->where('business_id', $this->loja->biz)->where('cliente_id', $this->cliente)->whereIn('status', ['aberto', 'parcial'])
        ->orderBy('vencimento')->orderBy('id')->get();
    $this->valores = fn () => ($this->abertas)()->map(fn ($t) => (float) $t->valor_aberto)->all();
    $this->receber = function (int $titulo) {
        $this->loja->como($this->caixa);
        $this->post("/financeiro/unificado/{$titulo}/baixar", ['meio_pagamento' => 'pix', 'conta_bancaria_id' => $this->loja->contaBancaria()])->assertSessionHasNoErrors();
    };
    $this->diferencas = fn () => array_intersect_key(app(ConferenciaDoDinheiro::class)->divergencias($this->loja->biz, null, 0),
        array_flip(['situacao_da_venda', 'titulo_diferente_da_venda', 'aberto_do_titulo', 'baixa_acima_do_titulo', 'recebido_duas_vezes']));
    $this->acordo = fn () => (int) DB::table('fin_titulo_agrupamentos')->where('business_id', $this->loja->biz)->where('cliente_id', $this->cliente)->max('id');
});

it('UC-VLOJ-154 · 120,00 + 10,00 de juros − 30,00 de entrada = 100,00 em três, com a composição guardada', function () {
    ($this->renegociar)(['acrescimo' => '10.00', 'entrada' => '30.00', 'parcelas' => 3])->assertSessionHasNoErrors()->assertSessionHas('success');

    expect(($this->valores)())->toBe([33.33, 33.33, 33.34]);
    expect(($this->abertas)()->map(fn ($t) => substr((string) $t->vencimento, 0, 10))->all())
        ->toBe(array_map(fn ($m) => now()->addMonth()->addMonthsNoOverflow($m)->toDateString(), [0, 1, 2]));
    // Segundo caminho: a dívida da cliente, que o limite de crédito e o bloqueio por atraso usam, é a soma das novas.
    expect(app(DividaDoCliente::class)->total($this->loja->biz, $this->cliente))->toBe(100.0);
    // De onde veio: 80 + 40; e só a entrada é dinheiro que entrou.
    expect(DB::table('fin_titulo_agrupamento_itens')->where('agrupamento_id', ($this->acordo)())->orderBy('id')->pluck('valor', 'titulo_id')->map(fn ($v) => (float) $v)->all())
        ->toBe([$this->velhas[0] => 80.0, $this->velhas[1] => 40.0]);
    expect((float) DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('t.cliente_id', $this->cliente)
        ->whereNotIn('b.meio_pagamento', ['compensacao', 'desconto'])->sum('b.valor_baixa'))->toBe(30.0);

    $this->get('/financeiro/unificado/acordos/'.($this->acordo)().'/carne')->assertOk()->assertSee('3 de 3')->assertSee('R$ 33,34')->assertSee('Acordo G-');
    $this->get('/financeiro/unificado/acordos/'.($this->acordo)().'/promissoria')->assertOk()->assertSee('R$ 100,00');
});

it('UC-VLOJ-155 · com desconto de 20,00 ficam 2 × 50,00; as vendas só ficam pagas quando o acordo inteiro é recebido', function () {
    ($this->renegociar)(['desconto' => '20.00'])->assertSessionHasNoErrors();
    expect(($this->valores)())->toBe([50.0, 50.0]);
    [$um, $dois] = ($this->abertas)()->pluck('id')->all();

    ($this->receber)((int) $um);
    expect($this->loja->situacao($this->a))->not->toBe('paid')->and($this->loja->situacao($this->b))->not->toBe('paid');
    ($this->receber)((int) $dois);
    expect([$this->loja->situacao($this->a), $this->loja->situacao($this->b), ($this->valores)()])->toBe(['paid', 'paid', []]);
    // Segundo caminho: 100 em dinheiro + 20 de desconto = os 120 vendidos.
    $porMeio = DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('t.cliente_id', $this->cliente)
        ->groupBy('b.meio_pagamento')->selectRaw('b.meio_pagamento AS meio, SUM(b.valor_baixa) AS soma')->pluck('soma', 'meio')->map(fn ($v) => (float) $v);
    expect([$porMeio['pix'], $porMeio['desconto'], $porMeio['compensacao']])->toBe([100.0, 20.0, 100.0]);
});

it('UC-VLOJ-156 · desfaz enquanto nada foi pago e volta tudo; com parcela paga, recusa', function () {
    $antes = ($this->diferencas)();
    ($this->renegociar)(['desconto' => '20.00', 'acrescimo' => '5.00']); // 105 em 2: 52,50 + 52,50
    expect(($this->valores)())->toBe([52.5, 52.5]);
    $this->post('/financeiro/unificado/agrupamentos/'.($this->acordo)().'/desfazer', ['motivo' => 'cliente desistiu'])->assertSessionHasNoErrors();
    expect(($this->valores)())->toBe([80.0, 40.0])->and([$this->loja->situacao($this->a), $this->loja->situacao($this->b)])->toBe(['due', 'due']);
    expect(app(DividaDoCliente::class)->total($this->loja->biz, $this->cliente))->toBe(120.0)->and(($this->diferencas)())->toBe($antes);

    ($this->renegociar)([]);
    ($this->receber)((int) ($this->abertas)()->first()->id);
    $this->post('/financeiro/unificado/agrupamentos/'.($this->acordo)().'/desfazer', ['motivo' => 'cliente desistiu'])->assertSessionHasErrors('motivo');
    expect(($this->valores)())->toBe([60.0]);
});

it('UC-VLOJ-157 · acordo renegociado de novo: a venda só fica paga quando o último é pago', function () {
    ($this->renegociar)([]);
    ($this->renegociar)(['parcelas' => 1, 'acrescimo' => '5.00'], ($this->abertas)()->pluck('id')->map(fn ($v) => (int) $v)->all()); // 120 + 5
    expect(($this->valores)())->toBe([125.0])->and($this->loja->situacao($this->a))->toBe('due');
    ($this->receber)((int) ($this->abertas)()->sole()->id);
    expect([$this->loja->situacao($this->a), $this->loja->situacao($this->b)])->toBe(['paid', 'paid']);
});

it('UC-VLOJ-158 · recusas: desconto sem permissão, conta que não fecha, clientes diferentes, chave desligada e a vizinha', function () {
    ($this->renegociar)(['entrada' => '120.00'])->assertSessionHasErrors('ids');
    ($this->renegociar)(['primeiro' => now()->subDay()->toDateString()])->assertSessionHasErrors('ids');
    $this->loja->como($this->loja->vendedora);
    $outra = (int) $this->loja->titulo($this->loja->vender($this->loja->cliente('Outra Fictícia'), 10))->id;
    ($this->renegociar)([], [$this->velhas[0], $outra])->assertSessionHasErrors('ids');

    $this->caixa = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $this->loja->empresa);
    ($this->renegociar)(['desconto' => '20.00'])->assertForbidden();

    // [T0] a vizinha não mexe nas parcelas desta loja, nem com a chave dela ligada.
    $daqui = $this->caixa;
    app(RegrasDaLoja::class)->definir($this->loja->vizinha->id, 'crediario', true);
    $this->caixa = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $this->loja->vizinha);
    ($this->renegociar)([])->assertSessionHasErrors('ids');

    $this->caixa = $daqui;
    app(RegrasDaLoja::class)->definir($this->loja->biz, 'crediario', null);
    ($this->renegociar)([])->assertNotFound();
    expect(($this->valores)())->toBe([80.0, 40.0]);
});

it('US-FIN-102 · conserto do filtro por loja', function () {
    ($this->renegociar)([])->assertSessionHasNoErrors();
    $acordo = ($this->acordo)();
    DB::table('fin_recursos')->updateOrInsert(['business_id' => $this->loja->biz, 'recurso' => 'por_loja'], ['ligado' => true, 'created_at' => now(), 'updated_at' => now()]);
    $de = function (int $loja): \App\User {
        \Spatie\Permission\Models\Permission::findOrCreate("location.{$loja}", 'web');
        $quem = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.baixar'], $this->loja->empresa);
        $quem->givePermissionTo("location.{$loja}");

        return $quem->fresh();
    };

    $this->loja->como($de(EstoqueFixture::locationId($this->loja->biz, '-RL-'.uniqid())));
    foreach (['carne', 'promissoria'] as $papel) {
        $this->get("/financeiro/unificado/acordos/{$acordo}/{$papel}")->assertNotFound();
    }
    $this->post("/financeiro/unificado/agrupamentos/{$acordo}/desfazer", ['motivo' => 'cliente desistiu'])->assertNotFound();
    expect(($this->valores)())->toBe([60.0, 60.0]);

    $this->loja->como($de($this->loja->loc));
    $this->get("/financeiro/unificado/acordos/{$acordo}/carne")->assertOk();
    $this->post("/financeiro/unificado/agrupamentos/{$acordo}/desfazer", ['motivo' => 'cliente desistiu'])->assertSessionHasNoErrors()->assertSessionHas('success');
    expect(($this->valores)())->toBe([80.0, 40.0]);
});

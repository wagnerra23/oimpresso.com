<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\ClienteDaLojaFixture;
use Tests\Support\EstoqueFixture;

/**
 * Venda de balcão em parcelas (chave `crediario`), pela rota da tela (POST /pos), com carnê e promissória.
 *
 * CONTA À MÃO
 *   UC-130  100,00 com 10,00 de entrada em 4 parcelas → 90,00 ÷ 4 = 22,50 × 4
 *   UC-131  100,00 em 3 → 33,33 + 33,33 + 33,34 = 100,00 (a última fecha o centavo)
 *   UC-134  120,00 em 3 × 40; recebe 10 da 2ª no Financeiro e 50 na venda → 1ª (40) quita, sobram 10 para
 *           abater a 3ª ou a 2ª: em aberto 120 − 10 − 50 = 60, nunca mais que isso
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('fin_titulos') || ! Schema::hasTable('venda_retiradas')) {
        $this->markTestSkipped('Schema UltimatePOS MySQL com Financeiro e crediário ausente.');
    }
    $this->loja = new ClienteDaLojaFixture($this);
    $this->loja->como($this->loja->vendedora);
    $this->cliente = $this->loja->cliente('Cliente Fictícia Carnê', ['tax_number' => '000.000.001-91']); // pii-allowlist (documento fictício)
    $this->ligar = fn (string $regra, bool|int|float $v = true) => app(RegrasDaLoja::class)->definir($this->loja->biz, $regra, $v);
    /** Plano como a tela manda: valores e vencimento a cada mês. */
    $this->plano = fn (float ...$valores) => array_map(fn ($v, $i) => ['valor' => number_format($v, 2, '.', ''),
        'vencimento' => now()->addMonthsNoOverflow($i + 1)->toDateString(), 'forma_pagamento' => 'outro'], $valores, array_keys($valores));
    $this->titulos = fn (int $venda) => DB::table('fin_titulos')->where('business_id', $this->loja->biz)->where('origem', 'venda')->where('origem_id', $venda)
        ->where('status', '!=', 'cancelado')->orderByRaw('COALESCE(parcela_numero, 1)')->get()
        ->map(fn ($t) => [(float) $t->valor_aberto, substr((string) $t->vencimento, 0, 10)])->all();
});

it('UC-VLOJ-130 · 100,00 com 10,00 de entrada em 4 parcelas: quatro títulos de 22,50, um por mês', function () {
    ($this->ligar)('crediario');
    $venda = $this->loja->vender($this->cliente, 100, ['cash' => 10], ['parcelas_plano' => ($this->plano)(22.5, 22.5, 22.5, 22.5)]);

    expect(($this->titulos)($venda))->toBe(array_map(fn ($m) => [22.5, now()->addMonthsNoOverflow($m)->toDateString()], [1, 2, 3, 4]));
    // Segundo caminho: entrada no caixa da venda + abertos no Financeiro = total da venda.
    $entrada = (float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount');
    expect([$entrada, $this->loja->aberto($venda), $this->loja->situacao($venda)])->toBe([10.0, 90.0, 'partial']);
    expect((int) DB::table('fin_titulos')->where('business_id', $this->loja->vizinha->id)->where('origem', 'venda')->where('origem_id', $venda)->count())->toBe(0);
});

it('UC-FUNI-46 · a entrada da venda em parcelas conta onde sempre contou: ninguém mudou o prazo; mudado o prazo depois, ela fica', function () {
    ($this->ligar)('crediario');
    \Spatie\Permission\Models\Permission::findOrCreate('financeiro.dashboard.view', 'web');
    $dono = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.contas_receber.view', 'financeiro.contas_receber.edit', 'access_all_locations'], \App\Business::find($this->loja->biz));
    /** Recebido do dia de vencimento `$dia`, e o que a tela diz que veio de fora. */
    $recebido = function (string $dia) use ($dono): array {
        $this->loja->como($dono);
        $k = $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])
            ->get("/financeiro/unificado?data_inicio={$dia}&data_fim={$dia}")->assertOk()->json('props.kpis.recebido');
        $this->flushHeaders();

        return [round((float) $k['valor'], 2), $k['de_fora']['valor'] ?? null];
    };
    $primeira = now()->addMonthsNoOverflow(1)->toDateString();
    $hoje = now()->toDateString();
    [$antesPrimeira, $antesHoje] = [$recebido($primeira)[0], $recebido($hoje)[0]];

    $this->loja->como($this->loja->vendedora);
    $venda = $this->loja->vender($this->cliente, 100, ['cash' => 10], ['parcelas_plano' => ($this->plano)(22.5, 22.5, 22.5, 22.5)]);
    $titulo = fn () => DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $venda)->whereNull('parcela_numero')->first();
    expect($recebido($primeira))->toBe([round($antesPrimeira + 10, 2), null])->and($recebido($hoje))->toBe([$antesHoje, null])
        ->and((string) $titulo()->metadata)->not->toContain('recebido_vencia');

    // Agora sim alguém dá mais prazo para a 1ª parcela: a entrada não sai do lugar, e a tela diz de onde ela vem.
    $novo = now()->addMonthsNoOverflow(6)->toDateString();
    $this->loja->como($dono);
    $this->put("/financeiro/unificado/{$titulo()->id}", ['cliente_descricao' => (string) $titulo()->cliente_descricao, 'vencimento' => $novo])->assertSessionHas('success');
    expect($recebido($primeira))->toBe([round($antesPrimeira + 10, 2), 10])->and($recebido($novo)[1])->toBeNull();
});

it('UC-VLOJ-131 · 100,00 em 3 fecha o centavo na última; plano que não fecha recusa a venda inteira', function () {
    ($this->ligar)('crediario');
    $venda = $this->loja->vender($this->cliente, 100, [], ['parcelas_plano' => ($this->plano)(33.33, 33.33, 33.34)]);
    expect(array_column(($this->titulos)($venda), 0))->toBe([33.33, 33.33, 33.34])->and($this->loja->aberto($venda))->toBe(100.0);

    expect($this->loja->vender($this->cliente, 100, [], ['parcelas_plano' => ($this->plano)(33.33, 33.33, 33.33)]))->toBe(0);
    // Fora de ordem e cliente padrão do balcão também recusam.
    expect($this->loja->vender($this->cliente, 100, [], ['parcelas_plano' => array_reverse(($this->plano)(50, 50))]))->toBe(0);
    $balcao = $this->loja->cliente('Cliente do balcão fictício', ['is_default' => 1]);
    expect($this->loja->vender($balcao, 100, [], ['parcelas_plano' => ($this->plano)(50, 50)]))->toBe(0);
});

it('UC-VLOJ-132 · com a chave desligada o pedido de parcelas é ignorado e a tela não recebe a seção', function () {
    $venda = $this->loja->vender($this->cliente, 100, [], ['parcelas_plano' => ($this->plano)(50, 50), 'retirado_por' => 1]);
    expect(array_column(($this->titulos)($venda), 0))->toBe([100.0])
        ->and(DB::table('sell_parcelas')->where('transaction_id', $venda)->count())->toBe(0);
    $this->get('/sells/'.$venda.'/carne')->assertNotFound();
    $this->getJson("/sells/{$venda}/sheet-data")->assertOk()->assertJsonPath('crediario', null);

    $prop = fn () => $this->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())])
        ->get('/sells/create')->assertOk()->json('props.crediario');
    $this->loja->como($this->loja->admin());
    expect($prop())->toBeNull();
    ($this->ligar)('crediario');
    expect($prop())->toBe(['maxParcelas' => 48]);
});

it('UC-VLOJ-133 · carnê com uma folha por parcela e promissória do total, com multa e juros da loja', function () {
    ($this->ligar)('crediario');
    ($this->ligar)('juros_no_crediario');
    ($this->ligar)('crediario_multa_pct', 2);
    ($this->ligar)('crediario_juros_mes_pct', 1.5);
    $venda = $this->loja->vender($this->cliente, 100, ['cash' => 10], ['parcelas_plano' => ($this->plano)(30, 30, 30)]);

    $carne = $this->get("/sells/{$venda}/carne")->assertOk();
    expect(substr_count($carne->getContent(), 'class="folha"'))->toBe(3);
    $carne->assertSee('3 de 3')->assertSee('R$ 30,00')->assertSee(now()->addMonthsNoOverflow(3)->format('d/m/Y'))
        ->assertSee('Cliente Fictícia Carnê')->assertSee('multa de 2,00% e juros de 1,50% ao mês');
    $this->get("/sells/{$venda}/carne?papel=80")->assertOk()->assertSee('80mm auto', false);
    // 3 × 30,00 = 90,00: a entrada já paga não entra na promissória.
    $this->get("/sells/{$venda}/promissoria")->assertOk()->assertSee('R$ 90,00')->assertSee('noventa reais')->assertSee('CPF: 000.000.001-91'); // pii-allowlist (documento fictício)
    $this->getJson("/sells/{$venda}/sheet-data")->assertOk()->assertJsonPath('crediario.carne', "/sells/{$venda}/carne");

    // Parcela recebida no Financeiro sai marcada no carnê reimpresso.
    $this->loja->receberNoFinanceiro($venda, 30);
    $this->get("/sells/{$venda}/carne")->assertSee('PAGA');

    // [T0] a vizinha não imprime o carnê desta loja, nem com a chave dela ligada.
    app(RegrasDaLoja::class)->definir($this->loja->vizinha->id, 'crediario', true);
    $this->loja->como($this->usuarioComPermissoes(['sell.view', 'direct_sell.view', 'print_invoice'], $this->loja->vizinha));
    $this->get("/sells/{$venda}/carne")->assertNotFound();
});

it('UC-VLOJ-134 · parte da 2ª parcela no Financeiro e depois pagamento na venda: o que falta é 60, contado uma vez', function () {
    ($this->ligar)('crediario');
    $venda = $this->loja->vender($this->cliente, 120, [], ['parcelas_plano' => ($this->plano)(40, 40, 40)]);
    $segunda = (int) DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $venda)->where('parcela_numero', 2)->value('id');
    $this->loja->como($this->loja->gerente);
    $this->post("/financeiro/unificado/{$segunda}/baixar", ['valor_baixa' => 10, 'meio_pagamento' => 'pix', 'conta_bancaria_id' => $this->loja->contaBancaria()])->assertRedirect();
    expect($this->loja->aberto($venda))->toBe(110.0);

    // O mesmo dinheiro não volta a aparecer: a 1ª (40) quita e 10 abatem as seguintes.
    $this->loja->como($this->loja->vendedora);
    $this->loja->receberDivida($this->cliente, '50,00');
    expect($this->loja->aberto($venda))->toBe(60.0);
    // Segundo caminho: todas as baixas dos títulos da cliente + em aberto = total da venda.
    $baixado = (float) DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('t.cliente_id', $this->cliente)->sum('b.valor_baixa');
    expect($baixado + $this->loja->aberto($venda))->toBe(120.0);
});

it('UC-VLOJ-135 · parte da 1ª parcela no Financeiro e o resto dela na venda: a 1ª quita e sobram as outras duas', function () {
    ($this->ligar)('crediario');
    $venda = $this->loja->vender($this->cliente, 120, [], ['parcelas_plano' => ($this->plano)(40, 40, 40)]);
    $this->loja->receberNoFinanceiro($venda, 10);
    $this->loja->receberDivida($this->cliente, '30,00');
    expect(array_column(($this->titulos)($venda), 0))->toBe([0.0, 40.0, 40.0])->and($this->loja->aberto($venda))->toBe(80.0);
});

it('UC-VLOJ-242 · carnê reimpresso com parcela paga em parte cobra só o que falta', function () {
    ($this->ligar)('crediario');
    $venda = $this->loja->vender($this->cliente, 120, [], ['parcelas_plano' => ($this->plano)(40, 40, 40)]);
    $this->get("/sells/{$venda}/carne")->assertOk()->assertDontSee('Falta pagar');
    $segunda = (int) DB::table('fin_titulos')->where('origem', 'venda')->where('origem_id', $venda)->where('parcela_numero', 2)->value('id');
    $this->loja->como($this->loja->gerente);
    $this->post("/financeiro/unificado/{$segunda}/baixar", ['valor_baixa' => 10, 'meio_pagamento' => 'pix', 'conta_bancaria_id' => $this->loja->contaBancaria()])->assertRedirect();
    $this->loja->como($this->loja->vendedora);
    // Duas vias da 2ª parcela: recebeu 10,00 de 40,00, faltam 30,00.
    $html = (string) $this->get("/sells/{$venda}/carne")->assertOk()->assertSee('R$ 10,00 de R$ 40,00')->getContent();
    expect(substr_count($html, 'Falta pagar'))->toBe(2)->and(substr_count($html, 'R$ 30,00'))->toBe(2)->and($html)->not->toContain('PAGA');

    // Desfeito o recebimento, a parcela volta a dever os 40,00 inteiros.
    $pedaco = (int) DB::table('fin_titulos')->where('titulo_pai_id', $segunda)->value('id');
    $this->loja->como($this->loja->gerente);
    $this->post("/financeiro/unificado/{$pedaco}/estornar", ['motivo' => 'recebido na conta errada'])->assertSessionHasNoErrors();
    $this->loja->como($this->loja->vendedora);
    $this->get("/sells/{$venda}/carne")->assertOk()->assertDontSee('Falta pagar');
});

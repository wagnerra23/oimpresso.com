<?php

declare(strict_types=1);
// Cobre UC-VLOJ-688 a UC-VLOJ-697 (franqueado, pedido de mercadoria e royalties do mês).

use App\Services\Loja\MenuDaLoja;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\CenarioDeLojas;
use Tests\Support\EstoqueFixture;

/**
 * CONTA À MÃO, novembro de 2026, contrato de 5% de royalties, 2% de fundo e mínimo de 500,00:
 *   loja A 10.000,00 + 2.345,67 e devolução de 345,67; loja B 1.234,56.
 *   vendas 13.580,23 − 345,67 = base 13.234,56
 *   royalties 13.234,56 × 5% = 661,728 → 661,73 (passa do mínimo)
 *   fundo     13.234,56 × 2% = 264,6912 → 264,69
 *   cobrança  661,73 + 264,69 = 926,42, vence em 10/12/2026.
 * De fora: relatório de 3.000,00 − 100,00 = 2.900,00; 5% = 145,00, então vale o mínimo; contrato desde 16/11 = 15 de 30 dias =
 *   250,00; fundo 58,00; cobrança 308,00.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $this->travelTo('2026-12-05 10:00:00');
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->vizinha])->update(['pos_settings' => json_encode(['allow_overselling' => 0]), 'common_settings' => null]);
    app(RegrasDaLoja::class)->definir($this->biz, 'franquia', true);
    $this->cd = EstoqueFixture::locationId($this->biz, '-FRQ-CD');
    $this->a = EstoqueFixture::locationId($this->biz, '-FRQ-A');
    $this->b = EstoqueFixture::locationId($this->biz, '-FRQ-B');
    $this->rede = $this->usuarioComPermissoes(['business_settings.access', 'purchase.create', 'purchase_n_sell_report.view', 'access_all_locations'], $empresa);
    $this->dono = CenarioDeLojas::daLoja($this->usuarioComPermissoes(['purchase.create', 'purchase_n_sell_report.view'], $empresa), [$this->a, $this->b]);
    $this->contato = CaixaDaLoja::cliente($this->biz);
    $this->movimento = fn (int $loja, float $valor, string $quando, string $tipo = 'sell', string $status = 'final') => DB::table('transactions')->insert(['business_id' => $this->biz, 'location_id' => $loja, 'type' => $tipo, 'status' => $status, 'payment_status' => 'paid',
        'contact_id' => $this->contato, 'transaction_date' => $quando, 'total_before_tax' => $valor, 'final_total' => $valor, 'created_by' => $this->rede->id, 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
    $this->contrato = fn (array $mais = []) => $mais + ['contact_id' => $this->contato, 'lojas' => [$this->a, $this->b], 'de_fora' => false, 'royalties_pct' => 5, 'fundo_pct' => 2, 'minimo' => 500, 'dia_vencimento' => 10, 'tabela' => null, 'inicio' => '2026-01-01', 'fim' => null];
    $this->como = function (object $quem) {
        CaixaDaLoja::entrar($this, $quem);

        return $this;
    };
    $this->cadastrar = fn (array $mais = []) => (int) ($this->como)($this->rede)->postJson('/loja/franquias', ($this->contrato)($mais))->assertOk()->json('id');
    $this->tela = fn (object $quem, string $q = '?mes=2026-11') => ($this->como)($quem)->get('/loja/franquias'.$q)->assertOk()->viewData('page')['props'];
    $this->mesCheio = function () {
        ($this->movimento)($this->a, 10000, '2026-11-01 09:00:00');
        ($this->movimento)($this->a, 2345.67, '2026-11-30 21:30:00');
        ($this->movimento)($this->a, 345.67, '2026-11-20 10:00:00', 'sell_return');
        ($this->movimento)($this->b, 1234.56, '2026-11-15 10:00:00');
        // Fora da conta: orçamento, outro mês e loja que não é dele.
        ($this->movimento)($this->a, 999, '2026-11-10 10:00:00', 'sell', 'draft');
        ($this->movimento)($this->a, 888, '2026-12-01 00:10:00');
        ($this->movimento)($this->cd, 777, '2026-11-10 10:00:00');
    };
    $this->titulos = fn () => DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_chave', 'like', 'franquia%')->orderBy('id')->get();
});

it('UC-VLOJ-688 · cadastra o franqueado com contrato e lojas; loja de outro, cliente repetido e desligada são recusados', function () {
    $id = ($this->cadastrar)();
    expect(($this->tela)($this->rede)['franqueados'][0])->toMatchArray(['id' => $id, 'royalties_pct' => 5.0, 'fundo_pct' => 2.0, 'minimo' => 500.0, 'dia_vencimento' => 10])
        ->and(array_column(($this->tela)($this->rede)['franqueados'][0]['lojas'], 'id'))->toEqualCanonicalizing([$this->a, $this->b]);
    $outro = CaixaDaLoja::cliente($this->biz);
    $recusa = fn (array $mais) => ($this->como)($this->rede)->postJson('/loja/franquias', ($this->contrato)($mais))->assertStatus(422);
    $recusa([]);                                                          // o mesmo cliente
    $recusa(['contact_id' => $outro]);                                    // as mesmas lojas
    $recusa(['contact_id' => $outro, 'lojas' => []]);                     // sem loja nenhuma
    $recusa(['contact_id' => $outro, 'lojas' => [$this->cd], 'royalties_pct' => 101]);
    $recusa(['contact_id' => $outro, 'lojas' => [$this->cd], 'fim' => '2025-01-01']);
    $recusa(['contact_id' => CaixaDaLoja::cliente($this->vizinha), 'lojas' => [$this->cd]]);
    $recusa(['contact_id' => $outro, 'lojas' => [EstoqueFixture::locationId($this->vizinha)]]);
    expect(DB::table('loja_franqueados')->where('business_id', $this->biz)->count())->toBe(1);
    // Mudar o contrato mantém o mesmo franqueado.
    ($this->como)($this->rede)->postJson("/loja/franquias/{$id}", ($this->contrato)(['royalties_pct' => 6.25, 'lojas' => [$this->a]]))->assertOk();
    expect(($this->tela)($this->rede)['franqueados'][0])->toMatchArray(['id' => $id, 'royalties_pct' => 6.25]);
    expect(array_column(app(MenuDaLoja::class)->itens($this->rede), 'url'))->toContain('/loja/franquias');
    app(RegrasDaLoja::class)->definir($this->biz, 'franquia', false);
    ($this->como)($this->rede)->get('/loja/franquias')->assertNotFound();
    $this->postJson('/loja/franquias', ($this->contrato)())->assertNotFound();
});

it('UC-VLOJ-689 · o franqueado vê só a conta das lojas dele; quem trabalha em uma delas não vê a do dono', function () {
    $id = ($this->cadastrar)();
    $outro = CaixaDaLoja::cliente($this->biz);
    $alheio = ($this->cadastrar)(['contact_id' => $outro, 'lojas' => [$this->cd]]);
    $props = ($this->tela)($this->dono);
    expect($props['rede'])->toBeFalse()->and(array_column($props['franqueados'], 'id'))->toBe([$id])->and(array_column($props['contas'], 'franqueado_id'))->toBe([$id])->and((array) $props['lojas'])->toBe([]);
    foreach (["/loja/franquias/{$id}/fechar", "/loja/franquias/{$id}", "/loja/franquias/{$id}/relatorio"] as $rota) {
        ($this->como)($this->dono)->postJson($rota, ['mes' => '2026-11'])->assertForbidden();
    }
    ($this->como)($this->dono)->postJson('/loja/franquias/pedidos', ['franqueado_id' => $alheio, 'destino_id' => $this->cd, 'chave' => 'pedido-1', 'itens' => [['variation_id' => 1, 'quantidade' => 1]]])->assertStatus(422);
    $vendedora = CenarioDeLojas::daLoja($this->usuarioComPermissoes(['purchase_n_sell_report.view'], $this->seededTenant()), [$this->a]);
    expect(($this->tela)($vendedora))->toMatchArray(['franqueados' => [], 'contas' => [], 'pedidos' => []]);
    // Só quem vê relatório vê percentual e mínimo.
    $estoquista = CenarioDeLojas::daLoja($this->usuarioComPermissoes(['purchase.create'], $this->seededTenant()), [$this->a, $this->b]);
    $p = ($this->tela)($estoquista);
    expect($p['contas'])->toBeNull()->and($p['franqueados'][0])->not->toHaveKey('royalties_pct');
    // [T0] a empresa vizinha, ligada, não vê nem mexe.
    app(RegrasDaLoja::class)->definir($this->vizinha, 'franquia', true);
    $dela = $this->usuarioComPermissoes(['business_settings.access', 'purchase.create', 'purchase_n_sell_report.view', 'access_all_locations'], $this->seededSupportClientTenant());
    expect(($this->tela)($dela)['franqueados'])->toBe([]);
    ($this->como)($dela)->postJson("/loja/franquias/{$id}/fechar", ['mes' => '2026-11'])->assertNotFound();
    $this->postJson("/loja/franquias/{$id}", ($this->contrato)(['contact_id' => CaixaDaLoja::cliente($this->vizinha), 'lojas' => [], 'de_fora' => true]))->assertNotFound();
});

it('UC-VLOJ-690 · a conta do mês: vendas menos devoluções das lojas dele, royalties, fundo e total em centavos', function () {
    ($this->cadastrar)();
    ($this->mesCheio)();
    $c = ($this->tela)($this->dono)['contas'][0];
    expect($c)->toMatchArray(['vendas' => 13580.23, 'devolucoes' => 345.67, 'base' => 13234.56, 'royalties' => 661.73, 'fundo' => 264.69, 'total' => 926.42, 'pelo_minimo' => false, 'fechado' => null, 'vencimento' => '2026-12-10']);
    // Segundo caminho: soma linha a linha em centavos e a conta em decimal exato.
    $linhas = DB::table('transactions')->where('business_id', $this->biz)->whereIn('location_id', [$this->a, $this->b])->where('status', '<>', 'draft')->whereRaw("DATE_FORMAT(transaction_date, '%Y-%m') = '2026-11'")->get(['type', 'final_total']);
    $base = '0';
    foreach ($linhas as $l) {
        $base = $l->type === 'sell' ? bcadd($base, (string) $l->final_total, 4) : bcsub($base, (string) $l->final_total, 4);
    }
    expect((float) $base)->toBe($c['base'])->and((float) bcadd(bcmul($base, '0.05', 6), '0.005', 2))->toBe($c['royalties'])->and((float) bcadd(bcmul($base, '0.02', 6), '0.005', 2))->toBe($c['fundo'])
        ->and(round(array_sum(array_column($c['partes'], 'vendas')), 2))->toBe($c['vendas']);
});

it('UC-VLOJ-691 · loja de fora: a rede digita ou importa o relatório; vale o mínimo, proporcional no mês em que o contrato começa', function () {
    $id = ($this->cadastrar)(['lojas' => [], 'de_fora' => true, 'inicio' => '2026-11-16']);
    $c = fn () => ($this->tela)($this->rede)['contas'][0];
    expect($c()['falta_relatorio'])->toBeTrue()->and($c()['pode_fechar'])->toBeFalse();
    ($this->como)($this->rede)->postJson("/loja/franquias/{$id}/fechar", ['mes' => '2026-11'])->assertStatus(422)->assertJsonPath('message', 'Falta o relatório de vendas da loja de fora neste mês.');
    $this->postJson("/loja/franquias/{$id}/relatorio", ['mes' => '2026-11', 'vendas' => 3000, 'devolucoes' => 100])->assertOk();
    // 2.900,00 × 5% = 145,00 < mínimo 500,00 × 15/30 = 250,00; fundo 58,00; total 308,00.
    expect($c())->toMatchArray(['base' => 2900.0, 'minimo' => 250.0, 'pelo_minimo' => true, 'royalties' => 250.0, 'fundo' => 58.0, 'total' => 308.0]);

    // O arquivo troca o digitado: 1.500,50 + 2.000,00 − 200,50 (venda negativa) − 50,00 (coluna) e duas linhas fora do mês ou ilegíveis.
    $csv = UploadedFile::fake()->createWithContent('vendas.csv', "Loja de fora;;\nData;Vendas;Devoluções\n16/11/2026;1.500,50;0\n20/11/2026;2.000,00;50,00\n21/11/2026;-200,50;\n01/12/2026;999,00;\nTotal;3.300,00;\n");
    $this->post("/loja/franquias/{$id}/relatorio", ['mes' => '2026-11', 'arquivo' => $csv], ['Accept' => 'application/json'])->assertOk()->assertExactJson(['vendas' => 3500.5, 'devolucoes' => 250.5, 'linhas' => 3, 'fora' => 2]);
    expect($c())->toMatchArray(['base' => 3250.0, 'relatorio' => ['vendas' => 3500.5, 'devolucoes' => 250.5, 'origem' => 'arquivo']]);
    $errado = UploadedFile::fake()->createWithContent('x.csv', "Nome;Valor X\nA;1\n");
    $this->post("/loja/franquias/{$id}/relatorio", ['mes' => '2026-11', 'arquivo' => $errado], ['Accept' => 'application/json'])->assertStatus(422);
    // Franqueado com a loja dentro do sistema não tem relatório digitado; antes do contrato não há conta.
    $dentro = ($this->cadastrar)(['contact_id' => CaixaDaLoja::cliente($this->biz)]);
    $this->postJson("/loja/franquias/{$dentro}/relatorio", ['mes' => '2026-11', 'vendas' => 10])->assertStatus(422);
    expect(array_column(($this->tela)($this->rede, '?mes=2026-10')['contas'], 'franqueado_id'))->toBe([$dentro]);
});

it('UC-VLOJ-692 · fechar congela a conta e lança uma cobrança só no Financeiro; mês corrente não fecha', function () {
    $id = ($this->cadastrar)();
    ($this->mesCheio)();
    ($this->como)($this->rede)->postJson("/loja/franquias/{$id}/fechar", ['mes' => '2026-12'])->assertStatus(422);
    $f = $this->postJson("/loja/franquias/{$id}/fechar", ['mes' => '2026-11'])->assertOk()->json('id');
    expect($this->postJson("/loja/franquias/{$id}/fechar", ['mes' => '2026-11'])->assertOk()->json('id'))->toBe($f);
    $t = ($this->titulos)();
    expect($t)->toHaveCount(1)->and([$t[0]->tipo, $t[0]->status, (float) $t[0]->valor_total, (float) $t[0]->valor_aberto, (int) $t[0]->cliente_id, $t[0]->vencimento, $t[0]->competencia_mes])
        ->toBe(['receber', 'aberto', 926.42, 926.42, $this->contato, '2026-12-10', '2026-11'])->and($t[0]->observacoes)->toContain('royalties R$ 661,73 e fundo de propaganda R$ 264,69');
    // Mudou o contrato e entrou venda atrasada: a conta fechada não muda, e a tela diz a diferença.
    $this->postJson("/loja/franquias/{$id}", ($this->contrato)(['royalties_pct' => 9]))->assertOk();
    ($this->movimento)($this->a, 100, '2026-11-28 10:00:00');
    $c = ($this->tela)($this->dono)['contas'][0];
    expect($c)->toMatchArray(['royalties' => 661.73, 'total' => 926.42, 'royalties_pct' => 5.0])->and($c['fechado'])->toMatchArray(['conta' => 'aberto', 'mudou' => 100.0])
        ->and(($this->tela)($this->rede)['fundoDoAno'])->toBe(264.69);
});

it('UC-VLOJ-693 · desfazer cancela a cobrança enquanto ninguém pagou, e fechar de novo lança outra; pago, não desfaz', function () {
    $id = ($this->cadastrar)();
    ($this->mesCheio)();
    $fechar = fn () => (int) ($this->como)($this->rede)->postJson("/loja/franquias/{$id}/fechar", ['mes' => '2026-11'])->assertOk()->json('id');
    $f = $fechar();
    $this->postJson("/loja/franquias/fechamentos/{$f}/desfazer", [])->assertStatus(422);
    $this->postJson("/loja/franquias/fechamentos/{$f}/desfazer", ['motivo' => 'faltou uma venda'])->assertOk();
    $this->postJson("/loja/franquias/fechamentos/{$f}/desfazer", ['motivo' => 'clique duplo'])->assertOk();
    expect(($this->titulos)()->pluck('status')->all())->toBe(['cancelado'])->and(($this->tela)($this->rede)['contas'][0]['fechado'])->toBeNull();
    $novo = $fechar();
    expect($novo)->not->toBe($f)->and(($this->titulos)()->pluck('status')->all())->toBe(['cancelado', 'aberto']);
    // Pago no Financeiro (baixa ativa): o mês não reabre.
    $t = ($this->titulos)()->last();
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $t->id, 'valor_baixa' => 926.42, 'data_baixa' => '2026-12-05', 'meio_pagamento' => 'pix', 'idempotency_key' => uniqid('fr-'), 'created_by' => $this->rede->id]);
    DB::table('fin_titulos')->where('id', $t->id)->update(['status' => 'quitado', 'valor_aberto' => 0]);
    ($this->como)($this->rede)->postJson("/loja/franquias/fechamentos/{$novo}/desfazer", ['motivo' => 'tentativa'])->assertStatus(422)->assertJsonPath('message', 'Este título tem pagamento registrado. Estorne o pagamento antes de cancelar.');
    expect(($this->tela)($this->rede)['contas'][0]['fechado']['conta'])->toBe('quitado');
});

it('UC-VLOJ-694 · mês com mais devolução que venda não vira crédito: base zero, só o mínimo; sem mínimo, fecha sem cobrança', function () {
    $id = ($this->cadastrar)();
    ($this->movimento)($this->a, 100, '2026-11-10 10:00:00');
    ($this->movimento)($this->a, 180, '2026-11-12 10:00:00', 'sell_return');
    expect(($this->tela)($this->rede)['contas'][0])->toMatchArray(['base' => 0.0, 'royalties' => 500.0, 'fundo' => 0.0, 'total' => 500.0, 'pelo_minimo' => true]);
    ($this->como)($this->rede)->postJson("/loja/franquias/{$id}", ($this->contrato)(['minimo' => 0]))->assertOk();
    $this->postJson("/loja/franquias/{$id}/fechar", ['mes' => '2026-11'])->assertOk();
    expect(($this->titulos)())->toHaveCount(0)->and(($this->tela)($this->rede)['contas'][0]['fechado'])->toMatchArray(['conta' => null]);
});

/** Pedido: 4 P + 6 M a 50,00 (tabela do franqueado) = 500,00; a rede aprova 4 P + 5 M e separa 4 P + 4 M = 400,00. */
function franquiaPedido(object $t, array $contrato = [], array $mais = []): array
{
    $peca = CaixaDaLoja::peca($t->biz, ['P', 'M'], 120.0, [$t->cd => 10.0]);
    $v = array_column($peca->variations, 'variation_id');
    $id = ($t->cadastrar)($contrato + ['tabela' => CaixaDaLoja::tabela($t->biz, [$v[0] => 50.0, $v[1] => 50.0])]);

    return [$peca, $v, $id, $mais + ['franqueado_id' => $id, 'destino_id' => $t->a, 'chave' => 'pedido-'.uniqid(), 'itens' => [['variation_id' => $v[0], 'quantidade' => 4], ['variation_id' => $v[1], 'quantidade' => 6]]]];
}

it('UC-VLOJ-695 · o franqueado pede pela grade, com o preço dele e sem ver custo nem saldo da rede; a rede aprova menos', function () {
    [$peca, $v, $id, $corpo] = franquiaPedido($this);
    $g = ($this->como)($this->dono)->getJson("/loja/franquias/{$id}/grade/{$peca->productId}")->assertOk()->json();
    expect(array_values((array) $g['precos']))->toBe([50.0, 50.0])->and(json_encode($g))->not->toContain('cost')->not->toContain('custo');
    $p = $this->postJson('/loja/franquias/pedidos', $corpo)->assertOk()->json('id');
    expect($this->postJson('/loja/franquias/pedidos', $corpo)->assertOk()->json('id'))->toBe($p);
    $doDono = ($this->tela)($this->dono, "?ver={$p}")['aberto'];
    expect($doDono['total'])->toBe(500.0)->and((array) $doDono['itens'][0]['saldos'])->toBe([]);
    expect((array) ($this->tela)($this->rede, "?ver={$p}")['aberto']['itens'][0]['saldos'])->toBe([$this->cd => 10.0]);
    $itens = DB::table('loja_franquia_pedido_itens')->where('pedido_id', $p)->pluck('id', 'variation_id')->all();
    $qtd = fn (float $a, float $b) => ['itens' => [['id' => $itens[$v[0]], 'quantidade' => $a], ['id' => $itens[$v[1]], 'quantidade' => $b]]];
    ($this->como)($this->dono)->postJson("/loja/franquias/pedidos/{$p}/aprovar", $qtd(4, 6))->assertForbidden();
    ($this->como)($this->rede)->postJson("/loja/franquias/pedidos/{$p}/aprovar", $qtd(5, 6))->assertStatus(422);
    $this->postJson("/loja/franquias/pedidos/{$p}/aprovar", $qtd(0, 0))->assertStatus(422);
    $this->postJson("/loja/franquias/pedidos/{$p}/aprovar", $qtd(4, 5))->assertOk();
    $this->postJson("/loja/franquias/pedidos/{$p}/aprovar", $qtd(4, 5))->assertStatus(422); // já aprovado
    expect(($this->tela)($this->dono, "?ver={$p}")['aberto'])->toMatchArray(['situacao' => 'aprovado', 'total' => 450.0]);
    // Aprovado, o franqueado não cancela mais sozinho; a rede recusa dizendo por quê. Com pedido aberto, a chave não desliga.
    ($this->como)($this->dono)->postJson("/loja/franquias/pedidos/{$p}/encerrar")->assertStatus(422);
    expect(fn () => app(RegrasDaLoja::class)->definir($this->biz, 'franquia', false))->toThrow(App\Services\Loja\LojaException::class);
    ($this->como)($this->rede)->postJson("/loja/franquias/pedidos/{$p}/encerrar", ['motivo' => 'sem tecido'])->assertOk();
    expect(($this->tela)($this->dono, "?ver={$p}")['aberto'])->toMatchArray(['situacao' => 'recusado', 'motivo' => 'sem tecido'])->and(EstoqueFixture::currentStock($peca, 0, $this->cd))->toBe(10.0);
});

it('UC-VLOJ-696 · separado e mandado para loja do sistema vira transferência, uma vez, com a mercadoria cobrada', function () {
    [$peca, $v, , $corpo] = franquiaPedido($this);
    $p = ($this->como)($this->dono)->postJson('/loja/franquias/pedidos', $corpo)->assertOk()->json('id');
    $itens = DB::table('loja_franquia_pedido_itens')->where('pedido_id', $p)->pluck('id', 'variation_id');
    $qtd = fn (float $a, float $b) => ['itens' => [['id' => $itens[$v[0]], 'quantidade' => $a], ['id' => $itens[$v[1]], 'quantidade' => $b]]];
    ($this->como)($this->rede)->postJson("/loja/franquias/pedidos/{$p}/concluir")->assertStatus(422); // ainda não separou
    $this->postJson("/loja/franquias/pedidos/{$p}/aprovar", $qtd(4, 5))->assertOk();
    $this->postJson("/loja/franquias/pedidos/{$p}/separar", ['origem_id' => $this->a] + $qtd(4, 4))->assertStatus(422); // sai da rede, não da loja dele
    $this->postJson("/loja/franquias/pedidos/{$p}/separar", ['origem_id' => $this->cd] + $qtd(4, 6))->assertStatus(422);
    $this->postJson("/loja/franquias/pedidos/{$p}/separar", ['origem_id' => $this->cd] + $qtd(4, 4))->assertOk();
    $r = $this->postJson("/loja/franquias/pedidos/{$p}/concluir", ['vencimento' => '2026-12-30'])->assertOk()->json();
    expect($this->postJson("/loja/franquias/pedidos/{$p}/concluir", ['vencimento' => '2026-12-30'])->assertOk()->json())->toBe($r)->and($r['venda_id'])->toBeNull();
    $saldo = fn (int $i, int $loja) => EstoqueFixture::currentStock($peca, $i, $loja);
    expect([$saldo(0, $this->cd), $saldo(1, $this->cd), $saldo(0, $this->a), $saldo(1, $this->a)])->toBe([6.0, 6.0, 4.0, 4.0])
        // Segundo caminho: o que a transferência diz que saiu é o que saiu do saldo.
        ->and((float) DB::table('transaction_sell_lines')->where('transaction_id', $r['transferencia_id'])->sum('quantity'))->toBe(8.0);
    $t = ($this->titulos)();
    expect($t)->toHaveCount(1)->and([(float) $t[0]->valor_total, $t[0]->vencimento, (int) $t[0]->cliente_id])->toBe([400.0, '2026-12-30', $this->contato]);
});

it('UC-VLOJ-697 · loja de fora: o pedido vira venda a prazo para o franqueado; sem saldo não separa', function () {
    [$peca, $v, , $corpo] = franquiaPedido($this, ['lojas' => [], 'de_fora' => true], ['destino_id' => null]);
    $p = ($this->como)($this->rede)->postJson('/loja/franquias/pedidos', $corpo)->assertOk()->json('id');
    $itens = DB::table('loja_franquia_pedido_itens')->where('pedido_id', $p)->pluck('id', 'variation_id');
    $qtd = ['itens' => [['id' => $itens[$v[0]], 'quantidade' => 4], ['id' => $itens[$v[1]], 'quantidade' => 6]]];
    $this->postJson("/loja/franquias/pedidos/{$p}/aprovar", $qtd)->assertOk();
    EstoqueFixture::setStock($peca, 1, $this->cd, 5.0);
    expect((string) $this->postJson("/loja/franquias/pedidos/{$p}/separar", ['origem_id' => $this->cd] + $qtd)->assertStatus(422)->json('message'))->toContain('a loja tem 5 e o pedido leva 6');
    EstoqueFixture::setStock($peca, 1, $this->cd, 10.0);
    $this->postJson("/loja/franquias/pedidos/{$p}/separar", ['origem_id' => $this->cd] + $qtd)->assertOk();
    $this->postJson("/loja/franquias/pedidos/{$p}/concluir")->assertStatus(422); // venda a prazo pede o vencimento
    $venda = $this->postJson("/loja/franquias/pedidos/{$p}/concluir", ['vencimento' => '2027-01-10'])->assertOk()->json('venda_id');
    $t = DB::table('transactions')->where('id', $venda)->first();
    // 10 peças × 50,00 = 500,00, a receber dele; saiu da rede e não entrou em loja nenhuma.
    expect([(float) $t->final_total, $t->payment_status, (int) $t->contact_id, (int) $t->location_id])->toBe([500.0, 'due', $this->contato, $this->cd])
        ->and((float) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->sum(DB::raw('quantity * unit_price_inc_tax')))->toBe(500.0)
        ->and([EstoqueFixture::currentStock($peca, 0, $this->cd), EstoqueFixture::currentStock($peca, 1, $this->cd)])->toBe([6.0, 4.0]);
    $titulo = DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', 'venda')->where('origem_id', $venda)->first();
    expect((float) $titulo->valor_total)->toBe(500.0)->and($titulo->vencimento)->toBe('2027-01-10');
});

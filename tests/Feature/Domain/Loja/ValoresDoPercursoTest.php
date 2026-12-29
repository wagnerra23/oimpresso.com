<?php

declare(strict_types=1);
// Cobre UC-VLOJ-736 a UC-VLOJ-744 (números que as telas da loja mostravam errados no percurso de 25/12/2026).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Vestuario\Http\Controllers\RemarcacaoController;
use Tests\Support\CaixaDaLoja;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;
use Tests\Support\VendaDaLoja;

/** O que a tela mostra, refeito pelas rotas que ela chama. A conta à mão está em cada caso. Vizinha = 99. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $this->travelTo('2026-12-25 14:00:00');
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->viz])->update(['common_settings' => null, 'time_zone' => 'America/Sao_Paulo']);
    [$this->l1, $this->l2] = [EstoqueFixture::locationId($this->biz, '-VAL-1-'.uniqid()), EstoqueFixture::locationId($this->biz, '-VAL-2-'.uniqid())];
    $this->ligar = fn (string $c, $v = true, int $biz = 0) => app(RegrasDaLoja::class)->definir($biz ?: $this->biz, $c, $v);
    $this->dona = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'direct_sell.access', 'stock_report.view', 'view_purchase_price', 'purchase.create', 'purchase.update', 'purchase.view', 'purchase_requisition.create',
        'purchase_n_sell_report.view', 'sales_representative.view', 'close_cash_register', 'essentials.access_sales_target', 'essentials.view_all_payroll', 'business_settings.access', RemarcacaoController::PERMISSAO], $this->empresa);
    CaixaDaLoja::entrar($this, $this->dona);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    /** A página com o que ela busca depois. */
    $this->tela = function (string $url): array {
        $p = $this->get($url)->assertOk()->viewData('page');
        $depois = collect($p['deferredProps'] ?? [])->flatten()->implode(',');
        $mais = $depois === '' ? [] : $this->get($url, ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) ($p['version'] ?? ''), 'X-Inertia-Partial-Component' => $p['component'], 'X-Inertia-Partial-Data' => $depois])->assertOk()->json('props');
        $this->flushHeaders();

        return $mais + $p['props'];
    };
    /** Peça cadastrada em `$criada` com estoque inicial, que o cadastro grava no começo do ano fiscal (01/01). */
    $this->pecaNova = function (string $nome, float $entrou, float $saldo, string $criada, array $produto = [], int $biz = 0, int $loja = 0): int {
        $p = EstoqueFixture::variableProduct($biz ?: $this->biz, 1);
        DB::table('products')->where('id', $p->productId)->update($produto + ['name' => $nome]);
        $v = (int) $p->variations[0]['variation_id'];
        DB::table('variations')->where('id', $v)->update(['name' => 'P', 'sell_price_inc_tax' => 100, 'default_sell_price' => 100, 'dpp_inc_tax' => 40]);
        EstoqueFixture::setStock($p, 0, $loja ?: $this->l1, $saldo);
        $t = VendaDaLoja::entrada($biz ?: $this->biz, $loja ?: $this->l1, '2026-01-01 00:00:00', $v, $entrou, 40, ['type' => 'opening_stock']);
        DB::table('transactions')->where('id', $t)->update(['created_at' => $criada]);
        DB::table('purchase_lines')->where('transaction_id', $t)->update(['created_at' => $criada]);

        return $v;
    };
});

it('UC-VLOJ-736 · tela Caixa: as formas de pagamento mais o que ficou a receber somam o faturado do dia', function () {
    // CONTA À MÃO: 100,00 em dinheiro + 440,00 com 60,00 no cartão + 80,00 a prazo = 620,00. Entrou 160,00; a receber 380 + 80 = 460,00.
    $peca = CaixaDaLoja::peca($this->biz, ['P'], 100.0, [$this->l1 => 20.0]);
    foreach ([[100.0, ['cash' => 100], []], [440.0, ['card' => 60], ['pay_term_number' => 30]], [80.0, ['cash' => 0], ['pay_term_number' => 30]]] as [$valor, $pago, $mais]) {
        expect(CaixaDaLoja::vender($this, $this->l1, $this->cliente, [CaixaDaLoja::linha($peca, 0, 1, $valor)], $valor, $pago, $mais))->toBeGreaterThan(0, CaixaDaLoja::recusa());
    }
    $p = ($this->tela)("/vendas/caixa?location_id={$this->l1}");
    expect((float) $p['aReceberDia'])->toBe(460.0)->and((float) $p['totalDia'])->toBe(620.0)
        ->and(round(array_sum(array_column($p['porFormaPagamento'], 'total')) + $p['aReceberDia'], 2))->toBe((float) $p['totalDia']);
});

it('UC-VLOJ-737 · cadastro de loja: o CEP cabe com hífen ou com 8 números, e o que passa disso volta com a explicação', function () {
    $antiga = (string) DB::table('business_locations')->where('id', $this->l2)->value('zip_code');
    $l = (array) DB::table('business_locations')->where('id', $this->l1)->first(['name', 'country', 'state', 'city', 'invoice_scheme_id', 'invoice_layout_id']);
    $l += ['sale_invoice_scheme_id' => $l['invoice_scheme_id'], 'sale_invoice_layout_id' => $l['invoice_layout_id'], 'default_payment_accounts' => ['cash' => ['is_enabled' => 1, 'account' => null]]];
    $gravar = fn (string $cep) => $this->put("/business-location/{$this->l1}", ['zip_code' => $cep] + $l)->assertOk()->json();
    foreach (['88700-000', '88700000', '8870000'] as $cep) { // o de 7, já gravado em loja antiga, não trava a edição
        expect($gravar($cep)['success'])->toBeTrue()->and(DB::table('business_locations')->where('id', $this->l1)->value('zip_code'))->toBe($cep);
    }
    $r = $gravar('88700-000-123');
    expect($r['success'])->toBeFalse()->and($r['msg'])->toContain('CEP')->and(DB::table('business_locations')->where('id', $this->l1)->value('zip_code'))->toBe('8870000');
    $nova = $this->post('/business-location', ['name' => 'Loja Fictícia CEP', 'zip_code' => '88700-000'] + $l)->json();
    expect($nova['success'] ?? false)->toBeTrue($nova['msg'] ?? '')->and(DB::table('business_locations')->where('business_id', $this->biz)->where('name', 'Loja Fictícia CEP')->value('zip_code'))->toBe('88700-000');
    // Aumentar o campo não mexe no que está gravado, e voltar a migration não corta CEP nenhum.
    $m = require database_path('migrations/2026_12_25_120101_widen_zip_code_on_business_locations.php');
    expect((string) DB::table('business_locations')->where('id', $this->l2)->value('zip_code'))->toBe($antiga)->and($m->cabeEmSete())->toBeFalse();
});

it('UC-VLOJ-738 · previsão: peça cadastrada hoje tem 89 dias sem peça, e não zero', function () {
    // CONTA À MÃO: entraram 6 hoje e 2 saíram hoje: 4 na loja. Dias com peça: 90 − 89 = 1, no mínimo 90 ÷ 4 = 23 dias. 2 ÷ 23 × 45 = 3,9.
    // Antes a entrada valia 01/01: 0 dias em falta e 2 ÷ 90 × 45 = 1,0.
    ($this->ligar)('previsao_de_compra');
    $v = ($this->pecaNova)('Vestido novo', 6, 4, '2026-12-25 09:00:00');
    $antiga = ($this->pecaNova)('Vestido de janeiro', 6, 4, '2026-01-01 08:00:00');
    foreach ([$v, $antiga] as $x) {
        VendaDaLoja::criar($this->biz, $this->l1, '2026-12-25 11:00:00', [[$x, 2, 100]], $this->cliente);
    }
    $linhas = array_column(($this->tela)("/loja/previsao?loja={$this->l1}&dias=45")['dados']['lojas'][0]['linhas'], null, 'variation_id');
    expect([$linhas[$v]['sem_peca'], (float) $linhas[$v]['previsao'], $linhas[$v]['quantidade']])->toBe([89, 3.9, 0])
        ->and([$linhas[$antiga]['sem_peca'], (float) $linhas[$antiga]['previsao']])->toBe([0, 1.0]);
    // Peça parecida: os primeiros 30 dias dela começam no dia em que ela chegou.
    $produto = (int) DB::table('variations')->where('id', $v)->value('product_id');
    expect($this->getJson("/loja/previsao/parecida?product_id={$produto}&dias=30&ajuste=100")->assertOk()->json('chegou'))->toBe('2026-12-25');
});

it('UC-VLOJ-739 · coleção, encalhadas e remarcação: peça nova não é velha porque o estoque inicial leva a data de 01/01', function () {
    foreach (['colecao', 'mais_vendidas_por_tamanho', 'remarcacao_programada'] as $c) {
        ($this->ligar)($c);
    }
    $col = 'Verão VAL '.uniqid();
    $nova = ($this->pecaNova)('Vestido novo VAL', 10, 10, '2026-12-23 09:00:00', ['colecao' => $col]);
    $velha = ($this->pecaNova)('Vestido velho VAL', 10, 10, '2026-01-10 09:00:00', ['colecao' => $col]);
    // [T0] a da vizinha, igual, não aparece aqui.
    ($this->pecaNova)('Vestido da vizinha VAL', 10, 10, '2026-01-10 09:00:00', ['colecao' => $col], $this->viz, EstoqueFixture::locationId($this->viz, '-VAL-V'));

    // 23/12 → 25/12 = 2 dias; 10/01 → 25/12 = 349 dias. Antes: 358 nas duas.
    $d = ($this->tela)('/loja/colecao?colecao='.urlencode($col).'&dias=45&giro=40')['dados'];
    expect(array_column($d['encalhados'], 'nome'))->toBe(['Vestido velho VAL'])->and($d['encalhados'][0]['dias'])->toBe(349);

    $m = ($this->tela)("/loja/mais-vendidas?de=2026-12-01&ate=2026-12-25&loja={$this->l1}");
    expect(json_encode($m['dados']['encalhadas'] ?? $m, JSON_UNESCAPED_UNICODE))->toContain('Vestido velho VAL')->not->toContain('Vestido novo VAL');

    DB::table('loja_remarcacao_faixas')->insert(['business_id' => $this->biz, 'dias' => 1, 'giro_ate' => 100, 'desconto' => 10, 'created_at' => now(), 'updated_at' => now()]);
    $s = array_column(($this->tela)('/loja/remarcacao-programada')['sugestoes'], 'dias', 'peca');
    expect($s['Vestido novo VAL'] ?? null)->toBe(2)->and($s['Vestido velho VAL'] ?? null)->toBe(349);
    // A data gravada não mudou: a contabilidade e o valor do estoque seguem com 01/01.
    expect(DB::table('transactions as t')->join('purchase_lines as l', 'l.transaction_id', '=', 't.id')->whereIn('l.variation_id', [$nova, $velha])->pluck('t.transaction_date')->map(fn ($x) => substr((string) $x, 0, 10))->unique()->all())->toBe(['2026-01-01']);
});

it('UC-VLOJ-740 · metas: o percentual da rede compara só o vendido das lojas que têm meta', function () {
    // CONTA À MÃO: loja 1 vendeu 1.433,33 sem meta; loja 2 vendeu 200,00 com meta de 1.000,00. 200 ÷ 1.000 = 20%, faltam 800,00.
    // Antes: 1.633,33 ÷ 1.000 = 163,3%. O vendido do mês continua o de todas.
    ($this->ligar)('metas_da_loja');
    $peca = CaixaDaLoja::peca($this->biz, ['P'], 100.0, [$this->l1 => 20.0]);
    $v = (int) $peca->variations[0]['variation_id'];
    VendaDaLoja::criar($this->biz, $this->l1, '2026-12-25 10:00:00', [[$v, 1, 1433.33]], $this->cliente);
    VendaDaLoja::criar($this->biz, $this->l2, '2026-12-25 10:00:00', [[$v, 1, 200]], $this->cliente);
    $this->postJson('/loja/metas', ['location_id' => $this->l2, 'mes' => '2026-12', 'valor' => 1000])->assertOk();
    $ver = fn () => ($this->tela)('/loja/metas?mes=2026-12')['painel'];
    $p = $ver();
    $t = $p['total'];
    expect((float) $t['vendido'])->toBe(1633.33)->and([(float) $t['meta'], (float) $t['pct'], (float) $t['falta']])->toBe([1000.0, 20.0, 800.0]);
    // Segundo caminho: com uma loja só com meta, o total repete a linha dela.
    $daDois = array_column($p['lojas'], null, 'id')[$this->l2];
    expect([$t['pct'], $t['falta'], $t['por_dia']])->toEqual([$daDois['pct'], $daDois['falta'], $daDois['por_dia']]);
    // Com meta nas duas, conta o vendido das duas: 1.633,33 ÷ 3.000,00 = 54,4%.
    $this->postJson('/loja/metas', ['location_id' => $this->l1, 'mes' => '2026-12', 'valor' => 2000])->assertOk();
    expect((float) $ver()['total']['pct'])->toBe(54.4);
});

it('UC-VLOJ-741 · fora do padrão: o que a promoção cadastrada baixou não é desconto da vendedora', function () {
    // CONTA À MÃO (peças de 100,00, promoção de 10%):
    //   pela promoção, preço já baixado (90,00): dela 0,00
    //   promoção como desconto do item (100 − 10%): dela 0,00
    //   leve 3 pague 2 com a peça em promoção: 100 + 100 + 90 = 290 − 90 = 200,00; do cheio de 300, 90 é da campanha e 10 da promoção: dela 0,00
    //   preço da promoção e mais 5,00 da vendedora (85,00): dela 5,00
    // Total dela: 5,00. Antes: 10 + 10 + 5 = 25,00.
    foreach (['fora_do_padrao', 'promocao_no_caixa', 'leve_pague'] as $c) {
        ($this->ligar)($c);
    }
    $peca = CaixaDaLoja::peca($this->biz, ['P', 'M', 'G'], 100.0, [$this->l1 => 20.0]);
    $g = (int) $peca->variations[2]['variation_id'];
    $promo = CaixaDaLoja::promocao($this->biz, $this->l1, 'percentage', 10, [], [$g]);
    $vender = function (array $linhas, float $total, array $mais = []): int {
        $id = CaixaDaLoja::vender($this, $this->l1, $this->cliente, $linhas, $total, ['cash' => $total], $mais);
        expect($id)->toBeGreaterThan(0, CaixaDaLoja::recusa());

        return $id;
    };
    $ler = function (): array {
        $p = ($this->tela)('/loja/fora-do-padrao?de=2026-12-25&ate=2026-12-25');
        $m = array_column($p['lojas'], null, 'id')[$this->l1]['medidas']['desconto'];
        $vendas = $this->getJson('/loja/fora-do-padrao/vendas?de=2026-12-25&ate=2026-12-25&tipo=desconto&loja='.$this->l1)->assertOk()->json('vendas');

        return [$m['casos'], round(array_sum(array_column($vendas, 'valor')), 2)];
    };
    $vender([CaixaDaLoja::linha($peca, 2, 1, 90)], 90);
    $vender([CaixaDaLoja::linha($peca, 2, 1, 100, 10, 'percentage') + ['discount_id' => $promo]], 90);
    expect($ler())->toBe([0, 0.0]);

    $campanha = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'discount.view', 'discount.manage'], $this->empresa);
    CaixaDaLoja::entrar($this, $campanha);
    $this->postJson('/descontos/loja/campanhas', ['nome' => 'Leve 3 pague 2 VAL', 'leva' => 3, 'paga' => 2, 'inicio' => now()->subDay()->format('Y-m-d\TH:i'), 'fim' => now()->addDay()->format('Y-m-d\TH:i'),
        'tipo' => 'peca', 'alvos' => [$peca->productId]])->assertOk();
    CaixaDaLoja::entrar($this, $this->dona);
    $tres = [CaixaDaLoja::linha($peca, 0, 1, 100), CaixaDaLoja::linha($peca, 1, 1, 100), CaixaDaLoja::linha($peca, 2, 1, 90)];
    $campanhaDesconto = (float) $this->postJson('/sells/descontos-da-loja', ['products' => $tres, 'location_id' => $this->l1, 'contact_id' => $this->cliente, 'discount_type' => 'percentage', 'discount_amount' => 0])->assertOk()->json('leve_pague.desconto');
    expect($campanhaDesconto)->toBe(90.0);
    $vender($tres, 200, ['leve_pague_desconto' => 90]);
    expect($ler())->toBe([0, 0.0]);

    $vender([CaixaDaLoja::linha($peca, 2, 1, 90, 5)], 85);
    expect($ler())->toBe([1, 5.0]);
});

it('UC-VLOJ-742 · fechamento, resumo e comparar dão o mesmo vendido no dia com devolução, e o recebido tira o que voltou', function () {
    // CONTA À MÃO, loja 1: 1.000,00 pagos + 440,00 sem receber = 1.440,00; devolução de 66,67 paga em dinheiro. Vendido 1.373,33; recebido 933,33;
    // a diferença é o que falta receber: 440,00. Loja 2: 200,00 pagos. Rede: 1.573,33 (antes o fechamento dizia 1.640,00).
    foreach (['fechamento_da_rede', 'resumo_da_loja', 'comparar_lojas'] as $c) {
        ($this->ligar)($c);
    }
    $peca = CaixaDaLoja::peca($this->biz, ['P'], 100.0, [$this->l1 => 20.0]);
    $v = (int) $peca->variations[0]['variation_id'];
    $pagar = fn (int $t, float $valor, string $forma = 'cash', ?string $ref = null) => DB::table('transaction_payments')->insert(['transaction_id' => $t, 'business_id' => $this->biz, 'amount' => $valor, 'method' => $forma, 'is_return' => 0,
        'transaction_no' => $ref, 'paid_on' => now(), 'created_by' => $this->dona->id, 'payment_ref_no' => 'V-'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    $paga = VendaDaLoja::criar($this->biz, $this->l1, '2026-12-25 10:00:00', [[$v, 10, 100]], $this->cliente);
    $pagar($paga, 1000);
    $aberta = VendaDaLoja::criar($this->biz, $this->l1, '2026-12-25 10:30:00', [[$v, 1, 440]], $this->cliente, ['payment_status' => 'due', 'invoice_no' => 'VAL-440']);
    $pagar(VendaDaLoja::criar($this->biz, $this->l2, '2026-12-25 11:00:00', [[$v, 2, 100]], $this->cliente), 200);
    $devolver = function (int $venda, float $valor, string $forma, ?string $ref = null) use ($pagar): int {
        $t = (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'location_id' => $this->l1, 'type' => 'sell_return', 'status' => 'final', 'return_parent_id' => $venda, 'final_total' => $valor,
            'payment_status' => 'paid', 'transaction_date' => '2026-12-25 12:00:00', 'created_by' => $this->dona->id, 'created_at' => now(), 'updated_at' => now()]);
        $pagar($t, $valor, $forma, $ref);

        return $t;
    };
    $devolver($paga, 66.67, 'cash');
    $tres = function (): array {
        $f = array_column(($this->tela)('/loja/fechamento?dia=2026-12-25')['lojas'], null, 'id');
        $r = ($this->tela)('/loja/resumo?dia=2026-12-25');
        $c = array_column(($this->tela)('/loja/comparar?de=2026-12-25&ate=2026-12-25')['dados']['lojas'], null, 'id');

        return ['fechamento' => round($f[$this->l1]['total'] + $f[$this->l2]['total'], 2), 'resumo' => (float) ($r['resumo'] ?? $r['dados'] ?? $r)['vendido'],
            'comparar' => round($c[$this->l1]['agora']['vendido'] + $c[$this->l2]['agora']['vendido'], 2), 'l1' => [(float) $f[$this->l1]['total'], (float) $f[$this->l1]['recebido']], 'devolvido' => (float) $f[$this->l1]['devolvido']];
    };
    expect($tres())->toBe(['fechamento' => 1573.33, 'resumo' => 1573.33, 'comparar' => 1573.33, 'l1' => [1373.33, 933.33], 'devolvido' => 66.67]);

    // Devolução que só abate a conta a receber (referência `PD-`): o vendido cai, e nenhum dinheiro voltou.
    $devolver($aberta, 40, 'other', 'PD-0002');
    expect($tres()['l1'])->toBe([1333.33, 933.33]);
    // A assinatura do dia guarda o líquido, e devolução lançada depois aparece como mudança.
    $this->postJson('/loja/fechamento', ['loja' => $this->l1, 'dia' => '2026-12-25', 'observacao' => 'conferido'])->assertOk();
    expect((float) DB::table('loja_fechamentos')->where('location_id', $this->l1)->value('total'))->toBe(1333.33);
    $mudou = fn () => array_column(($this->tela)('/loja/fechamento?dia=2026-12-25')['lojas'], null, 'id')[$this->l1]['fechado']['mudou'];
    expect($mudou())->toBeFalse();
    $devolver($paga, 10, 'cash');
    expect($mudou())->toBeTrue();
});

it('UC-VLOJ-743 · salão: o que vendeu e voltou não conta em "vendeu em 30 dias"', function () {
    ($this->ligar)('reposicao_do_salao', 1);
    $peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 100.0, [$this->l1 => 5.0]);
    [$p, $m] = array_map('intval', array_column($peca->variations, 'variation_id'));
    // M: vendeu 1 e voltou 1 = 0. P: vendeu 3 e voltou 1 = 2.
    VendaDaLoja::criar($this->biz, $this->l1, '2026-12-24 10:00:00', [[$m, 1, 100, 1], [$p, 3, 100, 1]], $this->cliente);
    $pecas = ($this->tela)("/loja/salao?loja={$this->l1}&todas=1")['pecas'];
    expect(array_map('floatval', array_column($pecas, 'vendeu', 'variation_id')))->toBe([$p => 2.0, $m => 0.0]);
});

it('UC-VLOJ-744 · lista de transferências: diz se a origem já baixou, pela marca da própria transferência', function () {
    $grade = EstoqueFixture::variableProduct($this->biz, 1);
    Lojas::abastecer($grade, 0, $this->l1, 20);
    $transferir = function (string $status, int $qtd) use ($grade): int { // quantidades diferentes: o pedido repetido é recusado
        $this->post('/stock-transfers', Lojas::transferencia($grade, [0 => $qtd], $this->l1, $this->l2, $status));
        expect(session('status.success'))->toBe(1);

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell_transfer')->max('id');
    };
    $antes = $transferir('in_transit', 2); // chave desligada: só reserva
    ($this->ligar)('transito_fora_do_saldo');
    CaixaDaLoja::entrar($this, $this->dona);
    $depois = $transferir('in_transit', 3);
    $rows = array_column(($this->tela)('/stock-transfers?v=2')['rows'], 'saiu_da_origem', 'id');
    expect([$rows[$antes], $rows[$depois]])->toBe([false, true])->and(EstoqueFixture::currentStock($grade, 0, $this->l1))->toBe(17.0)->and(EstoqueFixture::currentStock($grade, 0, $this->l2))->toBe(0.0);
    $this->postJson("/stock-transfers/update-status/{$depois}", ['status' => 'completed'])->assertOk();
    expect(array_column(($this->tela)('/stock-transfers?v=2')['rows'], 'saiu_da_origem', 'id')[$depois])->toBeFalse()->and(EstoqueFixture::currentStock($grade, 0, $this->l2))->toBe(3.0);
});

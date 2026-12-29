<?php

declare(strict_types=1);

use App\Services\Estoque\MovimentosDoEstoque;
use App\Services\Suprimentos\PlanoDeEstoque;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Utils\ProductUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\FabricacaoFixture;
use Tests\Support\SuprimentosFixture as S;

/**
 * Consultas de estoque: situação de hoje, saldo numa data, rastreio do lote, o que conferir e fornecedores. Só leitura.
 *
 * Contrato: resources/js/Pages/Estoque/Consultas/Index.casos.md (UC-CEST-01 a 06).
 *
 * @covers-us US-ESTOQUE-011
 */
uses(DatabaseTransactions::class);

const CEST_PERMISSOES = ['stock_report.view', 'view_purchase_price', 'purchase.create', 'purchase.view', 'purchase.update', 'manufacturing.access_production', 'superadmin'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'consultas_de_estoque', true);
    S::entrar($this, CEST_PERMISSOES);
    $this->local = S::local();
});

/** @return array<string, mixed> o que a tela recebe em `dados` */
function cestVer(object $t, string $query): array
{
    $dados = null;
    $t->get("/estoque/consultas?{$query}&local={$t->local}")->assertOk()->assertInertia(function (AssertableInertia $p) use (&$dados) {
        $dados = $p->component('Estoque/Consultas/Index')->toArray()['props']['dados'];

        return $p;
    });

    return json_decode((string) json_encode($dados), true);
}

/** Venda finalizada gravada direto, saindo do lote; devolve o id do lançamento. */
function cestVenda(EstoqueProduto $p, int $local, float $qtd, int $lote, int $diasAtras = 0, string $tipo = 'sell'): int
{
    $venda = (int) DB::table('transactions')->insertGetId([
        'business_id' => S::BIZ, 'location_id' => $local, 'type' => $tipo, 'status' => 'final', 'invoice_no' => 'V'.random_int(1000, 99999), 'contact_id' => S::fornecedor(),
        'transaction_date' => now()->subDays($diasAtras), 'total_before_tax' => 1, 'final_total' => 1, 'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0,
    ]);
    $linha = DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $venda, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => $qtd, 'unit_price' => 1, 'unit_price_inc_tax' => 1, 'item_tax' => 0]);
    DB::table('transaction_sell_lines_purchase_lines')->insert(['sell_line_id' => $linha, 'purchase_line_id' => $lote, 'quantity' => $qtd, 'qty_returned' => 0]);
    DB::table('purchase_lines')->where('id', $lote)->increment('quantity_sold', $qtd);

    return $venda;
}

function cestLinha(array $dados, EstoqueProduto $p): ?array
{
    return collect($dados['linhas'])->firstWhere('variation_id', $p->variationId());
}

it('UC-CEST-01 · o saldo numa data desfaz o que veio depois, com o custo da época, e bate com o extrato', function () {
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $antigo = S::lote($p, $this->local, 10, 8, [], 60);
    S::lote($p, $this->local, 5, 12, [], 10);
    cestVenda($p, $this->local, 2.5, $antigo, 5);
    EstoqueFixture::setStock($p, 0, $this->local, 12.5);
    $this->post('/stock-adjustments', S::ajuste($this->local, $p, '3'));
    $destino = S::local();
    $this->post('/stock-transfers', S::transferencia($this->local, $destino, $p, '1'));
    expect(S::saldo($p, $this->local))->toBe(8.5);

    $em = fn (int $dias) => cestLinha(cestVer($this, 'ver=data&dia='.now()->subDays($dias)->toDateString()), $p);
    expect($em(61))->toBeNull()
        ->and([$em(30)['saldo'], $em(30)['custo'], $em(30)['valor']])->toEqual([10, 8, 80])
        // 10 a 8 e 5 a 12: o valor é o dos lotes que restam, não 15 pelo custo da última entrada.
        ->and([$em(7)['saldo'], round($em(7)['custo'], 4), $em(7)['valor']])->toEqual([15, 9.3333, 140])
        // Saíram 6,5 do lote de 8: restam 3,5 a 8 e 5 a 12.
        ->and([$em(0)['saldo'], $em(0)['valor']])->toEqual([8.5, 88]);

    // Dupla prova: a mesma soma pelo extrato do produto, que é outra consulta.
    foreach ([$this->local, $destino] as $local) {
        $extrato = collect(app(ProductUtil::class)->getVariationStockHistory(S::BIZ, $p->variationId(), $local))->sum('quantity_change');
        $soma = app(MovimentosDoEstoque::class)->consulta(S::BIZ)->where('variation_id', $p->variationId())->where('location_id', $local)->sum('qtd');
        expect((float) $soma)->toBe((float) $extrato)->and((float) $soma)->toBe(S::saldo($p, $local));
    }
});

it('UC-CEST-07 · uma entrada pequena e cara não muda o valor do que já estava lá', function () {
    $p = EstoqueFixture::singleProduct(S::BIZ);
    S::lote($p, $this->local, 100, 10, [], 20);
    S::lote($p, $this->local, 1, 30, [], 2);
    EstoqueFixture::setStock($p, 0, $this->local, 101);
    expect(cestLinha(cestVer($this, 'ver=data'), $p)['valor'])->toEqual(1030)
        ->and(cestLinha(cestVer($this, 'ver=situacao'), $p)['valor'])->toEqual(1030)
        ->and(FabricacaoFixture::valorEmEstoque(S::BIZ, $this->local))->toBe(1030.0); // segundo caminho: soma dos lotes
    // Devolvido ao fornecedor sai do lote dele, na data da devolução.
    $lote = (int) DB::table('purchase_lines')->where('variation_id', $p->variationId())->where('quantity', 1)->value('id');
    $this->post('/purchase-return', ['transaction_id' => DB::table('purchase_lines')->where('id', $lote)->value('transaction_id'), 'returns' => [$lote => '1'], 'tax_amount' => '0']);
    expect(cestLinha(cestVer($this, 'ver=data'), $p)['valor'])->toEqual(1000)
        ->and(cestLinha(cestVer($this, 'ver=data&dia='.now()->subDay()->toDateString()), $p)['valor'])->toEqual(1030);
});

it('UC-CEST-02 · o previsto desconta o pedido de venda aberto e é o mesmo do plano de compra', function () {
    $p = S::produtoComSaldo($this->local, 10);
    $pedido = DB::table('transactions')->insertGetId(['business_id' => S::BIZ, 'location_id' => $this->local, 'type' => 'sales_order', 'status' => 'partial', 'transaction_date' => now(), 'total_before_tax' => 1, 'final_total' => 1,
        'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0]);
    DB::table('transaction_sell_lines')->insert(['transaction_id' => $pedido, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 30, 'so_quantity_invoiced' => 5, 'unit_price' => 1, 'unit_price_inc_tax' => 1, 'item_tax' => 0]);
    $l = cestLinha(cestVer($this, 'ver=situacao'), $p);
    expect([$l['prometido'], $l['previsto'], $l['situacao']])->toEqual([25, -15, 'vai_faltar'])
        ->and(app(PlanoDeEstoque::class)->calcular(S::BIZ, [$this->local])["{$this->local}-{$p->variationId()}"]->previsto)->toBe(-15.0);
});

it('UC-CEST-01 · a planilha leva a lista toda, com vírgula e sem fórmula, e esconde o valor de quem não pode ver custo', function () {
    $p = S::produtoComSaldo($this->local, 2.5, 4);
    DB::table('products')->where('id', $p->productId)->update(['name' => '=SOMA(A1)', 'ncm' => '39199090']);
    $url = '/estoque/consultas?ver=data&planilha=1&local='.$this->local;
    $csv = $this->get($url)->assertOk()->streamedContent();
    expect($csv)->toContain("'=SOMA(A1)")->toContain('39199090')->toContain('2,5000;4,0000;10,00');

    S::entrar($this, ['stock_report.view']);
    expect($this->get($url)->streamedContent())->toContain('2,5000')->not->toContain('10,00');
    expect(cestLinha(cestVer($this, 'ver=data'), $p)['valor'])->toBeNull();
});

it('UC-CEST-02 · separa o que acabou, vai faltar, está parado e está sobrando, com o previsto', function () {
    $novo = function (float $saldo, int $dias): array {
        $p = EstoqueFixture::singleProduct(S::BIZ);
        DB::table('variations')->where('id', $p->variationId())->update(['dpp_inc_tax' => 2]);
        $lote = S::lote($p, $this->local, 100, 2, [], $dias);
        EstoqueFixture::setStock($p, 0, $this->local, $saldo);

        return [$p, $lote];
    };
    [$acabou, $l1] = $novo(0, 50);
    cestVenda($acabou, $this->local, 100, $l1, 10);
    [$parado] = $novo(100, 120);
    [$chegouAgora] = $novo(100, 5);
    [$sobra, $l2] = $novo(99, 100);
    cestVenda($sobra, $this->local, 1, $l2, 20); // 1 em 90 dias: dá para 8.910 dias
    [$falta, $l3] = $novo(10, 50);
    cestVenda($falta, $this->local, 90, $l3, 3);
    DB::table('stock_reservations')->insert(['business_id' => S::BIZ, 'product_id' => $falta->productId, 'variation_id' => $falta->variationId(), 'location_id' => $this->local, 'qty_reserved' => 25, 'status' => 'active']);
    $forn = S::fornecedor();
    $pedido = DB::table('transactions')->insertGetId(['business_id' => S::BIZ, 'location_id' => $this->local, 'type' => 'purchase_order', 'status' => 'partial', 'contact_id' => $forn, 'delivery_date' => now()->subDay(),
        'transaction_date' => now(), 'total_before_tax' => 1, 'final_total' => 1, 'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0]);
    DB::table('purchase_lines')->insert(['transaction_id' => $pedido, 'product_id' => $falta->productId, 'variation_id' => $falta->variationId(), 'quantity' => 12, 'po_quantity_purchased' => 4, 'purchase_price' => 1, 'purchase_price_inc_tax' => 1, 'item_tax' => 0]);

    $d = cestVer($this, 'ver=situacao');
    expect(array_map(fn ($p) => cestLinha($d, $p)['situacao'], [$acabou, $parado, $chegouAgora, $sobra, $falta]))->toBe(['ruptura', 'parado', 'normal', 'excesso', 'vai_faltar'])
        // 10 + (12 − 4) − 25 = −7.
        ->and([cestLinha($d, $falta)['a_chegar'], cestLinha($d, $falta)['prometido'], cestLinha($d, $falta)['previsto']])->toEqual([8, 25, -7])
        ->and(cestLinha($d, $sobra)['cobertura'])->toBe(8910)->and(cestLinha($d, $parado)['dias_parado'])->toBe(120)
        ->and($d['pedidos_atrasados'])->toBe(1)
        // (0 + 100 + 100 + 99 + 10) × 2; saiu (100 + 1 + 90) × 2 em 90 dias → × 365 ÷ 90 ÷ 618.
        ->and((float) $d['resumo']['valor'])->toBe(618.0)->and($d['resumo']['giro'])->toBe(2.5)
        ->and((float) $d['resumo']['situacoes']['parado']['valor'])->toBe(200.0);
    expect(cestVer($this, 'ver=situacao&situacao=parado')['total'])->toBe(1);
});

it('UC-CEST-03 · do lote do insumo ruim chega à ordem, ao produto pronto, à outra filial e ao cliente', function () {
    $insumo = EstoqueFixture::singleProduct(S::BIZ);
    $forn = S::fornecedor();
    $lote = S::lote($insumo, $this->local, 50, 2, ['lot_number' => 'TINTA-7'], 30);
    DB::table('transactions')->where('id', DB::table('purchase_lines')->where('id', $lote)->value('transaction_id'))->update(['contact_id' => $forn]);
    $pronto = EstoqueFixture::singleProduct(S::BIZ);
    $ordem = S::lote($pronto, $this->local, 5, 10, ['lot_number' => 'PLACA-1'], 10);
    $ordemId = (int) DB::table('purchase_lines')->where('id', $ordem)->value('transaction_id');
    DB::table('transactions')->where('id', $ordemId)->update(['type' => 'production_purchase', 'ref_no' => 'OP-1']);
    $consumo = cestVenda($insumo, $this->local, 8, $lote, 10, 'production_sell');
    DB::table('transactions')->where('id', $consumo)->update(['mfg_parent_production_purchase_id' => $ordemId]);
    // 2 das 5 vão para outra filial, e de lá saem para um cliente.
    $outra = S::local();
    $envio = cestVenda($pronto, $this->local, 2, $ordem, 5, 'sell_transfer');
    $chegada = S::lote($pronto, $outra, 2, 10, [], 5);
    DB::table('transactions')->where('id', DB::table('purchase_lines')->where('id', $chegada)->value('transaction_id'))->update(['type' => 'purchase_transfer', 'transfer_parent_id' => $envio]);
    $venda = cestVenda($pronto, $outra, 1.5, $chegada, 1);

    $r = cestVer($this, 'ver=lote&lote=TINTA-7');
    expect(array_column($r['vendas'], 'id'))->toBe([$venda])->and((float) $r['vendas'][0]['quantidade'])->toBe(1.5)
        ->and(array_column($r['ordens'], 'referencia'))->toBe(['OP-1'])
        ->and($r['origens'][0]['fornecedor'])->not->toBeEmpty()
        ->and(collect($r['em_estoque'])->pluck('quantidade')->map(fn ($q) => (float) $q)->sort()->values()->all())->toBe([0.5, 3.0, 42.0]);
    // Para trás: o lote da placa mostra a tinta que entrou nela.
    $placa = cestVer($this, 'ver=lote&lote=PLACA-1');
    expect($placa['origens'][0]['insumos'][0]['lote'])->toBe('TINTA-7')->and((float) $placa['origens'][0]['insumos'][0]['quantidade'])->toBe(8.0);

    DB::table('transactions')->where('id', DB::table('purchase_lines')->where('id', $lote)->value('transaction_id'))->update(['business_id' => S::VIZINHA]);
    expect(cestVer($this, 'ver=lote&lote=TINTA-7'))->toBe(['nada' => true]);
});

it('UC-CEST-04 · aponta saldo negativo, saldo que não fecha com o extrato e custo que pulou, e cala quando está certo', function () {
    $certo = S::produtoComSaldo($this->local, 10);
    $sumiu = S::produtoComSaldo($this->local, 10);
    EstoqueFixture::setStock($sumiu, 0, $this->local, 7);
    $negativo = EstoqueFixture::singleProduct(S::BIZ);
    cestVenda($negativo, $this->local, 2, S::lote($certo, $this->local, 0.0001, 10));
    EstoqueFixture::setStock($negativo, 0, $this->local, -2);
    DB::table('variation_location_details')->where('variation_id', $certo->variationId())->where('location_id', $this->local)->update(['qty_available' => 10.0001]);
    $custo = EstoqueFixture::singleProduct(S::BIZ);
    S::lote($custo, $this->local, 1, 21.375, [], 9);
    S::lote($custo, $this->local, 1, 21375, [], 2);
    EstoqueFixture::setStock($custo, 0, $this->local, 2);

    $d = cestVer($this, 'ver=estranhos');
    expect(collect($d['linhas'])->mapWithKeys(fn ($l) => [$l['variation_id'] => $l['motivo']])->all())
        ->toEqual([$sumiu->variationId() => 'extrato', $negativo->variationId() => 'negativo', $custo->variationId() => 'custo'])
        ->and((float) cestLinha($d, $sumiu)['esperado'])->toBe(10.0);
});

it('UC-CEST-05 · a nota do fornecedor soma prazo, devolução e preço', function () {
    $forn = S::fornecedor();
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $pedir = function (int $prometidoHa) use ($forn, $p): int {
        $t = DB::table('transactions')->insertGetId(['business_id' => S::BIZ, 'location_id' => $this->local, 'type' => 'purchase_order', 'status' => 'ordered', 'contact_id' => $forn, 'delivery_date' => now()->subDays($prometidoHa),
            'transaction_date' => now()->subDays(40), 'total_before_tax' => 1, 'final_total' => 1, 'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0]);

        return (int) DB::table('purchase_lines')->insertGetId(['transaction_id' => $t, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'quantity' => 10, 'purchase_price' => 1, 'purchase_price_inc_tax' => 1, 'item_tax' => 0]);
    };
    $receber = function (int $linha, float $custo, int $ha, float $devolvida = 0) use ($forn, $p): void {
        $l = S::lote($p, $this->local, 10, $custo, ['purchase_order_line_id' => $linha, 'quantity_returned' => $devolvida], $ha);
        DB::table('transactions')->where('id', DB::table('purchase_lines')->where('id', $l)->value('transaction_id'))->update(['contact_id' => $forn]);
    };
    $receber($pedir(20), 10, 21);         // no prazo
    $receber($pedir(20), 10.5, 16, 4);    // 4 dias depois, 4 devolvidas
    $pedir(-5);                           // ainda no prazo: não conta

    $f = collect(cestVer($this, 'ver=fornecedores')['linhas'])->firstWhere('id', $forn);
    // Prazo 50% → 5; devolvido 20% → 8; preço +5% → 5. (5×5 + 3×8 + 2×5) ÷ 10 = 5,9.
    expect([$f['compras'], (float) $f['no_prazo'], $f['atraso_medio'], (float) $f['devolvido'], (float) $f['variacao_preco'], (float) $f['nota']])->toBe([2, 50.0, 4, 20.0, 5.0, 5.9]);
});

it('UC-CEST-06 · sem a regra não existe, sem a permissão é recusada, e filial alheia não abre', function () {
    $this->get('/estoque/consultas')->assertOk();
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'consultas_de_estoque', false);
    $this->get('/estoque/consultas')->assertNotFound();
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'consultas_de_estoque', true);
    S::entrar($this, ['purchase.view']);
    $this->get('/estoque/consultas')->assertForbidden();

    $outra = S::local();
    $daOutra = S::produtoComSaldo($outra, 5);
    S::entrar($this, ['stock_report.view'], [$this->local]);
    $this->get('/estoque/consultas?local='.$outra)->assertNotFound();
    expect(cestLinha(cestVer($this, 'ver=data'), $daOutra))->toBeNull();
});

it('UC-CEST-08 · o que o cliente devolve em janeiro não muda o inventário de dezembro', function () {
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $barato = S::lote($p, $this->local, 10, 10, [], 60);
    S::lote($p, $this->local, 10, 30, [], 50);
    $venda = cestVenda($p, $this->local, 10, $barato, 40);
    EstoqueFixture::setStock($p, 0, $this->local, 10);
    $em = fn (int $dias): array => collect(cestLinha(cestVer($this, 'ver=data&dia='.now()->subDays($dias)->toDateString()), $p))->only(['saldo', 'valor'])->all();
    expect($em(30))->toEqual(['saldo' => 10, 'valor' => 300]);

    // Cinco voltam dez dias atrás: só dali em diante o lote de 10,00 tem peça de novo.
    DB::table('transactions')->insert(['business_id' => S::BIZ, 'location_id' => $this->local, 'type' => 'sell_return', 'status' => 'final', 'return_parent_id' => $venda, 'transaction_date' => now()->subDays(10),
        'total_before_tax' => 1, 'final_total' => 1, 'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0]);
    DB::table('transaction_sell_lines')->where('transaction_id', $venda)->update(['quantity_returned' => 5]);
    DB::table('transaction_sell_lines_purchase_lines')->where('purchase_line_id', $barato)->update(['qty_returned' => 5]);
    DB::table('purchase_lines')->where('id', $barato)->update(['quantity_sold' => 5]);
    EstoqueFixture::setStock($p, 0, $this->local, 15);
    expect($em(30))->toEqual(['saldo' => 10, 'valor' => 300])->and($em(0))->toEqual(['saldo' => 15, 'valor' => 350]);
});

it('UC-CEST-09 · o previsto desconta o que está em endereço bloqueado, avisa quanto é e bate com o plano', function () {
    $p = S::produtoComSaldo($this->local, 10);
    EstoqueFixture::guardarEm(S::BIZ, $this->local, $p->variationId(), 8);
    EstoqueFixture::guardarEm(S::VIZINHA, $this->local, $p->variationId(), 1); // da empresa 99: não conta
    DB::table('stock_reservations')->insert(['business_id' => S::BIZ, 'product_id' => $p->productId, 'variation_id' => $p->variationId(), 'location_id' => $this->local, 'qty_reserved' => 5, 'status' => 'active']);
    $ver = function () use ($p): array {
        $l = cestLinha(cestVer($this, 'ver=situacao'), $p);
        expect((float) $l['previsto'])->toBe(app(PlanoDeEstoque::class)->calcular(S::BIZ, [$this->local])["{$this->local}-{$p->variationId()}"]->previsto);

        return [$l['saldo'], $l['bloqueado'], $l['previsto'], $l['situacao'] === 'vai_faltar'];
    };
    expect($ver())->toEqual([10, 0, 5, false]); // regra desligada: 10 − 5

    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'enderecos_do_estoque', true);
    expect($ver())->toEqual([10, 8, -3, true]); // 10 − 8 − 5
});

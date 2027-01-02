<?php

declare(strict_types=1);
// Cobre UC-VLOJ-66 a UC-VLOJ-69, UC-VLOJ-72 e UC-VLOJ-74 (condicional, troca de tamanho, desconto na linha e venda do site).

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Marketplaces\Entities\ContaVendedor;
use Modules\Marketplaces\Entities\Marketplace;
use Modules\Marketplaces\Entities\PedidoMarketplace;
use Modules\Marketplaces\Services\PedidoParaVenda;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * Casos que o sistema já fazia sem teste: P31 e P32 (condicional, com a chave de consignação ligada só aqui), P44 (troca
 * do tamanho pelo mesmo preço), P48 (troca de peça com desconto na linha) e metade do M35 (venda do site devolvida na loja).
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    config(['sells.consignacao.ligada' => true, 'sells.consignacao.business_ids' => []]);
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    // Vender sem estoque desligado nas duas empresas.
    DB::table('business')->whereIn('id', [$this->biz, $this->seededSupportClientTenant()->id])->update(['pos_settings' => json_encode(['allow_overselling' => 0])]);
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->vendedora = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete'], $empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    CaixaDaLoja::entrar($this, $this->vendedora);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 5.0]);
    $this->saldo = fn (int $i) => EstoqueFixture::currentStock($this->peca, $i, $this->loja);
    $this->saldoDaCliente = fn () => (float) DB::table('contacts')->where('id', $this->cliente)->value('balance');
    $this->devolver = function (int $venda, int $i, float $qtd, array $financeiro, array $mais = []) {
        $linha = CaixaDaLoja::gravada($venda, $this->peca->variations[$i]['variation_id']);

        return $this->postJson("/vendas/devolucoes/venda/{$venda}/concluir", $mais + [
            'itens' => [['sell_line_id' => (int) $linha->id, 'quantidade' => $qtd, 'motivo' => 'desistencia']], 'financeiro' => $financeiro]);
    };
    // Sai para provar em casa: $qtd peças do tamanho $i a 80,00.
    $this->condicional = fn (int $i, float $qtd) => (int) $this->postJson('/vendas/consignacoes', ['contact_id' => $this->cliente, 'location_id' => $this->loja,
        'itens' => [['variation_id' => $this->peca->variations[$i]['variation_id'], 'quantidade' => $qtd, 'preco_unitario' => 80]]])->assertOk()->json('remessa.id');
    $this->acertar = fn (int $remessa, float $vendeu, float $volta) => $this->postJson("/vendas/consignacoes/{$remessa}/acerto", ['forma' => 'dinheiro',
        'itens' => [['item_id' => (int) DB::table('consignacao_remessa_itens')->where('remessa_id', $remessa)->value('id'), 'vendeu' => $vendeu, 'volta' => $volta]]]);
});

it('UC-VLOJ-66 · condicional já acertada não aceita segundo acerto: nem outra venda, nem estoque de volta', function () {
    $remessa = ($this->condicional)(0, 3);
    expect(($this->saldo)(0))->toBe(2.0);
    // Ficou com 2, devolveu 1: 5 − 3 + 1 = 3 na loja e 2 × 80,00 = 160,00 vendidos.
    ($this->acertar)($remessa, 2, 1)->assertOk()->assertJsonPath('remessa.estado', 'encerrada');
    $retrato = fn () => [($this->saldo)(0), DB::table('transactions')->where('contact_id', $this->cliente)->where('type', 'sell')->count(),
        (float) DB::table('transactions')->where('contact_id', $this->cliente)->where('type', 'sell')->sum('final_total')];
    expect($retrato())->toBe([3.0, 1, 160.0]);

    foreach ([[2, 1], [1, 0], [0, 1]] as [$vendeu, $volta]) {
        expect((string) ($this->acertar)($remessa, $vendeu, $volta)->assertStatus(422)->json('mensagem'))->toContain('Só remessa aberta');
    }
    expect($retrato())->toBe([3.0, 1, 160.0]);
});

it('UC-VLOJ-67 · a última peça que saiu em condicional não vende no balcão; quando volta, vende', function () {
    $this->peca = CaixaDaLoja::peca($this->biz, ['P', 'M'], 80.0, [$this->loja => 1.0]);
    $remessa = ($this->condicional)(1, 1);
    expect(($this->saldo)(1))->toBe(0.0);

    $vender = fn () => CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 1, 1, 80)], 80, ['cash' => 80]);
    expect($vender())->toBe(0)->and(($this->saldo)(1))->toBe(0.0);

    ($this->acertar)($remessa, 0, 1)->assertOk();
    expect(($this->saldo)(1))->toBe(1.0)->and($vender())->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->saldo)(1))->toBe(0.0);
});

it('UC-VLOJ-68 · troca o M pelo P do mesmo preço: o vale paga a peça nova inteira e nada fica sobrando', function () {
    $compra = CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 1, 1, 80)], 80, ['cash' => 80]);
    ($this->devolver)($compra, 1, 1, ['opcao' => 'vale'])->assertOk()->assertJsonPath('ocorrencia.total', 80);
    expect(($this->saldoDaCliente)())->toBe(80.0);

    $nova = CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 0, 1, 80)], 80, ['advance' => 80]);
    expect($nova)->toBeGreaterThan(0, CaixaDaLoja::recusa())
        ->and(DB::table('transactions')->where('id', $nova)->value('payment_status'))->toBe('paid')
        ->and(DB::table('transaction_payments')->where('transaction_id', $nova)->pluck('amount', 'method')->map(fn ($v) => (float) $v)->all())->toBe(['advance' => 80.0])
        ->and(($this->saldoDaCliente)())->toBe(0.0);
    // Saiu um P, e o M voltou: P 5 − 1 = 4, M 5 − 1 + 1 = 5.
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([4.0, 5.0]);
});

// Conta: 80,00 com 25% = 60,00 · 2 × 80,00 com 20,00 na linha = 140,00 = 70,00 cada.
$comDesconto = function (float $desconto, string $tipo, float $qtd, float $liquido, float $credito, bool $gravaLiquido) {
    $linha = CaixaDaLoja::linha($this->peca, 1, $qtd, 80, $desconto, $tipo);
    if ($gravaLiquido) {
        $linha['unit_price_inc_tax'] = $liquido; // PDV antigo e edição da venda mandam o preço final já com o desconto
    }
    $pagou = round($qtd * $liquido, 2);
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, [$linha], $pagou, ['cash' => $pagou]);
    expect($venda)->toBeGreaterThan(0, CaixaDaLoja::recusa())
        ->and((float) DB::table('transactions')->where('id', $venda)->value('final_total'))->toBe($pagou);
    // O preço que a tela de registrar a devolução mostra é o que a gravação credita.
    expect((float) $this->get("/vendas/devolucoes/venda/{$venda}")->assertOk()->viewData('page')['props']['venda']['linhas'][0]['preco_unitario'])->toBe($credito);
    expect((float) ($this->devolver)($venda, 1, 1, ['opcao' => 'vale'])->assertOk()->json('ocorrencia.total'))->toBe($credito)
        ->and(($this->saldoDaCliente)())->toBe($credito);
};

it('UC-VLOJ-69 · troca de peça com desconto na linha, gravada com o preço já líquido: o crédito é o que a cliente pagou', $comDesconto)->with([
    '25% em uma de 80,00' => [25.0, 'percentage', 1.0, 60.0, 60.0, true],
    'R$ 20,00 em uma de 80,00' => [20.0, 'fixed', 1.0, 60.0, 60.0, true],
]);

// A tela da venda (Sells/Create e V3) grava o preço final da linha SEM o desconto, e a devolução creditava esse preço:
// pagou 60,00 e levava vale de 80,00. Com a chave, o crédito é a leitura que fecha com o total pago.
it('UC-VLOJ-69 · troca de peça com desconto na linha, vendida pela tela da venda: o crédito é o que a cliente pagou', function (...$caso) use ($comDesconto) {
    app(RegrasDaLoja::class)->definir($this->biz, 'troca_pelo_valor_pago', true);
    $comDesconto->call($this, ...$caso);
})->with([
    '25% em uma de 80,00: pagou 60,00' => [25.0, 'percentage', 1.0, 60.0, 60.0, false],
    'R$ 20,00 em uma de 80,00: pagou 60,00' => [20.0, 'fixed', 1.0, 60.0, 60.0, false],
    'R$ 20,00 na linha de duas: pagou 140,00' => [20.0, 'fixed', 2.0, 70.0, 70.0, false],
]);

it('UC-VLOJ-74 · desligada, o crédito segue o preço gravado; ligada, venda que não fecha com nenhuma leitura também', function () use ($comDesconto) {
    $comDesconto->call($this, 25.0, 'percentage', 1.0, 60.0, 80.0, false);

    app(RegrasDaLoja::class)->definir($this->biz, 'troca_pelo_valor_pago', true);
    $venda = CaixaDaLoja::vender($this, $this->loja, $this->cliente, [CaixaDaLoja::linha($this->peca, 1, 1, 80, 25, 'percentage')], 60, ['cash' => 60]);
    DB::table('transactions')->where('id', $venda)->update(['final_total' => 71]); // total que nenhuma conta explica
    ($this->devolver)($venda, 1, 1, ['opcao' => 'vale'])->assertOk()->assertJsonPath('ocorrencia.total', 80);
});

it('UC-VLOJ-72 · compra do site devolvida na loja volta ao estoque da loja que atendeu', function () {
    $dono = EstoqueFixture::userId($this->biz);
    if (! DB::table('contacts')->where('business_id', $this->biz)->where('is_default', 1)->exists()) {
        DB::table('contacts')->insert(['business_id' => $this->biz, 'type' => 'customer', 'name' => 'Consumidor Final', 'contact_id' => 'CF-VLOJ', 'mobile' => '',
            'is_default' => 1, 'created_by' => $dono, 'created_at' => now(), 'updated_at' => now()]);
    }
    $ml = Marketplace::query()->where('slug', Marketplace::MERCADO_LIVRE)->firstOrFail();
    // SUPERADMIN: fixture da conta e do pedido pago, como o webhook grava.
    $conta = ContaVendedor::withoutGlobalScopes()->create(['business_id' => $this->biz, 'marketplace_id' => $ml->id, 'seller_id_external' => '7'.random_int(1000, 9999),
        'location_id' => $this->loja, 'access_token' => 't', 'refresh_token' => 'r']);
    $sku = (string) DB::table('variations')->where('id', $this->peca->variations[1]['variation_id'])->value('sub_sku');
    $pedido = PedidoMarketplace::withoutGlobalScopes()->create(['business_id' => $this->biz, 'account_id' => $conta->id, 'marketplace_id' => $ml->id,
        'order_id_external' => 'ML-'.uniqid(), 'status_external' => 'paid', 'total_amount' => 160, 'date_created_external' => now(),
        'raw_payload' => ['order_items' => [['item' => ['id' => 'MLB-1', 'seller_sku' => $sku], 'quantity' => 2, 'unit_price' => 80]]]]);
    // A conversão roda na fila, sem ninguém logado.
    auth()->forgetGuards();
    session()->flush();
    expect(app(PedidoParaVenda::class)->converter($pedido))->toBe(PedidoParaVenda::OK);
    CaixaDaLoja::entrar($this, $this->vendedora);
    $venda = (int) DB::table('mkt_orders')->where('id', $pedido->id)->value('transaction_id');
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([5.0, 3.0]);

    // Devolve uma das duas: 160,00 a receber − 80,00 = 80,00, e o M volta: 5 − 2 + 1 = 4.
    ($this->devolver)($venda, 1, 1, ['opcao' => 'abater'])->assertOk()->assertJsonPath('ocorrencia.total', 80);
    expect([($this->saldo)(0), ($this->saldo)(1)])->toBe([5.0, 4.0])
        ->and((float) CaixaDaLoja::gravada($venda, $this->peca->variations[1]['variation_id'])->quantity_returned)->toBe(1.0);
    // Não devolve mais do que veio; e a vizinha não devolve venda daqui.
    ($this->devolver)($venda, 1, 2, ['opcao' => 'abater'])->assertStatus(422);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $this->seededSupportClientTenant()));
    ($this->devolver)($venda, 1, 1, ['opcao' => 'abater'])->assertNotFound();
    expect(($this->saldo)(1))->toBe(4.0);
});

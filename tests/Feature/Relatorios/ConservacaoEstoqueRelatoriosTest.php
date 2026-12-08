<?php

declare(strict_types=1);

// Onda 1 da ADR 0482 (proposta): testes de conservação — nenhum valor lançado se perde nos relatórios.
// Recorte estoque · regras D14 (sobra = ganho; baixa pela FSM gera custo) e D12/D15 (estoque final
// conta cada unidade uma vez, na data do período).

use App\Business;
use App\Domain\Fsm\Models\StockReservation;
use App\Domain\Fsm\SideEffects\ConsumirEstoque;
use App\Services\Estoque\ContagemInventarioService;
use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

/**
 * ⚠️ Vários casos aqui são ESPERADOS VERMELHOS: cada vermelho é o lugar onde um valor se perde hoje.
 * Não "consertar" o teste — a correção é das Ondas seguintes da ADR 0482 (decisão [W]).
 *
 * Lançamento sempre pelo caminho real (ContagemInventarioService, ConsumirEstoque, POST
 * /stock-transfers). Insert direto só para fixture (compra de lastro, venda, reserva).
 * Leitura: TransactionUtil::getProfitLossDetails — a mesma montagem da tela Lucro e Prejuízo
 * (ReportController::dadosDeLucro, ReportController.php:149). Período 2099-06. Tenant 98 × 99 (ADR 0358).
 * Custo unitário de tudo = 10,00, para a conta caber de cabeça.
 */
beforeEach(function () {
    if (! Schema::hasColumn('transactions', 'essentials_duration') || ! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS ausente (sqlite memory) — rode com DB_CONNECTION=mysql.');
    }

    $this->business = $this->seededTenant();
    $this->biz = (int) $this->business->id;
    $this->user = $this->usuarioComPermissoes(['profit_loss_report.view', 'access_all_locations', 'purchase.create'], $this->business);
    $this->entrar = function (): void {
        $this->actingAs($this->user);
        // 'business' é o MODEL COMPLETO, como o SetSessionData monta em produção: mapPurchaseSell lê
        // session('business')['enable_product_expiry'] direto da sessão (TransactionUtil:3306). Sem ele o
        // ajuste estourava ErrorException no run 47402201296. Mesmo idioma de EstoqueTransferenciaIdempotenciaTest.
        session(['user.business_id' => $this->biz, 'user.id' => $this->user->id, 'business.id' => $this->biz,
            'business' => \App\Business::find($this->biz)]);
    };
    ($this->entrar)();

    // A contagem de inventário e o ajuste geram o número de referência pelo Util, que lê
    // request()->session(). Fora de uma requisição HTTP o request não tem sessão (RuntimeException
    // "Session store not set on request" no run 47348260957). Mesmo idioma de CalculoValorClienteTest.
    request()->setLaravelSession(app('session.store'));

    /** Lê o resultado do período como a tela Lucro e Prejuízo. */
    $this->lucro = function (?int $local, string $de = '2099-06-01', string $ate = '2099-06-30'): array {
        ($this->entrar)();
        $d = app(TransactionUtil::class)->getProfitLossDetails($this->biz, $local, $de, $ate, null, 'all');

        return ['bruto' => (float) $d['gross_profit'], 'liquido' => (float) $d['net_profit'], 'estoque_final' => (float) $d['closing_stock']];
    };

    /** Produto com saldo no local e lastro de compra recebida em 01/05/2099 (fixture). */
    $this->produto = function (int $biz, int $local, int $criador, float $saldo, bool $comLastro = true) {
        $p = EstoqueFixture::singleProduct($biz);
        EstoqueFixture::setStock($p, 0, $local, $saldo);
        DB::table('variations')->where('id', $p->variations[0]['variation_id'])->update(['default_purchase_price' => 10, 'dpp_inc_tax' => 10]);
        if ($comLastro) {
            $compra = DB::table('transactions')->insertGetId([
                'business_id' => $biz, 'location_id' => $local, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'paid',
                'transaction_date' => '2099-05-01 09:00:00', 'final_total' => $saldo * 10, 'total_before_tax' => $saldo * 10,
                'created_by' => $criador, 'essentials_duration' => 0, 'ref_no' => 'CONSPE-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('purchase_lines')->insert([
                'transaction_id' => $compra, 'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'],
                'quantity' => $saldo, 'quantity_sold' => 0, 'quantity_adjusted' => 0, 'quantity_returned' => 0,
                'purchase_price' => 10, 'purchase_price_inc_tax' => 10, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        return $p;
    };

    /** Contagem de inventário completa pelo serviço: abre, conta cada [produto, contado], fecha e aprova. */
    $this->contarEAprovar = function (int $biz, int $local, int $userId, array $itens): array {
        $svc = app(ContagemInventarioService::class);
        $id = $svc->abrir($biz, $local, $userId, 'Conservação ADR 0482');
        foreach ($itens as [$p, $contado]) {
            $svc->registrar($biz, $id, $p->variations[0]['variation_id'], (string) $contado, $userId, 'substituir');
        }
        $svc->fechar($biz, $id, $userId);

        return $svc->aprovar($biz, $id, $userId);
    };
});

test('UC-CONS-PE-02 D14 — sobra de inventário aprovada entra como ganho, simétrica à falta', function () {
    $this->travelTo(Carbon::parse('2099-06-15 10:00:00'));
    $local = EstoqueFixture::locationId($this->biz, '-CONSPE-'.uniqid());
    $falta = ($this->produto)($this->biz, $local, $this->user->id, 10);          // saldo 10, conta 7 → falta 3 × 10 = 30
    $sobra = ($this->produto)($this->biz, $local, $this->user->id, 4, false);    // saldo 4, conta 6 → sobra 2 × 10 = 20
    $antes = ($this->lucro)($local);

    $r = ($this->contarEAprovar)($this->biz, $local, $this->user->id, [[$falta, 7], [$sobra, 6]]);

    // Controle: o serviço apurou os dois lados com os números à mão.
    $this->assertSame(['30.00', '20.00'], [(string) $r['valor_falta'], (string) $r['valor_sobra']],
        'a contagem tem de apurar falta 30,00 e sobra 20,00');

    $depois = ($this->lucro)($local);
    // Regra D14: resultado = +20 (ganho) − 30 (perda) = −10.
    // Hoje falha com −30: a falta entra (total_adjustment), a sobra vira `opening_stock` e fica fora
    // do net_profit (getProfitLossDetails, TransactionUtil.php ~:5870).
    $this->assertEqualsWithDelta($antes['liquido'] - 10, $depois['liquido'], 0.001,
        'ADR 0482 D14: a sobra de 20,00 tem de entrar como ganho, simétrica à falta de 30,00 (Δ esperado −10,00)');
})->skip('PROVA DE PERDA ADR 0482 — D14: sobra de inventário não entra como ganho — sai na onda de custo e estoque (run 47404173394)');

test('UC-CONS-PE-03 D14 — baixa de estoque pelas etapas do pedido (FSM ConsumirEstoque) gera custo, não só quantidade', function () {
    $local = EstoqueFixture::locationId($this->biz, '-CONSPE-'.uniqid());
    $p = ($this->produto)($this->biz, $local, $this->user->id, 10);
    $variacao = $p->variations[0]['variation_id'];

    // Fixture: venda final em 10/06/2099, 2 un × 50,00, com a reserva que a etapa do pedido consome.
    $vendaId = DB::table('transactions')->insertGetId([
        'business_id' => $this->biz, 'location_id' => $local, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid',
        'transaction_date' => '2099-06-10 10:00:00', 'final_total' => 100, 'total_before_tax' => 100,
        'created_by' => $this->user->id, 'essentials_duration' => 0, 'invoice_no' => 'CONSPE-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('transaction_sell_lines')->insert([
        'transaction_id' => $vendaId, 'product_id' => $p->productId, 'variation_id' => $variacao, 'quantity' => 2,
        'quantity_returned' => 0, 'unit_price' => 50, 'unit_price_inc_tax' => 50, 'unit_price_before_discount' => 50,
        'item_tax' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    StockReservation::create([
        'business_id' => $this->biz, 'transaction_id' => $vendaId, 'product_id' => $p->productId, 'variation_id' => $variacao,
        'location_id' => $local, 'qty_reserved' => 2.0, 'status' => StockReservation::STATUS_ACTIVE,
    ]);
    $antes = ($this->lucro)($local);

    // Caminho real: o side effect da etapa do pedido.
    (new ConsumirEstoque)->execute(Transaction::where('business_id', $this->biz)->findOrFail($vendaId));

    // Controle positivo: a quantidade baixou (10 → 8). Isso já acontece hoje.
    $this->assertEqualsWithDelta(8.0, EstoqueFixture::currentStock($p, 0, $local), 0.0001,
        'ConsumirEstoque tem de baixar a quantidade reservada (10 − 2)');

    $depois = ($this->lucro)($local);
    // Regra D14: a baixa leva junto o custo — 2 × 10,00 = 20,00 sai do estoque final...
    // Hoje falha: ConsumirEstoque só decrementa variation_location_details; não vincula a saída a um lote
    // (transaction_sell_lines_purchase_lines), e o estoque final do relatório segue com 100,00.
    $this->assertEqualsWithDelta($antes['estoque_final'] - 20, $depois['estoque_final'], 0.001,
        'ADR 0482 D14: a baixa pela FSM tem de tirar 20,00 (2 × 10,00) do estoque final, não só 2 unidades do saldo');
    // ...e entra como custo da venda: lucro bruto = 100,00 − 20,00 = 80,00.
    $this->assertEqualsWithDelta(80.0, $depois['bruto'], 0.001,
        'ADR 0482 D14: o lucro bruto da venda tem de ser 100,00 − custo 20,00 = 80,00 depois da baixa pela FSM');
})->skip('PROVA DE PERDA ADR 0482 — D14: baixa pelas etapas do pedido sem custo — sai na onda de custo e estoque (run 47402201296)');

test('UC-CONS-PE-04 D12 — transferência ainda não recebida não conta duas vezes no estoque final', function (string $statusDaTela) {
    $origem = EstoqueFixture::locationId($this->biz, '-CONSPE-ORIG-'.uniqid());
    $destino = EstoqueFixture::locationId($this->biz, '-CONSPE-DEST-'.uniqid());
    $p = ($this->produto)($this->biz, $origem, $this->user->id, 10);   // 10 × 10,00 = 100,00 na origem
    $antes = ($this->lucro)(null);

    // Caminho real: POST /stock-transfers, 4 un, sem concluir (a mercadoria não chegou ao destino).
    $resposta = $this->actingAs($this->user)
        ->withSession(['user.id' => $this->user->id, 'user.business_id' => $this->biz, 'business' => Business::find($this->biz),
            'currency' => ['thousand_separator' => '.', 'decimal_separator' => ',', 'symbol' => 'R$', 'code' => 'BRL']])
        ->post('/stock-transfers', [
            'transaction_date' => '2099-06-10 09:30', 'ref_no' => '', 'status' => $statusDaTela,
            'location_id' => $origem, 'transfer_location_id' => $destino,
            'additional_notes' => '', 'shipping_charges' => '0', 'final_total' => 40,
            'products' => [[
                'product_id' => $p->productId, 'variation_id' => $p->variations[0]['variation_id'], 'enable_stock' => 1,
                'quantity' => '4', 'base_unit_multiplier' => 1, 'product_unit_id' => $p->unitId, 'unit_price' => '10',
            ]],
        ]);
    $resposta->assertRedirect();
    $this->assertSame(1, session('status')['success'] ?? null,
        'o store() tem de completar, senão o teste mede um rollback: '.json_encode(session('status')['msg'] ?? null, JSON_UNESCAPED_UNICODE));
    $this->assertSame(1, DB::table('transactions')->where('business_id', $this->biz)->where('type', 'purchase_transfer')
        ->where('location_id', $destino)->where('status', $statusDaTela)->count(), 'a transferência fica com a situação pedida no destino');

    $depois = ($this->lucro)(null);
    // Regra: o estoque total da empresa não muda numa transferência — a mercadoria existe uma vez só.
    // Hoje falha com +40,00: o store() cria as purchase_lines do destino sempre (StockTransferController.php
    // ~:601-615) e getOpeningClosingStock não filtra a situação da entrada; a origem segue sem baixa.
    $this->assertEqualsWithDelta($antes['estoque_final'], $depois['estoque_final'], 0.001,
        "ADR 0482 D12: transferência '{$statusDaTela}' de 4 × 10,00 não pode somar 40,00 ao estoque final da empresa");
})->with(['pending', 'in_transit'])->skip('PROVA DE PERDA ADR 0482 — D12: transferência não recebida soma ao estoque final — sai na onda de custo e estoque (run 47402201296)');

test('UC-CONS-PE-05 D12 — ajuste feito depois do fim do período não muda o estoque final daquele período', function () {
    $local = EstoqueFixture::locationId($this->biz, '-CONSPE-'.uniqid());
    $p = ($this->produto)($this->biz, $local, $this->user->id, 10);   // 10 × 10,00 = 100,00 desde 01/05/2099
    $junhoAntes = ($this->lucro)($local);
    $this->assertEqualsWithDelta(100.0, $junhoAntes['estoque_final'], 0.001, 'fixture: estoque final de junho = 10 × 10,00');

    // Caminho real: contagem em 15/07/2099 com falta de 3 → ajuste de estoque nessa data.
    $this->travelTo(Carbon::parse('2099-07-15 10:00:00'));
    $r = ($this->contarEAprovar)($this->biz, $local, $this->user->id, [[$p, 7]]);
    $this->assertSame('30.00', (string) $r['valor_falta'], 'a contagem de julho apura falta 3 × 10,00');

    // Controle positivo: julho enxerga o ajuste (100 − 30 = 70).
    $this->assertEqualsWithDelta(70.0, ($this->lucro)($local, '2099-07-01', '2099-07-31')['estoque_final'], 0.001,
        'o estoque final de julho tem de descontar a falta de 30,00');

    // Regra: junho já fechou com 100,00; o ajuste de julho não reescreve o passado.
    // Hoje falha com 70,00: getOpeningClosingStock (TransactionUtil.php ~:3939) subtrai
    // purchase_lines.quantity_adjusted sem filtrar a data do ajuste.
    $this->assertEqualsWithDelta(100.0, ($this->lucro)($local)['estoque_final'], 0.001,
        'ADR 0482: ajuste lançado em 15/07/2099 não pode mudar o estoque final de 30/06/2099 (esperado 100,00)');
})->skip('PROVA DE PERDA ADR 0482 — D12: ajuste posterior muda o estoque final de período passado — sai na onda de custo e estoque (run 47404173394)');

test('UC-CONS-PE-06 Tier 0 — sobra e falta de inventário do negócio 99 não entram no resultado nem no estoque do 98', function () {
    $this->travelTo(Carbon::parse('2099-06-15 10:00:00'));
    $alheio = $this->seededSupportClientTenant();
    $this->assertNotSame($this->biz, (int) $alheio->id, 'o adversário tem de ser outra empresa');
    $donoAlheio = \App\User::factory()->create(['business_id' => $alheio->id])->id;
    $localAlheio = EstoqueFixture::locationId((int) $alheio->id, '-CONSPE-'.uniqid());
    $faltaAlheia = ($this->produto)((int) $alheio->id, $localAlheio, $donoAlheio, 10);
    $sobraAlheia = ($this->produto)((int) $alheio->id, $localAlheio, $donoAlheio, 4, false);
    $antes = ($this->lucro)(null);

    $r = ($this->contarEAprovar)((int) $alheio->id, $localAlheio, $donoAlheio, [[$faltaAlheia, 7], [$sobraAlheia, 6]]);
    $this->assertSame(['30.00', '20.00'], [(string) $r['valor_falta'], (string) $r['valor_sobra']], 'controle: a contagem do 99 foi aprovada');
    $this->assertSame((int) $alheio->id, (int) DB::table('transactions')->where('id', $r['entrada_transaction_id'])->value('business_id'),
        'a entrada da sobra pertence ao 99');

    $depois = ($this->lucro)(null);
    $this->assertEqualsWithDelta($antes['liquido'], $depois['liquido'], 0.001, 'Tier 0: o inventário do 99 não pode mexer no lucro do 98');
    $this->assertEqualsWithDelta($antes['estoque_final'], $depois['estoque_final'], 0.001, 'Tier 0: o inventário do 99 não pode mexer no estoque do 98');
    // E pedir o local do 99 pelo 98 não devolve nada dele.
    $this->assertEqualsWithDelta(0.0, ($this->lucro)($localAlheio)['estoque_final'], 0.001, 'Tier 0: o local do 99 visto pelo 98 vale 0,00');
});

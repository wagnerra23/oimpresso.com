<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\CorridaDeCaixas;
use Tests\Support\EstoqueFixture;

/**
 * O mesmo dinheiro ou a mesma peça em dois computadores ao mesmo tempo, em processos e conexões MySQL de verdade.
 * Sem DatabaseTransactions: o que o teste cria sai em CorridaDeCaixas::limpar().
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Precisa do MySQL com o schema da aplicação.');
    }
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->corrida = new CorridaDeCaixas;
    $this->loja = EstoqueFixture::locationId($this->biz, '-CORRIDA-'.uniqid());
    $this->caixa = $this->usuarioComPermissoes(['access_all_locations', 'sell.create', 'sell.view', 'direct_sell.access', 'direct_sell.view', 'sell.payments',
        'purchase.create', 'purchase.update', 'purchase.payments'], $empresa);
    $this->cliente = Lojas::contato($this->biz, (int) $this->caixa->id, 'customer');
    $this->peca = EstoqueFixture::variableProduct($this->biz, 1);
    Lojas::abastecer($this->peca, 0, $this->loja, 100);
    $this->regra = fn (string $r, bool|int|float $v = true) => app(RegrasDaLoja::class)->definir($this->biz, $r, $v);
    $this->juntos = fn (array $pedidos, ?string $presas): array => $this->corrida->juntos((int) $this->caixa->id, $pedidos, $presas);
    $this->saldoDaCliente = fn (): float => (float) DB::table('contacts')->where('id', $this->cliente)->value('balance');
    /** Venda final já gravada, a prazo, vencida há `$dias` dias, com o título no Financeiro. */
    $this->vencida = function (float $valor, int $dias): int {
        Lojas::entrar($this, $this->caixa);
        $antes = (int) DB::table('transactions')->max('id');
        $this->post('/pos', Lojas::venda($this->peca, 0, $this->loja, $this->cliente, $valor / 20, ['pay_term_number' => 30,
            'transaction_date' => now()->subDays($dias + 30)->format('d/m/Y H:i'), 'payment' => [['method' => 'cash', 'amount' => 0, 'paid_on' => '', 'account_id' => null, 'note' => '']]]));

        return (int) DB::table('transactions')->where('id', '>', $antes)->where('type', 'sell')->value('id');
    };
});

afterEach(function () {
    if (isset($this->corrida)) {
        $this->corrida->limpar();
    }
});

it('UC-VLOJ-620 · crédito de 20,00 da cliente em dois caixas ao mesmo tempo paga uma venda só', function () {
    DB::table('contacts')->where('id', $this->cliente)->update(['balance' => 20]);
    $venda = Lojas::venda($this->peca, 0, $this->loja, $this->cliente); // 1 × 20,00
    $venda['payment'][0]['method'] = 'advance';

    ($this->juntos)([['/pos', $venda], ['/pos', $venda], ['/pos', $venda]], "SELECT id FROM contacts WHERE id = {$this->cliente}");

    // Uma venda de 20,00 paga com o crédito; saldo 20 − 20 = 0. Segundo caminho: a soma dos pagamentos com crédito.
    $pagas = DB::table('transaction_payments')->where('payment_for', $this->cliente)->where('method', 'advance');
    expect($pagas->count())->toBe(1, implode(' | ', $this->corrida->respostas))->and((float) $pagas->sum('amount'))->toBe(20.0)
        ->and(($this->saldoDaCliente)())->toBe(0.0)
        ->and(DB::table('transactions')->where('contact_id', $this->cliente)->where('type', 'sell')->count())->toBe(1)
        ->and(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(99.0);
});

it('UC-VLOJ-621 · o mesmo crédito numa venda nova e no pagamento de outra venda ao mesmo tempo: só um passa', function () {
    $outra = ($this->vencida)(20, 1);
    DB::table('contacts')->where('id', $this->cliente)->update(['balance' => 20]);
    $venda = Lojas::venda($this->peca, 0, $this->loja, $this->cliente);
    $venda['payment'][0]['method'] = 'advance';
    $pagar = fn (string $quando): array => ['transaction_id' => $outra, 'amount' => '20,00', 'method' => 'advance', 'paid_on' => $quando];

    ($this->juntos)([['/pos', $venda], ['/payments', $pagar(now()->format('d/m/Y H:i'))], ["/sells/{$outra}/quick-payment", ['amount' => 20, 'method' => 'advance']]],
        "SELECT id FROM contacts WHERE id = {$this->cliente}");

    $pagas = DB::table('transaction_payments')->where('payment_for', $this->cliente)->where('method', 'advance');
    expect((float) $pagas->sum('amount'))->toBe(20.0, implode(' | ', $this->corrida->respostas))->and(($this->saldoDaCliente)())->toBe(0.0);
});

it('UC-VLOJ-622 · duas pessoas devolvem as mesmas 10 peças consignadas: só uma passa, e o estoque não fica negativo', function () {
    ($this->regra)('consignado_do_fornecedor');
    $fornecedor = Lojas::contato($this->biz, (int) $this->caixa->id, 'supplier');
    $peca = EstoqueFixture::variableProduct($this->biz, 1);
    Lojas::entrar($this, $this->caixa);
    $entrada = $this->withHeader('X-Chave-De-Envio', uniqid('entrada-'))->postJson('/loja/consignados', ['contact_id' => $fornecedor, 'location_id' => $this->loja,
        'pecas' => [['variation_id' => $peca->variations[0]['variation_id'], 'quantidade' => 10, 'custo' => 5]]])->assertOk()->json('id');
    $linha = (int) DB::table('purchase_lines')->where('transaction_id', $entrada)->value('id');
    $pedido = fn (): array => ["/loja/consignados/{$entrada}/devolver", ['linhas' => [['id' => $linha, 'quantidade' => 10]]], ['HTTP_X_CHAVE_DE_ENVIO' => uniqid('devolver-', true)]];

    $r = ($this->juntos)([$pedido(), $pedido(), $pedido()], "SELECT id FROM transactions WHERE id = {$entrada}");

    $http = array_column($r, 'http');
    sort($http);
    expect($http)->toBe([200, 422, 422], implode(' | ', $this->corrida->respostas));
    // 10 recebidas − 10 devolvidas = 0. Segundo caminho: a linha da compra diz 10 devolvidas.
    expect(EstoqueFixture::currentStock($peca, 0, $this->loja))->toBe(0.0)
        ->and((float) DB::table('purchase_lines')->where('id', $linha)->value('quantity_returned'))->toBe(10.0);
});

it('UC-VLOJ-623 · dois envios juntos em receber a venda vencida gravam uma vez, nas três telas: 100,00 + 2,00 + 8,00', function (string $tela) {
    foreach (['juros_no_crediario' => true, 'crediario_multa_pct' => 2, 'crediario_juros_mes_pct' => 8] as $r => $v) {
        ($this->regra)($r, $v);
    }
    $venda = ($this->vencida)(100, 30); // 100 × 2% = 2,00; 100 × 8% × 30/30 = 8,00
    $agora = now()->format('d/m/Y H:i');
    $pedido = fn (): array => match ($tela) {
        'venda' => ["/sells/{$venda}/quick-payment", ['amount' => 110, 'method' => 'cash']],
        'payments' => ['/payments', ['transaction_id' => $venda, 'amount' => '110,00', 'method' => 'cash', 'paid_on' => $agora]],
        default => ['/payments/pay-contact-due', ['contact_id' => $this->cliente, 'due_payment_type' => 'sell', 'amount' => '110.00', 'method' => 'cash', 'paid_on' => now()->format('Y-m-d\TH:i')],
            ['HTTP_X_CHAVE_DE_ENVIO' => uniqid('divida-', true)]],
    };

    $r = ($this->juntos)([$pedido(), $pedido(), $pedido()], "SELECT id FROM contacts WHERE id = {$this->cliente}");

    if ($tela === 'venda') {
        $http = array_column($r, 'http');
        sort($http);
        expect($http)->toBe([200, 422, 422], implode(' | ', $this->corrida->respostas));
    }
    $pagos = DB::table('transaction_payments')->where('transaction_id', $venda)->get(['amount', 'acrescimo_multa', 'acrescimo_juros']);
    expect($pagos)->toHaveCount(1, implode(' | ', $this->corrida->respostas))
        ->and([(float) $pagos[0]->amount, (float) $pagos[0]->acrescimo_multa, (float) $pagos[0]->acrescimo_juros])->toBe([100.0, 2.0, 8.0]);
    // Segundo caminho: a baixa no título.
    $b = DB::table('fin_titulo_baixas as b')->join('fin_titulos as t', 't.id', '=', 'b.titulo_id')->where('t.origem', 'venda')->where('t.origem_id', $venda);
    expect($b->count())->toBe(1)->and((float) $b->sum(DB::raw('b.valor_baixa + b.multa + b.juros')))->toBe(110.0);
})->with(['venda', 'payments', 'ficha']);

it('UC-VLOJ-624 · sem nenhuma chave, dois envios juntos em receber a mesma venda também gravam uma vez', function () {
    $venda = ($this->vencida)(100, 5);
    $pedido = ["/sells/{$venda}/quick-payment", ['amount' => 100, 'method' => 'cash']];

    $r = ($this->juntos)([$pedido, $pedido], "SELECT id FROM transactions WHERE id = {$venda}");

    $http = array_column($r, 'http');
    sort($http);
    expect($http)->toBe([200, 422], implode(' | ', $this->corrida->respostas))
        ->and((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBe(100.0);
});

it('UC-VLOJ-625 · seis vendedoras entram na lista da vez ao mesmo tempo: todas entram, cada uma com o seu lugar', function () {
    ($this->regra)('lista_da_vez');
    $quem = [];
    for ($i = 0; $i < 6; $i++) {
        $quem[] = (int) $this->usuarioComPermissoes(['sell.create', 'access_all_locations'], $this->seededTenant())->id;
    }
    for ($volta = 0; $volta < 4; $volta++) {
        DB::table('loja_lista_da_vez')->where('location_id', $this->loja)->delete();
        $r = ($this->juntos)(array_map(fn (int $u) => ['/loja/lista-da-vez/entrar', ['loja' => $this->loja, 'user_id' => $u]], $quem), null);
        expect(array_column($r, 'http'))->toBe(array_fill(0, 6, 200), implode(' | ', $this->corrida->respostas));
        expect(DB::table('loja_lista_da_vez')->where('location_id', $this->loja)->orderBy('ordem')->pluck('ordem')->all())->toBe([1, 2, 3, 4, 5, 6]);
    }
});

<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Transferência em trânsito fora do saldo da loja (chave `transito_fora_do_saldo`).
 *
 * CONTA À MÃO: origem A com 10 P e 6 M; destino B vazio; vão 4 P e 1 M.
 *   em trânsito  A 6 P e 5 M · caminhão 4 P e 1 M · B 0          soma 16
 *   concluída    A 6 P e 5 M · caminhão 0         · B 4 P e 1 M  soma 16
 * Segundo caminho em cada passo: o que sobra nos lotes da origem (comprado − vendido) e o saldo recalculado pela
 * movimentação (`getVariationStockMisMatch`, o da tela de conferência de estoque) têm de bater com o saldo gravado.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->a = EstoqueFixture::locationId($this->biz, '-TRAN-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-TRAN-B-'.uniqid());
    $this->gerente = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.update', 'purchase.view', 'purchase.delete'], $empresa);
    $this->grade = EstoqueFixture::variableProduct($this->biz, 2);
    Lojas::abastecer($this->grade, 0, $this->a, 10);
    Lojas::abastecer($this->grade, 1, $this->a, 6);
    $this->ligar = fn (bool $sim = true) => app(RegrasDaLoja::class)->definir($this->biz, 'transito_fora_do_saldo', $sim);

    $this->transferir = function (string $status, array $itens = [0 => 4, 1 => 1]): int {
        Lojas::entrar($this, $this->gerente);
        $this->post('/stock-transfers', Lojas::transferencia($this->grade, $itens, $this->a, $this->b, $status));
        expect(session('status.success'))->toBe(1, 'a transferência não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell_transfer')->where('location_id', $this->a)->max('id');
    };
    $this->situacao = function (int $id, string $status): TestResponse {
        Lojas::entrar($this, $this->gerente);

        return $this->postJson("/stock-transfers/update-status/{$id}", ['status' => $status])->assertOk();
    };
    $this->editar = function (int $id, string $status, array $itens): void {
        Lojas::entrar($this, $this->gerente);
        $corpo = Lojas::transferencia($this->grade, $itens, $this->a, $this->b, $status);
        $linhas = DB::table('transaction_sell_lines')->where('transaction_id', $id)->pluck('id', 'variation_id');
        foreach ($corpo['products'] as $i => $p) {
            $corpo['products'][$i]['transaction_sell_lines_id'] = $linhas[$p['variation_id']] ?? null;
        }
        $corpo['products'] = array_map(fn ($p) => array_filter($p, fn ($v) => $v !== null), $corpo['products']);
        $this->put("/stock-transfers/{$id}", $corpo);
        expect(session('status.success'))->toBe(1, 'a edição não gravou: '.json_encode(session('status'), JSON_UNESCAPED_UNICODE));
    };

    /** Confere os saldos escritos à mão ([P, M] em cada loja) e os dois caminhos de conferência. */
    $this->conferir = function (array $emA, array $emB, string $quando): void {
        foreach ([[$this->a, $emA], [$this->b, $emB]] as [$loja, $esperado]) {
            foreach ([0, 1] as $v) {
                $variacao = $this->grade->variations[$v]['variation_id'];
                $saldo = EstoqueFixture::currentStock($this->grade, $v, $loja);
                expect($saldo)->toBe((float) $esperado[$v], "{$quando}: saldo da variação {$v} na loja {$loja}");
                $lotes = (float) DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
                    ->where('t.business_id', $this->biz)->where('t.location_id', $loja)->where('t.status', 'received')->where('l.variation_id', $variacao)
                    ->selectRaw('COALESCE(SUM(l.quantity - l.quantity_sold), 0) as livre')->value('livre');
                expect($lotes)->toBe((float) $esperado[$v], "{$quando}: lotes livres da variação {$v} na loja {$loja}");
                $conta = app(ProductUtil::class)->getVariationStockMisMatch($this->biz, $variacao, $loja)->first();
                expect((float) ($conta->total_stock_calculated ?? 0))->toBe((float) $esperado[$v], "{$quando}: saldo pela movimentação, variação {$v}, loja {$loja}");
            }
        }
        // O casamento de lote é a soma das linhas que saíram, uma vez só.
        $ligado = DB::table('transaction_sell_lines_purchase_lines as r')->join('transaction_sell_lines as l', 'l.id', '=', 'r.sell_line_id')
            ->where('l.product_id', $this->grade->productId)->sum('r.quantity');
        expect((float) $ligado)->toBe(16.0 - array_sum($emA), "{$quando}: quantidade ligada aos lotes");
    };
});

it('UC-VLOJ-26 · chave ligada: em trânsito baixa a origem na hora; receber só soma no destino', function (string $caminho) {
    ($this->ligar)();
    if ($caminho === 'nasce em trânsito') {
        $id = ($this->transferir)('in_transit');
    } else {
        $id = ($this->transferir)('pending');
        ($this->conferir)([10, 6], [0, 0], 'pendente não mexe em nada');
        ($this->situacao)($id, 'in_transit')->assertJson(['success' => 1]);
    }
    ($this->conferir)([6, 5], [0, 0], 'em trânsito');
    ($this->situacao)($id, 'in_transit')->assertJson(['success' => 1]);
    ($this->conferir)([6, 5], [0, 0], 'em trânsito outra vez não baixa de novo');

    ($this->situacao)($id, 'completed')->assertJson(['success' => 1]);
    ($this->conferir)([6, 5], [4, 1], 'recebida');
    ($this->situacao)($id, 'completed')->assertJson(['success' => 0]);
    ($this->conferir)([6, 5], [4, 1], 'recebida outra vez não soma de novo');
})->with(['nasce em trânsito', 'pendente, em trânsito, concluída']);

it('UC-VLOJ-27 · chave ligada: editar em trânsito acerta a origem pela diferença, e concluir pela edição não baixa duas vezes', function () {
    ($this->ligar)();
    $id = ($this->transferir)('in_transit');
    ($this->editar)($id, 'in_transit', [0 => 7, 1 => 1]);
    ($this->conferir)([3, 5], [0, 0], 'editada para 7 P');
    ($this->editar)($id, 'in_transit', [0 => 7]);
    ($this->conferir)([3, 6], [0, 0], 'M tirado da transferência volta à origem');
    ($this->editar)($id, 'completed', [0 => 2]);
    ($this->conferir)([8, 6], [2, 0], 'concluída pela edição com 2 P');
});

it('UC-VLOJ-28 · chave ligada: voltar a pendente ou excluir em trânsito devolve à origem e não mexe no destino', function () {
    ($this->ligar)();
    $id = ($this->transferir)('in_transit');
    ($this->situacao)($id, 'pending')->assertJson(['success' => 1]);
    ($this->conferir)([10, 6], [0, 0], 'de volta a pendente');

    ($this->situacao)($id, 'in_transit');
    ($this->conferir)([6, 5], [0, 0], 'em trânsito de novo');
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/stock-transfers/{$id}")->assertOk()->assertJson(['success' => 1]);
    ($this->conferir)([10, 6], [0, 0], 'excluída em trânsito');

    // Excluir a que já foi recebida segue como sempre: sai do destino e volta à origem.
    // Outra quantidade: o mesmo pedido de novo, na mesma hora, é tratado como clique duplo (`envio.unico`).
    $id = ($this->transferir)('in_transit', [0 => 3, 1 => 1]);
    ($this->situacao)($id, 'completed');
    Lojas::entrar($this, $this->gerente);
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/stock-transfers/{$id}")->assertOk()->assertJson(['success' => 1]);
    ($this->conferir)([10, 6], [0, 0], 'excluída depois de recebida');
});

it('UC-VLOJ-28 · transferência aberta antes de ligar a chave conclui certo; e a que já baixou conclui certo com a chave desligada', function () {
    $antiga = ($this->transferir)('in_transit');
    ($this->conferir)([10, 6], [0, 0], 'chave desligada: em trânsito não baixa, como antes');
    ($this->ligar)();
    ($this->situacao)($antiga, 'completed')->assertJson(['success' => 1]);
    ($this->conferir)([6, 5], [4, 1], 'a antiga conclui baixando a origem uma vez');

    $nova = ($this->transferir)('in_transit', [0 => 2]);
    ($this->ligar)(false);
    ($this->situacao)($nova, 'completed')->assertJson(['success' => 1]);
    ($this->conferir)([4, 5], [6, 1], 'a que já tinha baixado só soma no destino, mesmo com a chave desligada no meio');
});

it('UC-VLOJ-26 · chave ligada: não põe no caminhão mais do que a origem tem, e a chave não vale na empresa vizinha', function () {
    ($this->ligar)();
    Lojas::entrar($this, $this->gerente);
    $this->post('/stock-transfers', Lojas::transferencia($this->grade, [0 => 11], $this->a, $this->b, 'in_transit'));
    expect(session('status.success'))->toBe(0);
    ($this->conferir)([10, 6], [0, 0], 'recusada: nada saiu');

    $vizinha = $this->seededSupportClientTenant();
    $origem = EstoqueFixture::locationId((int) $vizinha->id, '-TRAN-A');
    $destino = EstoqueFixture::locationId((int) $vizinha->id, '-TRAN-B');
    $peca = EstoqueFixture::singleProduct((int) $vizinha->id);
    Lojas::abastecer($peca, 0, $origem, 10);
    Lojas::entrar($this, $this->usuarioComPermissoes(['access_all_locations', 'purchase.create'], $vizinha));
    $this->post('/stock-transfers', Lojas::transferencia($peca, [0 => 4], $origem, $destino, 'in_transit'));
    expect(session('status.success'))->toBe(1)->and(EstoqueFixture::currentStock($peca, 0, $origem))->toBe(10.0, 'na 99 a chave está desligada');
});

it('UC-VLOJ-29 · estoque final do relatório: a peça a caminho conta uma vez, e a pendente não soma', function (bool $ligada, string $status, float $esperado) {
    // 16 peças a 10,00 = 160,00 na empresa. Uma transferência não cria nem destrói mercadoria.
    ($this->ligar)($ligada);
    Lojas::entrar($this, $this->gerente);
    $final = fn (): float => (float) app(TransactionUtil::class)->getOpeningClosingStock($this->biz, now()->format('Y-m-d'), null);
    $antes = $final();
    ($this->transferir)($status);
    expect(round($final() - $antes, 2))->toBe($esperado);
})->with([
    'ligada, em trânsito' => [true, 'in_transit', 0.0],
    'ligada, pendente' => [true, 'pending', 0.0],
    'ligada, concluída' => [true, 'completed', 0.0],
    'desligada, em trânsito (como antes)' => [false, 'in_transit', 50.0],
    'desligada, pendente (como antes)' => [false, 'pending', 50.0],
]);

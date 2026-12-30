<?php

declare(strict_types=1);

use App\Support\GravacaoSimultanea;
use Illuminate\Database\QueryException;
use App\Exceptions\PurchaseSellMismatch;
use App\TransactionSellLine;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture as S;

/**
 * Duas pessoas vendendo a última peça ao mesmo tempo (UC-EST-66).
 *
 * A corrida de verdade, sem depender de sorte: a primeira venda abre a transação dela e já leu o banco; a segunda, por
 * outra conexão, vende e grava; só então a primeira tenta levar a peça. Por isso o arquivo grava de fato e limpa no fim,
 * em vez de usar DatabaseTransactions, que esconderia uma conexão da outra.
 *
 * @covers-us US-ESTOQUE-009
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    config(['database.connections.outra' => config('database.connections.'.config('database.default'))]);
    $this->local = S::local();
    $this->peca = S::produtoComSaldo($this->local, 1);
    $this->lote = (int) DB::table('purchase_lines')->where('variation_id', $this->peca->variationId())->value('id');
    $this->vendas = [];
    $this->vender = function (float $qtd = 1.0): TransactionSellLine {
        $venda = (int) DB::table('transactions')->insertGetId(['business_id' => S::BIZ, 'location_id' => $this->local, 'type' => 'sell', 'status' => 'final',
            'transaction_date' => now(), 'total_before_tax' => 1, 'final_total' => 1, 'created_by' => EstoqueFixture::userId(S::BIZ), 'essentials_duration' => 0]);
        $this->vendas[] = $venda;

        return TransactionSellLine::findOrFail(DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $venda, 'product_id' => $this->peca->productId,
            'variation_id' => $this->peca->variationId(), 'quantity' => $qtd, 'unit_price' => 1, 'unit_price_inc_tax' => 1, 'item_tax' => 0]));
    };
    // MariaDB de produção (11.6.2 em diante); o MySQL 8 não tem esta proteção.
    $this->protegido = fn (): bool => (DB::select("SHOW VARIABLES LIKE 'innodb_snapshot_isolation'")[0]->Value ?? 'OFF') === 'ON';
    $this->casar = fn (TransactionSellLine $l, array $pos = []) => app(TransactionUtil::class)
        ->mapPurchaseSell(['id' => S::BIZ, 'accounting_method' => 'fifo', 'location_id' => $this->local, 'pos_settings' => $pos], [$l], 'purchase');
});

afterEach(function () {
    if (! isset($this->peca)) {
        return;
    }
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    DB::purge('outra');
    // Só o que este teste criou, pelos ids dele.
    $compra = DB::table('purchase_lines')->where('id', $this->lote)->value('transaction_id');
    DB::table('transaction_sell_lines_purchase_lines')->where('purchase_line_id', $this->lote)->delete();
    DB::table('transactions')->whereIn('id', [...$this->vendas, $compra])->delete();
    DB::table('variation_location_details')->where('variation_id', $this->peca->variationId())->delete();
    DB::table('products')->where('id', $this->peca->productId)->delete();
    DB::table('business_locations')->where('id', $this->local)->delete();
});

it('UC-EST-66 · quem chega depois não leva a última peça que o outro acabou de vender', function () {
    $minha = ($this->vender)();
    DB::beginTransaction();
    expect((float) DB::table('purchase_lines')->where('id', $this->lote)->value('quantity_sold'))->toBe(0.0);

    DB::connection('outra')->table('purchase_lines')->where('id', $this->lote)->increment('quantity_sold', 1);
    // Controle: a leitura comum da minha transação ainda enxerga a peça, que é o que enganava a venda.
    expect((float) DB::table('purchase_lines')->where('id', $this->lote)->value('quantity_sold'))->toBe(0.0);

    try {
        ($this->casar)($minha);
        $recusa = null;
    } catch (PurchaseSellMismatch|QueryException $e) {
        $recusa = $e;
    }
    DB::rollBack();
    // O MariaDB da produção recusa a leitura velha antes da conta; o MySQL deixa a conta ver que não há peça.
    expect($recusa)->not->toBeNull();
    ($this->protegido)() ? expect(GravacaoSimultanea::mensagemDe($recusa))->toBe(GravacaoSimultanea::MENSAGEM) : expect($recusa)->toBeInstanceOf(PurchaseSellMismatch::class);
    expect((float) DB::table('purchase_lines')->where('id', $this->lote)->value('quantity_sold'))->toBe(1.0);
});

it('UC-EST-66 · na empresa que aceita vender sem saldo, a segunda venda passa sem lote e a primeira não se perde', function () {
    $minha = ($this->vender)();
    DB::beginTransaction();
    DB::table('purchase_lines')->where('id', $this->lote)->value('quantity_sold');
    DB::connection('outra')->table('purchase_lines')->where('id', $this->lote)->increment('quantity_sold', 1);

    if (($this->protegido)()) {
        expect(fn () => ($this->casar)($minha, ['allow_overselling' => 1]))->toThrow(QueryException::class);
        DB::rollBack();
        DB::beginTransaction(); // a pessoa grava de novo, e agora a leitura já vê o que o outro deixou
    }
    ($this->casar)($minha, ['allow_overselling' => 1]);
    DB::commit();
    expect((float) DB::table('purchase_lines')->where('id', $this->lote)->value('quantity_sold'))->toBe(1.0)
        ->and((int) DB::table('transaction_sell_lines_purchase_lines')->where('sell_line_id', $minha->id)->value('purchase_line_id'))->toBe(0);
    DB::table('transaction_sell_lines_purchase_lines')->where('sell_line_id', $minha->id)->delete();
});

it('UC-EST-66 · sem disputa, a peça sai do lote', function () {
    ($this->casar)(($this->vender)());
    expect((float) DB::table('purchase_lines')->where('id', $this->lote)->value('quantity_sold'))->toBe(1.0);
});

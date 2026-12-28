<?php

declare(strict_types=1);

use App\Domain\Fsm\Models\StockReservation;
use App\Domain\Fsm\SideEffects\ConsumirEstoque;
use App\Domain\Fsm\SideEffects\LiberarReserva;
use App\Domain\Fsm\SideEffects\ReservarEstoque;
use App\Observers\ReservaDaVendaObserver;
use App\Services\Estoque\CompromissosDoEstoque;
use App\Services\Sells\ReservaConsumidaDaVenda;
use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Repair\Entities\JobSheet;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Tests\Support\EstoqueFixture;
use Tests\Support\WithSeededTenant;

/**
 * Lote 3.1 do Repair — a OS e a venda com o MESMO id não mexem na reserva uma da outra.
 *
 * O processo `os_reparo_padrao` liga ReservarEstoque (aprovar orçamento), ConsumirEstoque (concluir)
 * e LiberarReserva (cancelar) com a OS como sujeito. As três procuravam a reserva só por
 * `stock_reservations.transaction_id = id do sujeito`. Com a OS N e a venda N na mesma empresa, a OS
 * consumia ou soltava a reserva da venda (regra mestre de estoque).
 *
 * Os sujeitos são instâncias em memória com o id forçado: as ações só leem `business_id` e a chave,
 * e assim não é preciso criar duas linhas com o mesmo id em tabelas diferentes. Os saldos esperados
 * são conta à mão sobre a fixture (estoque 10, reserva da venda 3, reserva da OS 2).
 *
 * Tenant 98 (WithSeededTenant), transação revertida no fim.
 */
uses(Tests\TestCase::class, WithSeededTenant::class);

const FSM_SUJ_ID = 987654321;

beforeEach(function () {
    if (($motivo = Fx::motivoDeSkip()) !== null || ! EstoqueFixture::schemaReady() || ! Schema::hasTable('stock_reservations')) {
        $this->markTestSkipped($motivo ?? 'Schema de estoque ou de reservas ausente.');
    }
    DB::beginTransaction();
    $this->biz = (int) $this->seededTenant()->id;
    $this->user = Fx::usuario($this->biz);
    Fx::sessao($this->biz, (int) $this->user->id);
    $this->local = EstoqueFixture::locationId($this->biz, 'FSJ');
    $this->peca = EstoqueFixture::singleProduct($this->biz);
    $this->variacao = (int) $this->peca->variations[0]['variation_id'];
    EstoqueFixture::setStock($this->peca, 0, $this->local, 10);

    $this->venda = (new Transaction)->forceFill(['id' => FSM_SUJ_ID, 'business_id' => $this->biz, 'type' => 'sell']);
    $this->os = (new JobSheet)->forceFill(['id' => FSM_SUJ_ID, 'business_id' => $this->biz]);

    // Reserva da venda, gravada como o núcleo grava hoje (sem tipo = venda).
    $this->reservaDaVenda = (int) DB::table('stock_reservations')->insertGetId([
        'business_id' => $this->biz, 'transaction_id' => FSM_SUJ_ID,
        'product_id' => $this->peca->productId, 'variation_id' => $this->variacao, 'location_id' => $this->local,
        'qty_reserved' => 3, 'status' => 'active', 'expires_at' => now()->addDays(30),
        'created_at' => now(), 'updated_at' => now(),
    ]);
});

afterEach(function () {
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function fsjStatus(int $id): string
{
    return (string) DB::table('stock_reservations')->where('id', $id)->value('status');
}

function fsjSaldo(object $t): float
{
    return EstoqueFixture::currentStock($t->peca, 0, $t->local);
}

function fsjReservarNaOs(object $t, float $qty): int
{
    app(ReservarEstoque::class)->execute($t->os, ['items' => [[
        'product_id' => $t->peca->productId, 'variation_id' => $t->variacao, 'location_id' => $t->local, 'qty' => $qty,
    ]]]);

    return (int) DB::table('stock_reservations')->where('business_id', $t->biz)
        ->where('transaction_id', FSM_SUJ_ID)->where('id', '!=', $t->reservaDaVenda)->value('id');
}

it('concluir a OS não consome a reserva da venda com o mesmo id', function () {
    app(ConsumirEstoque::class)->execute($this->os);

    expect(fsjStatus($this->reservaDaVenda))->toBe('active')
        ->and(fsjSaldo($this))->toBe(10.0);
});

it('cancelar a OS não solta a reserva da venda com o mesmo id', function () {
    app(LiberarReserva::class)->execute($this->os);

    expect(fsjStatus($this->reservaDaVenda))->toBe('active');
});

it('a reserva criada pela OS guarda o tipo e não se confunde com a da venda', function () {
    $daOs = fsjReservarNaOs($this, 2);

    expect($daOs)->toBeGreaterThan(0)
        ->and(DB::table('stock_reservations')->where('id', $daOs)->value('subject_type'))->toBe((new JobSheet)->getMorphClass())
        ->and(DB::table('stock_reservations')->where('id', $this->reservaDaVenda)->value('subject_type'))->toBeNull();

    // A venda consome só os 3 dela: 10 − 3 = 7. A reserva da OS segue ativa.
    app(ConsumirEstoque::class)->execute($this->venda);
    expect(fsjStatus($this->reservaDaVenda))->toBe('consumed')
        ->and(fsjStatus($daOs))->toBe('active')
        ->and(fsjSaldo($this))->toBe(7.0);

    // A OS consome só os 2 dela: 7 − 2 = 5.
    app(ConsumirEstoque::class)->execute($this->os);
    expect(fsjStatus($daOs))->toBe('consumed')
        ->and(fsjSaldo($this))->toBe(5.0);
});

it('reservar de novo na OS é idempotente mesmo com a venda já reservada no mesmo id', function () {
    $daOs = fsjReservarNaOs($this, 2);
    fsjReservarNaOs($this, 2);

    expect(DB::table('stock_reservations')->where('business_id', $this->biz)->where('transaction_id', FSM_SUJ_ID)->count())->toBe(2)
        ->and((float) DB::table('stock_reservations')->where('id', $daOs)->value('qty_reserved'))->toBe(2.0);
});

it('encerrar a venda não solta a reserva da OS com o mesmo id', function () {
    $daOs = fsjReservarNaOs($this, 2);

    (new ReservaDaVendaObserver)->deleted($this->venda);

    expect(fsjStatus($this->reservaDaVenda))->toBe('released')
        ->and(fsjStatus($daOs))->toBe('active');
});

it('cancelar a venda não devolve ao saldo o que a OS com o mesmo id consumiu', function () {
    $daOs = fsjReservarNaOs($this, 2);
    DB::table('stock_reservations')->where('id', $daOs)->update(['status' => 'consumed']);
    EstoqueFixture::setStock($this->peca, 0, $this->local, 8); // 10 − 2 já usados na OS

    $voltaram = app(ReservaConsumidaDaVenda::class)->devolver($this->biz, FSM_SUJ_ID);

    expect($voltaram)->toBe(0)
        ->and(fsjStatus($daOs))->toBe('consumed')
        ->and(fsjSaldo($this))->toBe(8.0);
});

it('controle: cancelar a venda devolve o que a própria reserva dela consumiu', function () {
    app(ConsumirEstoque::class)->execute($this->venda);
    expect(fsjSaldo($this))->toBe(7.0);

    expect(app(ReservaConsumidaDaVenda::class)->devolver($this->biz, FSM_SUJ_ID))->toBe(1)
        ->and(fsjSaldo($this))->toBe(10.0);
});

it('a reserva da OS não esconde do prometido o pedido de venda com o mesmo id', function () {
    $pedido = (int) DB::table('transactions')->insertGetId([
        'business_id' => $this->biz, 'location_id' => $this->local, 'type' => 'sales_order', 'status' => 'ordered',
        'transaction_date' => now(), 'total_before_tax' => 1, 'final_total' => 1,
        'created_by' => EstoqueFixture::userId($this->biz), 'essentials_duration' => 0,
    ]);
    DB::table('transaction_sell_lines')->insert([
        'transaction_id' => $pedido, 'product_id' => $this->peca->productId, 'variation_id' => $this->variacao,
        'quantity' => 4, 'so_quantity_invoiced' => 0, 'unit_price' => 1, 'unit_price_inc_tax' => 1, 'item_tax' => 0,
    ]);
    $os = (new JobSheet)->forceFill(['id' => $pedido, 'business_id' => $this->biz]);
    app(ReservarEstoque::class)->execute($os, ['items' => [[
        'product_id' => $this->peca->productId, 'variation_id' => $this->variacao, 'location_id' => $this->local, 'qty' => 2,
    ]]]);

    // Reserva da venda 3 + reserva da OS 2 + pedido aberto 4 = 9. Antes o pedido sumia da conta (5).
    $prometido = app(CompromissosDoEstoque::class)->prometido($this->biz, [$this->local])->get()
        ->firstWhere('variation_id', $this->variacao);
    expect((float) $prometido->qtd)->toBe(9.0);
});

it('controle: a venda segue consumindo e soltando a própria reserva', function () {
    app(LiberarReserva::class)->execute($this->venda);
    expect(fsjStatus($this->reservaDaVenda))->toBe('released')
        ->and(fsjSaldo($this))->toBe(10.0);
});

it('reserva de outra empresa com o mesmo id não é tocada', function () {
    $outra = EstoqueFixture::secondBusinessId();
    if ($outra === null || $outra === $this->biz) {
        $this->markTestSkipped('Sem segundo tenant semeado.');
    }
    $alheia = (int) DB::table('stock_reservations')->insertGetId([
        'business_id' => $outra, 'transaction_id' => FSM_SUJ_ID,
        'product_id' => $this->peca->productId, 'variation_id' => $this->variacao, 'location_id' => $this->local,
        'qty_reserved' => 1, 'status' => 'active', 'expires_at' => now()->addDays(30),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    app(ConsumirEstoque::class)->execute($this->venda);

    expect(fsjStatus($alheia))->toBe('active');
});

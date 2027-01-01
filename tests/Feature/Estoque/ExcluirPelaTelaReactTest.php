<?php

declare(strict_types=1);

// Cobre UC-PURIDX-12 (Purchase/Index.casos.md), UC-PURSHW-16 (Purchase/Show.casos.md), UC-CMP-19 (Compras/Index.casos.md),
// UC-AJIDX-06 (StockAdjustment/Index.casos.md) e UC-TRIDX-06 (StockTransfer/Index.casos.md).

use App\Http\Middleware\HandleInertiaRequests;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\SuprimentosFixture as S;

/**
 * As telas React excluem com `router.delete`, e o servidor respondia o JSON da tela antiga: o documento sumia, o estoque
 * voltava, e a pessoa via a janela de erro do sistema com a linha ainda na lista. Cada caso roda pelos dois pedidos, com
 * os mesmos números: muda a resposta, nunca o estoque. Empresa fictícia 98 (ADR 0358).
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    S::entrar($this, ['purchase.view', 'purchase.create', 'purchase.delete']);
    $this->local = S::local();
    $this->fornecedor = S::fornecedor();
});

/** O pedido como cada tela manda. O Inertia também manda X-Requested-With. */
function excPedir(object $t, string $uri, bool $react, string $de): TestResponse
{
    $cabecalhos = ['X-Requested-With' => 'XMLHttpRequest'];
    if ($react) {
        $cabecalhos += ['X-Inertia' => 'true', 'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request())];
    }

    return $t->flushHeaders()->from(url($de))->delete($uri, [], $cabecalhos);
}

/** React volta à tela com o aviso; a tela antiga lê o JSON. */
function excConferir(TestResponse $r, bool $react, bool $deuCerto, string $volta): void
{
    if (! $react) {
        $r->assertOk();
        expect((bool) $r->json('success'))->toBe($deuCerto)->and((string) $r->json('msg'))->not->toBe('');

        return;
    }
    $r->assertStatus(303)->assertRedirect(url($volta));
    expect((bool) session('status.success'))->toBe($deuCerto)->and((string) session('status.msg'))->not->toBe('');
}

function excComprar(object $t, EstoqueProduto $p, float $qtd): int
{
    return (int) S::comprar($t, $t->local, $t->fornecedor, [S::item($p, (string) $qtd)], (string) ($qtd * 10))->id;
}

it('UC-PURIDX-12 · UC-PURSHW-16 · UC-CMP-19 · excluir a compra volta para a tela com o aviso e tira do estoque uma vez', function (bool $react, string $de, string $volta) {
    $p = EstoqueFixture::singleProduct(S::BIZ);
    excComprar($this, $p, 20);
    $compra = excComprar($this, $p, 10);
    expect(S::saldo($p, $this->local))->toBe(30.0);
    $de = str_replace('{id}', (string) $compra, $de);

    excConferir(excPedir($this, "/purchases/{$compra}", $react, $de), $react, true, $volta);
    expect(Transaction::find($compra))->toBeNull()
        ->and(DB::table('purchase_lines')->where('transaction_id', $compra)->count())->toBe(0)
        ->and(S::saldo($p, $this->local))->toBe(20.0);

    // A segunda exclusão da mesma compra não acha nada e não tira de novo.
    excPedir($this, "/purchases/{$compra}", $react, $de)->assertNotFound();
    expect(S::saldo($p, $this->local))->toBe(20.0);
})->with([
    'tela antiga' => [false, '/purchases', ''],
    'lista com filtro' => [true, '/purchases?status=received', '/purchases?status=received'],
    'detalhe da própria compra' => [true, '/purchases/{id}', '/purchases'],
    'painel de compras' => [true, '/compras?busca=abc', '/compras?busca=abc'],
]);

it('UC-PURIDX-12 · UC-PURSHW-16 · a compra que não pode ser excluída fica, com o motivo e na mesma tela', function (bool $react) {
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'compra_paga_nao_exclui', true);
    $p = EstoqueFixture::singleProduct(S::BIZ);
    $compra = excComprar($this, $p, 10);
    DB::table('transaction_payments')->insert(['business_id' => S::BIZ, 'transaction_id' => $compra, 'amount' => 30, 'method' => 'cash',
        'paid_on' => now(), 'created_by' => auth()->id(), 'created_at' => now(), 'updated_at' => now()]);

    excConferir(excPedir($this, "/purchases/{$compra}", $react, "/purchases/{$compra}"), $react, false, "/purchases/{$compra}");
    expect(Transaction::find($compra))->not->toBeNull()->and(S::saldo($p, $this->local))->toBe(10.0);
})->with(['tela antiga' => false, 'tela React' => true]);

it('UC-AJIDX-06 · excluir o ajuste volta para a lista com o aviso e devolve ao estoque uma vez', function (bool $react) {
    $p = S::produtoComSaldo($this->local, 10);
    $lote = (int) DB::table('purchase_lines')->where('product_id', $p->productId)->value('id');
    $this->post('/stock-adjustments', S::ajuste($this->local, $p, '3'));
    $ajuste = (int) DB::table('transactions')->where('business_id', S::BIZ)->where('location_id', $this->local)->where('type', 'stock_adjustment')->value('id');
    $retrato = fn (): array => [S::saldo($p, $this->local), (float) DB::table('purchase_lines')->where('id', $lote)->value('quantity_adjusted')];
    expect($ajuste)->toBeGreaterThan(0)->and($retrato())->toBe([7.0, 3.0]);

    $de = '/stock-adjustments?location_id='.$this->local;
    excConferir(excPedir($this, "/stock-adjustments/{$ajuste}", $react, $de), $react, true, $de);
    expect(Transaction::find($ajuste))->toBeNull()->and($retrato())->toBe([10.0, 0.0]);

    excPedir($this, "/stock-adjustments/{$ajuste}", $react, $de)->assertNotFound();
    expect($retrato())->toBe([10.0, 0.0]);
})->with(['tela antiga' => false, 'tela React' => true]);

it('UC-TRIDX-06 · excluir a transferência volta para a lista com o aviso e devolve nas duas lojas uma vez', function (bool $react) {
    $destino = S::local();
    $p = S::produtoComSaldo($this->local, 10);
    $lote = (int) DB::table('purchase_lines')->where('product_id', $p->productId)->value('id');
    $this->post('/stock-transfers', S::transferencia($this->local, $destino, $p, '4'));
    $saida = (int) DB::table('transactions')->where('business_id', S::BIZ)->where('location_id', $this->local)->where('type', 'sell_transfer')->value('id');
    $entrada = (int) DB::table('transactions')->where('transfer_parent_id', $saida)->value('id');
    $retrato = fn (): array => [S::saldo($p, $this->local), S::saldo($p, $destino), (float) DB::table('purchase_lines')->where('id', $lote)->value('quantity_sold')];
    expect($saida)->toBeGreaterThan(0)->and($retrato())->toBe([6.0, 4.0, 4.0]);
    $de = '/stock-transfers?status=final';

    // O destino já usou uma peça: a recusa diz o motivo e nada muda.
    DB::table('purchase_lines')->where('transaction_id', $entrada)->update(['quantity_sold' => 1]);
    excConferir(excPedir($this, "/stock-transfers/{$saida}", $react, $de), $react, false, $de);
    expect(Transaction::find($saida))->not->toBeNull()->and($retrato())->toBe([6.0, 4.0, 4.0]);
    DB::table('purchase_lines')->where('transaction_id', $entrada)->update(['quantity_sold' => 0]);

    excConferir(excPedir($this, "/stock-transfers/{$saida}", $react, $de), $react, true, $de);
    expect(Transaction::whereIn('id', [$saida, $entrada])->count())->toBe(0)->and($retrato())->toBe([10.0, 0.0, 0.0]);

    excPedir($this, "/stock-transfers/{$saida}", $react, $de)->assertNotFound();
    expect($retrato())->toBe([10.0, 0.0, 0.0]);
})->with(['tela antiga' => false, 'tela React' => true]);

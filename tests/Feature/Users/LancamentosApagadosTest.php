<?php

declare(strict_types=1);

// @covers-us US-SEGU-001

use App\Services\Acesso\LancamentosApagados;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/** UC-SEGU-37 — venda, compra e despesa apagadas por engano voltam sem mexer em estoque, caixa nem nota. */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->where('id', $this->biz)->update(['common_settings' => null]);
    DB::table('acesso_apagados')->where('business_id', $this->biz)->delete(); // sobra de teste que não desfaz o que gravou
    $this->loja = EstoqueFixture::locationId($this->biz, '-APAG');
    $this->admin = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete', 'direct_sell.delete', 'purchase.delete', 'expense.delete'], $empresa);
    $this->admin->assignRole(Role::firstOrCreate(['name' => 'Admin#'.$this->biz, 'guard_name' => 'web'], ['business_id' => $this->biz]));
    CaixaDaLoja::entrar($this, $this->admin->fresh());
    $this->ajax = ['X-Requested-With' => 'XMLHttpRequest'];
    $this->apagado = fn (string $tipo) => collect(app(LancamentosApagados::class)->daEmpresa($this->biz))->firstWhere('tipo', $tipo);
    // Venda com pagamento não se exclui: o pagamento sai antes, como na tela.
    $this->excluir = function (int $venda): void {
        foreach (DB::table('transaction_payments')->where('transaction_id', $venda)->pluck('id') as $p) {
            $this->delete("/payments/{$p}", [], $this->ajax)->assertJson(['success' => true]);
        }
        $this->delete("/pos/{$venda}", [], $this->ajax)->assertOk()->assertJson(['success' => true]);
    };
    $this->voltar = fn (array $a) => $this->postJson('/seguranca/excluidos', ['tipo' => $a['tipo'], 'id' => $a['id']]);
});

it('UC-SEGU-37 a venda apagada volta como rascunho, com os itens, sem baixar estoque nem refazer o recebimento', function () {
    $cliente = CaixaDaLoja::cliente($this->biz);
    $p = CaixaDaLoja::peca($this->biz, ['M'], 50.0, [$this->loja => 10.0]);
    $venda = CaixaDaLoja::vender($this, $this->loja, $cliente, [CaixaDaLoja::linha($p, 0, 2, 50.0)], 100.0, ['cash' => 100.0]);
    $numero = DB::table('transactions')->where('id', $venda)->value('invoice_no');
    $variacao = (int) DB::table('transaction_sell_lines')->where('transaction_id', $venda)->value('variation_id');
    $saldo = fn () => (float) DB::table('variation_location_details')->where('location_id', $this->loja)->where('variation_id', $variacao)->value('qty_available');
    expect($saldo())->toBe(8.0);
    ($this->excluir)($venda);
    expect($saldo())->toBe(10.0);

    $a = ($this->apagado)('venda');
    expect($a['nome'])->toContain((string) $numero, '100,00');
    ($this->voltar)($a)->assertOk()->assertJsonPath('success', true);

    $nova = Transaction::where('business_id', $this->biz)->where('id', '>', $venda)->where('type', 'sell')->latest('id')->firstOrFail();
    expect([$nova->status, (int) $nova->contact_id, (float) $nova->final_total])->toBe(['draft', $cliente, 100.0])
        ->and($nova->staff_note)->toContain('Recuperado: era '.$numero)
        ->and($nova->sell_lines()->count())->toBe(1)->and((float) $nova->sell_lines()->first()->quantity)->toBe(2.0)
        ->and(DB::table('transaction_payments')->where('transaction_id', $nova->id)->count())->toBe(0)
        ->and($saldo())->toBe(10.0);

    // Uma vez só, e a lista não oferece de novo.
    ($this->voltar)($a)->assertStatus(422);
    expect(($this->apagado)('venda'))->toBeNull();
});

it('UC-SEGU-37 a despesa volta a pagar e a compra volta pendente, sem entrar no estoque', function () {
    $p = CaixaDaLoja::peca($this->biz, ['M'], 50.0, [$this->loja => 10.0]);
    $variacao = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $this->biz)->orderByDesc('v.id')->first(['v.id', 'v.product_id']);
    $novo = fn (array $x) => DB::table('transactions')->insertGetId($x + ['business_id' => $this->biz, 'location_id' => $this->loja, 'transaction_date' => now(), 'final_total' => 80, 'total_before_tax' => 80, 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()]);
    $compra = $novo(['type' => 'purchase', 'status' => 'pending', 'payment_status' => 'due', 'ref_no' => 'CP-APAG', 'contact_id' => CaixaDaLoja::cliente($this->biz)]);
    DB::table('purchase_lines')->insert(['transaction_id' => $compra, 'product_id' => $variacao->product_id, 'variation_id' => $variacao->id, 'quantity' => 4, 'pp_without_discount' => 20, 'purchase_price' => 20, 'purchase_price_inc_tax' => 20, 'item_tax' => 0]);
    $despesa = $novo(['type' => 'expense', 'status' => 'final', 'payment_status' => 'partial', 'ref_no' => 'DP-APAG']);
    DB::table('transaction_payments')->insert(['transaction_id' => $despesa, 'business_id' => $this->biz, 'amount' => 30, 'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->admin->id]);
    $this->delete("/purchases/{$compra}", [], $this->ajax)->assertJson(['success' => true]);
    $this->delete("/expenses/{$despesa}", [], $this->ajax)->assertJson(['success' => true]);

    ($this->voltar)(($this->apagado)('compra'))->assertOk();
    ($this->voltar)(($this->apagado)('despesa_lancada'))->assertOk();
    $c = DB::table('transactions')->where('business_id', $this->biz)->where('type', 'purchase')->where('ref_no', 'CP-APAG')->sole();
    $d = DB::table('transactions')->where('business_id', $this->biz)->where('type', 'expense')->where('ref_no', 'DP-APAG')->sole();
    expect([$c->status, $c->payment_status, $d->status, $d->payment_status])->toBe(['pending', 'due', 'final', 'due'])
        ->and($d->additional_notes)->toContain('Tinha pagamento de 30,00, que não voltou')->and(DB::table('transaction_payments')->where('transaction_id', $d->id)->exists())->toBeFalse()
        ->and((float) DB::table('purchase_lines')->where('transaction_id', $c->id)->value('quantity'))->toBe(4.0)
        ->and((float) DB::table('variation_location_details')->where('location_id', $this->loja)->where('variation_id', $variacao->id)->value('qty_available'))->toBe(10.0);
});

it('UC-SEGU-37 [T0] outra empresa não alcança, cadastro excluído impede com o motivo, e 90 dias depois some', function () {
    $cliente = CaixaDaLoja::cliente($this->biz);
    $venda = CaixaDaLoja::vender($this, $this->loja, $cliente, [CaixaDaLoja::linha(CaixaDaLoja::peca($this->biz, ['M'], 50.0, [$this->loja => 10.0]), 0, 1, 50.0)], 50.0, ['cash' => 50.0]);
    ($this->excluir)($venda);
    $a = ($this->apagado)('venda');
    expect(app(LancamentosApagados::class)->daEmpresa($this->vizinha))->not->toContain($a)
        ->and(fn () => app(LancamentosApagados::class)->trazerDeVolta($this->vizinha, $a['id'], 1))->toThrow(Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);

    DB::table('contacts')->where('id', $cliente)->update(['deleted_at' => now()]);
    ($this->voltar)($a)->assertStatus(422)->assertJsonPath('msg', 'O cadastro da pessoa também foi excluído. Traga o cadastro de volta antes.');

    DB::table('acesso_apagados')->where('id', $a['id'])->update(['created_at' => now()->subDays(91)]);
    $this->artisan('acesso:limpar-historico')->assertSuccessful();
    expect(DB::table('acesso_apagados')->where('id', $a['id'])->exists())->toBeFalse();
});

it('UC-SEGU-37 compra e despesa de volta têm conta a pagar no Financeiro, e o mês fechado recusa dizendo o motivo', function () {
    $novo = function (string $tipo, string $ref): array {
        $id = DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'location_id' => $this->loja, 'type' => $tipo, 'status' => $tipo === 'purchase' ? 'received' : 'final', 'payment_status' => 'due', 'ref_no' => $ref,
            'contact_id' => CaixaDaLoja::cliente($this->biz), 'transaction_date' => now()->startOfMonth()->subMonth()->addDays(3), 'final_total' => 80, 'total_before_tax' => 80, 'created_by' => $this->admin->id, 'created_at' => now(), 'updated_at' => now()]);
        LancamentosApagados::guardar(Transaction::findOrFail($id));
        DB::table('transactions')->where('id', $id)->delete();

        return ($this->apagado)($tipo === 'purchase' ? 'compra' : 'despesa_lancada');
    };
    $titulo = fn (string $origem, string $ref) => DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem', $origem)->where('origem_id', DB::table('transactions')->where('business_id', $this->biz)->where('ref_no', $ref)->value('id'))->first();

    ($this->voltar)($novo('purchase', 'CP-FIN'))->assertOk();
    ($this->voltar)($novo('expense', 'DP-FIN'))->assertOk();
    foreach ([['compra', 'CP-FIN'], ['despesa', 'DP-FIN']] as [$origem, $ref]) {
        expect([(float) $titulo($origem, $ref)->valor_aberto, $titulo($origem, $ref)->status, $titulo($origem, $ref)->tipo])->toBe([80.0, 'aberto', 'pagar']);
    }

    $a = $novo('expense', 'DP-FECHADO');
    $mes = now()->startOfMonth()->subMonth()->format('Y-m');
    app(Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::class)->definir($this->biz, 'fechar_mes', true);
    app(Modules\Financeiro\Services\Recursos\MesFechado::class)->fechar($this->biz, $mes, (int) $this->admin->id);
    expect(($this->voltar)($a)->assertStatus(422)->json('msg'))->toContain('está fechado');
    expect(DB::table('transactions')->where('ref_no', 'DP-FECHADO')->exists())->toBeFalse()
        ->and(DB::table('acesso_apagados')->where('id', $a['id'])->value('voltou_como'))->toBeNull();
});

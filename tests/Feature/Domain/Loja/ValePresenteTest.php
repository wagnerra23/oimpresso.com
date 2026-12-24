<?php

declare(strict_types=1);
// Cobre UC-VLOJ-220 a UC-VLOJ-225 (vale-presente: vender, consultar, usar em parte, não usar duas vezes, estornar).

use App\Services\Loja\RegrasDaLoja;
use App\Services\Loja\ValePresente;
use App\Services\Sells\CancelamentoDaVenda;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

/**
 * Vale de 100,00. Compra de 80,00 usa 80 e sobram 20; compra de 50,00 usa os 20 e paga 30 em dinheiro.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    $this->vizinha = $this->seededSupportClientTenant();
    $this->loja = EstoqueFixture::locationId($this->biz, '-VLOJ-A');
    $this->vendedora = $this->usuarioComPermissoes(CaixaDaLoja::VENDEDORA, $empresa);
    $this->gerente = $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete', 'delete_sell_payment'], $empresa);
    $this->cliente = CaixaDaLoja::cliente($this->biz);
    $this->peca = CaixaDaLoja::peca($this->biz, ['P'], 80.0, [$this->loja => 20.0]);
    $this->regras = app(RegrasDaLoja::class);
    $this->regras->definir($this->biz, 'vale_presente', true);
    CaixaDaLoja::entrar($this, $this->vendedora);
    $this->vale = fn (array $mais = []) => $this->postJson('/loja/vales-presente', $mais + ['valor' => 100, 'metodo' => 'cash', 'location_id' => $this->loja])->assertOk()->json();
    $this->comprar = fn (float $preco, array $vales, float $dinheiro = 0, array $mais = []) => CaixaDaLoja::vender($this, $this->loja, $this->cliente,
        [CaixaDaLoja::linha($this->peca, 0, 1, $preco)], $preco, $dinheiro > 0 ? ['cash' => $dinheiro] : [], $mais + ['vales_presente' => $vales]);
    $this->saldo = fn (int $id) => (float) DB::table('vales_presente')->where('id', $id)->value('saldo');
    // Segundo caminho do saldo: a soma do extrato.
    $this->extrato = fn (int $id) => round((float) DB::table('vale_presente_movimentos')->where('vale_id', $id)->sum('valor'), 2);
});

it('UC-VLOJ-220 · vender o vale recebe o dinheiro, cria a obrigação e não entra em venda, faturamento nem extrato da cliente', function () {
    $vendas = DB::table('transactions')->where('business_id', $this->biz)->count();
    $v = ($this->vale)(['para' => 'Ana', 'validade' => now()->addMonths(6)->toDateString(), 'contact_id' => $this->cliente]);
    expect($v['codigo'])->toMatch('/^VP(-[2-9A-HJKMNP-TV-Z]{4}){3}$/')
        ->and(DB::table('transactions')->where('business_id', $this->biz)->count())->toBe($vendas)
        ->and((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'))->toBe(0.0);
    $p = DB::table('transaction_payments')->where('id', DB::table('vales_presente')->where('id', $v['id'])->value('transaction_payment_id'))->first();
    expect([(float) $p->amount, $p->method, $p->payment_type, $p->transaction_id, $p->payment_for])->toBe([100.0, 'cash', 'credit', null, null])
        ->and(($this->saldo)($v['id']))->toBe(100.0)->and(($this->extrato)($v['id']))->toBe(100.0);

    // 500 vales, nenhum repetido: o código é sorteado, não contado.
    expect(count(array_unique(array_map(fn () => ValePresente::novoCodigo(), range(1, 500)))))->toBe(500);
    // A lista mostra só o final; o papel mostra o código e escapa o nome.
    $this->get('/loja/vales-presente')->assertOk()->assertInertia(fn ($p) => $p->component('Loja/ValePresente/Index')->where('vales.0.final', substr($v['codigo'], -4))
        ->where('totais.valendo', 100)->where('recebidoHoje.0.valor', 100)->etc())->assertDontSee($v['codigo']);
    DB::table('vales_presente')->where('id', $v['id'])->update(['para' => '<b>Ana</b>']);
    $this->get("/loja/vales-presente/{$v['id']}/papel")->assertOk()->assertSee($v['codigo'])->assertSee('R$ 100,00')->assertDontSee('<b>Ana</b>', false);
    foreach (['valor' => 0, 'metodo' => 'advance', 'location_id' => 0, 'validade' => now()->toDateString()] as $campo => $ruim) {
        $this->postJson('/loja/vales-presente', [$campo => $ruim] + ['valor' => 100, 'metodo' => 'cash', 'location_id' => $this->loja])->assertJsonValidationErrors([$campo]);
    }
});

it('UC-VLOJ-221 · usa em parte: 80,00 de 100,00 pagam a compra, e os 20,00 que sobram entram na próxima com dinheiro', function () {
    $v = ($this->vale)();
    // Digitado em minúsculas e sem traço também acha.
    $this->postJson('/loja/vales-presente/saldo', ['codigo' => strtolower(str_replace('-', '', $v['codigo']))])->assertOk()->assertJsonPath('saldo', 100.0);

    $a = ($this->comprar)(80, [['codigo' => $v['codigo'], 'valor' => 80]]);
    expect($a)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->saldo)($v['id']))->toBe(20.0);
    $t = DB::table('transactions')->find($a);
    $pag = DB::table('transaction_payments')->where('transaction_id', $a)->get();
    expect([(float) $t->final_total, $t->payment_status, $pag->count(), $pag[0]->method, (float) $pag[0]->amount])->toBe([80.0, 'paid', 1, 'advance', 80.0])
        // O saldo de Adiantamento da cliente não é tocado: o vale tem saldo próprio.
        ->and((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'))->toBe(0.0);

    $b = ($this->comprar)(50, [['codigo' => $v['codigo'], 'valor' => 20]], 30);
    expect($b)->toBeGreaterThan(0, CaixaDaLoja::recusa())->and(($this->saldo)($v['id']))->toBe(0.0)->and(($this->extrato)($v['id']))->toBe(0.0)
        ->and((float) DB::table('transaction_payments')->where('transaction_id', $b)->sum('amount'))->toBe(50.0)
        ->and(DB::table('transactions')->where('id', $b)->value('payment_status'))->toBe('paid');
    // Dinheiro novo na loja: 100 do vale + 30 = 130, o mesmo que as duas compras (80 + 50).
    expect((float) DB::table('transaction_payments')->whereIn('id', [...DB::table('transaction_payments')->whereIn('transaction_id', [$a, $b])->where('method', 'cash')->pluck('id'),
        DB::table('vales_presente')->where('id', $v['id'])->value('transaction_payment_id')])->sum('amount'))->toBe(130.0);
    $this->getJson("/loja/vales-presente/{$v['id']}/extrato")->assertOk()->assertJsonCount(3, 'movimentos')->assertJsonPath('movimentos.1.valor', -80);
});

it('UC-VLOJ-222 · recusa e não grava: sem saldo, vencido, cancelado, repetido, acima do total e em orçamento', function () {
    $v = ($this->vale)();
    $tentar = fn (float $preco, array $vales, array $mais = []) => ($this->comprar)($preco, $vales, 0, $mais);
    $um = fn (float $valor) => [['codigo' => $v['codigo'], 'valor' => $valor]];
    expect($tentar(150, $um(150)))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('tem só R$ 100,00');
    expect($tentar(80, $um(100)))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('passa do total');
    expect($tentar(80, [...$um(40), ...$um(40)]))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('duas vezes');
    expect($tentar(80, [['codigo' => 'VP-2222-3333-4444', 'valor' => 80]]))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('não encontrado');
    expect($tentar(80, $um(80), ['status' => 'quotation']))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('finalizada');
    DB::table('vales_presente')->where('id', $v['id'])->update(['validade' => now()->subDay()->toDateString()]);
    expect($tentar(80, $um(80)))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('venceu');
    expect(($this->saldo)($v['id']))->toBe(100.0)->and(EstoqueFixture::currentStock($this->peca, 0, $this->loja))->toBe(20.0)
        ->and(DB::table('transaction_payments')->where('transaction_no', 'VP-'.$v['id'])->count())->toBe(0);
    // Vale no último dia ainda vale.
    DB::table('vales_presente')->where('id', $v['id'])->update(['validade' => now()->toDateString()]);
    expect($tentar(80, $um(80)))->toBeGreaterThan(0, CaixaDaLoja::recusa());
});

it('UC-VLOJ-223 · tirar o pagamento para cancelar a venda devolve o saldo ao vale, uma vez só', function () {
    $v = ($this->vale)();
    $venda = ($this->comprar)(80, [['codigo' => $v['codigo'], 'valor' => 80]]);
    $pag = App\TransactionPayment::where('transaction_id', $venda)->firstOrFail();
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/payments/{$pag->id}")->assertOk();
    expect(($this->saldo)($v['id']))->toBe(100.0)->and(($this->extrato)($v['id']))->toBe(100.0)
        ->and((float) DB::table('contacts')->where('id', $this->cliente)->value('balance'))->toBe(0.0);
    app(ValePresente::class)->pagamentoRemovido($pag); // o evento repetido não credita de novo
    expect(($this->saldo)($v['id']))->toBe(100.0);
    app(CancelamentoDaVenda::class)->aplicar($this->biz, $venda, 'teste');
    expect(DB::table('transactions')->where('id', $venda)->value('status'))->toBe('cancelled')->and(($this->saldo)($v['id']))->toBe(100.0);
});

it('UC-VLOJ-224 · cancelar o vale devolve só o que sobrou, pede permissão e não deixa usar depois', function () {
    $v = ($this->vale)();
    ($this->comprar)(80, [['codigo' => $v['codigo'], 'valor' => 80]]);
    $this->postJson("/loja/vales-presente/{$v['id']}/cancelar", ['metodo' => 'cash'])->assertForbidden();
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->flushHeaders();
    $this->postJson("/loja/vales-presente/{$v['id']}/cancelar", ['metodo' => 'cash'])->assertOk()->assertJsonPath('devolver', 20.0);
    $this->postJson("/loja/vales-presente/{$v['id']}/cancelar", ['metodo' => 'cash'])->assertUnprocessable();
    expect(($this->saldo)($v['id']))->toBe(0.0)->and(($this->extrato)($v['id']))->toBe(0.0);
    // O dinheiro do vale: entraram 100, saíram 20.
    expect((float) DB::table('transaction_payments')->where('transaction_no', 'VPV-'.$v['id'])->sum(DB::raw('IF(is_return = 1, -amount, amount)')))->toBe(80.0);
    $this->postJson('/loja/vales-presente/saldo', ['codigo' => $v['codigo']])->assertUnprocessable()->assertJsonPath('message', 'Este vale-presente foi cancelado.');
    $this->get("/loja/vales-presente/{$v['id']}/papel")->assertNotFound();
});

it('UC-VLOJ-225 · empresa vizinha e chave desligada: o código não existe e a venda com vale é recusada', function () {
    $v = ($this->vale)();
    $this->regras->definir((int) $this->vizinha->id, 'vale_presente', true);
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...CaixaDaLoja::VENDEDORA, 'sell.delete'], $this->vizinha));
    $this->postJson('/loja/vales-presente/saldo', ['codigo' => $v['codigo']])->assertUnprocessable();
    $this->getJson("/loja/vales-presente/{$v['id']}/extrato")->assertNotFound();
    $this->postJson("/loja/vales-presente/{$v['id']}/cancelar", ['metodo' => 'cash'])->assertNotFound();
    $this->flushHeaders();
    $this->get('/loja/vales-presente')->assertInertia(fn ($p) => $p->where('vales', [])->where('totais.valendo', 0)->etc());

    CaixaDaLoja::entrar($this, $this->vendedora);
    // Cliente que só compra à vista (limite zero): o vale conta como pago.
    DB::table('contacts')->where('id', $this->cliente)->update(['credit_limit' => 0]);
    expect(($this->comprar)(80, [['codigo' => $v['codigo'], 'valor' => 60]], 20))->toBeGreaterThan(0, CaixaDaLoja::recusa())
        ->and(($this->comprar)(80, [['codigo' => $v['codigo'], 'valor' => 40]], 20))->toBe(0);
    $this->regras->definir($this->biz, 'vale_presente', false);
    expect(($this->comprar)(80, [['codigo' => $v['codigo'], 'valor' => 40]], 40))->toBe(0)->and(CaixaDaLoja::recusa())->toContain('não está ligado');
    $this->flushHeaders();
    $this->get('/loja/vales-presente')->assertNotFound();
    expect(($this->saldo)($v['id']))->toBe(40.0);
});

it('UC-VLOJ-243 · pagamento desfeito depois de cancelar o vale: o saldo volta e a loja consegue devolver o resto', function () {
    $v = ($this->vale)();
    $venda = ($this->comprar)(80, [['codigo' => $v['codigo'], 'valor' => 80]]);
    CaixaDaLoja::entrar($this, $this->gerente);
    $this->flushHeaders();
    $this->postJson("/loja/vales-presente/{$v['id']}/cancelar", ['metodo' => 'cash'])->assertOk()->assertJsonPath('devolver', 20.0);
    $pag = App\TransactionPayment::where('transaction_id', $venda)->firstOrFail();
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/payments/{$pag->id}")->assertOk();
    $this->flushHeaders();
    expect(($this->saldo)($v['id']))->toBe(80.0)->and(($this->extrato)($v['id']))->toBe(80.0);
    $this->postJson("/loja/vales-presente/{$v['id']}/cancelar", ['metodo' => 'cash'])->assertOk()->assertJsonPath('devolver', 80.0);
    // Entraram 100, saíram 20 + 80.
    expect(($this->saldo)($v['id']))->toBe(0.0)
        ->and((float) DB::table('transaction_payments')->where('transaction_no', 'VPV-'.$v['id'])->sum(DB::raw('IF(is_return = 1, -amount, amount)')))->toBe(0.0);
});

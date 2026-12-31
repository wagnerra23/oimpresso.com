<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';

use App\CashRegister;
use App\TransactionPayment;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\RegrasDreDaEmpresa;
use Modules\Financeiro\Services\TituloAutoService;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-115 — a venda (ou compra) paga conta no vendido e no recebido, com a regra D2 desligada ou ligada, e uma vez só
 * mesmo depois de lançar o fechamento do caixa. Empresa 98, fictícia; a vizinha é a 99.
 *
 * @covers-us US-FIN-115
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    rfLigar($this, 'resultado_recebido');
});
afterEach(fn () => $this->travelBack());

/** @return array{0: float, 1: float} vendido e recebido do mês, em reais */
function vprMes(object $t, string $mes = '2031-04'): array
{
    $r = collect(rfPrevia($t, 'resultado-recebido', ['mes' => $mes])->assertOk()->json('resumo'))->pluck(1, 0);
    $n = fn (string $v) => (float) strtr($v, ['R$ ' => '', '.' => '', ',' => '.']);

    return [$n($r['Resultado pelo vendido']), $n($r['Resultado pelo recebido'])];
}

/** @return array{0: float, 1: float} o que o mês mudou desde `$antes` */
function vprMudou(object $t, array $antes, string $mes = '2031-04'): array
{
    [$v, $r] = vprMes($t, $mes);

    return [round($v - $antes[0], 2), round($r - $antes[1], 2)];
}

/** Paga na hora, como o balcão grava: a venda já nasce paga, e a conta não chega a existir com a D2 desligada. */
function vprNaHora(object $t, string $tipo, float $valor, array $extra = []): App\Transaction
{
    $tx = $t->transacao($tipo, $valor, $extra + ['payment_status' => 'paid']);
    TransactionPayment::create(['transaction_id' => $tx->id, 'business_id' => $tx->business_id, 'amount' => $valor, 'method' => 'cash', 'paid_on' => now(), 'created_by' => $t->eu->id]);

    return $tx;
}

dataset('d2', ['D2 desligada, como nasce' => [false], 'D2 ligada' => [true]]);

it('US-FIN-115 · UC-FROT-21 · venda a prazo paga em Vendas segue no vendido e entra no recebido', function (bool $d2) {
    RegrasDreDaEmpresa::definir($this->biz, 'd2', $d2);
    $antes = vprMes($this);
    $venda = $this->transacao('sell', 100);
    expect(vprMudou($this, $antes))->toBe([100.0, 0.0]);

    $this->pagarNaOrigem($venda, '40,00');
    expect(vprMudou($this, $antes))->toBe([100.0, 40.0]);
    $this->pagarNaOrigem($venda, '60,00');
    expect($this->situacao($venda))->toBe('paid')->and($this->tituloDe($venda)->status)->toBe($d2 ? 'quitado' : 'cancelado')
        ->and(vprMudou($this, $antes))->toBe([100.0, 100.0]);
})->with('d2');

it('US-FIN-115 · UC-FROT-21 · paga pela ficha, na hora, no Financeiro, e compra: as duas colunas batem', function (bool $d2) {
    RegrasDreDaEmpresa::definir($this->biz, 'd2', $d2);
    $antes = vprMes($this);
    $this->transacao('sell', 100);
    $this->pagarPelaFicha('sell', '100,00');
    expect(vprMudou($this, $antes))->toBe([100.0, 100.0]);
    vprNaHora($this, 'sell', 30.5);
    expect(vprMudou($this, $antes))->toBe([130.5, 130.5]);
    $this->baixarTitulo((int) $this->tituloDe($this->transacao('sell', 7))->id);
    expect(vprMudou($this, $antes))->toBe([137.5, 137.5]);
    $this->pagarNaOrigem($this->transacao('purchase', 80), '80,00');
    vprNaHora($this, 'purchase', 20);
    expect(vprMudou($this, $antes))->toBe([37.5, 37.5]);
})->with('d2');

it('US-FIN-115 · UC-FROT-21 · cada coluna no seu mês: a venda no da venda, o dinheiro no do pagamento', function () {
    $antes = [vprMes($this, '2031-03'), vprMes($this)];
    $venda = $this->transacao('sell', 100, ['transaction_date' => '2031-03-31 23:30:00']);
    $this->pagarNaOrigem($venda, '100,00');
    expect(vprMudou($this, $antes[0], '2031-03'))->toBe([100.0, 0.0])->and(vprMudou($this, $antes[1]))->toBe([0.0, 100.0]);
});

it('US-FIN-115 · UC-FROT-21 · o fechamento do caixa lançado não conta a mesma venda de novo', function () {
    DB::table('fin_contas_bancarias')->where('id', DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->max('id'))->update(['tipo_conta' => 'caixa']);
    $antes = vprMes($this);
    $caixa = CashRegister::create(['business_id' => $this->biz, 'user_id' => $this->eu->id, 'status' => 'open', 'location_id' => $this->local]);
    $noCaixa = fn (int $venda, float $v) => $caixa->cash_register_transactions()->create(['amount' => $v, 'pay_method' => 'cash', 'type' => 'credit', 'transaction_type' => 'sell', 'transaction_id' => $venda]);
    // Uma na hora, e outra a prazo com 40 no caixa e 60 no banco. A de 25 não está ligada a venda nenhuma: só o caixa sabe dela.
    $noCaixa((int) vprNaHora($this, 'sell', 100)->id, 100);
    $prazo = $this->transacao('sell', 100);
    $this->pagarNaOrigem($prazo, '100,00');
    $noCaixa((int) $prazo->id, 40);
    $caixa->cash_register_transactions()->create(['amount' => 25, 'pay_method' => 'cash', 'type' => 'credit', 'transaction_type' => 'sell']);
    expect(vprMudou($this, $antes))->toBe([200.0, 200.0]);

    $this->travel(5)->minutes();
    CashRegister::whereKey($caixa->id)->update(['status' => 'close', 'closed_at' => now(), 'closing_amount' => 165]);
    $cx = app(TituloAutoService::class)->sincronizarDeCashRegister($caixa->fresh());
    expect((float) $cx->valor_total)->toBe(165.0)->and(vprMudou($this, $antes))->toBe([225.0, 200.0]);
});

it('US-FIN-115 · UC-FROT-21 · o que não é venda paga fica de fora: desfeita, rascunho, bonificada e de outra empresa', function () {
    $antes = vprMes($this);
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    vprNaHora($this, 'sell', 11, ['cancelled_at' => now()]);
    vprNaHora($this, 'sell', 12, ['status' => 'draft']);
    vprNaHora($this, 'sell', 13, ['sub_type' => 'bonificacao']);
    vprNaHora($this, 'purchase', 14, ['status' => 'ordered']);
    vprNaHora($this, 'sell', 7777, ['business_id' => $vizinha]);
    expect(vprMudou($this, $antes))->toBe([0.0, 0.0]);
});

it('US-FIN-115 · UC-FROT-21 · o quadro diz quanto a DRE do mês não mostra, e cala quando ela mostra tudo', function () {
    $aviso = fn () => implode(' ', rfPrevia($this, 'resultado-recebido', ['mes' => '2031-08'])->json('avisos'));
    expect($aviso())->not->toContain('DRE');
    vprNaHora($this, 'sell', 100, ['transaction_date' => '2031-08-02 10:00:00']);
    expect($aviso())->toContain('R$ 100,00 de vendas menos compras já pagas que a DRE do mês não mostra');
});

it('US-FIN-115 · UC-FROT-21 · venda de 100 com 30 devolvidos e reembolsados segue 100, e o quadro diz', function (bool $d2) {
    RegrasDreDaEmpresa::definir($this->biz, 'd2', $d2);
    $avisos = fn () => implode(' ', rfPrevia($this, 'resultado-recebido', ['mes' => '2031-04'])->json('avisos'));
    $antes = vprMes($this);
    $venda = $this->transacao('sell', 100);
    $this->pagarNaOrigem($venda, '100,00');
    $volta = $this->transacao('sell_return', 30, ['return_parent_id' => $venda->id]);
    app(App\Utils\TransactionUtil::class)->updatePaymentStatus($volta->id, 30);
    expect(vprMudou($this, $antes)[0])->toBe(70.0)->and($avisos())->not->toContain('devolvidos');

    $this->pagarNaOrigem($volta, '30,00');
    expect(vprMudou($this, $antes)[0])->toBe(100.0)->and($avisos())->toContain('O vendido não desconta R$ 30,00 devolvidos de vendas do mês.');
})->with('d2');

it('US-FIN-115 · UC-D2-06 · aplicar a D2 no passado não conta de novo a venda que o caixa lançado já contou', function () {
    DB::table('fin_contas_bancarias')->where('id', DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->max('id'))->update(['tipo_conta' => 'caixa']);
    $dre = fn () => (float) (collect(app(\Modules\Financeiro\Services\DreService::class)->montar($this->biz, 'mes', '2031-04')['linhas'])->firstWhere('label', 'Receita operacional bruta')['v'] ?? 0);
    $antes = $dre();
    $caixa = CashRegister::create(['business_id' => $this->biz, 'user_id' => $this->eu->id, 'status' => 'open']);
    $caixa->cash_register_transactions()->create(['amount' => 100, 'pay_method' => 'cash', 'type' => 'credit', 'transaction_type' => 'sell', 'transaction_id' => vprNaHora($this, 'sell', 100)->id]);
    vprNaHora($this, 'sell', 30);
    CashRegister::whereKey($caixa->id)->update(['status' => 'close', 'closed_at' => now()]);
    app(TituloAutoService::class)->sincronizarDeCashRegister($caixa->fresh());
    expect(round($dre() - $antes, 2))->toBe(100.0);

    \Illuminate\Support\Facades\Artisan::call('financeiro:aplicar-regra-d2', ['--business' => $this->biz, '--de' => '2031-04', '--apply' => true]);
    expect(round($dre() - $antes, 2))->toBe(130.0); // a de 30 ganhou conta; a de 100 segue pelo caixa
});

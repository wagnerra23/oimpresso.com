<?php

declare(strict_types=1);

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-096 — compra e despesa pagas no Financeiro ficam pagas na origem, e a edição não reabre a conta. Empresa 98.
 *
 * @covers-us US-FIN-096
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(fn () => $this->prepararDinheiro());

it('US-FIN-096 · paga no Financeiro, a conta fica paga na origem e não é paga de novo', function (string $tipo) {
    $tx = $this->transacao($tipo, 100);
    $this->baixarTitulo((int) $this->tituloDe($tx)->id);
    expect($this->situacao($tx))->toBe('paid')->and($this->tituloDe($tx)->status)->toBe('quitado');
    $this->pagarNaOrigem($tx, '100');
    expect($this->pago($tx) + $this->familia($tx)['baixado'])->toBe(100.0);
})->with(['purchase', 'expense']);

it('US-FIN-096 · em parte no Financeiro e em parte na origem, a soma fecha a conta', function (string $tipo) {
    // 300: 100 no Financeiro, 50 + 50 na origem. Faltam 100, dos dois jeitos de olhar.
    $tx = $this->transacao($tipo, 300);
    $this->baixarTitulo((int) $this->tituloDe($tx)->id, ['valor_baixa' => '100']);
    expect($this->situacao($tx))->toBe('partial');
    $this->pagarNaOrigem($tx, '50');
    $this->pagarNaOrigem($tx, '50');
    expect($this->familia($tx)['aberto'])->toBe(100.0)->and($this->situacao($tx))->toBe('partial');
    $this->baixarTitulo((int) $this->tituloDe($tx)->id);
    expect($this->familia($tx)['aberto'])->toBe(0.0)->and($this->situacao($tx))->toBe('paid');
})->with(['sell', 'purchase', 'expense']);

it('US-FIN-096 · despesa paga em parte baixa o que falta a cada pagamento e volta quando ele é apagado', function () {
    // 300 − 100 = 200; − 50 = 150 (a situação já era "em parte" e não muda); apagar o de 100 devolve 250.
    $d = $this->transacao('expense', 300);
    $aberto = fn () => (float) $this->tituloDe($d)->valor_aberto;
    $this->pagarNaOrigem($d, '100');
    expect($aberto())->toBe(200.0)->and($this->tituloDe($d)->status)->toBe('parcial');
    $this->pagarNaOrigem($d, '50');
    expect($aberto())->toBe(150.0);
    $this->apagarPagamento($d);
    expect($aberto())->toBe(250.0)->and($this->pago($d))->toBe(50.0);
});

it('US-FIN-096 · mudar o prazo ou o valor de conta já paga em parte não a reabre inteira', function (string $tipo) {
    // 100 com 40 pagos: prazo novo segue 60 em aberto; valor 110 abre só os 10 de diferença (70).
    $tx = $this->transacao($tipo, 100);
    $this->baixarTitulo((int) $this->tituloDe($tx)->id, ['valor_baixa' => '40']);
    Transaction::findOrFail($tx->id)->update(['pay_term_number' => 45]);
    expect($this->familia($tx))->toBe(['aberto' => 60.0, 'baixado' => 40.0]);
    Transaction::findOrFail($tx->id)->update(['final_total' => 110]);
    expect($this->familia($tx))->toBe(['aberto' => 70.0, 'baixado' => 40.0]);
})->with(['sell', 'purchase', 'expense']);

it('US-FIN-096 · corrigir o valor de conta já paga inteira deixa só a diferença em aberto', function (string $tipo) {
    $tx = $this->transacao($tipo, 300);
    $this->baixarTitulo((int) $this->tituloDe($tx)->id);
    Transaction::findOrFail($tx->id)->update(['final_total' => 310]);
    expect($this->familia($tx))->toBe(['aberto' => 10.0, 'baixado' => 300.0])->and($this->tituloDe($tx)->status)->toBe('parcial');
})->with(['sell', 'purchase', 'expense']);

it('US-FIN-096 · baixa em partes depois de um pagamento anterior não o conta duas vezes', function (string $tipo) {
    // 100: 40 na origem, 20 no Financeiro, 10 na origem. Faltam 30.
    $tx = $this->transacao($tipo, 100);
    $this->pagarNaOrigem($tx, '40');
    $this->baixarTitulo((int) $this->tituloDe($tx)->id, ['valor_baixa' => '20']);
    expect($this->familia($tx)['aberto'])->toBe(40.0);
    $this->pagarNaOrigem($tx, '10');
    expect($this->familia($tx)['aberto'])->toBe(30.0);
    // A soma dos títulos da conta segue sendo o total dela.
    $id = $this->tituloDe($tx)->id;
    expect((float) DB::table('fin_titulos')->where(fn ($q) => $q->where('id', $id)->orWhere('titulo_pai_id', $id))->sum('valor_total'))->toBe(100.0);
})->with(['sell', 'purchase', 'expense']);

it('US-FIN-096 · venda recebida em parte no Financeiro não se exclui nem se cancela com o dinheiro dentro', function () {
    $v = $this->transacao('sell', 100);
    $exclusao = app(\App\Services\Sells\ExclusaoDaVenda::class);
    expect($exclusao->recusa($v->fresh()))->toBeNull();
    $this->baixarTitulo((int) $this->tituloDe($v)->id, ['valor_baixa' => '40']);
    expect($exclusao->recusa($v->fresh()))->not->toBeNull()
        ->and(implode(' ', app(\App\Services\Sells\CancelamentoDaVenda::class)->pendencias($this->biz, (int) $v->id)))->toContain('40,00');
});

it('US-FIN-096 · a baixa daqui não mexe na conta da empresa vizinha', function () {
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $alheia = $this->transacao('purchase', 100, ['business_id' => $vizinha, 'location_id' => null, 'contact_id' => null]);
    $this->baixarTitulo((int) $this->tituloDe($alheia)->id)->assertNotFound();
    app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->sincronizarDoTitulo($this->biz, (int) $this->tituloDe($alheia)->id);
    expect($this->situacao($alheia))->toBe('due')->and((float) $this->tituloDe($alheia)->valor_aberto)->toBe(100.0);
});

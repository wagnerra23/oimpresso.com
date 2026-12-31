<?php

declare(strict_types=1);

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\CenarioDoDinheiro;

uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

/**
 * US-FIN-092 — financeiro:soltar-titulo-importado: o título do sistema antigo, ligado por engano à venda cujo id é a
 * linha dele no arquivo, deixa de contar como recebimento dela.
 *
 * Empresa 98 (ADR 0358); adversária 99.
 *
 * @covers-us US-FIN-092
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Financeiro usa schema MySQL.');
    }
    $this->prepararDinheiro();
});

/** Título com uma baixa antiga, ligado à venda. `legado: false` é o título criado no próprio sistema. */
function stiTitulo(int $biz, int $vendaId, float $valor, int $userId, bool $legado = true, ?int $cliente = null, ?int $pagamento = null, string $origem = 'venda'): int
{
    $id = (int) DB::table('fin_titulos')->insertGetId([
        'business_id' => $biz, 'numero' => 'ZZ-STI-'.Str::random(10), 'legacy_id' => $legado ? 'ZZSTI'.Str::random(8) : null,
        'tipo' => $origem === 'venda' ? 'receber' : 'pagar', 'status' => 'quitado', 'valor_total' => $valor, 'valor_aberto' => 0, 'moeda' => 'BRL',
        'emissao' => '2016-04-01', 'vencimento' => '2016-04-20', 'competencia_mes' => '2016-04', 'cliente_id' => $cliente,
        'origem' => $origem, 'origem_id' => $vendaId, 'parcela_numero' => null, 'created_by' => $userId,
        'metadata' => json_encode(['raw_csv_line' => $vendaId]), 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('fin_titulo_baixas')->insert(['business_id' => $biz, 'titulo_id' => $id, 'valor_baixa' => $valor, 'data_baixa' => '2016-04-27',
        'meio_pagamento' => 'boleto', 'idempotency_key' => (string) Str::uuid(), 'transaction_payment_id' => $pagamento, 'created_by' => $userId, 'created_at' => now()]);

    return $id;
}

function stiLinha(int $id): array
{
    return (array) DB::table('fin_titulos')->find($id);
}

function stiPagoNaTela(int $biz, Transaction $venda, float $nucleo): float
{
    return app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->pago($biz, (int) $venda->id, $nucleo);
}

it('sem --apply mostra o antes e o depois e não grava nada', function () {
    $venda = $this->transacao('sell', 20);
    $importado = stiTitulo($this->biz, (int) $venda->id, 490, $this->eu->id);
    $antes = stiLinha($importado);

    expect(Artisan::call('financeiro:soltar-titulo-importado', ['--business' => $this->biz]))->toBe(0);
    $saida = Artisan::output();

    expect($saida)->toContain('SIMULAÇÃO')->toContain($venda->invoice_no)->toContain('490,00')->toContain('1 título(s) a soltar');
    expect(stiLinha($importado))->toBe($antes);
    expect(stiPagoNaTela($this->biz, $venda, 0))->toBe(490.0);
});

it('com --apply a venda deixa de herdar o recebimento e o título antigo fica inteiro', function () {
    $venda = $this->transacao('sell', 20);
    $doSistema = stiLinha((int) $this->tituloDe($venda)->id);
    $importado = stiTitulo($this->biz, (int) $venda->id, 490, $this->eu->id);
    $antes = stiLinha($importado);

    expect(Artisan::call('financeiro:soltar-titulo-importado', ['--business' => $this->biz, '--apply' => true]))->toBe(0);

    // Dois caminhos: a regra das telas, e a linha gravada.
    expect(stiPagoNaTela($this->biz, $venda, 0))->toBe(0.0);
    $depois = stiLinha($importado);
    expect($depois['origem'])->toBe('venda')->and($depois['origem_id'])->toBeNull();

    $mudam = array_flip(['origem_id', 'metadata']);
    expect(array_diff_key($depois, $mudam))->toBe(array_diff_key($antes, $mudam));
    $metadata = json_decode((string) $depois['metadata'], true);
    expect($metadata['raw_csv_line'])->toBe((int) $venda->id);
    expect($metadata['ligacao_desfeita']['origem'])->toBe('venda')->and($metadata['ligacao_desfeita']['origem_id'])->toBe((int) $venda->id);
    expect((float) DB::table('fin_titulo_baixas')->where('titulo_id', $importado)->sum('valor_baixa'))->toBe(490.0);

    // O título da própria venda e a situação dela não mudam.
    expect(stiLinha((int) $doSistema['id']))->toBe($doSistema);
    expect($this->situacao($venda))->toBe('due');
});

it('solta também a despesa antiga que a venda contava como recebimento, e a despesa paga segue paga', function () {
    $venda = $this->transacao('sell', 20);
    $naVenda = stiTitulo($this->biz, (int) $venda->id, 333.33, $this->eu->id, origem: 'despesa');
    $despesa = $this->transacao('expense', 80);
    DB::table('transaction_payments')->insert(['business_id' => $this->biz, 'transaction_id' => $despesa->id, 'amount' => 50, 'method' => 'cash',
        'paid_on' => now(), 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    $naDespesa = stiTitulo($this->biz, (int) $despesa->id, 12.34, $this->eu->id, origem: 'despesa');
    expect(stiPagoNaTela($this->biz, $venda, 0))->toBe(333.33)->and(stiPagoNaTela($this->biz, $despesa, 50))->toBe(62.34);

    expect(Artisan::call('financeiro:soltar-titulo-importado', ['--business' => $this->biz, '--apply' => true]))->toBe(0);

    expect(stiPagoNaTela($this->biz, $venda, 0))->toBe(0.0)->and(stiPagoNaTela($this->biz, $despesa, 50))->toBe(50.0);
    foreach ([$naVenda, $naDespesa] as $id) {
        expect(stiLinha($id)['origem'])->toBe('despesa')->and(stiLinha($id)['origem_id'])->toBeNull();
        expect(json_decode((string) stiLinha($id)['metadata'], true)['ligacao_desfeita']['origem'])->toBe('despesa');
    }
});

it('não toca no título que pode ser da venda nem no de outra empresa', function () {
    $venda = $this->transacao('sell', 100);
    $mesmoCliente = stiTitulo($this->biz, (int) $venda->id, 30, $this->eu->id, cliente: $this->contato);
    $semLegado = stiTitulo($this->biz, (int) $venda->id, 10, $this->eu->id, legado: false);
    $semVenda = stiTitulo($this->biz, 4000000000, 15, $this->eu->id);
    $outraVenda = $this->transacao('sell', 100);
    $pagamento = (int) DB::table('transaction_payments')->insertGetId(['business_id' => $this->biz, 'transaction_id' => $outraVenda->id, 'amount' => 40,
        'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    $comPagamentoDela = stiTitulo($this->biz, (int) $outraVenda->id, 40, $this->eu->id, pagamento: $pagamento);
    $outraEmpresa = (int) DB::table('business')->where('id', '<>', $this->biz)->orderByDesc('id')->value('id');
    expect($outraEmpresa)->toBeGreaterThan(0);
    $daOutra = stiTitulo($outraEmpresa, (int) $venda->id, 70, $this->eu->id);
    $alvo = stiTitulo($this->biz, (int) $venda->id, 55, $this->eu->id);

    $ids = [$mesmoCliente, $semLegado, $semVenda, $comPagamentoDela, $daOutra];
    $antes = array_map('stiLinha', $ids);

    expect(Artisan::call('financeiro:soltar-titulo-importado', ['--business' => $this->biz, '--apply' => true]))->toBe(0);
    expect(Artisan::output())->toContain('1 título(s) a soltar')->toContain('2 a conferir à mão');

    expect(array_map('stiLinha', $ids))->toBe($antes);
    expect(stiLinha($alvo)['origem_id'])->toBeNull();
});

it('mostra a venda gravada como paga sem pagamento, e não muda a situação dela', function () {
    $venda = $this->transacao('sell', 20);
    DB::table('transactions')->where('id', $venda->id)->update(['payment_status' => 'paid']);
    stiTitulo($this->biz, (int) $venda->id, 490, $this->eu->id);

    expect(Artisan::call('financeiro:soltar-titulo-importado', ['--business' => $this->biz, '--apply' => true]))->toBe(0);
    expect(Artisan::output())->toContain('Situação gravada diferente dos pagamentos: 1 venda(s)');
    expect($this->situacao($venda))->toBe('paid');
});

it('se a regra das telas não der o mesmo da simulação, desfaz tudo', function () {
    $venda = $this->transacao('sell', 100);
    $importado = stiTitulo($this->biz, (int) $venda->id, 55, $this->eu->id);
    // Parcela separada do título da venda: a regra das telas a soma, a previsão não.
    $parte = stiTitulo($this->biz, 4000000001, 25, $this->eu->id, legado: false);
    DB::table('fin_titulos')->where('id', $parte)->update(['origem' => 'manual', 'origem_id' => null, 'titulo_pai_id' => $this->tituloDe($venda)->id]);
    $antes = stiLinha($importado);

    expect(Artisan::call('financeiro:soltar-titulo-importado', ['--business' => $this->biz, '--apply' => true]))->toBe(1);
    expect(Artisan::output())->toContain('Nada foi gravado');
    expect(stiLinha($importado))->toBe($antes);
});

it('o título solto em aberto não entra nos totais do painel do dono', function () {
    $venda = $this->transacao('sell', 20);
    $aberto = stiTitulo($this->biz, (int) $venda->id, 490, $this->eu->id);
    DB::table('fin_titulos')->where('id', $aberto)->update(['status' => 'aberto', 'valor_aberto' => 490]);
    $total = fn () => app(\App\Services\Gestao\ContasDaEmpresa::class)->lancadoNoFinanceiro($this->biz, 'receber', \Carbon\CarbonImmutable::today());
    $antes = $total();

    expect(Artisan::call('financeiro:soltar-titulo-importado', ['--business' => $this->biz, '--apply' => true]))->toBe(0);
    expect(stiLinha($aberto)['origem_id'])->toBeNull()->and($total())->toBe($antes);
});

it('rodar de novo não muda nada e --business é obrigatório', function () {
    $venda = $this->transacao('sell', 20);
    $importado = stiTitulo($this->biz, (int) $venda->id, 490, $this->eu->id);
    Artisan::call('financeiro:soltar-titulo-importado', ['--business' => $this->biz, '--apply' => true]);
    $depois = stiLinha($importado);

    expect(Artisan::call('financeiro:soltar-titulo-importado', ['--business' => $this->biz, '--apply' => true]))->toBe(0);
    expect(Artisan::output())->toContain('Nenhum título importado ligado a venda');
    expect(stiLinha($importado))->toBe($depois);
    expect(Artisan::call('financeiro:soltar-titulo-importado'))->toBe(1);
});

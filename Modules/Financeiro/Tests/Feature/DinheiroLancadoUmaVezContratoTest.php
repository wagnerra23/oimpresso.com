<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Rotinas\RegraDoExtrato;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-113 — a regra do extrato não lança de novo o que já está lançado. Empresa 98, fictícia; a vizinha é a 99.
 *
 * @covers-us US-FIN-113
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
});
afterEach(fn () => $this->travelBack());

function duLinha(object $t, float $valor, string $dia = '2031-04-10', string $texto = 'ALUGUEL DU SALA', ?int $biz = null): int
{
    return (int) DB::table('fin_bank_statement_lines')->insertGetId(['business_id' => $biz ?? $t->biz, 'conta_bancaria_id' => $t->conta, 'fitid' => uniqid('DU'), 'data_movimento' => $dia, 'descricao' => $texto, 'valor' => $valor,
        'tipo' => 'other', 'status' => 'pendente', 'source_file' => 'du.ofx', 'uploaded_by' => $t->eu->id, 'created_at' => now(), 'updated_at' => now()]);
}

function duLancadas(object $t): int
{
    return DB::table('fin_titulos')->where('business_id', $t->biz)->where('cliente_descricao', 'Aluguel DU')->where('status', 'quitado')->count();
}

function duBaixa(object $t, int $titulo, float $valor, array $extra = []): int
{
    DB::table('fin_titulos')->where('id', $titulo)->update(['status' => 'quitado', 'valor_aberto' => 0]);

    return (int) DB::table('fin_titulo_baixas')->insertGetId($extra + ['business_id' => $t->biz, 'titulo_id' => $titulo, 'conta_bancaria_id' => $t->conta, 'valor_baixa' => $valor, 'juros' => 0, 'multa' => 0, 'desconto' => 0,
        'data_baixa' => '2031-04-10', 'meio_pagamento' => 'pix', 'idempotency_key' => uniqid('du-'), 'created_by' => $t->eu->id, 'created_at' => now()]);
}

function duRegra(object $t, string $lado = 'pagar'): array
{
    return ['texto' => 'aluguel du', 'lado' => $lado, 'descricao' => 'Aluguel DU', 'plano' => rfPlano($t, $lado === 'pagar' ? 'despesa' : 'receita')];
}

it('UC-FROT-20 · US-FIN-113 · a linha que é de uma conta já lançada fica na Conciliação, e a despesa não entra duas vezes', function (string $caso) {
    rfLigar($this, 'regras_extrato');
    $t = rfTitulo($this, 'pagar', 1500);
    match ($caso) {
        'em aberto' => null,
        'paga à mão nesta conta' => duBaixa($this, $t, 1500),
        'paga à mão sem dizer a conta' => duBaixa($this, $t, 1500, ['conta_bancaria_id' => null]),
        'paga com multa e juros' => duBaixa($this, $t, 1450, ['juros' => 20, 'multa' => 30]),
    };
    duLinha($this, -1500);
    $antes = rfSaldo($this);
    $previa = rfPrevia($this, 'regra-do-extrato', $dados = duRegra($this))->assertOk();
    expect($previa->json('linhas'))->toBe([])->and(implode(' ', $previa->json('avisos')))->toContain('1 linha(s) ficam na Conciliação');
    rfFazer($this, 'regra-do-extrato', $dados)->assertSessionHas('success');
    $this->artisan('financeiro:conciliar-sozinho')->assertSuccessful();
    $contas = DB::table('fin_titulos')->where('business_id', $this->biz)->where('tipo', 'pagar')->where('valor_total', 1500)->count();
    expect(duLancadas($this))->toBe(0)->and($contas)->toBe(1);
    // A de um mês novo, que ninguém lançou, entra sozinha, e só ela.
    duLinha($this, -1500, '2031-04-30');
    RegraDoExtrato::aplicar($this->biz);
    RegraDoExtrato::aplicar($this->biz);
    expect(duLancadas($this))->toBe(1);
})->with(['em aberto', 'paga à mão nesta conta', 'paga à mão sem dizer a conta', 'paga com multa e juros']);

it('UC-FROT-20 · US-FIN-113 · o que não é a mesma conta não segura a linha', function (string $caso) {
    rfLigar($this, 'regras_extrato');
    match ($caso) {
        'outro valor' => rfTitulo($this, 'pagar', 1499.99),
        'outro lado' => rfTitulo($this, 'receber', 1500),
        'longe da data' => rfTitulo($this, 'pagar', 1500, ['vencimento' => '2031-05-20']),
        'paga em dinheiro' => duBaixa($this, rfTitulo($this, 'pagar', 1500, ['vencimento' => '2031-01-10']), 1500, ['meio_pagamento' => 'dinheiro']),
        'cancelada' => rfTitulo($this, 'pagar', 1500, ['status' => 'cancelado']),
        'de outra empresa' => rfTitulo($this, 'pagar', 1500, ['business_id' => (int) $this->seededSupportClientTenant()->id]),
    };
    duLinha($this, -1500);
    rfFazer($this, 'regra-do-extrato', duRegra($this))->assertSessionHas('success');
    expect(duLancadas($this))->toBe(1);
})->with(['outro valor', 'outro lado', 'longe da data', 'paga em dinheiro', 'cancelada', 'de outra empresa']);

it('UC-FROT-20 · US-FIN-113 · a mesma tarifa cobrada duas vezes no dia entra duas vezes: a regra não segura o que ela mesma lançou', function () {
    rfLigar($this, 'regras_extrato');
    duLinha($this, -12.5);
    duLinha($this, -12.5);
    rfFazer($this, 'regra-do-extrato', duRegra($this))->assertSessionHas('success');
    expect(duLancadas($this))->toBe(2);
    duLinha($this, -12.5, '2031-04-11');
    RegraDoExtrato::aplicar($this->biz);
    expect(duLancadas($this))->toBe(3);
});

it('UC-FROT-20 · US-FIN-113 · empresa com dezenas de milhares de contas conciliadas: a regra continua e segue segurando a repetida', function () {
    rfLigar($this, 'regras_extrato');
    $base = ['business_id' => $this->biz, 'conta_bancaria_id' => $this->conta, 'data_movimento' => '2030-01-10', 'descricao' => 'ANTIGA', 'valor' => -1, 'tipo' => 'other', 'status' => 'conciliado', 'source_file' => 'du.ofx', 'uploaded_by' => $this->eu->id];
    DB::statement('SET FOREIGN_KEY_CHECKS=0'); // só o número de linhas importa
    foreach (array_chunk(range(1, 66000), 5000) as $lote) {
        DB::table('fin_bank_statement_lines')->insert(array_map(fn (int $n) => $base + ['fitid' => "DU{$n}", 'titulo_id' => 90_000_000 + $n], $lote));
    }
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
    rfTitulo($this, 'pagar', 1500);
    duLinha($this, -1500);
    duLinha($this, -77);
    rfFazer($this, 'regra-do-extrato', duRegra($this))->assertSessionHas('success');
    expect(duLancadas($this))->toBe(1)->and(DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', 'Aluguel DU')->value('valor_total'))->toEqual(77);
});

it('UC-FROT-20 · US-FIN-113 · a conta já ligada a outra linha do banco não segura a linha nova', function () {
    rfLigar($this, 'regras_extrato');
    $t = rfTitulo($this, 'pagar', 1500);
    duBaixa($this, $t, 1500);
    DB::table('fin_bank_statement_lines')->where('id', duLinha($this, -1500))->update(['status' => 'conciliado', 'titulo_id' => $t]);
    duLinha($this, -1500, '2031-04-11');
    rfFazer($this, 'regra-do-extrato', duRegra($this))->assertSessionHas('success');
    expect(duLancadas($this))->toBe(1);
});

it('UC-FROT-20 · US-FIN-113 · quinhentas linhas esperando a pessoa não tomam a vez da que chegou agora', function () {
    rfLigar($this, 'regras_extrato');
    rfTitulo($this, 'pagar', 1500);
    foreach (range(1, 500) as $n) {
        duLinha($this, -1500);
    }
    duLinha($this, -88);
    rfFazer($this, 'regra-do-extrato', duRegra($this))->assertSessionHas('success');
    expect(duLancadas($this))->toBe(1);
});

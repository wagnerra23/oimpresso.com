<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\FluxoCaixaService;
use Modules\Forja\Services\Motor\Coletores\FuroDeCaixaColetor;

uses(Tests\TestCase::class);

/**
 * UC-FLX-08: o previsto entra no dia do vencimento e o realizado, no dia da baixa. Empresas fictícias 98 e 99 (ADR 0358).
 */
const FCP_TABELAS = [
    'accounts' => ['business_id', 'name', 'deleted_at'],
    'fin_contas_bancarias' => ['business_id', 'account_id', 'saldo_cached', 'ativo_para_boleto', 'deleted_at'],
    'fin_categorias' => ['business_id', 'nome', 'deleted_at'],
    'fin_titulos' => ['business_id', 'numero', 'tipo', 'status', 'cliente_descricao', 'categoria_id', 'valor_aberto', 'vencimento', 'deleted_at'],
    'fin_titulo_baixas' => ['business_id', 'titulo_id', 'valor_baixa', 'data_baixa', 'meio_pagamento', 'estorno_de_id'],
];

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    $this->travelTo('2026-12-14 10:00:00');
    session()->flush();
    foreach (FCP_TABELAS as $tabela => $colunas) {
        Schema::dropIfExists($tabela);
        Schema::create($tabela, function ($t) use ($colunas) {
            $t->increments('id');
            foreach ($colunas as $c) {
                match (true) {
                    str_ends_with($c, '_id') || $c === 'ativo_para_boleto' => $t->unsignedInteger($c)->nullable(),
                    in_array($c, ['saldo_cached', 'valor_aberto', 'valor_baixa'], true) => $t->decimal($c, 22, 4)->nullable(),
                    default => $t->string($c)->nullable(),
                };
            }
        });
    }
    DB::table('accounts')->insert(['id' => 1, 'business_id' => 98, 'name' => 'Conta fictícia']);
    DB::table('fin_contas_bancarias')->insert(['business_id' => 98, 'account_id' => 1, 'saldo_cached' => 1000, 'ativo_para_boleto' => 1]);
    foreach ([
        [1, 98, 'receber', 300, '2026-12-14'], [2, 98, 'pagar', 700, '2026-12-15'],
        [3, 98, 'pagar', 800, '2026-12-16'], [4, 98, 'receber', 500, '2026-12-17'],
        [5, 99, 'receber', 9999, '2026-12-14'], [6, 98, 'receber', 0, '2026-11-01'], [7, 98, 'pagar', 0, '2026-11-01'],
    ] as [$id, $empresa, $tipo, $valor, $vence]) {
        DB::table('fin_titulos')->insert(['id' => $id, 'business_id' => $empresa, 'numero' => (string) $id, 'tipo' => $tipo,
            'status' => $valor > 0 ? 'aberto' : 'quitado', 'valor_aberto' => $valor, 'vencimento' => $vence]);
    }
    DB::table('fin_titulo_baixas')->insert([
        ['business_id' => 98, 'titulo_id' => 7, 'valor_baixa' => 50, 'data_baixa' => '2026-12-12', 'meio_pagamento' => 'pix'],
        ['business_id' => 98, 'titulo_id' => 6, 'valor_baixa' => 200, 'data_baixa' => '2026-12-13', 'meio_pagamento' => 'pix'],
    ]);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (array_keys(FCP_TABELAS) as $t) {
            Schema::dropIfExists($t);
        }
    }
});

it('UC-FLX-08 [T0]: cada título entra no dia em que vence, só os da empresa, e o saldo acompanha', function () {
    $r = (new FluxoCaixaService())->projetar(98, 7);
    $saldos = array_column($r['dias'], 'saldo_acumulado', 'data');

    // Conta à mão: 850 antes do histórico; −50; +200 (=1000, o saldo de hoje); +300; −700; −800; +500.
    expect(array_slice($saldos, 0, 6, true))->toEqual([
        '2026-12-12' => 800.0, '2026-12-13' => 1000.0, '2026-12-14' => 1300.0,
        '2026-12-15' => 600.0, '2026-12-16' => -200.0, '2026-12-17' => 300.0,
    ])
        ->and($r['saldo_hoje'])->toEqual(1000.0)
        ->and($r['saldo_30d'])->toEqual(300.0)
        ->and($r['pior_dia']['saldo'])->toEqual(-200.0)
        ->and(array_sum(array_map(fn (array $d): int => count($d['eventos']), $r['dias'])))->toBe(6);
});

it('UC-FLX-08: a tela e o aviso de furo de caixa chegam ao mesmo número por contas separadas', function () {
    $tela = (new FluxoCaixaService())->projetar(98, 30);
    $aviso = (new FuroDeCaixaColetor())->projetar(98, CarbonImmutable::parse('2026-12-14'), 30);

    expect($tela['saldo_30d'])->toEqual($aviso['saldo_final'])
        ->and($tela['pior_dia']['saldo'])->toEqual($aviso['pior_saldo'])
        ->and($aviso['pior_dia'])->toBe('2026-12-16');
});

<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/resultado_por_porte.php';

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Financeiro\Models\TituloBaixa;
use Tests\Support\CenarioDoDinheiro;

/**
 * DRE por porte de empresa: média (casos 7 a 10). Valores do documento "DRE: casos de uso por porte de empresa".
 *
 * @covers-us US-FIN-100
 * @covers-us US-FIN-101
 * @covers-us US-FIN-105
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(fn () => rpPreparar($this));
afterEach(fn () => $this->travelBack());

function rpCentro(object $t, string $nome): int
{
    return (int) DB::table('fin_centros_custo')->insertGetId(['business_id' => $t->biz, 'nome' => $nome, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
}

it('UC-FROT-11 · caso 7 · previsto contra realizado: só o Frete passou, e o orçamento não impede o gasto', function () {
    $planos = [];
    foreach (['Aluguel RP' => 5000, 'Frete RP' => 3800, 'Marketing RP' => 1200] as $nome => $gasto) {
        rpNoMes($this, 'pagar', $gasto, $planos[$nome] = rfPlano($this, 'despesa', $nome));
    }
    $previsto = [$planos['Aluguel RP'] => 5000, $planos['Frete RP'] => 3000];
    rfPrevia($this, 'orcamento', ['mes' => '2031-04', 'previsto' => $previsto])->assertNotFound();
    rfLigar($this, 'orcamento');
    foreach ([0, 25] as $vezes) {
        rfPrevia($this, 'orcamento', ['mes' => '2031-04', 'repetir' => $vezes, 'previsto' => $previsto])->assertStatus(422);
    }
    rfFazer($this, 'orcamento', ['mes' => '2031-04', 'repetir' => 24, 'previsto' => $previsto])->assertSessionHas('success');
    $meses = DB::table('fin_orcamentos')->where('business_id', $this->biz)->where('plano_conta_id', $planos['Frete RP'])->where('valor', 3000)->orderBy('mes')->pluck('mes');
    expect([$meses->count(), $meses->first(), $meses->last()])->toBe([24, '2031-04', '2033-03']);

    $ver = fn () => rpQuadro($this, 'orcamento', ['mes' => '2031-04', 'previsto' => []])[0];
    expect($ver())->toEqual(['Aluguel RP' => ['R$ 5.000,00', 'R$ 5.000,00', 'R$ 0,00'], 'Frete RP' => ['R$ 3.000,00', 'R$ 3.800,00', 'R$ 800,00 (passou)'], 'Marketing RP' => ['Sem previsão', 'R$ 1.200,00', 'R$ 1.200,00']]);

    // Limite: avisa, mas não impede. Mais 100,00 de frete entram, pela tela.
    $this->como()->post('/financeiro/unificado', ['tipo' => 'pagar', 'cliente_descricao' => 'Transportadora RP', 'valor_total' => 100, 'vencimento' => '2031-04-30',
        'plano_conta_id' => $planos['Frete RP'], 'idempotency_key' => (string) Str::uuid()])->assertSessionHasNoErrors();
    expect($ver()['Frete RP'])->toBe(['R$ 3.000,00', 'R$ 3.900,00', 'R$ 900,00 (passou)']);
});

it('UC-FROT-12 · caso 8 · energia de 1.000,00 vira 600,00 e 400,00 por centro, e só conta em aberto se divide', function () {
    $energia = rfPlano($this, 'despesa', 'Energia RP');
    $t = rpNoMes($this, 'pagar', 1000, $energia);
    $paga = rpNoMes($this, 'pagar', 50, $energia, '2031-04', ['status' => 'quitado', 'valor_aberto' => 0]);
    [$producao, $adm] = [rpCentro($this, 'Produção RP'), rpCentro($this, 'Administrativo RP')];
    $dividir = fn (int $titulo, float $a, float $b) => ['titulo' => $titulo, 'centros' => [$producao => $a, $adm => $b]];
    rfPrevia($this, 'dividir-entre-centros', $dividir($t, 60, 40))->assertNotFound();
    rfPrevia($this, 'resultado-por-centro', ['mes' => '2031-04', 'por' => 'centro'])->assertNotFound();
    rfLigar($this, 'centros_de_custo', 'resultado_por_centro');

    expect(rfPrevia($this, 'dividir-entre-centros', $dividir($t, 60, 30))->assertStatus(422)->json('message'))->toContain('100%');
    expect(rfPrevia($this, 'dividir-entre-centros', $dividir($paga, 60, 40))->assertStatus(422)->json('message'))->toContain('em aberto');
    expect(DB::table('fin_titulo_rateios')->whereIn('titulo_id', [$t, $paga])->count())->toBe(0);

    rfFazer($this, 'dividir-entre-centros', $dividir($t, 60, 40))->assertSessionHas('success');
    [$linhas, $resumo] = rpQuadro($this, 'resultado-por-centro', ['mes' => '2031-04', 'por' => 'centro']);
    expect($linhas)->toEqual(['Produção RP' => ['R$ 0,00', 'R$ 600,00', '-R$ 600,00'], 'Administrativo RP' => ['R$ 0,00', 'R$ 400,00', '-R$ 400,00'], 'Sem centro' => ['R$ 0,00', 'R$ 50,00', '-R$ 50,00']])
        ->and($resumo['Gastos'])->toBe('R$ 1.050,00');
});

it('UC-FROT-13 · caso 9 · fechar mostra o que está pendente, recusa a pessoa com o motivo e deixa entrar o aviso do banco', function () {
    $marco = ['competencia_mes' => '2031-03', 'emissao' => '2031-03-05'];
    $velha = rfTitulo($this, 'receber', 200, $marco + ['vencimento' => '2031-03-20']);
    rfTitulo($this, 'receber', 100, $marco + ['vencimento' => '2031-03-31']);
    rfTitulo($this, 'receber', 999, $marco + ['vencimento' => '2031-04-01']); // vence depois do mês
    rfTitulo($this, 'pagar', 80, $marco + ['vencimento' => '2031-03-10']);
    foreach (['2031-03-05' => 'pendente', '2031-03-31' => 'sugerido', '2031-03-20' => 'conciliado', '2031-04-01' => 'pendente'] as $dia => $status) {
        DB::table('fin_bank_statement_lines')->insert(['business_id' => $this->biz, 'conta_bancaria_id' => $this->conta, 'fitid' => 'RP'.uniqid(), 'data_movimento' => $dia, 'descricao' => 'RP', 'valor' => 1, 'tipo' => 'credit',
            'status' => $status, 'source_file' => 'rp.ofx', 'uploaded_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    rfPrevia($this, 'fechar-mes', ['mes' => '2031-03'])->assertNotFound();
    rfLigar($this, 'fechar_mes');
    expect(rfPrevia($this, 'fechar-mes', ['mes' => '2031-03'])->assertOk()->json('linhas'))->toBe([
        ['Contas a receber vencidas', '2', 'R$ 300,00'], ['Contas a pagar vencidas', '1', 'R$ 80,00'], ['Linhas do extrato sem conferir', '2', '']]);
    rfFazer($this, 'fechar-mes', ['mes' => '2031-03'])->assertSessionHas('success');

    $this->como();
    $motivo = null;
    try {
        $this->transacao('expense', 5, ['transaction_date' => '2031-03-20 10:00:00', 'ref_no' => 'RP-ATRASADA']);
    } catch (ValidationException $e) {
        $motivo = $e->errors()['mes_fechado'][0] ?? null;
    }
    expect($motivo)->toContain('03/2031 está fechado')->and(DB::table('transactions')->where('ref_no', 'RP-ATRASADA')->exists())->toBeFalse();

    // A mesma baixa, com data de março: a pessoa não grava; o aviso do banco, que chega sem pessoa, grava.
    $baixa = fn () => TituloBaixa::create(['business_id' => $this->biz, 'titulo_id' => $velha, 'conta_bancaria_id' => null, 'valor_baixa' => 200, 'data_baixa' => '2031-03-31', 'meio_pagamento' => 'pix',
        'idempotency_key' => (string) Str::uuid(), 'created_by' => $this->eu->id]);
    expect($baixa)->toThrow(ValidationException::class);
    app('auth')->forgetGuards();
    expect(auth()->guest())->toBeTrue()->and($baixa()->exists)->toBeTrue();

    rfFazer($this, 'reabrir-mes', ['mes' => '2031-03', 'motivo' => 'Nota esquecida RP'])->assertSessionHas('success');
    $f = DB::table('fin_meses_fechados')->where('business_id', $this->biz)->where('mes', '2031-03')->first();
    expect([(int) $f->reaberto_por, $f->motivo, substr((string) $f->reaberto_em, 0, 10)])->toBe([(int) $this->eu->id, 'Nota esquecida RP', '2031-04-15']);
});

it('UC-FROT-14 · caso 10 · doze meses: a despesa que cresce 100,00 por mês aparece coluna a coluna, com o total', function () {
    [$r, $d] = [rpPlano($this, 'receita', 'Vendas RP', 'receita_bruta'), rpPlano($this, 'despesa', 'Frete RP', 'despesas')];
    $inicio = Carbon\CarbonImmutable::parse('2030-05-01');
    foreach (range(0, 11) as $n) {
        rpNoMes($this, 'receber', 2000, $r, $inicio->addMonths($n)->format('Y-m'));
        rpNoMes($this, 'pagar', 100 * ($n + 1), $d, $inicio->addMonths($n)->format('Y-m'));
    }
    rpNoMes($this, 'pagar', 9999, $d, '2030-04'); // o 13º mês para trás fica fora
    rpNoMes($this, 'receber', 7777, rpPlano($this, 'receita', 'Vendas da vizinha', 'receita_bruta', $this->viz), '2031-04', ['business_id' => $this->viz]);

    rfLigar($this, 'resultado_mes_a_mes');
    [$linhas] = rpQuadro($this, 'resultado-mes-a-mes', ['mes' => '2031-04']);
    // À mão: 100 + 200 + … + 1.200 = 7.800; 12 × 2.000 = 24.000; resultado de 1.900 a 800, somando 16.200.
    expect($linhas['Frete RP'])->toBe(['-R$ 100,00', '-R$ 200,00', '-R$ 300,00', '-R$ 400,00', '-R$ 500,00', '-R$ 600,00', '-R$ 700,00', '-R$ 800,00', '-R$ 900,00', '-R$ 1.000,00', '-R$ 1.100,00', '-R$ 1.200,00', '-R$ 7.800,00'])
        ->and($linhas['Vendas RP'])->toBe([...array_fill(0, 12, 'R$ 2.000,00'), 'R$ 24.000,00'])
        ->and([$linhas['Resultado operacional'][0], $linhas['Resultado operacional'][11], $linhas['Resultado operacional'][12]])->toBe(['R$ 1.900,00', 'R$ 800,00', 'R$ 16.200,00'])
        ->and($linhas)->not->toHaveKey('Vendas da vizinha');
});

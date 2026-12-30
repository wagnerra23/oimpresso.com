<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDoDinheiro;

require_once __DIR__.'/../Support/resultado_por_porte.php';

/**
 * UC-FUNI-44 — a conta lançada depois pesa no mês a que pertence. Hoje é 15/04/2031.
 *
 * A mordida: voltar `competencia_mes` para `now()` no controller põe a despesa em abril e deixa gravar com março fechado.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    rpPreparar($this);
    $this->luz = rpPlano($this, 'despesa', 'Luz CL', 'despesas');
});
afterEach(fn () => $this->travelBack());

function clLancar(object $t, array $extra = []): Illuminate\Testing\TestResponse
{
    return $t->como()->post('/financeiro/unificado', $extra + ['tipo' => 'pagar', 'valor_total' => 1200, 'vencimento' => '2031-04-20',
        'cliente_descricao' => 'Companhia de luz CL', 'plano_conta_id' => $t->luz]);
}

/** @return list<string> as competências gravadas pela pessoa, na ordem */
function clMeses(object $t): array
{
    return DB::table('fin_titulos')->where('business_id', $t->biz)->where('cliente_descricao', 'Companhia de luz CL')->orderBy('id')->pluck('competencia_mes')->all();
}

/** @return array{float, float} despesas de março e de abril na DRE */
function clDespesas(object $t): array
{
    return array_map(fn (string $mes) => (float) rpTela($t, $mes)['(−) Despesas operacionais']['v'], ['2031-03', '2031-04']);
}

it('UC-FUNI-44 · a conta de março lançada em abril sai na DRE de março', function () {
    clLancar($this, ['competencia_mes' => '2031-03'])->assertSessionHasNoErrors()->assertSessionHas('success');
    expect(clMeses($this))->toBe(['2031-03'])->and(clDespesas($this))->toBe([-1200.0, 0.0]);
});

it('UC-FUNI-44 · sem o campo, ou com ele vazio, a conta fica no mês de hoje', function () {
    clLancar($this)->assertSessionHasNoErrors();
    clLancar($this, ['competencia_mes' => ''])->assertSessionHasNoErrors();
    expect(clMeses($this))->toBe(['2031-04', '2031-04'])->and(clDespesas($this))->toBe([0.0, -2400.0]);
});

it('UC-FUNI-44 · com março fechado o lançamento é recusado e nada é gravado; em abril entra', function () {
    rfLigar($this, 'fechar_mes');
    rfFazer($this, 'fechar-mes', ['mes' => '2031-03'])->assertSessionHas('success');
    $chave = '3f0e6c1a-0000-4000-8000-000000000044';
    clLancar($this, ['competencia_mes' => '2031-03', 'idempotency_key' => $chave])->assertSessionHasErrors('mes_fechado');
    expect(clMeses($this))->toBe([]);
    // Corrigiu o mês na mesma gaveta (mesma chave): grava.
    clLancar($this, ['competencia_mes' => '2031-04', 'idempotency_key' => $chave])->assertSessionHasNoErrors();
    expect(clMeses($this))->toBe(['2031-04']);
});

it('UC-FUNI-44 · mês inexistente ou ano fora do razoável é recusado', function (string $mes) {
    clLancar($this, ['competencia_mes' => $mes])->assertSessionHasErrors('competencia_mes');
    expect(clMeses($this))->toBe([]);
})->with(['2031-13', '03/2031', '0031-03', '2032-05']);

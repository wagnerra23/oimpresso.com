<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * US-FIN-098 — uma baixa sem conta bancária não tranca para sempre o arquivo do contador: a que não é
 * dinheiro fica fora, e a que é dinheiro usa o código informado uma vez no de-para.
 *
 * Pelas rotas da tela. Empresa 98 (própria) e 99 (vizinha), fictícias; março de 2031.
 *
 * @covers-us US-FIN-098
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requer MySQL (schema fin_*).');
    }
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    $this->biz = (int) $this->seededTenant()->id;
    $this->eu = $this->usuarioComPermissoes(['financeiro.relatorios.view'], $this->seededTenant());
    $this->actingAs($this->eu);
    $this->plano = (int) DB::table('fin_planos_conta')->insertGetId(['business_id' => $this->biz, 'codigo' => '3.1.01.991', 'nome' => 'ESC', 'tipo' => 'receita',
        'nivel' => 4, 'natureza' => 'credito', 'aceita_lancamento' => 1]);
    $this->banco = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz, 'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1',
        'account_id' => DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'ESC'.uniqid(), 'account_number' => '1']),
        'beneficiario_documento' => '0', 'beneficiario_razao_social' => 'ESC']);
    escDePara($this, [['plano_conta', $this->plano, '55'], ['conta_bancaria', $this->banco, '5']])->assertSessionHasNoErrors();
});

function escDePara(object $t, array $itens): \Illuminate\Testing\TestResponse
{
    return $t->put('/financeiro/exportacao-contabil/de-para', ['itens' => array_map(
        fn (array $i) => ['origem_tipo' => $i[0], 'origem_id' => $i[1], 'codigo' => $i[2]], $itens)]);
}

function escRecebido(object $t, float $valor, string $meio, ?int $banco): void
{
    $titulo = DB::table('fin_titulos')->insertGetId(['business_id' => $t->biz, 'numero' => 'ESC-'.substr(uniqid(), -8), 'tipo' => 'receber', 'status' => 'quitado',
        'cliente_descricao' => 'Cliente', 'valor_total' => $valor, 'valor_aberto' => 0, 'emissao' => '2031-03-05', 'vencimento' => '2031-03-05',
        'competencia_mes' => '2031-03', 'origem' => 'manual', 'plano_conta_id' => $t->plano, 'created_by' => $t->eu->id]);
    DB::table('fin_titulo_baixas')->insert(['business_id' => $t->biz, 'titulo_id' => $titulo, 'conta_bancaria_id' => $banco, 'valor_baixa' => $valor,
        'data_baixa' => '2031-03-05', 'meio_pagamento' => $meio, 'idempotency_key' => (string) Str::uuid(), 'created_by' => $t->eu->id, 'created_at' => now()]);
}

function escBaixar(object $t, string $layout = 'dominio'): \Illuminate\Testing\TestResponse
{
    return $t->getJson("/financeiro/exportacao-contabil/{$layout}?competencia=2031-03");
}

/** @return list<array{0: string, 1: string, 2: string}> débito, crédito e valor de cada lançamento do arquivo */
function escLancamentos(\Illuminate\Testing\TestResponse $r): array
{
    preg_match_all('/^\|6100\|[^|]*\|([^|]*)\|([^|]*)\|([^|]*)\|/m', (string) $r->getContent(), $m, PREG_SET_ORDER);

    return array_map(fn (array $l) => [$l[1], $l[2], $l[3]], $m);
}

it('US-FIN-098 · baixa de compensação (agrupamento, abatimento) fica fora e não tranca o mês', function () {
    escRecebido($this, 100, 'pix', $this->banco);
    escRecebido($this, 60, 'compensacao', null);
    escRecebido($this, 40, 'compensacao', $this->banco);

    // Só os 100,00 passaram pelo banco: débito no banco (5), crédito na receita (55).
    expect(escLancamentos(escBaixar($this)->assertOk()))->toBe([['5', '55', '100,00']]);
});

it('US-FIN-098 · retenção e recebimento sem conta pedem um código uma vez e o mês sai', function () {
    escRecebido($this, 100, 'pix', $this->banco);
    escRecebido($this, 5, 'retencao', null);
    escRecebido($this, 30, 'dinheiro', null);

    $faltas = escBaixar($this)->assertStatus(422)->json('pendencias');
    expect($faltas)->toHaveCount(2)->and($faltas[0])->toContain('imposto retido')->and($faltas[1])->toContain('sem conta informada');

    // As duas origens fixas entram pelo mesmo formulário de códigos.
    escDePara($this, [['retencao', 0, '71'], ['sem_conta', 0, '1']])->assertSessionHasNoErrors();
    $r = escBaixar($this)->assertOk();
    expect(escLancamentos($r))->toBe([['5', '55', '100,00'], ['71', '55', '5,00'], ['1', '55', '30,00']]);

    // Segundo caminho: 100,00 + 5,00 + 30,00 = 135,00, a soma das baixas do mês.
    $total = array_sum(array_map(fn (array $l) => (float) str_replace(',', '.', $l[2]), escLancamentos($r)));
    expect($total)->toBe((float) DB::table('fin_titulo_baixas')->where('business_id', $this->biz)->whereBetween('data_baixa', ['2031-03-01', '2031-03-31'])->sum('valor_baixa'))
        ->and(substr_count((string) escBaixar($this, 'alterdata')->assertOk()->getContent(), "\r\n"))->toBe(3);
});

it('US-FIN-098 · conta bancária sem código segue travando, e origem inventada é recusada', function () {
    escRecebido($this, 100, 'pix', $this->banco);
    escDePara($this, [['conta_bancaria', $this->banco, ''], ['sem_conta', 0, '1']])->assertSessionHasNoErrors();
    expect(escBaixar($this)->assertStatus(422)->json('pendencias.0'))->toContain('conta bancária sem código contábil');

    escDePara($this, [['qualquer', 0, '1']])->assertSessionHasErrors('itens.0.origem_tipo');
    escDePara($this, [['sem_conta', 7, '1']])->assertSessionHasErrors('itens.0.origem_id');
});

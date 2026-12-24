<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * US-FIN-098 — DRE: o que não tem classificação aparece, o período pedido é o somado, e o balanço de uma
 * data passada é o daquele dia.
 *
 * Pelas rotas da tela. Empresa 98 (própria) e 99 (vizinha), fictícias; meses de 2031 sem outro movimento.
 *
 * @covers-us US-FIN-098
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requer MySQL (schema fin_*).');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    $this->eu = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.relatorios.view'], $this->seededTenant());
    $this->actingAs($this->eu);
    $this->receita = dscPlano($this->biz, '3.1.01.981', 'receita');
});

function dscPlano(int $biz, string $codigo, string $tipo, array $extra = []): int
{
    return (int) DB::table('fin_planos_conta')->insertGetId($extra + ['business_id' => $biz, 'codigo' => $codigo, 'nome' => 'DSC '.$codigo, 'tipo' => $tipo,
        'nivel' => 4, 'natureza' => $tipo === 'receita' ? 'credito' : 'debito', 'aceita_lancamento' => 1, 'ativo' => 1, 'created_at' => now(), 'updated_at' => now()]);
}

function dscTitulo(object $t, string $tipo, float $valor, string $dia, array $extra = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId($extra + ['business_id' => $t->biz, 'numero' => 'DSC-'.substr(uniqid(), -8), 'tipo' => $tipo,
        'status' => 'aberto', 'cliente_descricao' => 'DSC', 'valor_total' => $valor, 'valor_aberto' => $valor, 'emissao' => $dia, 'vencimento' => $dia,
        'competencia_mes' => substr($dia, 0, 7), 'origem' => 'manual', 'created_by' => $t->eu->id, 'created_at' => now(), 'updated_at' => now()]);
}

function dscBaixa(object $t, int $titulo, float $valor, string $dia, ?int $estornoDe = null): int
{
    return (int) DB::table('fin_titulo_baixas')->insertGetId(['business_id' => $t->biz, 'titulo_id' => $titulo, 'valor_baixa' => $valor, 'data_baixa' => $dia,
        'meio_pagamento' => 'pix', 'idempotency_key' => (string) Str::uuid(), 'estorno_de_id' => $estornoDe, 'created_by' => $t->eu->id, 'created_at' => now()]);
}

function dscProps(object $t, string $consulta, array $props): array
{
    $manifesto = public_path('build-inertia/manifest.json');
    $r = $t->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1',
        'X-Inertia-Partial-Data' => implode(',', $props), 'X-Inertia-Partial-Component' => 'Financeiro/Dre/Index'])
        ->get('/financeiro/dre?'.$consulta)->assertOk();
    $t->flushHeaders();

    return $r->json('props');
}

function dscLinha(array $dre, string $rotulo): ?array
{
    return collect($dre['linhas'])->first(fn (array $l) => str_starts_with($l['label'], $rotulo));
}

it('US-FIN-098 · lançamento sem classificação aparece fora do resultado, sem mudar o resultado', function () {
    dscTitulo($this, 'receber', 1000, '2031-05-10', ['plano_conta_id' => $this->receita]);
    // Fora: 800,00 a pagar sem conta + 50,00 a pagar numa conta do ativo = 850,00 em 2; 30,00 a receber em 1.
    dscTitulo($this, 'pagar', 800, '2031-05-10');
    dscTitulo($this, 'pagar', 50, '2031-05-11', ['plano_conta_id' => dscPlano($this->biz, '1.2.981', 'ativo')]);
    dscTitulo($this, 'receber', 30, '2031-05-12');
    // Conta marcada "fora" no de-para foi decisão; cancelado e outra empresa não contam.
    dscTitulo($this, 'pagar', 7, '2031-05-13', ['plano_conta_id' => dscPlano($this->biz, '1.2.982', 'ativo', ['dre_linha' => 'fora'])]);
    dscTitulo($this, 'pagar', 9, '2031-05-13', ['status' => 'cancelado']);
    dscTitulo((object) ['biz' => $this->vizinha, 'eu' => $this->eu], 'pagar', 11, '2031-05-13');

    $d = dscProps($this, 'anchor=2031-05', ['meta', 'linhas']);
    expect($d['meta']['fora_do_resultado'])->toEqual(['receber' => 30, 'pagar' => 850, 'qtd' => 3])
        ->and(dscLinha($d, 'Sem classificação, fora do resultado: 2 lançamentos a pagar')['v'])->toEqual(-850)
        ->and(dscLinha($d, 'Sem classificação, fora do resultado: 1 lançamento a receber')['v'])->toEqual(30)
        ->and(dscLinha($d, 'Resultado operacional')['v'])->toEqual(1000);

    // Sai também na planilha que vai para o contador; mês todo classificado não ganha linha.
    expect($this->get('/financeiro/dre/export-csv?anchor=2031-05')->streamedContent())->toContain('2 lançamentos a pagar')->toContain('-850,00')
        ->and(dscLinha(dscProps($this, 'anchor=2031-06', ['linhas']), 'Sem classificação'))->toBeNull();
});

it('US-FIN-098 · trimestre, ano e 12 meses somam o período inteiro e comparam com o anterior', function () {
    // Um valor por mês, potência de dois: a soma diz quais meses entraram.
    foreach (['2031-01' => 1, '2031-02' => 2, '2031-03' => 4, '2031-04' => 8, '2031-05' => 16, '2031-06' => 32, '2030-07' => 64, '2030-06' => 128, '2031-12' => 256] as $mes => $v) {
        dscTitulo($this, 'receber', $v, $mes.'-10', ['plano_conta_id' => $this->receita]);
    }
    $bruta = function (string $periodo): array {
        $d = dscProps($this, "periodo={$periodo}&anchor=2031-06", ['meta', 'linhas']);
        $l = dscLinha($d, 'Receita operacional bruta');

        return [(int) $l['v'], (int) $l['prev'], $d['meta']['periodo_label'], $d['meta']['periodo_label_prev']];
    };

    expect($bruta('mes'))->toBe([32, 16, 'Junho 2031', 'Maio 2031'])
        // abr + mai + jun = 8 + 16 + 32; antes, jan + fev + mar = 1 + 2 + 4.
        ->and($bruta('trimestre'))->toBe([56, 7, 'Abril 2031 a Junho 2031', 'Janeiro 2031 a Março 2031'])
        // 2031 inteiro: 1 + 2 + 4 + 8 + 16 + 32 + 256; 2030: 64 + 128.
        ->and($bruta('ano'))->toBe([319, 192, 'Ano 2031', 'Ano 2030'])
        // jul/2030 a jun/2031: 63 + 64; antes, jul/2029 a jun/2030: 128.
        ->and(array_slice($bruta('12m'), 0, 2))->toBe([127, 128]);
});

it('US-FIN-098 · o balanço de uma data passada mostra o que estava aberto e o saldo daquele dia', function () {
    $this->travelTo('2031-08-20 10:00:00');
    $balanco = fn (string $dia) => dscProps($this, 'aba=balanco&anchor_data='.$dia, ['balanco'])['balanco'];
    [$antes, $hojeAntes] = [$balanco('2031-06-30'), $balanco('2031-08-20')];

    // Em 30/06: 1.000,00 com 300,00 já pagos = 700,00 abertos (os outros 700,00 entraram em julho).
    $t = dscTitulo($this, 'receber', 1000, '2031-06-10', ['status' => 'quitado', 'valor_aberto' => 0]);
    dscBaixa($this, $t, 300, '2031-06-20');
    dscBaixa($this, $t, 700, '2031-07-05');
    // Pago em junho e estornado em julho: em 30/06 estava pago; hoje deve 90,00.
    $e = dscTitulo($this, 'pagar', 90, '2031-06-10');
    dscBaixa($this, $e, -90, '2031-07-02', dscBaixa($this, $e, 90, '2031-06-15'));
    dscTitulo($this, 'pagar', 40, '2031-06-30');                     // aberto nos dois dias
    dscTitulo($this, 'receber', 888, '2031-08-01');                  // emitido depois
    dscTitulo($this, 'receber', 77, '2031-06-01', ['status' => 'quitado', 'valor_aberto' => 0]); // quitado sem baixa registrada
    // Conta: 500,00 hoje; depois de 30/06 entraram 200,00 e saíram 50,00 => 350,00 no dia.
    $conta = fn (float $saldo) => (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz, 'banco_codigo' => '001', 'agencia' => '1', 'carteira' => '1',
        'account_id' => DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'DSC'.uniqid(), 'account_number' => '1']),
        'beneficiario_documento' => '0', 'beneficiario_razao_social' => 'DSC', 'saldo_cached' => $saldo]);
    $comExtrato = $conta(500);
    foreach ([['2031-06-15', 'C', 1], ['2031-07-10', 'C', 200], ['2031-07-11', 'D', 50]] as [$dia, $tipo, $valor]) {
        DB::table('fin_extrato_lancamentos')->insert(['business_id' => $this->biz, 'conta_bancaria_id' => $comExtrato, 'data' => $dia, 'valor' => $valor, 'tipo' => $tipo,
            'descricao' => 'x', 'idempotency_key' => uniqid('dsc', true), 'raw_payload' => '{}']);
    }
    $conta(6000); // sem extrato: não há como saber o saldo de junho

    $d = $balanco('2031-06-30');
    $dif = fn (array $depois, array $base, string $grupo, string $campo) => round($depois[$grupo][$campo] - $base[$grupo][$campo], 2);
    expect($dif($d, $antes, 'ativo_circulante', 'contas_a_receber'))->toBe(700.0)
        ->and($dif($d, $antes, 'passivo_circulante', 'contas_a_pagar'))->toBe(40.0)
        ->and($dif($d, $antes, 'ativo_circulante', 'saldo_bancos'))->toBe(350.0)
        ->and($d['meta']['contas_sem_saldo_na_data'] - $antes['meta']['contas_sem_saldo_na_data'])->toBe(1)
        ->and($d['equacao_ok'])->toBeTrue();

    // Hoje segue como era: 888,00 a receber, 90,00 + 40,00 a pagar, 500,00 + 6.000,00 no banco.
    $h = $balanco('2031-08-20');
    expect($dif($h, $hojeAntes, 'ativo_circulante', 'contas_a_receber'))->toBe(888.0)
        ->and($dif($h, $hojeAntes, 'passivo_circulante', 'contas_a_pagar'))->toBe(130.0)
        ->and($dif($h, $hojeAntes, 'ativo_circulante', 'saldo_bancos'))->toBe(6500.0)
        ->and($h['meta']['contas_sem_saldo_na_data'])->toBe(0);
});

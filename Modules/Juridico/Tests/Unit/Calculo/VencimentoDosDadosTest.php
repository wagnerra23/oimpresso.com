<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-009

use Illuminate\Support\Facades\Artisan;
use Modules\Juridico\Services\Calculo\Tabelas;
use Modules\Juridico\Services\Calculo\VencimentoDosDados;

uses(Tests\TestCase::class);

/**
 * Vigia dos dados oficiais do cálculo: índice do MPS, teto, salário mínimo e tábua do IBGE. Usa uma pasta de dados
 * fictícia (fixture) para o resultado não mudar quando os dados reais forem atualizados todo mês.
 */
function juridicoCalculoPastaFicticia(): string
{
    $dir = sys_get_temp_dir().'/juridico-calculo-'.bin2hex(random_bytes(4));
    @mkdir($dir);
    $arq = static fn (string $nome, string $php) => file_put_contents("{$dir}/{$nome}.php", "<?php\nreturn {$php};\n");
    // tabela oficial até 2026-11; INPC até 2026-10 → cobre benefício com início até 2026-11
    $arq('correcao_oficial', "['tabelas' => ['2026-11' => ['fonte' => 'fixture', 'fatores' => ['2026-10' => 1.0022]]]]");
    $arq('indices_correcao', "['mensal' => ['2026-09' => [0.82, 'INPC'], '2026-10' => [0.22, 'INPC']]]");
    $arq('teto_e_minimo', "['teto' => ['2025-01' => 8157.41, '2026-01' => 8475.55], 'salario_minimo' => ['2025-01' => 1518.00, '2026-01' => 1621.00]]");
    $arq('tabuas_mortalidade', "['tabuas' => [2025 => [60 => 22.7]]]"); // cobre até 2027-11-30

    return $dir;
}

function juridicoCalculoSituacoes(string $data): array
{
    $itens = (new VencimentoDosDados(new Tabelas(juridicoCalculoPastaFicticia())))->verificar(new DateTimeImmutable($data));

    return array_combine(['indice', 'teto', 'minimo', 'tabua'], array_column($itens, 'situacao'));
}

it('CALC-V1 · tudo em dia no meio do mês coberto', function () {
    expect(juridicoCalculoSituacoes('2026-11-10'))->toBe(['indice' => 'ok', 'teto' => 'ok', 'minimo' => 'ok', 'tabua' => 'ok']);
});

it('CALC-V2 · índice: falta o mês corrente → aviso até o dia 20, vencido depois; dois meses atrás → vencido', function () {
    expect(juridicoCalculoSituacoes('2026-12-04')['indice'])->toBe('aviso')
        ->and(juridicoCalculoSituacoes('2026-12-21')['indice'])->toBe('vencido')
        ->and(juridicoCalculoSituacoes('2027-01-10')['indice'])->toBe('vencido')
        ->and(juridicoCalculoSituacoes('2026-11-28')['indice'])->toBe('aviso'); // virada do mês chegando
});

it('CALC-V3 · teto e mínimo: sem o reajuste do ano → aviso até 20/jan, vencido depois (o cálculo não falharia sozinho)', function () {
    expect(juridicoCalculoSituacoes('2027-01-10'))->toMatchArray(['teto' => 'aviso', 'minimo' => 'aviso'])
        ->and(juridicoCalculoSituacoes('2027-01-25'))->toMatchArray(['teto' => 'vencido', 'minimo' => 'vencido']);
});

it('CALC-V4 · tábua: aviso 30 dias antes de 30/11 do 2º ano seguinte, vencida depois', function () {
    expect(juridicoCalculoSituacoes('2027-10-15')['tabua'])->toBe('ok')
        ->and(juridicoCalculoSituacoes('2027-11-05')['tabua'])->toBe('aviso')
        ->and(juridicoCalculoSituacoes('2027-12-01')['tabua'])->toBe('vencido');
});

it('CALC-V5 · o pior estado manda e cada item diz como resolver', function () {
    $itens = (new VencimentoDosDados(new Tabelas(juridicoCalculoPastaFicticia())))->verificar(new DateTimeImmutable('2027-01-25'));

    expect(VencimentoDosDados::pior($itens))->toBe('vencido')
        ->and(array_filter(array_column($itens, 'como_resolver'), fn ($t) => $t === ''))->toBe([]);
});

it('CALC-V6 · comando juridico:calculo-dados sai 1 com dado vencido e 0 com tudo em dia (dados reais, datas estáveis)', function () {
    // 2026-11-10: dados reais de 2026-12-04 cobrem esse mês inteiro; 2099: sempre vencido.
    expect(Artisan::call('juridico:calculo-dados', ['--data' => '2026-11-10', '--sem-alerta' => true]))->toBe(0)
        ->and(Artisan::call('juridico:calculo-dados', ['--data' => '2099-06-01', '--sem-alerta' => true]))->toBe(1);
});

it('CALC-V7 · conferência do CNIS aponta pendência, mês abaixo do mínimo pós-EC 103 e vínculo sem fim, sem mudar valor', function () {
    $dir = juridicoCalculoPastaFicticia();
    file_put_contents("{$dir}/teto_e_minimo.php", "<?php\nreturn ['teto' => ['2019-01' => 5839.45], 'salario_minimo' => ['2019-01' => 998.00, '2020-01' => 1045.00]];\n");
    $vinculos = [
        ['seq' => 1, 'inicio' => '2010-01-01', 'fim' => '2018-12-31', 'pendente' => true, 'indicadores' => ['PEXT', 'IREM-INDPEND'], 'beneficio' => false],
        ['seq' => 2, 'inicio' => '2019-01-01', 'fim' => null, 'pendente' => false, 'indicadores' => [], 'beneficio' => false],
        ['seq' => 3, 'inicio' => '2015-01-01', 'fim' => null, 'pendente' => true, 'indicadores' => ['PBEN'], 'beneficio' => true], // benefício fica fora
    ];
    $remuneracoes = ['2019-10' => 500.00, '2019-11' => 900.00, '2020-01' => 1045.00, '2020-02' => 1000.00, '2021-05' => 800.00];

    $a = (new \Modules\Juridico\Services\Calculo\ConferenciaDoCnis(new Tabelas($dir)))->alertas($vinculos, $remuneracoes, '2021-05-10');
    $porTipo = array_column($a, 'onde', 'tipo');

    expect(array_keys($porTipo))->toBe(['pendencia_cnis', 'abaixo_do_minimo', 'sem_data_fim'])
        ->and($porTipo['pendencia_cnis'])->toBe(['seq 1 (PEXT)'])
        // 2019-10 é antes da EC 103; 2021-05 é o mês da referência (fora); 2020-01 igual ao mínimo conta.
        ->and($porTipo['abaixo_do_minimo'])->toBe(['2019-11', '2020-02'])
        ->and($porTipo['sem_data_fim'])->toBe(['seq 2 (desde 2019-01-01)']);
});

it('CALC-V8 · CNIS limpo não gera alerta', function () {
    $a = (new \Modules\Juridico\Services\Calculo\ConferenciaDoCnis(new Tabelas(juridicoCalculoPastaFicticia())))
        ->alertas([['seq' => 1, 'inicio' => '2010-01-01', 'fim' => '2020-12-31', 'pendente' => false, 'indicadores' => [], 'beneficio' => false]], ['2026-03' => 2000.0], '2026-11-10');

    expect($a)->toBe([]);
});

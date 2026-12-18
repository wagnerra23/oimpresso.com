<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-009

use Modules\Direitos\Services\SimuladorLc142;
use Modules\Juridico\Services\Calculo\CalculadoraPrevidenciaria;
use Modules\Juridico\Services\Calculo\DadoOficialAusente;
use Modules\Juridico\Services\Calculo\RendaMensalInicial;
use Modules\Juridico\Services\Calculo\Tabelas;

uses(Tests\TestCase::class);

/**
 * Propriedades do cálculo (US-JURIDICO-009): RMI nunca abaixo do piso nem acima do teto; a regra de 100% nunca
 * abaixo da de 60%+2% para o mesmo SB enquanto o coeficiente não passa de 100% (a EC 103 não limita o coeficiente:
 * acima de 40 anos H / 35 M a regra de 60%+2% passa — CALC-25); dado oficial ausente faz o cálculo falhar dizendo
 * qual; memória de cálculo presente; nenhum texto promete resultado.
 */
it('CALC-P1 · piso ≤ RMI ≤ teto e 100% ≥ 60%+2% (até 40 anos H / 35 M) em 1.000 sorteios', function () {
    $renda = new RendaMensalInicial(new Tabelas());
    mt_srand(20261204);
    for ($i = 0; $i < 1000; $i++) {
        $dib = sprintf('%d-%02d-01', mt_rand(2020, 2026), mt_rand(1, 12));
        $sb = mt_rand(100, 2000000) / 100;
        $sexo = mt_rand(0, 1) ? 'M' : 'F';
        $dias = mt_rand(0, 45 * 365);
        $c = $renda->coeficienteEc103($sexo, $dias)['coeficiente'];
        $r60 = $renda->rmi($sb, $c, $dib);
        $r100 = $renda->rmi($sb, 1.0, $dib);
        expect($r60['rmi'])->toBeGreaterThanOrEqual($r60['piso'])->toBeLessThanOrEqual($r60['teto']);
        if (intdiv($dias, 365) <= ($sexo === 'M' ? 40 : 35)) {
            expect($r100['rmi'])->toBeGreaterThanOrEqual($r60['rmi']);
        }
    }
});

it('CALC-P2 · falta de dado oficial (tábua, índice, teto) falha dizendo qual dado falta', function () {
    $t = new Tabelas();
    expect(fn () => $t->expectativaSobrevida('2017-06-01', 55))->toThrow(DadoOficialAusente::class, 'Tábua Completa de Mortalidade IBGE 2015');
    expect(fn () => $t->fatorCorrecao('2026-10', '2027-03'))->toThrow(DadoOficialAusente::class, 'índice de correção');
    expect(fn () => $t->teto('1990-01'))->toThrow(DadoOficialAusente::class, 'teto do RGPS');
});

it('CALC-P2b · tábuas do IBGE de 2018 a 2025 completas de 40 a 80 anos, na vigência certa', function () {
    $t = new Tabelas();
    // Tábua do ano A vale de 01/12/(A+1) a 30/11/(A+2). Valores das publicações oficiais (ver cabeçalho do arquivo).
    expect($t->expectativaSobrevida('2021-06-01', 55))->toBe(['es' => 26.7, 'tabua' => 2019])
        ->and($t->expectativaSobrevida('2021-12-01', 60))->toBe(['es' => 22.8, 'tabua' => 2020])
        ->and($t->expectativaSobrevida('2022-12-01', 60))->toBe(['es' => 23.0, 'tabua' => 2021])
        ->and($t->expectativaSobrevida('2024-12-01', 40))->toBe(['es' => 39.6, 'tabua' => 2023])
        ->and($t->expectativaSobrevida('2026-12-04', 80))->toBe(['es' => 9.1, 'tabua' => 2025]);
});

it('CALC-P2c · correção pela tabela oficial do MPS: DIB da tabela, DIB anterior pelo encadeamento oficial', function () {
    $t = new Tabelas();
    // Tabela de novembro/2026 (Portaria MPS 1.624/2026), transcrita em correcao_oficial.php.
    expect($t->fatorCorrecao('1994-07', '2026-11')['fator'])->toBe(12.059403)
        // DIB 10/2026: a Portaria MPS 1.458/2026 publica 12,032931 para 07/1994 — sai do encadeamento F(c)/F(DIB).
        ->and($t->fatorCorrecao('1994-07', '2026-10')['fator'])->toBe(12.032931)
        // 02/2008: a tabela oficial usa 0,51% (o INPC publicado é 0,48%).
        ->and($t->fatorCorrecao('2008-02', '2008-03')['fator'])->toBe(1.0051)
        // Meses negativos do IGP-DI de 1998 ficam zerados na tabela oficial: 07/1998 a 11/1998 sem correção.
        ->and($t->fatorCorrecao('1998-07', '1998-12')['fator'])->toBe(1.0)
        ->and($t->fatorCorrecao('2026-10', '2026-11')['fonte'])->toContain('Portaria MPS nº 1.624');
});

it('CALC-P2d · tabela de dezembro/2026 (Portaria MPS 1.739) e encadeamento pela primeira tabela posterior à DIB', function () {
    $t = new Tabelas();
    // DIB 12/2026 usa a própria tabela: 07/1994 = 12,108847 (= 12,059403 de novembro × 1,0041).
    expect($t->fatorCorrecao('1994-07', '2026-12')['fator'])->toBe(12.108847)
        ->and($t->fatorCorrecao('2026-11', '2026-12')['fator'])->toBe(1.0041)
        ->and($t->fatorCorrecao('2026-11', '2026-12')['fonte'])->toContain('Portaria MPS nº 1.739')
        // DIB 10/2026, competência 09/1994: a Portaria 1.458/2026 publica 10,755979. Encadeado pela tabela de
        // novembro sai 10,755979; pela de dezembro (a mais recente) sairia 10,755980.
        ->and($t->fatorCorrecao('1994-09', '2026-10')['fator'])->toBe(10.755979)
        ->and($t->fatorCorrecao('1994-09', '2026-10')['fonte'])->toContain('Portaria MPS nº 1.624');
});

it('CALC-P3 · o cálculo completo traz memória (salários corrigidos, média, coeficiente) e aviso sem promessa', function () {
    $salarios = [];
    for ($a = 1995; $a <= 2026; $a++) {
        for ($m = 1; $m <= 12; $m++) {
            if (sprintf('%d-%02d', $a, $m) < '2026-06') {
                $salarios[sprintf('%d-%02d', $a, $m)] = 1000 + ($a - 1995) * 120;
            }
        }
    }
    $r = (new CalculadoraPrevidenciaria(new Tabelas(), new SimuladorLc142()))->calcular([
        'sexo' => 'F', 'nascimento' => '1965-03-10', 'referencia' => '2026-06-15', 'periodos' => [['inicio' => '1995-01-01', 'fim' => null]], 'salarios' => $salarios,
    ]);
    $linha = $r['valores']['salario_de_beneficio']['memoria']['linhas'][0];

    expect($r['regras']['art16']['cumpre'])->toBeTrue()
        ->and($r['regras']['art15']['data_cumprimento'])->toBe('2026-08-01')
        ->and($linha)->toHaveKeys(['competencia', 'nominal', 'teto', 'limitado', 'fator', 'corrigido'])
        ->and($r['valores']['por_regra']['art16']['passos'])->not->toBeEmpty()
        ->and($r['valores']['por_regra']['art16']['rmi'])->toBeGreaterThan(0.0)
        ->and($r['aviso'])->toContain('confere e assina')
        ->and(mb_strtolower(json_encode($r, JSON_UNESCAPED_UNICODE)))->not->toContain('garantido')->not->toContain('com certeza');
});

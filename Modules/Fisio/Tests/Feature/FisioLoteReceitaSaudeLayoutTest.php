<?php

declare(strict_types=1);
// @covers-us US-FISIO-024
// Cobre UC-FFI-08 (Fisio/Fiscal/Index.casos.md) na parte que não usa banco: o arquivo no leiaute oficial.

use Modules\Fisio\Services\Fiscal\LoteReceitaSaude;

uses(Tests\TestCase::class);

/**
 * Leiaute do lote do Receita Saúde: manual "Receita Saúde — Orientações para emissão do Recibo" v2.1
 * (RFB, outubro de 2025), pergunta 24. Sem banco: roda local e no CI.
 * CPFs sintéticos (repetição de dígito), nunca de pessoa real.
 */
function lrsCpf(string $d): string
{
    return str_repeat($d, 11);
}

it('UC-FFI-08 · a linha leva os 16 campos do manual v2.1, na ordem, separados por ponto e vírgula', function () {
    $linha = LoteReceitaSaude::linha('2026-12-15 10:30:00', '150.0000', lrsCpf('1'), lrsCpf('2'), lrsCpf('3'), '231', 'CREFITO 18341-F');

    $campos = explode(';', $linha);
    expect($campos)->toHaveCount(16)
        ->and($campos)->toBe([
            '15/12/2026', 'R01.001.001', '231', '150,00', '', 'Sessao de fisioterapia em 15/12/2026', 'PF',
            lrsCpf('1'), lrsCpf('2'), '', '', '', '', 'S', lrsCpf('3'), 'CREFITO 18341-F',
        ]);
});

it('UC-FFI-08 · o valor só muda de formato: vírgula decimal, sem milhar, sem arredondar', function () {
    expect(LoteReceitaSaude::valor('150.0000'))->toBe('150,00')
        ->and(LoteReceitaSaude::valor('1234.5'))->toBe('1234,50')
        ->and(LoteReceitaSaude::valor('80'))->toBe('80,00')
        ->and(LoteReceitaSaude::valor('99999999999.99'))->toBe('99999999999,99');

    expect(fn () => LoteReceitaSaude::valor('10.005'))->toThrow(InvalidArgumentException::class, 'fração de centavo')
        ->and(fn () => LoteReceitaSaude::valor('0.0000'))->toThrow(InvalidArgumentException::class, 'maior que zero')
        ->and(fn () => LoteReceitaSaude::valor('100000000000.00'))->toThrow(InvalidArgumentException::class, 'máximo')
        ->and(fn () => LoteReceitaSaude::valor('-5.00'))->toThrow(InvalidArgumentException::class);
});

it('UC-FFI-08 · texto livre sai em ASCII, sem o separador, e o registro corta em 15', function () {
    $linha = LoteReceitaSaude::linha('2026-12-15', '90.00', lrsCpf('1'), lrsCpf('1'), lrsCpf('3'), '232', "Créfito;10\n123456789-ÇÃ");
    $campos = explode(';', $linha);

    expect($campos)->toHaveCount(16)
        ->and($campos[5])->toBe('Sessao de terapia ocupacional em 15/12/2026')
        ->and($campos[15])->toBe('Crefito 10 1234')
        ->and(mb_check_encoding($linha, 'ASCII'))->toBeTrue();
});

it('UC-FFI-08 · o arquivo tem uma linha por recibo, sem cabeçalho, em CRLF', function () {
    $pg = fn (string $dia, string $valor, string $cpf) => ['paid_on' => $dia, 'valor' => $valor, 'cpf' => $cpf];
    $csv = LoteReceitaSaude::csv([
        $pg('2026-12-15 08:00:00', '150.0000', lrsCpf('4')),
        $pg('2026-12-15 09:00:00', '120.0000', lrsCpf('5')),
        $pg('2026-12-15 10:00:00', '90.5000', lrsCpf('6')),
    ], lrsCpf('3'), '231', null);

    $linhas = explode("\r\n", rtrim($csv, "\r\n"));
    expect($linhas)->toHaveCount(3)
        ->and(str_ends_with($csv, "\r\n"))->toBeTrue()
        ->and(substr($linhas[0], 0, 11))->toBe('15/12/2026;')
        ->and(explode(';', $linhas[2])[3])->toBe('90,50')
        // Pagador e beneficiário: o paciente é o contato da venda.
        ->and(explode(';', $linhas[1])[7])->toBe(lrsCpf('5'))->and(explode(';', $linhas[1])[8])->toBe(lrsCpf('5'))
        ->and(explode(';', $linhas[0])[15])->toBe('');
});

it('UC-FFI-08 · recusa o que o Receita Saúde recusaria: CPF do profissional, ocupação, mais de 1000 linhas, anos diferentes', function () {
    $um = [['paid_on' => '2026-12-15', 'valor' => '10.00', 'cpf' => lrsCpf('4')]];

    expect(fn () => LoteReceitaSaude::csv($um, '123', '231', null))->toThrow(InvalidArgumentException::class, '11 dígitos')
        ->and(fn () => LoteReceitaSaude::csv($um, lrsCpf('3'), '225', null))->toThrow(InvalidArgumentException::class, 'Ocupação')
        ->and(fn () => LoteReceitaSaude::csv(array_fill(0, 1001, $um[0]), lrsCpf('3'), '231', null))->toThrow(InvalidArgumentException::class, '1000')
        ->and(fn () => LoteReceitaSaude::csv([$um[0], ['paid_on' => '2027-01-02', 'valor' => '10.00', 'cpf' => lrsCpf('4')]], lrsCpf('3'), '231', null))
        ->toThrow(InvalidArgumentException::class, 'mesmo ano');
    expect(LoteReceitaSaude::csv(array_fill(0, 1000, $um[0]), lrsCpf('3'), '231', null))->toContain('R01.001.001');
});

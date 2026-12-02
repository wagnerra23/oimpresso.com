<?php

declare(strict_types=1);
// @covers-us US-FISIO-088
// @covers-us US-FISIO-090
// Cobre UC-FDC-12 e UC-FDC-14 na parte pura (memory/requisitos/Fisio/_telas/documentos-da-clinica.casos.md).

use Illuminate\Validation\ValidationException;
use Modules\Fisio\Services\Documentos\AssinaturaPdf;
use Modules\Fisio\Services\Documentos\ModelosDeDocumento as M;

// A app sobe (ValidationException usa o validador), sem banco.
uses(Tests\TestCase::class);

/**
 * Campos do modelo e nome do titular, sem banco: o que a clínica escreve no texto vira campo com
 * tipo, o valor conferido entra no lugar do campo, e o CPF do e-CPF não vai para o papel.
 */
it('UC-FDC-12 · lê os campos do texto na ordem, sem repetir, com tipo texto, data ou escolha', function () {
    $campos = M::campos('A {{Local}} b {{Retorno | data}} c {{Turno|manhã; tarde ;manhã}} d {{Local}} {paciente}');
    expect($campos)->toBe([
        ['rotulo' => 'Local', 'tipo' => 'texto', 'opcoes' => []],
        ['rotulo' => 'Retorno', 'tipo' => 'data', 'opcoes' => []],
        ['rotulo' => 'Turno', 'tipo' => 'escolha', 'opcoes' => ['manhã', 'tarde']],
    ]);
    expect(M::campos('Sem campos, só {paciente}.'))->toBe([]);
    expect(M::erroDosCampos('{{Turno|só uma}}'))->toContain('duas opções')
        ->and(M::erroDosCampos(implode(' ', array_map(fn ($n) => "{{C{$n}}}", range(1, 11)))))->toContain('até 10')
        ->and(M::erroDosCampos('{{Local}} {{Turno|a;b}}'))->toBeNull();
});

it('UC-FDC-12 · preenche os campos conferidos; data vira dd/mm/aaaa; chaves do valor saem; erro por campo', function () {
    $texto = 'Retorno em {{Retorno|data}}, turno {{Turno|manhã;tarde}}, local {{Local}}, {{Local}}.';
    expect(M::preencherCampos($texto, ['2026-12-04', 'tarde', 'Sala {x}']))->toBe('Retorno em 04/12/2026, turno tarde, local Sala x, Sala x.');
    expect(M::preencherCampos('Sem campos.', []))->toBe('Sem campos.');

    try {
        M::preencherCampos($texto, ['04/12/2026', 'noite', '']);
        $this->fail('deveria recusar');
    } catch (ValidationException $e) {
        expect(array_keys($e->errors()))->toBe(['campos.0', 'campos.1', 'campos.2']);
    }
});

it('UC-FDC-14 · o nome do titular tira o CPF do CN do e-CPF; CN de empresa fica como está', function () {
    expect(AssinaturaPdf::nomeDoTitular('MARIA FISIO TESTE:00000000191'))->toBe('MARIA FISIO TESTE')
        ->and(AssinaturaPdf::nomeDoTitular('CLINICA FIXTURE LTDA'))->toBe('CLINICA FIXTURE LTDA')
        ->and(AssinaturaPdf::nomeDoTitular('EMPRESA X LTDA:12345678000195'))->toBe('EMPRESA X LTDA')
        ->and(AssinaturaPdf::nomeDoTitular(''))->toBeNull();
});

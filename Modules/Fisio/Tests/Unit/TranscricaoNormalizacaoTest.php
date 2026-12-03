<?php

declare(strict_types=1);
// @covers-us US-FISIO-063
// Cobre, na regra pura, UC-FER-22 e UC-FER-23 (memory/requisitos/Fisio/_telas/exames-e-receitas.casos.md).

use Modules\Fisio\Ai\Agents\TranscricaoDocumentoAgent;
use Modules\Fisio\Services\TranscricaoDocumentos;

/**
 * Normalização do que a IA devolve, antes de gravar `suggested` — regra PURA (static), sem DB nem
 * modelo: roda em qualquer lane, inclusive sqlite. Defeitos vistos em produção em 2026-12-02:
 * a string "null" em dose e frequência aparecendo na tela, e a data "Emissão: 21/12/2023 - 12:46:12"
 * perdida porque só AAAA-MM-DD passava.
 */
function utnReceita(array $med, mixed $data = '2026-11-03'): array
{
    return TranscricaoDocumentos::limpar(TranscricaoDocumentoAgent::RECEITA, [
        'data' => $data, 'medico' => 'Dra. Fixture', 'crm' => 'CRM-SC 00000', 'medicamentos' => [$med],
    ]);
}

it('UC-FER-22 · "null", "None", "N/A", "-" e vazio viram null de verdade em dose e frequência', function (string $vazio) {
    $r = utnReceita(['nome' => 'Pregabalina', 'dose' => $vazio, 'frequencia' => "  {$vazio}  "]);

    expect($r['medicamentos'][0])->toBe(['nome' => 'Pregabalina', 'dose' => null, 'frequencia' => null]);
})->with(['null', 'NULL', 'None', 'N/A', 'n/a', '-', '—', '', '   ', 'undefined']);

it('UC-FER-22 · o texto "null" também não passa em médico, CRM, exame e conclusão; medicamento sem nome sai', function () {
    $r = TranscricaoDocumentos::limpar(TranscricaoDocumentoAgent::RECEITA, [
        'data' => 'null', 'medico' => 'None', 'crm' => 'N/A',
        'medicamentos' => [['nome' => 'null', 'dose' => '50 mg', 'frequencia' => null]],
    ]);
    expect($r)->toBe(['data' => null, 'medico' => null, 'crm' => null, 'medicamentos' => []]);

    $e = TranscricaoDocumentos::limpar(TranscricaoDocumentoAgent::EXAME, ['data' => null, 'tipo_exame' => 'null', 'conclusao' => '-']);
    expect($e)->toBe(['data' => null, 'tipo_exame' => null, 'conclusao' => null]);
});

it('UC-FER-22 · valor de verdade continua igual (não confunde "Nalgésico" nem "1 cp" com vazio)', function () {
    $r = utnReceita(['nome' => 'Nalgésico', 'dose' => '1 cp', 'frequencia' => 'de 8 em 8 horas']);

    expect($r['medicamentos'][0])->toBe(['nome' => 'Nalgésico', 'dose' => '1 cp', 'frequencia' => 'de 8 em 8 horas']);
});

it('UC-FER-23 · data aceita AAAA-MM-DD, dd/mm/aaaa e dd/mm/aaaa hh:mm e grava AAAA-MM-DD', function (string $papel, ?string $esperado) {
    expect(utnReceita(['nome' => 'Pregabalina'], $papel)['data'])->toBe($esperado)
        ->and(TranscricaoDocumentos::data($papel))->toBe($esperado);
})->with([
    'ISO' => ['2023-12-21', '2023-12-21'],
    'ISO com hora' => ['2023-12-21 12:46:12', '2023-12-21'],
    'dd/mm/aaaa' => ['21/12/2023', '2023-12-21'],
    'emissão do caso real' => ['21/12/2023 - 12:46:12', '2023-12-21'],
    'dd/mm/aaaa hh:mm' => ['21/12/2023 12:46', '2023-12-21'],
    'dia e mês com 1 dígito' => ['3/2/2024', '2024-02-03'],
    'com pontos' => ['21.12.2023', '2023-12-21'],
    'dia inexistente' => ['31/02/2024', null],
    'sem ano' => ['21/12', null],
    'texto' => ['dezembro de 2023', null],
]);

it('UC-FER-23 · as instruções do agente dizem onde está a data e separam dose de frequência', function () {
    $instrucoes = (string) (new TranscricaoDocumentoAgent(TranscricaoDocumentoAgent::RECEITA))->instructions();

    expect($instrucoes)->toContain('Emissão')
        ->toContain('rodapé')
        ->toContain('dd/mm/aaaa hh:mm')
        ->toContain('dose = QUANTIDADE e UNIDADE')
        ->toContain('frequencia = QUANDO e COMO')
        ->toContain('nunca o texto "null"');
});

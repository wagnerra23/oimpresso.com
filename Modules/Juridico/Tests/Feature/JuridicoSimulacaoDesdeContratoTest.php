<?php

declare(strict_types=1);
// @covers-us US-ASSOC-038

use Modules\Juridico\Services\Cnis\LeitorCnis;
use Modules\Juridico\Services\SimulacaoDoCaso;
use Modules\Juridico\Tests\Support\CnisFixture;
use Carbon\CarbonImmutable;

uses(Tests\TestCase::class);

/**
 * Conta da LC 142 cortada na data em que a deficiência começou (app do associado · ADR 0486 D3) — serviço
 * PURO, sem banco. O extrato é o fictício do {@see CnisFixture} (referência 2026-11-30; 11748 dias sem
 * concomitância). O vínculo 4 vai de 01/03/2005 até a referência: com a deficiência desde 12/2014, só a parte
 * de 01/12/2014 a 30/11/2026 (4383 dias) conta como com deficiência.
 */
function jrDesde(?string $desde, string $sexo = 'F', ?int $idade = null): array
{
    $lido = app(LeitorCnis::class)->ler(CnisFixture::texto(), CarbonImmutable::parse('2026-11-30'));

    return app(SimulacaoDoCaso::class)->simularDesde($lido['vinculos'], $desde, $sexo, $idade, '2026-11-30');
}

it('US-ASSOC-038 · corta o vínculo na data da deficiência: antes é sem, depois é com', function () {
    $r = jrDesde('2014-12-01');
    expect($r['dias_com_deficiencia'])->toBe(4383)
        ->and($r['dias_sem_deficiencia'])->toBe(11748 - 4383)
        ->and($r['meses_com_deficiencia'])->toBe(intdiv(4383, 30))
        ->and($r['meses_sem_deficiencia'])->toBe(intdiv(11748 - 4383, 30));
});

it('US-ASSOC-038 · sem data, todo o tempo é sem deficiência; data antes de tudo, todo o tempo é com', function () {
    expect(jrDesde(null))->toMatchArray(['dias_com_deficiencia' => 0, 'dias_sem_deficiencia' => 11748])
        ->and(jrDesde('1980-01-01'))->toMatchArray(['dias_com_deficiencia' => 11748, 'dias_sem_deficiencia' => 0]);
});

it('US-ASSOC-038 · data depois do fim de um vínculo não conta esse vínculo como com deficiência', function () {
    // Só o vínculo 4 passa de 2001; os vínculos de 1990 a 2000 ficam inteiros como sem deficiência.
    $r = jrDesde('2001-01-01');
    $dias4 = (int) CarbonImmutable::parse('2005-03-01')->diffInDays(CarbonImmutable::parse('2026-11-30')) + 1;
    expect($r['dias_com_deficiencia'])->toBe($dias4)
        ->and($r['dias_sem_deficiencia'])->toBe(11748 - $dias4);
});

it('US-ASSOC-038 · a regra é a do SimuladorLc142: mesmos graus, mesma conversão e a via por idade só com tempo com deficiência', function () {
    $r = jrDesde('2014-12-01', 'F', 50);
    $com = intdiv(4383, 30);
    $sem = intdiv(11748 - 4383, 30);
    $grave = collect($r['graus'])->firstWhere('grau', 'grave');
    expect($grave['convertido_meses'])->toBe((int) floor($sem * 0.67 + 1e-9))
        ->and($grave['apurado_meses'])->toBe($com + (int) floor($sem * 0.67 + 1e-9))
        ->and($r['idade']['meses_com_deficiencia'])->toBe($com)
        ->and($r['idade']['falta_meses'])->toBe(max(0, 180 - $com))
        ->and($r['idade']['falta_anos_idade'])->toBe(5);
});

it('US-ASSOC-038 · lê o layout do PDF do Meu INSS (blocos, datas coladas no NIT, benefício sem NIT)', function () {
    $ref = CarbonImmutable::parse('2026-11-30');
    $pdf = app(LeitorCnis::class)->ler(CnisFixture::textoDoPdf(), $ref);
    $colado = app(LeitorCnis::class)->ler(CnisFixture::texto(), $ref);
    $porSeq = collect($pdf['vinculos'])->keyBy('seq');

    expect($pdf['nao_lidas'])->toBe([])
        ->and($porSeq->keys()->all())->toBe([1, 2, 3, 4, 5, 7])
        ->and($porSeq[1])->toMatchArray(['tipo' => 'Empregado ou Agente Público', 'inicio' => '1990-02-01', 'fim' => '1995-12-31', 'ultima_remuneracao' => '12/1995'])
        ->and($porSeq[2])->toMatchArray(['tipo' => 'Contribuinte Individual', 'pendente' => true, 'indicadores' => ['PREC-MENOR-MIN']])
        ->and($porSeq[4])->toMatchArray(['sem_data_fim' => true, 'ultima_remuneracao' => '11/2026'])
        ->and($porSeq[5])->toMatchArray(['tipo' => 'Benefício', 'beneficio' => true, 'inicio' => '2010-01-10', 'fim' => '2010-06-30']);

    // Os mesmos vínculos 1 a 5 do texto colado: mesmas datas e o mesmo tempo, com o vínculo 7 somando 1 dia.
    foreach ([1, 2, 3, 4, 5] as $seq) {
        $c = collect($colado['vinculos'])->firstWhere('seq', $seq);
        expect([$porSeq[$seq]['inicio'], $porSeq[$seq]['fim'], $porSeq[$seq]['beneficio']])->toBe([$c['inicio'], $c['fim'], $c['beneficio']]);
    }
    expect($pdf['resumo']['dias'])->toBe($colado['resumo']['dias'] + 1);
});

it('US-ASSOC-038 · vínculo antigo aberto e sem remuneração conta só o dia de início; o mais recente vai até a remuneração', function () {
    $r = app(LeitorCnis::class)->ler(CnisFixture::textoDoPdf(), CarbonImmutable::parse('2026-11-30'));
    $v = collect($r['vinculos'])->keyBy('seq');
    expect($v[7])->toMatchArray(['sem_data_fim' => true, 'fim_contado' => '2001-05-15', 'dias' => 1, 'pendente' => true])
        ->and($v[4]['fim_contado'])->toBe('2026-11-30');

    // A conta da simulação usa o mesmo fim: o vínculo 7 não estica o tempo até hoje.
    $s = app(SimulacaoDoCaso::class)->simularDesde($r['vinculos'], null, 'F', null, '2026-11-30');
    expect($s['dias_sem_deficiencia'])->toBe(11748 + 1);
});

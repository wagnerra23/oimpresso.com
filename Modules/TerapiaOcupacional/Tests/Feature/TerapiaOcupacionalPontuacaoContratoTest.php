<?php

declare(strict_types=1);
// @covers-us US-TO-002
// @covers-us US-TO-003

use Modules\TerapiaOcupacional\Services\Instrumentos\CatalogoFuncional;
use Modules\TerapiaOcupacional\Services\Instrumentos\PontuacaoFuncional;
use Modules\TerapiaOcupacional\Services\Instrumentos\RespostaInvalidaException;
use Modules\TerapiaOcupacional\Services\MapaCif;
use Modules\TerapiaOcupacional\Services\SecaoFuncionalDoLaudo;

uses(Tests\TestCase::class);

/**
 * Pontuação e mapa CIF — serviços PUROS (US-TO-002/003 · ADR 0461). Sem banco: roda em qualquer driver.
 * Valores contra a estrutura publicada: WHODAS 2.0 (soma simples 1–5), Barthel (0–100), Lawton (0–8).
 */
function toRespostas(string $instrumento, int $valor, array $troca = [], bool $trabalha = true): array
{
    $r = [];
    foreach (CatalogoFuncional::itens($instrumento) as $i) {
        if ($i['so_quem_trabalha'] && ! $trabalha) {
            continue;
        }
        $r[$i['codigo']] = in_array($valor, $i['valores'], true) ? $valor : max($i['valores']);
    }

    return array_merge($r, $troca);
}

function toErroEm(callable $fn): ?string
{
    try {
        $fn();
    } catch (RespostaInvalidaException $e) {
        return $e->campo;
    }

    return null;
}

it('US-TO-002 · WHODAS 12: soma simples de 12 a 60, percentual da faixa e domínios', function () {
    $p = new PontuacaoFuncional();
    $min = $p->pontuar('whodas12', toRespostas('whodas12', 1));
    $max = $p->pontuar('whodas12', toRespostas('whodas12', 5));
    expect($min['escore'])->toBe(12.0)->and($min['percentual'])->toBe(0.0)->and($min['maximo'])->toBe(60.0)
        ->and($max['escore'])->toBe(60.0)->and($max['percentual'])->toBe(100.0);

    // Mobilidade (S1 e S7) com 3 e 5: soma 8 de 2 itens → (8 − 2) ÷ 8 × 100 = 75.
    $misto = $p->pontuar('whodas12', toRespostas('whodas12', 1, ['S1' => 3, 'S7' => 5]));
    expect($misto['detalhe']['D2'])->toBe(['soma' => 8, 'n' => 2, 'percentual' => 75.0])
        ->and($misto['detalhe']['D3']['soma'])->toBe(2)
        ->and(array_keys($misto['detalhe']))->toBe(['D1', 'D2', 'D3', 'D4', 'D5', 'D6'])
        ->and($misto['escore'])->toBe(18.0);
});

it('US-TO-002 · WHODAS 36: quem não trabalha responde 32 itens; D5.5 a D5.8 só para quem trabalha', function () {
    $p = new PontuacaoFuncional();
    $trab = $p->pontuar('whodas36', toRespostas('whodas36', 2), true);
    expect(count($trab['respostas']))->toBe(36)->and($trab['escore'])->toBe(72.0)->and($trab['maximo'])->toBe(180.0)
        ->and($trab['detalhe']['D5']['n'])->toBe(8);

    $nao = $p->pontuar('whodas36', toRespostas('whodas36', 2, [], false), false);
    expect(count($nao['respostas']))->toBe(32)->and($nao['detalhe']['D5']['n'])->toBe(4)->and($nao['percentual'])->toBe(25.0);

    // Não trabalha, mas mandou D5.5 → recusado; sem dizer se trabalha → recusado.
    expect(toErroEm(fn () => $p->pontuar('whodas36', toRespostas('whodas36', 2), false)))->toBe('respostas')
        ->and(toErroEm(fn () => $p->pontuar('whodas36', toRespostas('whodas36', 2))))->toBe('trabalha');
});

it('US-TO-002 · Barthel de 0 a 100 e Lawton de 0 a 8; valor fora do item e item faltando recusados', function () {
    $p = new PontuacaoFuncional();
    $b = $p->pontuar('barthel', toRespostas('barthel', 15));
    expect($b['escore'])->toBe(100.0)->and($b['maximo'])->toBe(100.0)->and($b['percentual'])->toBe(100.0);
    $b2 = $p->pontuar('barthel', toRespostas('barthel', 0, ['alimentacao' => 10, 'vestir' => 5, 'transferencia' => 15]));
    expect($b2['escore'])->toBe(30.0);

    $l = $p->pontuar('lawton', toRespostas('lawton', 0, ['telefone' => 1, 'medicacao' => 1]));
    expect($l['escore'])->toBe(2.0)->and($l['maximo'])->toBe(8.0)->and($l['percentual'])->toBe(25.0);

    // Banho só aceita 0 ou 5; Lawton sem "financas"; item inventado; instrumento licenciado (COPM).
    expect(toErroEm(fn () => $p->pontuar('barthel', toRespostas('barthel', 0, ['banho' => 10]))))->toBe('respostas.banho');
    $semFinancas = toRespostas('lawton', 1);
    unset($semFinancas['financas']);
    expect(toErroEm(fn () => $p->pontuar('lawton', $semFinancas)))->toBe('respostas.financas')
        ->and(toErroEm(fn () => $p->pontuar('lawton', toRespostas('lawton', 1, ['dirigir' => 1]))))->toBe('respostas')
        ->and(toErroEm(fn () => $p->pontuar('copm', [])))->toBe('instrumento');
});

it('US-TO-003 · todo item tem código CIF com título; o catálogo não traz enunciado', function () {
    foreach (CatalogoFuncional::INSTRUMENTOS as $inst) {
        foreach (CatalogoFuncional::itens($inst) as $i) {
            expect(CatalogoFuncional::CIF)->toHaveKey($i['cif'])
                ->and($i)->not->toHaveKey('texto');
        }
    }
    expect(count(CatalogoFuncional::itens('whodas36')))->toBe(36)
        ->and(count(CatalogoFuncional::itens('whodas12')))->toBe(12)
        ->and(count(CatalogoFuncional::itens('barthel')))->toBe(10)
        ->and(count(CatalogoFuncional::itens('lawton')))->toBe(8);
});

it('US-TO-003 · mapa CIF: autocuidado, trabalho e locomoção com série histórica, sem conclusão', function () {
    $aps = [
        ['id' => 3, 'instrumento' => 'whodas12', 'aplicado_em' => '2026-12-01', 'momento' => '6 meses', 'respostas' => toRespostas('whodas12', 2)],
        ['id' => 1, 'instrumento' => 'whodas12', 'aplicado_em' => '2026-06-01', 'momento' => 'basal', 'respostas' => toRespostas('whodas12', 4)],
        ['id' => 2, 'instrumento' => 'whodas12', 'aplicado_em' => '2026-09-01', 'momento' => '3 meses', 'respostas' => toRespostas('whodas12', 3)],
        ['id' => 4, 'instrumento' => 'barthel', 'aplicado_em' => '2026-09-01', 'momento' => null, 'respostas' => toRespostas('barthel', 5)],
        ['id' => 5, 'instrumento' => 'lawton', 'aplicado_em' => '2026-09-01', 'momento' => null, 'respostas' => toRespostas('lawton', 1)],
    ];
    $d = collect(MapaCif::dominios($aps))->keyBy('dominio');
    expect($d->keys()->all())->toBe(['autocuidado', 'trabalho', 'locomocao']);

    // Locomoção: WHODAS D2 (S1, S7) nas 3 datas, em ordem — 4, 3 e 2 por item.
    $loc = $d['locomocao'];
    expect(array_column($loc['serie'], 'data'))->toBe(['2026-06-01', '2026-09-01', '2026-12-01'])
        ->and(array_column($loc['serie'], 'soma'))->toBe([8, 6, 4])
        ->and(array_column($loc['serie'], 'percentual'))->toBe([75.0, 50.0, 25.0])
        ->and(array_column($loc['cif'], 'codigo'))->toBe(['d4154', 'd4501']);

    // Autocuidado: Barthel inteiro + WHODAS D3; trabalho: WHODAS D5 + Lawton.
    expect(array_unique(array_column($d['autocuidado']['serie'], 'instrumento')))->toEqualCanonicalizing(['whodas12', 'barthel'])
        ->and(array_column($d['autocuidado']['cif'], 'codigo'))->toContain('d5101', 'd540', 'd550', 'd420')
        ->and(array_column($d['trabalho']['cif'], 'codigo'))->toContain('d640', 'd850', 'd6200')
        ->and($d['trabalho']['cif'][array_search('d850', array_column($d['trabalho']['cif'], 'codigo'), true)]['ultima'])
        ->toBe(['data' => '2026-12-01', 'valor' => 2, 'instrumento' => 'whodas12']);

    // Texto da seção: série por instrumento e a lista CIF; nenhum grau, qualificador ou "deficiência".
    $itens = SecaoFuncionalDoLaudo::itens(MapaCif::dominios($aps));
    $texto = implode("\n", array_map(fn ($i) => $i['rotulo'].': '.$i['valor'], $itens));
    expect($texto)->toContain('Locomoção · WHODAS 2.0 (12 itens) D2: 01/06/2026: 8 (2 a 10) → 01/09/2026: 6 (2 a 10) → 01/12/2026: 4 (2 a 10)')
        ->and($texto)->toContain('Locomoção · CIF: d4154 Permanecer em pé; d4501 Andar distâncias longas')
        ->and(mb_strtolower($texto))->not->toContain('deficiência')
        ->and($texto)->not->toMatch('/\bd\d{3,4}\.\d/'); // sem qualificador CIF (d450.2)
});
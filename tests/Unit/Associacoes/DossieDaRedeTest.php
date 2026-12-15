<?php

declare(strict_types=1);
// @covers-us US-ASSOC-032

use Carbon\CarbonImmutable;
use Modules\Associacoes\Http\Controllers\DossieController;
use Modules\Associacoes\Services\BibliotecaDeLeis;
use Modules\Associacoes\Services\ImportarGerente;

it('UC-LEIS-01 converte lei do Gerente: Brasil é federal, Santa Catarina é estadual, cidade é municipal', function () {
    $f = BibliotecaDeLeis::doGerente('br-15176', ['abrangencia' => 'Brasil', 'norma' => 'Lei 15.176/2025', 'diz' => 'X', 'pratica' => 'Y', 'confianca' => 'Alta']);
    expect($f['nivel'])->toBe('federal')->and($f['uf'])->toBeNull()->and($f['como_usar'])->toBe('Y')->and($f['confianca'])->toBe('alta');

    $e = BibliotecaDeLeis::doGerente('sc', ['abrangencia' => 'Santa Catarina', 'norma' => 'Lei 18.928/2024']);
    expect($e['nivel'])->toBe('estadual')->and($e['uf'])->toBe('SC');

    $m = BibliotecaDeLeis::doGerente('cri', ['abrangencia' => 'Criciúma', 'norma' => 'Lei 8.394/2023', 'confianca' => 'Média']);
    expect($m['nivel'])->toBe('municipal')->and($m['cidade'])->toBe('Criciúma')->and($m['confianca'])->toBe('media');

    $o = BibliotecaDeLeis::doGerente('ron', ['abrangencia' => 'Rondonópolis (MT)', 'norma' => 'Lei 13.612/2024']);
    expect($o['uf'])->toBe('MT')->and($o['cidade'])->toBe('Rondonópolis');

    $v = BibliotecaDeLeis::doGerente('sem', ['abrangencia' => 'Balneário Rincão, Urussanga, Maravilha', 'norma' => 'Lei municipal']);
    expect($v['nivel'])->toBe('outro');
});

it('UC-LEIS-02 lei municipal vai para o site com o slug da cidade', function () {
    $s = BibliotecaDeLeis::paraSite(['nivel' => 'municipal', 'cidade' => 'Criciúma', 'numero' => 'Lei 8.394', 'titulo' => 'T', 'situacao' => 'vigor']);
    expect($s['cidade'])->toBe('criciuma')->and($s['oficial'])->toBe('');
    expect(BibliotecaDeLeis::paraSite(['nivel' => 'federal', 'numero' => 'Lei 1', 'titulo' => 'T']))->not->toHaveKey('cidade');
});

it('UC-LEIS-03 lei da VivaFibro fica só no sistema, nunca no site', function () {
    $leis = BibliotecaDeLeis::leisDaVivaFibro();
    expect($leis)->not->toBeEmpty();

    $site = [];
    foreach ((require dirname(__DIR__, 3).'/resources/uniafibro/rede.php')['leis'] as $l) {
        $site[] = $l['nivel'].'|'.$l['numero'];
    }

    $chaves = [];
    foreach ($leis as $l) {
        $quem = $l['numero'];
        expect(in_array($l['nivel'], ['federal', 'estadual', 'municipal'], true))->toBeTrue("nível inválido: {$quem}");
        expect(in_array($l['situacao'], BibliotecaDeLeis::SITUACOES, true))->toBeTrue("situação inválida: {$quem}");
        expect(in_array($l['confianca'], BibliotecaDeLeis::CONFIANCAS, true))->toBeTrue("confiança inválida: {$quem}");
        if ($l['nivel'] === 'federal') {
            expect($l['uf'])->toBeNull();
        } else {
            expect((bool) preg_match('/^[A-Z]{2}$/', (string) $l['uf']))->toBeTrue("UF inválida: {$quem}");
        }
        expect($l['nivel'] === 'municipal' ? (string) $l['cidade'] !== '' : $l['cidade'] === null)->toBeTrue("cidade incoerente: {$quem}");
        expect($l['oficial'] === '' || str_starts_with($l['oficial'], 'https://'))->toBeTrue("link sem https: {$quem}");
        expect(in_array($l['nivel'].'|'.$l['numero'], $site, true))->toBeFalse("está no site: {$quem}");
        $chaves[] = BibliotecaDeLeis::chaveVivaFibro($l);
    }
    expect(count(array_unique($chaves)))->toBe(count($chaves));
});

it('UC-DOSSIE-01 calcula os prazos do MROSC (Município 1, DF 2, Estado e União 3 anos de CNPJ)', function () {
    $m = DossieController::mrosc(CarbonImmutable::parse('2024-03-12'), CarbonImmutable::parse('2026-12-02'));
    expect(array_column($m, 'ente'))->toBe(['Município', 'Distrito Federal', 'Estado', 'União'])
        ->and(array_column($m, 'anos'))->toBe([1, 2, 3, 3])
        ->and(array_column($m, 'pode'))->toBe([true, true, false, false])
        ->and($m[2]['a_partir_de'])->toBe('2027-03-12');
    expect(array_column(DossieController::mrosc(null), 'pode'))->toBe([false, false, false, false]);
});

it('UC-MAPA-01 entidade do Gerente: dado interno fica separado e a abertura sai da Receita', function () {
    $e = ImportarGerente::entidade('ac-x', ['nome' => 'Assoc X', 'uf' => 'AC', 'receita' => 'ativa, aberto 2024-12'], ['lider' => 'Fulana']);
    expect($e['abertura'])->toBe('2024-12')->and($e['uf'])->toBe('AC')
        ->and(json_decode($e['interno'], true))->toBe(['lider' => 'Fulana'])
        ->and(json_decode($e['publico'], true))->not->toHaveKey('lider');
});

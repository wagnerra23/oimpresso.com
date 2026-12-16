<?php

declare(strict_types=1);

use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * Roda os testes Python dos importadores do Delphi (scripts/legacy-migration/tests).
 * Sem isto nenhuma checagem do PR os executaria. Não usa Firebird nem MySQL.
 *
 * @covers-us US-OI-025
 */
it('os testes Python dos importadores do Delphi passam', function () {
    $python = (new ExecutableFinder)->find('python3');
    if ($python === null && ! getenv('CI')) {
        test()->markTestSkipped('python3 não instalado nesta máquina; no CI ele é obrigatório.');
    }
    expect($python)->not->toBeNull();

    $processo = new Process([$python, '-m', 'unittest', 'discover', '-s', 'scripts/legacy-migration/tests', '-v'], base_path());
    $processo->setTimeout(120)->run();
    $saida = $processo->getOutput().$processo->getErrorOutput();

    expect($processo->getExitCode())->toBe(0, $saida);
    // Código 0 sem teste nenhum não prova nada.
    expect(preg_match('/Ran (\d+) tests?/', $saida, $achado))->toBe(1);
    expect((int) $achado[1])->toBeGreaterThan(0);
});

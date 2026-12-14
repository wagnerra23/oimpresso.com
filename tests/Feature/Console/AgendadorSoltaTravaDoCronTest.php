<?php

declare(strict_types=1);

use App\Console\Scheduling\EventoAgendado;
use Illuminate\Console\Scheduling\CacheEventMutex;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Symfony\Component\Process\Process;

/**
 * Incidente 2026-12-14: os workers em segundo plano herdavam a trava do cron do hPanel
 * (`flock -w 1 … schedule:run`) e o minuto seguinte era descartado. Aqui a trava é de
 * verdade: o teste usa o mesmo `flock`, com um comando de segundo plano que dura mais
 * que quem o disparou.
 */

/** Dispara o evento dentro de um flock e diz se a trava ficou livre logo depois. */
function travaLivreDepoisDoDisparo(Event $evento): bool
{
    $trava = tempnam(sys_get_temp_dir(), 'cron_lock_');

    Process::fromShellCommandline(
        'flock -n '.escapeshellarg($trava).' sh -c '.escapeshellarg($evento->buildCommand()),
        base_path()
    )->mustRun();

    $livre = Process::fromShellCommandline('flock -n '.escapeshellarg($trava).' true')->run() === 0;
    @unlink($trava);

    return $livre;
}

it('worker em segundo plano não segura a trava do cron', function () {
    $mutex = app(CacheEventMutex::class);

    // Controle: o evento padrão do Laravel segura a trava. Se isto ficar verde sozinho,
    // o teste deixou de medir o defeito.
    expect(travaLivreDepoisDoDisparo((new Event($mutex, 'sleep 5'))->runInBackground()))->toBeFalse();

    expect(travaLivreDepoisDoDisparo((new EventoAgendado($mutex, 'sleep 5'))->runInBackground()))->toBeTrue();
})->skip(fn () => windows_os(), 'flock só existe no Linux (produção e CI)');

it('todo comando agendado em segundo plano, do Kernel e dos módulos, solta a trava', function () {
    $segundoPlano = collect(app(Schedule::class)->events())->filter(fn ($e) => $e->runInBackground);

    expect($segundoPlano->count())->toBeGreaterThan(5);

    foreach ($segundoPlano as $evento) {
        expect($evento)->toBeInstanceOf(EventoAgendado::class);
        expect(str_starts_with($evento->buildCommand(), EventoAgendado::SOLTA_TRAVA))->toBeTrue((string) $evento->command);
    }
})->skip(fn () => windows_os(), 'o comando de segundo plano do Windows é outro');

it('mantém o nome do mutex e não mexe no comando em primeiro plano', function () {
    $mutex = app(CacheEventMutex::class);
    $padrao = new Event($mutex, 'php artisan x');
    $nosso = new EventoAgendado($mutex, 'php artisan x');

    expect($nosso->mutexName())->toBe($padrao->mutexName());
    expect($nosso->buildCommand())->toBe($padrao->buildCommand());
});

<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Modules\Juridico\Jobs\LerProvaPorOcr;

/**
 * Consumidor da fila `juridico-ocr` (2026-12-08).
 *
 * O LerProvaPorOcr (leitura das provas do escritório, US-JURIDICO-016) ia para a fila `default`,
 * que só tem worker com `queue.backlog_worker_enabled` ligado (padrão false). Com o OCR ligado em
 * config, a prova ficava `pendente` para sempre, sem erro. Estes casos leem o Schedule montado
 * pelo Kernel (Schedule::events) e a fila do próprio job, não o texto dos arquivos.
 *
 * DB-less: só inspeciona o Schedule e o job. Não declarar uses(TestCase): tests/Pest.php já registra.
 */

/** Filas lidas por um queue:work agendado, a partir do --queue= do comando. */
function filasDoEventoJuridicoOcr(object $evento): array
{
    $comando = (string) ($evento->command ?? '');
    if (! str_contains($comando, 'queue:work') || ! preg_match('/--queue=(\S+)/', $comando, $m)) {
        return [];
    }

    return array_map('trim', explode(',', trim($m[1], "'\"")));
}

function eventosQueLeemJuridicoOcr(): \Illuminate\Support\Collection
{
    return collect(app(Schedule::class)->events())
        ->filter(fn ($evento) => in_array(LerProvaPorOcr::FILA, filasDoEventoJuridicoOcr($evento), true));
}

it('o job de leitura da prova vai para a fila juridico-ocr, não para a default', function () {
    $job = new LerProvaPorOcr(98, 1);

    expect(LerProvaPorOcr::FILA)->toBe('juridico-ocr')
        ->and($job->queue)->toBe('juridico-ocr');
});

it('existe queue:work em produção lendo a fila juridico-ocr, sem depender do gate de backlog', function () {
    // Com o gate no padrão (false), a entrada do backlog nem é registrada: se ela fosse a única
    // a ler a fila, a lista viria vazia.
    expect(config('queue.backlog_worker_enabled'))->toBeFalsy();

    $vivos = eventosQueLeemJuridicoOcr()->filter(fn ($evento) => $evento->runsInEnvironment('live'));

    expect($vivos)->not->toBeEmpty();
});

it('o consumidor da fila juridico-ocr roda a cada minuto, um processo por vez, com o timeout e as tentativas do job', function () {
    $evento = eventosQueLeemJuridicoOcr()->first();

    expect($evento)->not->toBeNull()
        ->and($evento->withoutOverlapping)->toBeTrue()
        ->and($evento->expression)->toBe('* * * * *');

    $comando = (string) $evento->command;
    $job = new LerProvaPorOcr(98, 1);
    expect(preg_match('/--timeout=(\d+)/', $comando, $t))->toBe(1)
        ->and((int) $t[1])->toBe($job->timeout)
        ->and(preg_match('/--tries=(\d+)/', $comando, $r))->toBe(1)
        ->and((int) $r[1])->toBe($job->tries);
});

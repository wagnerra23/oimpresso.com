<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;
use Modules\Whatsapp\Jobs\SendMediaJob;
use Modules\Whatsapp\Jobs\TranscribeAudioJob;

/**
 * Consumidor dos jobs de mídia do WhatsApp (auditoria Whatsapp, lote 3, item 2).
 *
 * SendMediaJob e TranscribeAudioJob iam para a fila `default`, que só tem worker com
 * `queue.backlog_worker_enabled` ligado (padrão false): a mídia ficava `queued` para sempre.
 * Os casos leem o Schedule montado pelo Kernel e a fila do próprio job, não o texto dos arquivos.
 *
 * DB-less. Não declarar uses(TestCase): tests/Pest.php já registra.
 */
function workersVivosDaFila(?string $fila): \Illuminate\Support\Collection
{
    return collect(app(Schedule::class)->events())->filter(function ($evento) use ($fila) {
        $comando = (string) ($evento->command ?? '');
        if (! str_contains($comando, 'queue:work') || ! preg_match('/--queue=(\S+)/', $comando, $m)) {
            return false;
        }

        return in_array($fila ?? 'default', array_map('trim', explode(',', trim($m[1], "'\""))), true)
            && $evento->runsInEnvironment('live');
    })->values();
}

/** Segundos até o worker matar o job: o $timeout do job vence; sem ele, o --timeout (padrão 60). */
function limiteDoJob(object $job, object $evento): int
{
    if (isset($job->timeout)) {
        return (int) $job->timeout;
    }

    return preg_match('/--timeout=(\d+)/', (string) $evento->command, $m) ? (int) $m[1] : 60;
}

it('a fila de cada job de mídia tem worker em produção sem depender do gate de backlog', function (string $classe) {
    expect(config('queue.backlog_worker_enabled'))->toBeFalsy();

    expect(workersVivosDaFila((new $classe(98, 1))->queue))->toHaveCount(1);
})->with([SendMediaJob::class, TranscribeAudioJob::class]);

it('a transcrição tem tempo de terminar e não segura a fila das mensagens entrantes', function () {
    $job = new TranscribeAudioJob(98, 1);
    $evento = workersVivosDaFila($job->queue)->first();

    expect($evento)->not->toBeNull()
        ->and($job->queue)->not->toBe(config('whatsapp.queue'));

    $limite = limiteDoJob($job, $evento);
    expect($limite)->toBeGreaterThan((int) config('whatsapp.audio.transcription.timeout'))
        ->and($limite)->toBeLessThan((int) config('queue.connections.database.retry_after'))
        // O tick seguinte não sobe um segundo worker enquanto o último job termina.
        ->and($evento->withoutOverlapping)->toBeTrue()
        ->and($evento->expiresAt * 60)->toBeGreaterThan(55 + $limite);
});

it('o envio de mídia cabe no limite do worker que o atende', function () {
    $job = new SendMediaJob(98, 1);
    $evento = workersVivosDaFila($job->queue)->first();

    // 30s é o timeout HTTP do SendMediaJob contra o daemon.
    expect($evento)->not->toBeNull()
        ->and(limiteDoJob($job, $evento))->toBeGreaterThan(30);
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Queue;
use Modules\Forja\Jobs\Motor\RetransmitirNfeJob;

uses(Tests\TestCase::class);

/**
 * Auditoria Forja 2026-12-22 (a2): o RetransmitirNfeJob não definia fila e caía na `default`, que só é
 * lida quando `queue.backlog_worker_enabled` está ligado (padrão false, app/Console/Kernel.php). O "sim"
 * do dono para retransmitir a nota rejeitada ficava parado na tabela `jobs`. Ele vai para a fila do motor
 * (`projectmgmt.motor.trabalho_longo_fila`, padrão `forja-motor`), que tem worker próprio no Kernel.
 *
 * Sem banco: só o despacho. Empresa 98 (tenant fictício, ADR 0358).
 */
it('o despacho da retransmissão vai para a fila do motor, não para a default', function () {
    Queue::fake();

    RetransmitirNfeJob::dispatch(98, 1, 1);

    Queue::assertPushedOn('forja-motor', RetransmitirNfeJob::class);
    Queue::assertPushed(RetransmitirNfeJob::class, fn (RetransmitirNfeJob $job) => $job->queue === 'forja-motor');
});

it('a fila da retransmissão segue a configuração do motor', function () {
    config(['projectmgmt.motor.trabalho_longo_fila' => 'fila-do-motor-teste']);
    Queue::fake();

    RetransmitirNfeJob::dispatch(98, 1, 1);

    Queue::assertPushedOn('fila-do-motor-teste', RetransmitirNfeJob::class);
});

it('o worker do Kernel drena a fila do motor', function () {
    $kernel = (string) file_get_contents(base_path('app/Console/Kernel.php'));

    expect($kernel)->toContain('queue:work database --queue=forja-motor');
});

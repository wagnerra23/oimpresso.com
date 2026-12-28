<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\Schedule;

uses(Tests\TestCase::class);

/**
 * O `ponto:health --alert` existia e ninguém o chamava (auditoria Ponto 2026-12-22, eixo 4
 * P2-C; regra "ligue a máquina" do proibicoes.md). Este teste prova que ele está no
 * agendador: diário 06:35 BRT, com --alert, sem sobreposição, só em `live`.
 *
 * Sem banco: lê só os eventos do Schedule.
 */

function phaEvento(): ?\Illuminate\Console\Scheduling\Event
{
    return collect(app(Schedule::class)->events())
        ->first(fn ($e) => str_contains($e->command ?? '', 'ponto:health'));
}

it('agenda ponto:health com --alert todo dia às 06:35 BRT', function () {
    $evento = phaEvento();

    expect($evento)->not->toBeNull();
    expect($evento->command)->toContain('--alert');
    expect($evento->expression)->toBe('35 6 * * *');
    expect($evento->timezone)->toBe('America/Sao_Paulo');
    expect($evento->withoutOverlapping)->toBeTrue();
});

it('ponto:health agendado roda só em live', function () {
    $evento = phaEvento();
    expect($evento)->not->toBeNull();

    $prop = (new \ReflectionClass($evento))->getProperty('environments');
    $prop->setAccessible(true);
    $envs = $prop->getValue($evento);

    $this->assertSame(['live'], $envs);
});

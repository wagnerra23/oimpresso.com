<?php

declare(strict_types=1);

/**
 * KbDriftDetectorScheduleTest — Wave 27 §G2 — valida schedule weekly Sun 03:00 BRT.
 *
 * Smoke test do registro `kb:drift-detector` em KBServiceProvider::registerSchedule.
 *
 * Cobre:
 *   - Schedule está registrado (não silenciosamente ausente)
 *   - Cron expression = "0 3 * * 0" (Sun 03:00, domingo=0)
 *   - Timezone America/Sao_Paulo
 *   - withoutOverlapping ativo (mutex 60min)
 *   - onOneServer ativo (race-condition guard multi-server)
 *   - Comando alvo = "kb:drift-detector --business-id=1"
 *
 * Tier 0 multi-tenant: schedule dispara biz=1 (superadmin) — per-business
 * scheduling fica pra Wave 28+ quando mcp_briefs.cycle estabilizar.
 *
 * @group ragas
 * @group governance
 * @see Modules/KB/Providers/KBServiceProvider.php :: registerSchedule
 * @see Wave 27 §G2 — schedule weekly drift detector
 */

use Illuminate\Console\Scheduling\Schedule;

// TestCase aplicado via tests/Pest.php uses(TestCase::class)->in(KbFeatureDir).

beforeEach(function () {
    $this->schedule = app(Schedule::class);
});

it('schedule registra kb:drift-detector weekly Sun 03:00 BRT', function () {
    $events = $this->schedule->events();

    $kbEvent = collect($events)->first(function ($event) {
        return str_contains((string) $event->command, 'kb:drift-detector')
            || str_contains((string) ($event->description ?? ''), 'kb:drift-detector');
    });

    expect($kbEvent)->not->toBeNull('kb:drift-detector schedule NÃO registrado em KBServiceProvider');

    // Cron weeklyOn(0, '03:00') = "0 3 * * 0" (minuto 0, hora 3, domingo)
    expect($kbEvent->expression)->toBe('0 3 * * 0');
})->group('ragas')->group('governance');

it('schedule kb:drift-detector usa timezone America/Sao_Paulo', function () {
    $events = $this->schedule->events();

    $kbEvent = collect($events)->first(fn ($e) => str_contains((string) $e->command, 'kb:drift-detector'));

    expect($kbEvent)->not->toBeNull();
    expect($kbEvent->timezone)->toBe('America/Sao_Paulo');
})->group('ragas')->group('governance');

it('schedule kb:drift-detector tem withoutOverlapping ativo (mutex)', function () {
    $events = $this->schedule->events();

    $kbEvent = collect($events)->first(fn ($e) => str_contains((string) $e->command, 'kb:drift-detector'));

    expect($kbEvent)->not->toBeNull();
    expect($kbEvent->withoutOverlapping)->toBeTrue('withoutOverlapping deve estar ativo pra prevenir runs concorrentes');
})->group('ragas')->group('governance');

it('schedule kb:drift-detector tem onOneServer ativo (multi-server guard)', function () {
    $events = $this->schedule->events();

    $kbEvent = collect($events)->first(fn ($e) => str_contains((string) $e->command, 'kb:drift-detector'));

    expect($kbEvent)->not->toBeNull();
    expect($kbEvent->onOneServer)->toBeTrue('onOneServer deve estar ativo pra evitar race CT 100 + Hostinger');
})->group('ragas')->group('governance');

it('schedule kb:drift-detector passa --business-id=1 (Tier 0 ADR 0093)', function () {
    $events = $this->schedule->events();

    $kbEvent = collect($events)->first(fn ($e) => str_contains((string) $e->command, 'kb:drift-detector'));

    expect($kbEvent)->not->toBeNull();
    expect((string) $kbEvent->command)->toContain('--business-id=1');
})->group('ragas')->group('governance');

// Auditoria KB 2026-12-22 (itens E e G) — as duas rotinas semanais do KB só rodam
// em prod (Hostinger, APP_ENV=live) e avisam quando falham. Sem environments(),
// o scheduler do CT 100 (clone de prod) gravava code_drift_state/kb_health_history
// na base staging; sem onFailure, exit 1/2 passava calado.
dataset('kb_weekly_schedules', [
    'drift-detector' => ['kb:drift-detector'],
    'health-snapshot' => ['kb:health-check --all-businesses --json --snapshot'],
]);

it('rotina semanal do KB só roda em live', function (string $needle) {
    $event = collect($this->schedule->events())
        ->first(fn ($e) => str_contains((string) $e->command, $needle));

    expect($event)->not->toBeNull("schedule '{$needle}' não registrado");
    expect($event->environments)->toBe(['live']);
})->with('kb_weekly_schedules')->group('governance');

it('rotina semanal do KB tem onFailure registrado', function (string $needle) {
    $event = collect($this->schedule->events())
        ->first(fn ($e) => str_contains((string) $e->command, $needle));

    expect($event)->not->toBeNull("schedule '{$needle}' não registrado");

    $prop = new ReflectionProperty($event, 'afterCallbacks');
    expect($prop->getValue($event))->not->toBeEmpty('sem onFailure, falha da rotina passa calada');
})->with('kb_weekly_schedules')->group('governance');

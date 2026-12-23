<?php

declare(strict_types=1);

use App\Console\Scheduling\Agenda;
use App\Console\Scheduling\RegistroDaAgenda;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;

/**
 * Rotina diária que perdeu o minuto roda depois, uma vez só, e a que não começou é
 * acusada. O foco é o que não pode acontecer: repetir envio ou cobrança.
 */
beforeEach(function () {
    // O teste recria a tabela; no MySQL persistente do noturno isso apagaria a real.
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('só em sqlite em memória: recria agenda_execucoes');
    }

    Schema::dropIfExists('agenda_execucoes');
    $this->travelTo('2026-12-14 00:30:00');
    (require database_path('migrations/2026_12_16_110000_create_agenda_execucoes_table.php'))->up();

    $this->rodou = 0;
    $this->agenda = new Agenda(config('app.timezone'));
    $this->registro = app(RegistroDaAgenda::class);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        Schema::dropIfExists('agenda_execucoes');
    }
});

function rotinaDiaria(object $teste, string $hora, string $nome = 'cobranca:enviar'): CallbackEvent
{
    return $teste->agenda->call(function () use ($teste) {
        $teste->rodou++;
    })->name($nome)->dailyAt($hora);
}

it('roda a rotina que perdeu o horário, uma vez só', function () {
    rotinaDiaria($this, '06:00');

    $this->travelTo('2026-12-14 06:02:10');
    expect($this->registro->recuperar($this->agenda))->toBe(['cobranca:enviar']);
    $this->travelTo('2026-12-14 06:03:10');
    expect($this->registro->recuperar($this->agenda))->toBe([]);

    expect($this->rodou)->toBe(1);
    $linha = DB::table('agenda_execucoes')->where('comando', 'cobranca:enviar')->sole();
    expect($linha->situacao)->toBe('concluida');
    expect($linha->devido_em)->toBe('2026-12-14 06:00:00');
    expect((bool) $linha->recuperada)->toBeTrue();
});

it('não repete a rotina que começou no horário, mesmo que tenha falhado', function () {
    $evento = rotinaDiaria($this, '06:00');

    $this->travelTo('2026-12-14 06:00:05');
    event(new ScheduledTaskStarting($evento));
    $evento->exitCode = 1;
    event(new ScheduledTaskFinished($evento, 1.0));

    $this->travelTo('2026-12-14 06:05:00');
    $this->registro->recuperar($this->agenda);

    expect($this->rodou)->toBe(0);
    expect(DB::table('agenda_execucoes')->where('comando', 'cobranca:enviar')->value('situacao'))->toBe('falhou');
});

it('não roda fora da hora', function (string $hora, string $agora) {
    rotinaDiaria($this, $hora);

    $this->travelTo($agora);
    $this->registro->recuperar($this->agenda);

    expect($this->rodou)->toBe(0);
})->with([
    'no próprio minuto (quem roda é o agendador)' => ['06:00', '2026-12-14 06:00:40'],
    'atraso maior que a janela' => ['06:00', '2026-12-14 07:01:00'],
    'o dia virou' => ['23:55', '2026-12-15 00:05:00'],
    'devida antes do marco zero' => ['00:20', '2026-12-14 00:35:00'],
]);

it('não roda rotina desligada nem com a recuperação desligada', function () {
    rotinaDiaria($this, '06:00')->when(fn () => false);
    $this->travelTo('2026-12-14 06:02:00');
    $this->registro->recuperar($this->agenda);

    rotinaDiaria($this, '06:00', 'outra');
    config(['agenda.recuperar_ate_minutos' => 0]);
    $this->registro->recuperar($this->agenda);

    expect($this->rodou)->toBe(0);
});

it('a recuperação roda quando o schedule:run termina, e só ele', function () {
    rotinaDiaria($this, '06:00');
    app()->instance(Schedule::class, $this->agenda);
    $this->travelTo('2026-12-14 05:00:00');
    $this->registro->anotarEstreias($this->agenda);
    $this->travelTo('2026-12-14 06:02:00');

    event(new CommandFinished('migrate', new ArrayInput([]), new NullOutput, 0));
    expect($this->rodou)->toBe(0);

    event(new CommandFinished('schedule:run', new ArrayInput([]), new NullOutput, 0));
    expect($this->rodou)->toBe(1);
});

it('não repete quando o horário mudou no meio do dia e ela já tinha rodado', function () {
    $antes = rotinaDiaria($this, '10:00');
    $this->travelTo('2026-12-14 10:00:05');
    event(new ScheduledTaskStarting($antes));

    $this->agenda = new Agenda(config('app.timezone'));
    rotinaDiaria($this, '09:40');
    $this->travelTo('2026-12-14 10:06:00');
    $this->registro->recuperar($this->agenda);

    expect($this->rodou)->toBe(0);
});

it('rotina de toda hora ou de poucos em poucos minutos fica fora', function () {
    $this->agenda->call(fn () => $this->rodou++)->name('a')->hourly();
    $this->agenda->call(fn () => $this->rodou++)->name('b')->everyFifteenMinutes();

    $this->travelTo('2026-12-14 06:05:00');

    expect($this->registro->recuperar($this->agenda))->toBe([]);
    expect($this->registro->vigiar($this->agenda)['acompanhadas'])->toBe(0);
});

it('o vigia acusa só a rotina que não começou', function () {
    $rodou = rotinaDiaria($this, '06:00', 'rodou');
    $desligada = rotinaDiaria($this, '06:00', 'desligada');
    rotinaDiaria($this, '06:00', 'sumiu');
    rotinaDiaria($this, '08:00', 'ainda-na-tolerancia');

    $this->travelTo('2026-12-14 06:00:05');
    event(new ScheduledTaskStarting($rodou));
    event(new ScheduledTaskSkipped($desligada));

    $this->travelTo('2026-12-14 08:30:00');
    expect($this->registro->vigiar($this->agenda)['nao_comecaram'])->toBe([
        ['comando' => 'sumiu', 'devido_em' => '2026-12-14 06:00', 'motivo' => 'não começou'],
    ]);
});

it('o vigia não cobra rotina nova pelo horário em que ela ainda não existia', function () {
    // Incidente 2026-12-22: a rotina das 04:15 entrou no main às 08:15.
    $this->travelTo('2026-12-14 08:15:00');
    rotinaDiaria($this, '04:15', 'nova');
    $this->registro->anotarEstreias($this->agenda);

    $this->travelTo('2026-12-14 11:40:00');
    expect($this->registro->vigiar($this->agenda)['nao_comecaram'])->toBe([]);

    $this->travelTo('2026-12-15 11:40:00');
    expect($this->registro->vigiar($this->agenda)['nao_comecaram'])->toBe([
        ['comando' => 'nova', 'devido_em' => '2026-12-15 04:15', 'motivo' => 'não começou'],
    ]);
});

it('rotina que já rodou estreia no marco zero e segue cobrada', function () {
    $antiga = rotinaDiaria($this, '06:00', 'antiga');
    $this->travelTo('2026-12-14 06:00:05');
    event(new ScheduledTaskStarting($antiga));

    $this->travelTo('2026-12-15 07:40:00');
    $this->registro->anotarEstreias($this->agenda);

    expect(DB::table('agenda_execucoes')->where('situacao', 'estreia')->value('devido_em'))->toBe('2026-12-14 00:30:00');
    expect($this->registro->vigiar($this->agenda)['nao_comecaram'])->toBe([
        ['comando' => 'antiga', 'devido_em' => '2026-12-15 06:00', 'motivo' => 'não começou'],
    ]);
});

it('a recuperação não roda rotina nova pelo horário anterior ao deploy', function () {
    rotinaDiaria($this, '06:00');
    app()->instance(Schedule::class, $this->agenda);
    $this->travelTo('2026-12-14 06:30:00');

    event(new CommandFinished('schedule:run', new ArrayInput([]), new NullOutput, 0));
    $this->travelTo('2026-12-14 06:31:00');
    event(new CommandFinished('schedule:run', new ArrayInput([]), new NullOutput, 0));

    expect($this->rodou)->toBe(0);
    expect(DB::table('agenda_execucoes')->where('situacao', 'estreia')->count())->toBe(1);
});

it('o comando devolve o JSON que o cron-watchdog lê', function () {
    Artisan::call('agenda:vigia', ['--json' => true]);
    $json = json_decode(trim(Artisan::output()), true, flags: JSON_THROW_ON_ERROR);

    expect($json['schema'])->toBe('agenda-vigia/v1');
    expect($json['nao_comecaram'])->toBe([]);
    expect($json)->toHaveKeys(['medido_em', 'marco', 'acompanhadas']);
});

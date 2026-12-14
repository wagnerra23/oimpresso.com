<?php

declare(strict_types=1);

namespace App\Console\Scheduling;

use Illuminate\Console\Scheduling\Event;

/**
 * Evento do agendador que não leva para o segundo plano a trava do cron.
 *
 * O cron do hPanel chama `flock -w 1 /tmp/cron_lock_<uid> … php artisan schedule:run`
 * a cada minuto. O `flock` abre o arquivo da trava no descritor 3, e todo processo
 * filho herda esse descritor. Os workers em segundo plano (`queue:work --max-time=55`)
 * duram mais que o `schedule:run`, seguravam a trava até morrer e a chamada do minuto
 * seguinte desistia em 1 s. Resultado medido em 2026-12-14: só metade dos minutos rodava,
 * e as rotinas marcadas para o minuto da outra paridade (01:30, 05:30, 06:00…) sumiam.
 *
 * Fechar os descritores 3 a 9 no shell do segundo plano solta a trava quando o
 * `schedule:run` termina. A trava continua valendo para o próprio `schedule:run`: quem a
 * segura é o `flock`, não este shell.
 *
 * Só `buildCommand()` muda. `$command` fica igual de propósito: o nome do mutex
 * (`withoutOverlapping` e `schedule:finish`) é derivado dele.
 */
class EventoAgendado extends Event
{
    public const SOLTA_TRAVA = 'exec 3>&- 4>&- 5>&- 6>&- 7>&- 8>&- 9>&-; ';

    public function buildCommand()
    {
        $comando = parent::buildCommand();

        return $this->runInBackground && ! windows_os()
            ? self::SOLTA_TRAVA.$comando
            : $comando;
    }
}

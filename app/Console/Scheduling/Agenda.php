<?php

declare(strict_types=1);

namespace App\Console\Scheduling;

use Illuminate\Console\Scheduling\Schedule;

/**
 * Schedule do Laravel que cria {@see EventoAgendado} no lugar do evento padrão.
 * Vale para o Kernel e para os ServiceProviders dos módulos: todos recebem esta
 * instância pelo singleton `Schedule::class`.
 */
class Agenda extends Schedule
{
    public function exec($command, array $parameters = [])
    {
        if ($parameters !== []) {
            $command .= ' '.$this->compileParameters($parameters);
        }

        $this->events[] = $event = new EventoAgendado($this->eventMutex, $command, $this->timezone);

        $this->mergePendingAttributes($event);

        return $event;
    }
}

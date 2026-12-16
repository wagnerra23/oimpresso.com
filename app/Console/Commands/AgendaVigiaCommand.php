<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Scheduling\RegistroDaAgenda;
use Illuminate\Console\Command;
use Illuminate\Console\Scheduling\Schedule;

/**
 * Diz quais rotinas de hora fixa não começaram nas últimas 26 h. Só lê.
 *
 * Quem chama é o workflow `agenda-vigia.yml`, por SSH, e quem julga é o
 * `cron-watchdog.mjs --agenda`. Fica fora do agendador de propósito: vigia agendado
 * morre junto com o que vigia.
 */
class AgendaVigiaCommand extends Command
{
    protected $signature = 'agenda:vigia {--json : Saída para o cron-watchdog}';

    protected $description = 'Lista as rotinas diárias do agendador que não começaram (só leitura).';

    public function handle(RegistroDaAgenda $registro, Schedule $schedule): int
    {
        $medida = $registro->vigiar($schedule);

        if ($this->option('json')) {
            $this->line((string) json_encode(
                ['schema' => 'agenda-vigia/v1', 'medido_em' => now()->toIso8601String()] + $medida,
                JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES,
            ));

            return self::SUCCESS;
        }

        $this->info("{$medida['acompanhadas']} rotinas de hora fixa acompanhadas desde {$medida['marco']}.");

        foreach ($medida['nao_comecaram'] as $falta) {
            $this->warn("{$falta['devido_em']}  {$falta['comando']} — {$falta['motivo']}");
        }

        return $medida['nao_comecaram'] === [] ? self::SUCCESS : self::FAILURE;
    }
}

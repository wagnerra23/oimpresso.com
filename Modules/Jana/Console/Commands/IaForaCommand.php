<?php

declare(strict_types=1);

namespace Modules\Jana\Console\Commands;

use Illuminate\Console\Command;
use Modules\Jana\Services\IaFora\MonitorDaIa;

/**
 * Mostra se a IA está fora e manda o aviso de começo que ficou para o horário comercial (queda
 * que começou de noite). Agendado de 5 em 5 minutos em `app/Console/Kernel.php`.
 */
class IaForaCommand extends Command
{
    protected $signature = 'jana:ia-fora';

    protected $description = 'Estado da IA (fora ou respondendo) e aviso de queda pendente para o dono da conta da OpenAI.';

    public function handle(MonitorDaIa $monitor): int
    {
        $estado = $monitor->estado();

        if ($estado === null) {
            $this->info('A IA está respondendo.');

            return self::SUCCESS;
        }

        $avisou = $monitor->tentarAvisarComeco();
        $this->warn("A IA está fora desde {$estado['desde']} ({$estado['motivo']}, {$estado['falhas']} falhas). "
            . ($avisou ? 'Aviso enviado agora.' : ($estado['avisado'] ? 'Aviso já enviado.' : 'Aviso espera o horário comercial.')));

        return self::SUCCESS;
    }
}

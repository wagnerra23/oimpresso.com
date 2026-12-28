<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\Acesso\GuardaDosDados;
use Illuminate\Console\Command;

/** Apaga os dados pessoais das empresas sem contrato que a plataforma marcou, depois do prazo de guarda e da semana para desistir. */
final class AcessoApagarEncerradasCommand extends Command
{
    protected $signature = 'acesso:apagar-encerradas {--simular : Só mostra}';

    protected $description = 'Apaga os dados pessoais das empresas encerradas que foram marcadas';

    public function handle(GuardaDosDados $guarda): int
    {
        $feito = $guarda->apagarVencidas((bool) $this->option('simular'));
        foreach ($feito as $empresa => $oQue) {
            $this->line("Empresa {$empresa}: {$oQue}");
        }
        $this->line($feito === [] ? 'Nenhuma empresa marcada para hoje.' : count($feito).' empresa(s).');

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace App\Console\Commands\Loja;

use App\Services\Loja\Ia\TendenciasPelasFotos;
use Illuminate\Console\Command;

/** Foto enviada para ler tendência fica 90 dias e some (UC-VLOJ-706), com a chave ligada ou não. */
class ApagarFotosDeTendenciaCommand extends Command
{
    protected $signature = 'loja:apagar-fotos-de-tendencia';

    protected $description = 'Apaga as fotos de tendência com mais de 90 dias.';

    public function handle(TendenciasPelasFotos $fotos): int
    {
        $this->line("{$fotos->apagarVelhas()} foto(s) apagada(s).");

        return self::SUCCESS;
    }
}

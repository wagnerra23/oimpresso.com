<?php

declare(strict_types=1);

namespace App\Console\Commands\Loja;

use App\Business;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Mostra, liga e desliga as regras de loja de UMA empresa (`common_settings.regras_da_loja`).
 *
 *   php artisan loja:regras 98                                   # o que está ligado
 *   php artisan loja:regras 98 --ligar=promocao_no_caixa
 *   php artisan loja:regras 98 --ligar=bloqueio_por_atraso --valor=30
 *   php artisan loja:regras 98 --desligar=promocao_no_caixa
 */
class RegrasDaLojaCommand extends Command
{
    protected $signature = 'loja:regras
        {empresa : ID da empresa}
        {--ligar= : Regra a ligar}
        {--desligar= : Regra a desligar}
        {--valor= : Número da regra que pede um (dias, por exemplo)}';

    protected $description = 'Mostra, liga e desliga as regras de loja de uma empresa. Sem opção, só mostra.';

    public function handle(RegrasDaLoja $regras): int
    {
        $empresa = (int) $this->argument('empresa');
        if (! Business::query()->whereKey($empresa)->exists()) {
            $this->error("Empresa {$empresa} não existe.");

            return self::FAILURE;
        }
        try {
            if ($ligar = $this->option('ligar')) {
                $valor = $this->option('valor');
                $regras->definir($empresa, (string) $ligar, is_numeric($valor) ? (int) $valor : true);
            }
            if ($desligar = $this->option('desligar')) {
                $regras->definir($empresa, (string) $desligar, null);
            }
        } catch (InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $gravadas = $regras->todas($empresa);
        foreach (RegrasDaLoja::REGRAS as $regra => $texto) {
            $valor = $gravadas[$regra] ?? null;
            $this->line(sprintf('%-32s %-10s %s', $regra, $valor === null ? 'desligada' : (is_int($valor) ? (string) $valor : 'ligada'), $texto));
        }

        return self::SUCCESS;
    }
}

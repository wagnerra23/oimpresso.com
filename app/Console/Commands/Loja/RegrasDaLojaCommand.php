<?php

declare(strict_types=1);

namespace App\Console\Commands\Loja;

use App\Business;
use App\Services\Loja\LojaException;
use App\Services\Loja\OQueSeguraAChave;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Mostra, liga e desliga as regras de loja de UMA empresa (`common_settings.regras_da_loja`).
 *
 *   php artisan loja:regras 98                                   # o que está ligado
 *   php artisan loja:regras 98 --ligar=promocao_no_caixa
 *   php artisan loja:regras 98 --ligar=bloqueio_por_atraso --valor=30
 *   php artisan loja:regras 98 --ligar=crediario_juros_mes_pct --valor=1.99
 *   php artisan loja:regras 98 --desligar=promocao_no_caixa
 */
class RegrasDaLojaCommand extends Command
{
    protected $signature = 'loja:regras
        {empresa : ID da empresa}
        {--ligar= : Regra a ligar}
        {--desligar= : Regra a desligar}
        {--valor= : Número da regra que pede um (dias ou percentual, com ponto ou vírgula)}';

    protected $description = 'Mostra, liga e desliga as regras de loja de uma empresa. Sem opção, só mostra.';

    public function handle(RegrasDaLoja $regras, OQueSeguraAChave $segura): int
    {
        $empresa = (int) $this->argument('empresa');
        if (! Business::query()->whereKey($empresa)->exists()) {
            $this->error("Empresa {$empresa} não existe.");

            return self::FAILURE;
        }
        try {
            if ($ligar = $this->option('ligar')) {
                $valor = str_replace(',', '.', (string) $this->option('valor'));
                // Dias seguem inteiros; só o que tem casa decimal vira percentual quebrado.
                $regras->definir($empresa, (string) $ligar, match (true) {
                    ! is_numeric($valor) => true,
                    (float) $valor === floor((float) $valor) => (int) $valor,
                    default => (float) $valor,
                });
            }
            if ($desligar = $this->option('desligar')) {
                $aviso = $regras->ligada($empresa, (string) $desligar) ? $segura->aviso($empresa, (string) $desligar) : null;
                $regras->definir($empresa, (string) $desligar, null);
                if ($aviso !== null) {
                    $this->warn($aviso);
                }
            }
        } catch (InvalidArgumentException|LojaException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $gravadas = $regras->todas($empresa);
        foreach (RegrasDaLoja::REGRAS as $regra => $texto) {
            $valor = $gravadas[$regra] ?? null;
            $this->line(sprintf('%-32s %-10s %s', $regra, $valor === null ? 'desligada' : (is_int($valor) || is_float($valor) ? (string) $valor : 'ligada'), $texto));
        }

        return self::SUCCESS;
    }
}

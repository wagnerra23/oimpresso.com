<?php

declare(strict_types=1);

namespace App\Console\Commands\Suprimentos;

use App\Business;
use App\Services\Suprimentos\AntesDeLigarRegra;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use DomainException;
use Illuminate\Console\Command;
use InvalidArgumentException;

/**
 * Mostra, liga e desliga as regras de compra, estoque e fabricação de UMA empresa (US-ESTOQUE-007).
 *
 *   php artisan suprimentos:regras 98                                       # o que está ligado
 *   php artisan suprimentos:regras 98 --ligar=compra_paga_nao_exclui
 *   php artisan suprimentos:regras 98 --ligar=receber_ate_o_pedido --valor=5
 *   php artisan suprimentos:regras 98 --desligar=compra_paga_nao_exclui
 */
final class RegrasDeSuprimentosCommand extends Command
{
    protected $signature = 'suprimentos:regras
        {empresa : ID da empresa}
        {--ligar= : Regra a ligar}
        {--desligar= : Regra a desligar}
        {--valor= : Número da regra que aceita um (tolerância em %)}';

    protected $description = 'Mostra, liga e desliga as regras de compra, estoque e fabricação de uma empresa. Sem opção, só mostra.';

    public function handle(RegrasDeSuprimentos $regras, AntesDeLigarRegra $antes): int
    {
        $empresa = (int) $this->argument('empresa');
        if (! Business::whereKey($empresa)->exists()) {
            $this->error("Empresa {$empresa} não existe.");

            return self::FAILURE;
        }
        try {
            if ($ligar = $this->option('ligar')) {
                $valor = $this->option('valor');
                $antes->mudar($empresa, (string) $ligar, is_numeric($valor) ? max(0, (int) $valor) : true, null);
            }
            if ($desligar = $this->option('desligar')) {
                $antes->mudar($empresa, (string) $desligar, null, null);
            }
        } catch (DomainException|InvalidArgumentException $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        foreach (RegrasDeSuprimentos::REGRAS as $regra => $texto) {
            $valor = $regras->valor($empresa, $regra);
            $this->line(sprintf('%-28s %-10s %s', $regra, $valor === null ? 'desligada' : (is_int($valor) ? (string) $valor : 'ligada'), $texto));
        }

        return self::SUCCESS;
    }
}

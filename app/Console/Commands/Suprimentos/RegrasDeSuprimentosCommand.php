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
 * Mostra, liga e desliga as regras de compra, estoque e fabricação de UMA empresa (US-ESTOQUE-007). Em todas as ativas de
 * uma vez, só as que apenas acrescentam tela ou aviso (US-ESTOQUE-095); rodar de novo não muda nada.
 *
 *   php artisan suprimentos:regras 98                                       # o que está ligado
 *   php artisan suprimentos:regras 98 --ligar=compra_paga_nao_exclui
 *   php artisan suprimentos:regras 98 --ligar=receber_ate_o_pedido --valor=5
 *   php artisan suprimentos:regras 98 --desligar=compra_paga_nao_exclui
 *   php artisan suprimentos:regras --todas --ligar=telas --simular             # antes e depois, sem gravar
 *   php artisan suprimentos:regras --todas --ligar=telas
 */
final class RegrasDeSuprimentosCommand extends Command
{
    protected $signature = 'suprimentos:regras
        {empresa? : ID da empresa}
        {--todas : Todas as empresas ativas, no lugar do ID}
        {--simular : Com --todas, mostra o que mudaria sem gravar}
        {--ligar= : Regra a ligar; com --todas aceita várias, separadas por vírgula, ou "telas"}
        {--desligar= : Regra a desligar}
        {--valor= : Número da regra que aceita um (tolerância em %)}';

    protected $description = 'Mostra, liga e desliga as regras de compra, estoque e fabricação de uma empresa. Sem opção, só mostra.';

    public function handle(RegrasDeSuprimentos $regras, AntesDeLigarRegra $antes): int
    {
        if ($this->option('todas')) {
            return $this->emTodas($regras, $antes);
        }
        if ($this->option('simular')) {
            $this->error('A simulação só existe com --todas.');

            return self::FAILURE;
        }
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

    private function emTodas(RegrasDeSuprimentos $regras, AntesDeLigarRegra $antes): int
    {
        $ligar = (string) $this->option('ligar');
        $pedidas = $ligar === 'telas' ? RegrasDeSuprimentos::SO_TELAS : array_values(array_filter(array_map('trim', explode(',', $ligar))));
        $fora = array_diff($pedidas, RegrasDeSuprimentos::SO_TELAS);
        if ($pedidas === [] || $fora !== [] || $this->argument('empresa') !== null || $this->option('desligar') || $this->option('valor') !== null) {
            $this->error($fora !== [] ? 'Estas mudam venda, compra ou custo: ligue uma empresa por vez. '.implode(', ', $fora)
                : 'Com --todas, use só --ligar=telas ou --ligar=regra,regra (e --simular).');

            return self::FAILURE;
        }
        $simular = (bool) $this->option('simular');
        $falhas = 0;
        $mudou = 0;
        // SUPERADMIN: comando da plataforma, uma empresa ativa de cada vez.
        foreach (Business::query()->where('is_active', 1)->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id) as $empresa) {
            $ja = array_values(array_filter($pedidas, fn (string $r) => $regras->ligada($empresa, $r)));
            $novas = array_values(array_diff($pedidas, $ja));
            try {
                foreach ($simular ? [] : $novas as $regra) {
                    $antes->mudar($empresa, $regra, true, null);
                }
            } catch (\Throwable $e) {
                $falhas++;
                $this->error("Empresa {$empresa}: ".$e->getMessage());

                continue;
            }
            $mudou += $novas === [] ? 0 : 1;
            $depois = $simular ? count($pedidas) : count(array_filter($pedidas, fn (string $r) => $regras->ligada($empresa, $r)));
            $this->line(sprintf('empresa %-6d antes %2d  depois %2d%s', $empresa, count($ja), $depois, $ja === [] ? '' : '  já ligadas: '.implode(', ', $ja)));
        }
        $this->line(($simular ? 'Simulação, nada foi gravado. Mudaria em ' : 'Mudou em ')."{$mudou} empresa(s), com ".count($pedidas)." regra(s) cada. Falhas: {$falhas}.");

        return $falhas === 0 ? self::SUCCESS : self::FAILURE;
    }
}

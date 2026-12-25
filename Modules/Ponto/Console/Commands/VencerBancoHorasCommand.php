<?php

declare(strict_types=1);

namespace Modules\Ponto\Console\Commands;

use Illuminate\Console\Command;
use Modules\Ponto\Services\BancoHorasService;

/**
 * `ponto:vencer-banco-horas` — tira do saldo o crédito que passou do prazo, nas empresas que ligaram
 * `banco_horas.vence_no_prazo`. Os minutos vencidos aparecem na folha do mês como hora a pagar.
 */
class VencerBancoHorasCommand extends Command
{
    protected $signature = 'ponto:vencer-banco-horas';

    protected $description = 'Vence o crédito do banco de horas que passou do prazo de compensação.';

    public function handle(BancoHorasService $banco): int
    {
        $this->info("{$banco->expirarSaldosAntigos()} minuto(s) venceram e vão para a folha.");

        return self::SUCCESS;
    }
}

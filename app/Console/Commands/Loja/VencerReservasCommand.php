<?php

declare(strict_types=1);

namespace App\Console\Commands\Loja;

use App\Services\Loja\PedidosDaLoja;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Reserva com o prazo vencido (UC-VLOJ-353): a peça volta a vender e o sinal fica de crédito do cliente. Só empresa com
 * a chave ligada; roda todo dia, e na mão com `php artisan loja:vencer-reservas --business=98`.
 */
class VencerReservasCommand extends Command
{
    protected $signature = 'loja:vencer-reservas {--business= : Só esta empresa}';

    protected $description = 'Solta as peças das reservas com o prazo vencido.';

    public function handle(PedidosDaLoja $pedidos): int
    {
        $empresas = $this->option('business') ? [(int) $this->option('business')]
            : DB::table('loja_pedidos')->whereIn('etapa', ['reservado', 'separado'])->distinct()->pluck('business_id')->map(fn ($id) => (int) $id)->all();
        $falhou = false;
        foreach ($empresas as $empresa) {
            try {
                if ($pedidos->ligada($empresa)) {
                    $this->line("Empresa {$empresa}: {$pedidos->vencer($empresa)} reserva(s) vencida(s).");
                }
            } catch (Throwable $e) { // uma empresa com problema não prende as peças das outras (UC-VLOJ-550)
                report($e);
                $falhou = true;
                $this->error("Empresa {$empresa}: não deu para soltar as reservas vencidas.");
            }
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }
}

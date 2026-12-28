<?php

declare(strict_types=1);

namespace App\Console\Commands\Loja;

use App\Services\Loja\PedidoDoTerminal;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Pedido do terminal que ninguém pagou no prazo solta as peças (UC-VLOJ-686). Na mão: `php artisan loja:soltar-autoatendimento --business=98`. */
class SoltarAutoatendimentoCommand extends Command
{
    protected $signature = 'loja:soltar-autoatendimento {--business= : Só esta empresa}';

    protected $description = 'Solta as peças dos pedidos do autoatendimento com o prazo vencido.';

    public function handle(PedidoDoTerminal $pedidos): int
    {
        $empresas = $this->option('business') ? [(int) $this->option('business')]
            : DB::table('loja_auto_pedidos')->whereIn('situacao', ['montando', 'aguardando'])->distinct()->pluck('business_id')->map(fn ($id) => (int) $id)->all();
        $falhou = false;
        foreach ($empresas as $empresa) {
            try {
                $this->line("Empresa {$empresa}: {$pedidos->soltarVencidos($empresa)} pedido(s) solto(s).");
            } catch (Throwable $e) { // uma empresa com problema não prende as peças das outras
                report($e);
                $falhou = true;
            }
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }
}

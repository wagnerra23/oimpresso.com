<?php

declare(strict_types=1);

namespace Modules\Manufacturing\Console;

use App\Transaction;
use Illuminate\Console\Command;
use Modules\Manufacturing\Services\CustoPeloLoteConsumido;

/**
 * Prévia da regra `custo_pelo_lote_consumido` (US-ESTOQUE-007): mostra o custo gravado e o que seria pelo lote nas
 * últimas ordens finalizadas de UMA empresa. Só lê; ordem já gravada nunca muda.
 *
 *   php artisan fabricacao:previa-custo-pelo-lote 98 --ordens=50
 */
final class PreviaDoCustoPeloLoteCommand extends Command
{
    protected $signature = 'fabricacao:previa-custo-pelo-lote {empresa : ID da empresa} {--ordens=50 : quantas das últimas ordens}';

    protected $description = 'Compara o custo gravado com o custo pelos lotes consumidos nas últimas ordens de fabricação (só leitura)';

    public function handle(CustoPeloLoteConsumido $custo): int
    {
        $empresa = (int) $this->argument('empresa');
        $linhas = [];
        $ordens = Transaction::where('business_id', $empresa)->where('type', 'production_purchase')->where('mfg_is_final', 1)
            ->orderByDesc('id')->limit(max(1, (int) $this->option('ordens')))->get();
        foreach ($ordens as $ordem) {
            $a = $custo->apurar($empresa, $ordem);
            $gravado = $a['quantidade'] > 0 ? (float) $ordem->final_total / $a['quantidade'] : 0.0;
            $linhas[] = [$ordem->ref_no, number_format($gravado, 4, ',', ''), number_format($a['unitario'], 4, ',', ''),
                $gravado > 0 ? number_format(($a['unitario'] / $gravado - 1) * 100, 1, ',', '').'%' : '-'];
        }
        $linhas === [] ? $this->info('Nenhuma ordem finalizada nesta empresa.') : $this->table(['Ordem', 'Custo gravado', 'Custo pelo lote', 'Diferença'], $linhas);

        return self::SUCCESS;
    }
}

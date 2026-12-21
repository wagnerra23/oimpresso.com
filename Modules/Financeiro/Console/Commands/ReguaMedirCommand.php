<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use Illuminate\Console\Command;
use Modules\Financeiro\Services\MedidaReguaCobranca;

/**
 * `financeiro:regua-medir {business}` — % dos títulos a receber ainda em aberto N dias depois do
 * vencimento (padrão 10 e 30, janela de 90 dias). Só leitura; conta títulos, não mostra valor.
 */
class ReguaMedirCommand extends Command
{
    protected $signature = 'financeiro:regua-medir {business : id do business}
        {--dias=10,30 : dias depois do vencimento, separados por vírgula}
        {--janela=90 : vencimentos dos últimos N dias}
        {--hoje= : data de referência (AAAA-MM-DD), padrão hoje}
        {--json : saída em JSON}';

    protected $description = 'Régua de cobrança: % dos títulos a receber ainda em aberto em D+N (só leitura).';

    public function handle(MedidaReguaCobranca $medida): int
    {
        $dias = array_values(array_filter(array_map('intval', explode(',', (string) $this->option('dias'))), fn ($d) => $d >= 0));
        $janela = max(1, (int) $this->option('janela'));
        $r = $medida->medir((int) $this->argument('business'), $dias ?: [10, 30], $janela, $this->option('hoje') ?: null);

        if ($this->option('json')) {
            $this->line((string) json_encode($r, JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }
        $this->table(['D+N', 'Títulos', 'Em aberto', '% em aberto'],
            array_map(fn ($l) => ["D+{$l['dias']}", $l['titulos'], $l['em_aberto'], number_format($l['percentual_em_aberto'], 1, ',', '').'%'], $r));

        return self::SUCCESS;
    }
}

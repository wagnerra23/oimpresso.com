<?php

declare(strict_types=1);

namespace App\Console\Commands\Sells;

use App\Domain\Devolucao\Services\BackfillOcorrenciasLegado;
use Illuminate\Console\Command;

/**
 * Backfill das devoluções antigas para ocorrências `legado` (ADR 0465, decisão 9; onda 1, passo 1).
 *
 * NÃO MUDA NENHUM VALOR NEM ESTOQUE: só insere em `devolucao_ocorrencias` e
 * `devolucao_ocorrencia_itens`. A lógica mora em App\Domain\Devolucao\Services\BackfillOcorrenciasLegado.
 *
 * Uso:
 *   php artisan devolucao:backfill-ocorrencias --dry-run              # por empresa: o que seria criado
 *   php artisan devolucao:backfill-ocorrencias --dry-run --business=98
 *   php artisan devolucao:backfill-ocorrencias --business=98          # grava e confere R2/R3 em seguida
 *   php artisan devolucao:backfill-ocorrencias --verificar            # só confere R2 e R3, linha a linha
 *
 * Sem `--business`, percorre as empresas com devolução UMA A UMA (cada uma na sua transação e com
 * o business_id explícito em toda consulta — Tier 0, ADR 0093).
 *
 * Saída: 0 quando tudo bate; 1 quando a verificação encontra divergência.
 */
class DevolucaoBackfillOcorrenciasCommand extends Command
{
    protected $signature = 'devolucao:backfill-ocorrencias
        {--business= : ID da empresa (padrão: todas com devolução, uma a uma)}
        {--dry-run : Só mostra, por empresa, o que seria criado (contagens, valores e quantidades)}
        {--verificar : Só confere as regras R2 e R3 da ADR 0465, linha a linha}
        {--limite=50 : Quantas anomalias ou divergências listar por empresa}';

    protected $description = 'ADR 0465: cria uma ocorrência "legado" para cada devolução de venda existente (sem mudar valor nem estoque).';

    public function handle(BackfillOcorrenciasLegado $backfill): int
    {
        $business = $this->option('business');
        $businessId = $business !== null && $business !== '' ? (int) $business : null;
        if ($businessId !== null && $businessId <= 0) {
            $this->error('--business precisa ser o ID de uma empresa.');

            return self::FAILURE;
        }
        $limite = max(0, (int) $this->option('limite'));

        $empresas = $backfill->empresas($businessId);
        if ($empresas === []) {
            $this->info('Nenhuma devolução de venda encontrada.');

            return self::SUCCESS;
        }

        if ($this->option('verificar')) {
            return $this->verificar($backfill, $empresas, $limite);
        }

        if ($this->option('dry-run')) {
            $this->info('DRY-RUN — nada será gravado.');
            $this->resumo($backfill, $empresas, $limite);

            return self::SUCCESS;
        }

        $linhas = [];
        foreach ($empresas as $id) {
            $r = $backfill->gravar($id);
            $linhas[] = [$id, $r['criadas'], $r['itens'], $r['ja_com_ocorrencia'], $r['anomalias']];
        }
        $this->info('Gravado (só linhas novas nas tabelas de ocorrência):');
        $this->table(['empresa', 'ocorrências criadas', 'itens', 'já tinham ocorrência', 'anomalias (fora)'], $linhas);

        $this->line('');
        $this->info('Conferência R2/R3 depois de gravar:');

        return $this->verificar($backfill, $empresas, $limite);
    }

    /**
     * @param  list<int>  $empresas
     */
    private function resumo(BackfillOcorrenciasLegado $backfill, array $empresas, int $limite): void
    {
        $linhas = [];
        $detalhes = [];
        foreach ($empresas as $id) {
            $r = $backfill->resumo($id);
            $anomalias = [];
            foreach ($r['anomalias'] as $motivo => $n) {
                $anomalias[] = "{$motivo}: {$n}";
            }
            $linhas[] = [
                $id,
                $r['devolucoes'],
                $r['ja_com_ocorrencia'],
                $r['a_criar'],
                $r['itens'],
                $this->num($r['soma_quantidade']),
                $this->num($r['soma_total_antes_imposto']),
                $this->num($r['soma_imposto']),
                $this->num($r['soma_desconto']),
                $this->num($r['soma_total']),
                $anomalias === [] ? '—' : implode('; ', $anomalias),
            ];
            foreach (array_slice($r['detalhe_anomalias'], 0, $limite) as $a) {
                $detalhes[] = [$id, $a['sell_return_id'], $a['venda_id'] ?? '—', $a['motivo']];
            }
        }

        $this->table(
            ['empresa', 'devoluções', 'já com ocorrência', 'a criar', 'itens', 'Σ quantidade', 'Σ antes do imposto', 'Σ imposto', 'Σ desconto', 'Σ total', 'anomalias (ficam fora)'],
            $linhas
        );
        if ($detalhes !== []) {
            $this->warn('Anomalias (não são gravadas; precisam de análise):');
            $this->table(['empresa', 'sell_return', 'venda', 'motivo'], $detalhes);
        }
    }

    /**
     * @param  list<int>  $empresas
     */
    private function verificar(BackfillOcorrenciasLegado $backfill, array $empresas, int $limite): int
    {
        $total = 0;
        $linhas = [];
        foreach ($empresas as $id) {
            $divergencias = $backfill->verificar($id);
            $total += count($divergencias);
            foreach (array_slice($divergencias, 0, $limite) as $d) {
                $linhas[] = [
                    $id,
                    $d['regra'],
                    $d['venda_id'] ?? '—',
                    $d['sell_line_id'] ?? '—',
                    $d['sell_return_id'] ?? '—',
                    $this->num($d['esperado']),
                    $this->num($d['encontrado']),
                ];
            }
        }

        if ($total === 0) {
            $this->info('R2 e R3 conferidas: nenhuma divergência.');

            return self::SUCCESS;
        }

        $this->error("{$total} divergência(s) em R2/R3:");
        $this->table(['empresa', 'regra', 'venda', 'linha', 'sell_return', 'acumulado', 'soma das ocorrências'], $linhas);

        return self::FAILURE;
    }

    private function num(float $n): string
    {
        return number_format($n, 4, ',', '.');
    }
}

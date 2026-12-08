<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Console\Command;
use Modules\Financeiro\Services\Simulacao\SimuladorRegrasDre;

/**
 * ADR 0482 · D-G6 — antes → depois, por mês, do resultado operacional da DRE se as regras D4, D2 e D3
 * fossem ligadas numa empresa. NÃO GRAVA NADA.
 *
 * Só existe `--dry-run`: ligar regra que muda valor é decisão [W] depois da aprovação da Eliana e do
 * contador (Regra Mestre de valor). Os valores saem só no terminal; o comando não grava log nem arquivo.
 *
 * Saída 2 quando algum mês não confere com a DRE oficial: a simulação leu outros títulos e aquele mês
 * não serve como antes → depois.
 */
class SimularRegrasDreCommand extends Command
{
    protected $signature = 'financeiro:simular-regras-dre
        {--business= : business_id (obrigatório — Tier 0)}
        {--de= : primeiro mês, AAAA-MM (obrigatório)}
        {--ate= : último mês, AAAA-MM (padrão: o mesmo de --de; no máximo 36 meses)}
        {--dry-run : obrigatório — só calcula, nunca grava}';

    protected $description = 'Simulação (dry-run) por mês do efeito das regras D4, D2 e D3 da ADR 0482 na DRE';

    public function handle(SimuladorRegrasDre $simulador, ContextoEmpresa $contexto): int
    {
        $businessId = (int) $this->option('business');
        if ($businessId <= 0) {
            $this->error('--business=N é obrigatório.');

            return self::FAILURE;
        }
        if (! $this->option('dry-run')) {
            $this->error('Só existe --dry-run: ligar as regras é decisão [W], depois da aprovação da Eliana e do contador.');

            return self::FAILURE;
        }
        $de = (string) $this->option('de');
        $ate = (string) ($this->option('ate') ?: $de);
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $de) || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $ate) || $ate < $de) {
            $this->error('--de e --ate no formato AAAA-MM, com --ate igual ou depois de --de.');

            return self::FAILURE;
        }

        $meses = $contexto->comEmpresa($businessId, fn () => $simulador->simular($businessId, $de, $ate));

        $this->info(sprintf('business %d · %d mês(es) · DRY-RUN, nada é gravado', $businessId, count($meses)));

        $f = fn (?float $v) => $v === null ? 'não medido' : number_format($v, 2, ',', '.');
        $this->table(
            ['mês', 'DRE oficial', 'hoje', '+D4', '+D4+D2', '+D4+D2+D3', 'Lucro e Prejuízo', 'L&P − DRE(+D3)', 'confere'],
            array_map(fn (array $m) => [
                $m['mes'], $f($m['dre_oficial']), $f($m['hoje']), $f($m['d4']), $f($m['d2']), $f($m['d3']),
                $f($m['lucro_prejuizo']), $f($m['lucro_prejuizo'] === null ? null : round($m['lucro_prejuizo'] - $m['d3'], 2)),
                $m['confere'] ? 'sim' : 'NÃO',
            ], $meses)
        );
        $this->table(
            ['mês', 'títulos sem plano', 'pagos com título cancelado', 'pagos sem título', 'títulos de caixa'],
            array_map(fn (array $m) => [$m['mes'], ...array_values($m['contagem'])], $meses)
        );
        $this->line('Colunas cumulativas: cada cenário inclui os anteriores. Valor = resultado operacional da DRE.');

        $divergentes = array_values(array_filter($meses, fn (array $m) => ! $m['confere']));
        if ($divergentes !== []) {
            $this->warn(sprintf('%d mês(es) não conferem com a DRE oficial (%s): o antes → depois deles não vale.',
                count($divergentes), implode(', ', array_column($divergentes, 'mes'))));

            return 2;
        }

        return self::SUCCESS;
    }
}

<?php

declare(strict_types=1);

namespace Modules\Financeiro\Console\Commands;

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Modules\Financeiro\Services\Simulacao\SimuladorRegraRecebido;

/**
 * Antes → depois do "recebido/pago no período" (preparação aprovada por [W] em 2026-12-10).
 * NÃO GRAVA NADA: só SELECT, sem cache, sem log em tabela. Os valores saem só no terminal.
 *
 * Mês a mês, para receber e para pagar: o que cada cálculo atual dá hoje (B, C, D por vencimento e
 * por data de pagamento, E) e o valor da regra única (aba Realizado do Fluxo de Caixa), com a
 * contagem de baixas e o porquê da diferença. Trocar o cálculo de qualquer tela é outro passo, com
 * aprovação humana (regra mestre de VALOR).
 */
class SimularRegraRecebidoCommand extends Command
{
    protected $signature = 'financeiro:simular-regra-recebido
        {business_id : business_id (obrigatório — Tier 0)}
        {--inicio= : primeiro dia, AAAA-MM-DD (padrão: 1º dia de 3 meses atrás)}
        {--fim= : último dia, AAAA-MM-DD (padrão: último dia do mês atual)}';

    protected $description = 'Simulação só-leitura: recebido/pago no período por cada cálculo atual × regra única do Realizado';

    public function handle(SimuladorRegraRecebido $simulador, ContextoEmpresa $contexto): int
    {
        $businessId = (int) $this->argument('business_id');
        if ($businessId <= 0) {
            $this->error('business_id é obrigatório.');

            return self::FAILURE;
        }

        $hoje = CarbonImmutable::today();
        try {
            $inicio = $this->option('inicio') ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->option('inicio')) : $hoje->startOfMonth()->subMonthsNoOverflow(3);
            $fim = $this->option('fim') ? CarbonImmutable::createFromFormat('!Y-m-d', (string) $this->option('fim')) : $hoje->endOfMonth()->startOfDay();
        } catch (\Throwable) {
            $inicio = $fim = null;
        }
        if (! $inicio || ! $fim || $fim->lt($inicio) || $inicio->diffInMonths($fim) > 36) {
            $this->error('--inicio e --fim no formato AAAA-MM-DD, --fim igual ou depois de --inicio, no máximo 36 meses.');

            return self::FAILURE;
        }

        $linhas = $contexto->comEmpresa($businessId, fn () => $this->simularMesAMes($simulador, $businessId, $inicio, $fim));

        $this->info(sprintf('business %d · %s a %s · SÓ LEITURA, nada é gravado', $businessId, $inicio->toDateString(), $fim->toDateString()));
        $f = fn (?array $c) => $c === null ? '—' : sprintf('%s (%d)', number_format($c['valor'], 2, ',', '.'), $c['qtd']);
        $n = fn (float $v) => number_format($v, 2, ',', '.');

        foreach (['receber' => 'RECEBIDO (receber)', 'pagar' => 'PAGO (pagar)'] as $tipo => $titulo) {
            $doTipo = array_values(array_filter($linhas, fn (array $l) => $l['tipo'] === $tipo));
            $this->newLine();
            $this->line("<options=bold>{$titulo}</> — valor (qtd de baixas)");
            $this->table(
                ['período', 'REGRA ÚNICA', 'B Fluxo sem.', 'C Resumo', 'D venc.', 'D pagto', 'E DAS', 'única − B', 'única − C', 'única − D venc.', 'única − D pagto', 'única − E'],
                array_map(function (array $l) use ($f, $n) {
                    $r = ['valor' => $l['regra']['principal'], 'qtd' => $l['regra']['qtd']];
                    $a = $l['atuais'];
                    $d = fn (?array $c) => $c === null ? '—' : $n(round($r['valor'] - $c['valor'], 2));

                    return [$l['inicio'].' a '.$l['fim'], $f($r), $f($a['B']), $f($a['C']), $f($a['D_vencimento']), $f($a['D_pagamento']), $f($a['E']),
                        $d($a['B']), $d($a['C']), $d($a['D_vencimento']), $d($a['D_pagamento']), $d($a['E'])];
                }, $doTipo)
            );
            $this->table(
                ['período', 'única c/ encargos', 'única sem cancelado', 'linhas de estorno', 'baixas estornadas', 'compensação', 'título deletado', 'título cancelado', 'cancelado que fica na única', 'juros', 'multa', 'desconto'],
                array_map(function (array $l) use ($f, $n) {
                    $x = $l['decomposicao'];
                    $sc = $l['regra_sem_cancelados'];

                    return [$l['inicio'].' a '.$l['fim'], $n($l['regra']['total_com_encargos']), $f(['valor' => $sc['principal'], 'qtd' => $sc['qtd']]),
                        $f($x['linhas_de_estorno']), $f($x['baixas_estornadas']), $f($x['compensacao']), $f($x['titulo_deletado']),
                        $f($x['titulo_cancelado']), $f($x['cancelado_na_regra_unica']),
                        $n($x['encargos_na_regra_unica']['juros']), $n($x['encargos_na_regra_unica']['multa']), $n($x['encargos_na_regra_unica']['desconto'])];
                }, $doTipo)
            );
        }

        $this->newLine();
        $this->line('REGRA ÚNICA = SUM(valor_baixa) pela seleção da aba Realizado (FluxoRealizadoService). C, D e E somam valor_baixa + juros + multa − desconto.');
        $this->line('D venc. filtra pelo VENCIMENTO do título (padrão da Unificada), não pela data da baixa. Categorias da decomposição podem se sobrepor.');

        return self::SUCCESS;
    }

    /** @return list<array<string, mixed>> */
    private function simularMesAMes(SimuladorRegraRecebido $simulador, int $businessId, CarbonImmutable $inicio, CarbonImmutable $fim): array
    {
        $linhas = [];
        for ($m = $inicio->startOfMonth(); $m->lte($fim); $m = $m->addMonthNoOverflow()) {
            $de = $m->lt($inicio) ? $inicio : $m;
            $ate = $m->endOfMonth()->startOfDay()->gt($fim) ? $fim : $m->endOfMonth()->startOfDay();
            foreach (['receber', 'pagar'] as $tipo) {
                $linhas[] = $simulador->simular($businessId, $de->toDateString(), $ate->toDateString(), $tipo);
            }
        }

        return $linhas;
    }
}

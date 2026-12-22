<?php

declare(strict_types=1);

namespace Modules\Ponto\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Ponto\Services\ApuracaoAutomaticaService;
use Modules\Ponto\Services\ApuracaoService;

/**
 * ponto:apurar-dia — apura um dia (default: ontem, BRT) de todos os colaboradores que
 * controlam ponto, empresa por empresa (auditoria Ponto 2026-12-22, eixo 4, P1-A).
 *
 * Idempotente: `apurar()` recalcula a mesma linha de `ponto_apuracao_dia`; rodar duas vezes
 * dá o mesmo resultado. Pula competência fechada e dia AJUSTADO/CONSOLIDADO/FECHADO
 * (ApuracaoAutomaticaService::bloqueio). Uma falha num colaborador é logada e o laço
 * segue; no fim, sai com FAILURE para o onFailure do Kernel registrar.
 *
 * --dry-run (regra de valor do proibicoes.md): apura tudo DENTRO de uma transação e
 * desfaz no fim. Mostra, por empresa, quantos dias seriam apurados e o antes → depois das
 * somas de minutos (trabalhado, HE, falta, atraso, crédito e débito de banco de horas).
 * Nada é gravado. É o insumo da decisão [W] de ligar o agendamento em produção.
 *
 * Tier 0 (ADR 0093): o business é sempre explícito; nada vem de sessão.
 *
 * Uso:
 *   php artisan ponto:apurar-dia --dry-run
 *   php artisan ponto:apurar-dia --data=2026-12-21 --business=98
 */
class ApurarDiaCommand extends Command
{
    protected $signature = 'ponto:apurar-dia
        {--data= : Dia a apurar (AAAA-MM-DD). Default: ontem no fuso de Brasília}
        {--business= : Só esta empresa (default: todas com colaborador que controla ponto)}
        {--dry-run : Calcula e mostra o antes → depois, sem gravar nada}';

    protected $description = 'Apura o dia (default ontem) de cada empresa do Ponto. Idempotente; --dry-run mostra o impacto sem gravar.';

    /** Campos somados no antes → depois (minutos). */
    private const CAMPOS = [
        'realizada_trabalhada_minutos' => 'trabalhado',
        'he_diurna_minutos'            => 'HE diurna',
        'he_noturna_minutos'           => 'HE noturna',
        'falta_minutos'                => 'falta',
        'atraso_minutos'               => 'atraso',
        'banco_horas_credito_minutos'  => 'BH crédito',
        'banco_horas_debito_minutos'   => 'BH débito',
    ];

    public function handle(ApuracaoAutomaticaService $auto, ApuracaoService $apuracao): int
    {
        $data = $this->option('data')
            ? Carbon::parse((string) $this->option('data'))->toDateString()
            : Carbon::now('America/Sao_Paulo')->subDay()->toDateString();
        $dryRun = (bool) $this->option('dry-run');
        $soBusiness = $this->option('business') !== null ? (int) $this->option('business') : null;

        $this->info(($dryRun ? '[DRY-RUN — nada será gravado] ' : '') . "Apuração do dia {$data}");

        $linhas = [];
        $totalFalhas = 0;

        foreach ($auto->empresas($soBusiness) as $businessId) {
            $r = ['business' => $businessId, 'colab' => 0, 'novos' => 0, 'existentes' => 0,
                'pulados' => [], 'falhas' => 0, 'antes' => [], 'depois' => [], 'divergencia' => 0];

            if ($dryRun) {
                DB::beginTransaction();
            }

            try {
                foreach ($auto->colaboradoresDoDia($businessId, $data) as $colab) {
                    $r['colab']++;
                    $motivo = $auto->bloqueio($businessId, (int) $colab->id, $data);
                    if ($motivo !== null) {
                        $r['pulados'][$motivo] = ($r['pulados'][$motivo] ?? 0) + 1;
                        continue;
                    }

                    $antes = $this->linha($businessId, (int) $colab->id, $data);
                    $antes === null ? $r['novos']++ : $r['existentes']++;

                    try {
                        $apuracao->apurar($colab, Carbon::parse($data));
                    } catch (\Throwable $e) {
                        $r['falhas']++;
                        Log::error('ponto.apuracao.diaria.falhou', [
                            'business_id' => $businessId,
                            'colaborador_id' => (int) $colab->id,
                            'data' => $data,
                            'erro' => $e->getMessage(),
                        ]);
                        continue;
                    }

                    $depois = $this->linha($businessId, (int) $colab->id, $data);
                    foreach (array_keys(self::CAMPOS) as $c) {
                        $r['antes'][$c] = ($r['antes'][$c] ?? 0) + (int) ($antes->{$c} ?? 0);
                        $r['depois'][$c] = ($r['depois'][$c] ?? 0) + (int) ($depois->{$c} ?? 0);
                    }
                    if (($depois->estado ?? null) === 'DIVERGENCIA') {
                        $r['divergencia']++;
                    }
                }
            } finally {
                if ($dryRun && DB::transactionLevel() > 0) {
                    DB::rollBack();
                }
            }

            $totalFalhas += $r['falhas'];
            $linhas[] = $r;

            Log::info('ponto.apuracao.diaria.empresa', [
                'business_id' => $businessId, 'data' => $data, 'dry_run' => $dryRun,
                'colaboradores' => $r['colab'], 'novos' => $r['novos'], 'existentes' => $r['existentes'],
                'pulados' => $r['pulados'], 'falhas' => $r['falhas'],
            ]);
        }

        $this->renderizar($linhas);

        if ($totalFalhas > 0) {
            $this->error("{$totalFalhas} colaborador(es) falharam — ver ponto.apuracao.diaria.falhou no log.");

            return self::FAILURE;
        }

        return self::SUCCESS;
    }

    private function linha(int $businessId, int $colaboradorId, string $data): ?object
    {
        return DB::table('ponto_apuracao_dia')
            ->where('business_id', $businessId)
            ->where('colaborador_config_id', $colaboradorId)
            ->whereDate('data', $data)
            ->first();
    }

    /** @param array<int, array<string, mixed>> $linhas */
    private function renderizar(array $linhas): void
    {
        if ($linhas === []) {
            $this->line('Nenhuma empresa com colaborador que controla ponto.');

            return;
        }

        $this->table(
            ['empresa', 'colab.', 'dias novos', 'já tinham', 'pulados', 'falhas', 'c/ divergência'],
            array_map(fn ($r) => [
                $r['business'], $r['colab'], $r['novos'], $r['existentes'],
                $r['pulados'] === [] ? '0' : implode(', ', array_map(fn ($k, $v) => "{$k}={$v}", array_keys($r['pulados']), $r['pulados'])),
                $r['falhas'], $r['divergencia'],
            ], $linhas)
        );

        $this->line('Antes → depois (soma em minutos, só dos dias apurados):');
        $rows = [];
        foreach ($linhas as $r) {
            foreach (self::CAMPOS as $c => $rotulo) {
                $a = (int) ($r['antes'][$c] ?? 0);
                $d = (int) ($r['depois'][$c] ?? 0);
                if ($a === 0 && $d === 0) {
                    continue;
                }
                $rows[] = [$r['business'], $rotulo, $a, $d, sprintf('%+d', $d - $a)];
            }
        }
        $rows === []
            ? $this->line('  (nenhum minuto muda)')
            : $this->table(['empresa', 'campo', 'antes', 'depois', 'delta'], $rows);
    }
}

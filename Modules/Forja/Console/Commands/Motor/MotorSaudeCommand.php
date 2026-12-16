<?php

declare(strict_types=1);

namespace Modules\Forja\Console\Commands\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Saúde do motor para o time: só contagens agregadas, sem nome de cliente nem
 * valor por empresa (o dado da empresa fica nas tabelas `forja_motor_*`).
 */
class MotorSaudeCommand extends Command
{
    protected $signature = 'forja:motor:saude {--json}';

    protected $description = 'Mostra se o ciclo do motor rodou hoje e quantas tarefas foram propostas, decididas e medidas (agregado).';

    public function handle(): int
    {
        if (! Schema::hasTable('forja_motor_tarefas')) {
            $this->error('Tabelas do motor não existem (rode as migrations).');

            return self::FAILURE;
        }

        $hoje = CarbonImmutable::now('America/Sao_Paulo')->toDateString();
        $semana = CarbonImmutable::now('America/Sao_Paulo')->subDays(7)->toDateString();

        // SUPERADMIN: saúde de plataforma — só agregados entre empresas, nenhuma linha de cliente sai daqui.
        $tarefas = DB::table('forja_motor_tarefas');
        $saude = [
            'rodou_hoje'          => DB::table('forja_motor_sinais')->whereDate('ciclo_data', $hoje)->exists(),
            'empresas_hoje'       => DB::table('forja_motor_sinais')->whereDate('ciclo_data', $hoje)->distinct()->count('business_id'),
            'propostas_7d'        => (clone $tarefas)->whereDate('ciclo_data', '>=', $semana)->where('grupo', 'tratado')->count(),
            'decididas_7d'        => (clone $tarefas)->whereDate('ciclo_data', '>=', $semana)->whereIn('status', ['aprovada', 'parqueada', 'recusada'])->count(),
            'controle_7d'         => (clone $tarefas)->whereDate('ciclo_data', '>=', $semana)->where('grupo', 'controle')->count(),
            'resultados_medidos'  => DB::table('forja_motor_resultados')->count(),
        ];

        if ($this->option('json')) {
            $this->line((string) json_encode($saude));
        } else {
            foreach ($saude as $k => $v) {
                $this->line(sprintf('%-20s %s', $k, is_bool($v) ? ($v ? 'sim' : 'não') : (string) $v));
            }
        }

        return $saude['rodou_hoje'] ? self::SUCCESS : self::FAILURE;
    }
}

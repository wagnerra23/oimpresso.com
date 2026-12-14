<?php

declare(strict_types=1);

namespace Modules\Forja\Console\Commands\Motor;

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Services\Motor\Gerente\RodadaDoGerente;
use Throwable;

/**
 * O gerente de gabinete (US-FORJA-014, onda B): toca as tarefas dele, dispara lembretes e rotinas
 * na hora (fuso America/Sao_Paulo) e mede os vigias. Agendado de 15 em 15 min, em live. Cada
 * empresa roda isolada, com a empresa dela no contexto (ADR 0453).
 *
 * Com `all`, só passa nas empresas que têm rotina ativa, tarefa aberta ou reposição aprovada recente.
 */
class MotorGerenteCommand extends Command
{
    protected $signature = 'forja:motor:gerente {--business=all : id da empresa ou "all"}';

    protected $description = 'Gerente do motor: anda as tarefas do gerente, dispara lembretes e rotinas e mede os vigias. Nada vai para cliente.';

    public function handle(RodadaDoGerente $rodada, ContextoEmpresa $contexto): int
    {
        $agora = CarbonImmutable::now();
        $opcao = (string) $this->option('business');
        if ($opcao === 'all') {
            $empresas = RodadaDoGerente::empresasComTrabalho($agora);
        } elseif (ctype_digit($opcao) && (int) $opcao > 0) {
            $empresas = [(int) $opcao];
        } else {
            $this->error('--business precisa ser um id ou "all".');

            return self::FAILURE;
        }

        $falhas = 0;
        foreach ($empresas as $biz) {
            try {
                $r = $contexto->comEmpresa($biz, fn () => $rodada->rodar($biz, $agora));
                $this->line(sprintf('empresa %d: %s, %d tarefa(s) andaram, %d aviso(s), celular %s', $biz, $r['status'], $r['andaram'] ?? 0, $r['avisos'] ?? 0, $r['celular'] ?? '-'));
            } catch (Throwable $e) {
                $falhas++;
                Log::error('forja.motor.gerente.empresa_falhou', ['business_id' => $biz, 'erro' => $e->getMessage()]);
                $this->error("empresa {$biz}: falhou ({$e->getMessage()}).");
            }
        }

        return $falhas > 0 && $falhas === count($empresas) ? self::FAILURE : self::SUCCESS;
    }
}

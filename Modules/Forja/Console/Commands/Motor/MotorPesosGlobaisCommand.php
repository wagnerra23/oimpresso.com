<?php

declare(strict_types=1);

namespace Modules\Forja\Console\Commands\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Services\Motor\PesosEntreEmpresas;
use Throwable;

/**
 * Recontagem semanal do aprendizado entre empresas (ADR 0496 item 5). Sugestão de
 * agenda: segunda 04:30 BRT, antes do ciclo das 05:30. Grava só somas por tipo de
 * ação em `forja_motor_pesos_globais` (sem empresa), e só com ≥ 5 empresas por ação.
 * Não lê nem grava dado de cliente.
 */
class MotorPesosGlobaisCommand extends Command
{
    protected $signature = 'forja:motor:pesos-globais {--data= : AAAA-MM-DD (padrão: hoje em America/Sao_Paulo)}';

    protected $description = 'Recalcula as taxas de acerto do motor somadas entre empresas que compartilham (só contagens agregadas, mínimo de 5 empresas por ação).';

    public function handle(PesosEntreEmpresas $pesos): int
    {
        $data = $this->option('data');
        $hoje = $data ? CarbonImmutable::parse((string) $data, 'America/Sao_Paulo') : CarbonImmutable::now('America/Sao_Paulo');

        try {
            $r = $pesos->recalcular($hoje);
        } catch (Throwable $e) {
            Log::error('forja.motor.pesos_globais.falhou', ['erro' => $e->getMessage()]);
            $this->error("falhou ({$e->getMessage()}).");

            return self::FAILURE;
        }

        $this->line(sprintf(
            '%d ação(ões) com taxa global; %d abaixo do mínimo de %d empresas; %d linha(s) removida(s).',
            $r['acoes'], $r['abaixo_do_minimo'], $r['min_empresas'], $r['removidas'],
        ));

        return self::SUCCESS;
    }
}

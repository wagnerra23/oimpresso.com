<?php

declare(strict_types=1);

namespace Modules\Governance\Console\Commands;

use Illuminate\Console\Command;
use Modules\Governance\Services\Concerns\PersistsDriftAlert;
use Modules\Governance\Services\DriftFinding;

/**
 * governance:backup-externo-alert — grava em mcp_alertas_eventos quando a cópia do backup
 * de produção para fora da Hostinger não saiu.
 *
 * Quem mede é o host do CT 100 (scripts/infra/backup-externo-ct100.sh); este comando só
 * grava, pelo mesmo caminho do staging-freshness-alert (PersistsDriftAlert, ADR 0216: um
 * alerta por dia, sobe de severidade se ficar aberto). business_id null: o backup é do
 * sistema inteiro, não de uma empresa (ADR 0093 §Exceção repo-wide).
 *
 * @see memory/requisitos/Infra/RUNBOOK-backup-restauracao.md §5
 */
class RecordBackupExternoAlertCommand extends Command
{
    use PersistsDriftAlert;

    protected $signature = 'governance:backup-externo-alert
                            {--veredito= : em-dia | origem-velha | falhou}
                            {--motivo= : Motivo em uma frase}
                            {--arquivo= : Nome do zip envolvido}';

    protected $description = 'Persiste em mcp_alertas_eventos a falha da cópia do backup para fora da Hostinger';

    public function handle(): int
    {
        $veredito = trim((string) $this->option('veredito'));

        if (! in_array($veredito, ['origem-velha', 'falhou'], true)) {
            $this->info("Veredito '{$veredito}': nada a gravar.");

            return self::SUCCESS;
        }

        $motivo = mb_substr(trim((string) $this->option('motivo')), 0, 300);
        $arquivo = mb_substr(trim((string) $this->option('arquivo')), 0, 60);

        $id = $this->persistirDriftAlert('backup_externo', new DriftFinding(
            target: 'backup-externo',
            target_type: 'env',
            severity: 'high',
            message: ($veredito === 'origem-velha'
                    ? 'O backup de produção não rodou na última noite'
                    : 'A cópia do backup para fora da Hostinger falhou')
                .": {$motivo}. Log: /var/log/backup-externo.log no CT 100. "
                .'Receita: memory/requisitos/Infra/RUNBOOK-backup-restauracao.md §5',
            evidence: ['veredito' => $veredito, 'motivo' => $motivo, 'arquivo' => $arquivo],
        ));

        if ($id === null) {
            $this->error('Falha ao gravar o alerta backup_externo (ver log channel single).');

            return self::FAILURE;
        }

        $this->info("Alerta backup_externo gravado (mcp_alertas_eventos id={$id}).");

        return self::SUCCESS;
    }
}

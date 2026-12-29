<?php

declare(strict_types=1);

namespace App\Console\Commands\FeatureFlag;

use App\Services\GrowthBookAdminService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * `php artisan flag:audit-compactar [--apply] [--optimize]`
 *
 * Enxuga as linhas ANTIGAS de `feature_flag_audits` para o formato que o
 * audit grava desde 2026-12-22: `{rule, rules_count}` em vez da lista inteira
 * de regras do environment, antes e depois.
 *
 * ── POR QUE EXISTE ───────────────────────────────────────────────────────────
 * Com uma regra `biz-{N}` por empresa, cada `rule_upsert`/`rule_remove` antigo
 * carrega as regras de todas as empresas (~31 KB). Em produção, em 2026-12-22,
 * eram 3.365 linhas e 101 MB de payload, numa tabela de 139 MB no banco da
 * Hostinger, que tem cota de 2 GB e já tinha cortado a escrita do app naquele
 * dia. Medido: o payload enxuto soma 0,81 MB.
 *
 * ── O QUE SE PERDE E O QUE FICA ──────────────────────────────────────────────
 * O que mudou na operação continua no registro: a regra `biz-{N}` antes e
 * depois, com o mesmo `diff_summary`, ator e data. Sai a cópia das OUTRAS
 * regras naquele instante, que a operação não tocou. Como essa cópia é a única
 * coisa removida, o comando grava antes um backup de cada linha alterada, com o
 * payload original, em `storage/app/backups/` (jsonl.gz).
 *
 * ── COMO ─────────────────────────────────────────────────────────────────────
 *  · sem `--apply`: só mede e mostra antes → depois; não escreve nada.
 *  · `--apply`: para cada lote, grava o backup e depois faz o UPDATE numa transação.
 *  · `--optimize` (só com `--apply`): roda `OPTIMIZE TABLE` no fim. Sem isso, o
 *    InnoDB reaproveita o espaço para linhas novas, mas o arquivo não encolhe e
 *    a cota do plano não baixa. O OPTIMIZE reconstrói a tabela e trava as
 *    escritas nela durante a reconstrução.
 *
 * Idempotente: linha que já não tem a chave `rules` é pulada. Linha cujo
 * `diff_summary` não diz qual regra mudou também é pulada e entra no relatório,
 * nunca é adivinhada.
 *
 * A tabela não tem `business_id`: é auditoria global de flags do sistema.
 */
class FlagAuditCompactarCommand extends Command
{
    protected $signature = 'flag:audit-compactar
                            {--apply : grava (sem esta flag só mede)}
                            {--optimize : com --apply, roda OPTIMIZE TABLE no fim para devolver o espaço}
                            {--batch=100 : linhas por lote}';

    protected $description = 'Enxuga payloads antigos de feature_flag_audits para {rule, rules_count} (dry-run por padrão, com backup)';

    public function handle(): int
    {
        $aplicar = (bool) $this->option('apply');
        $batch = max(1, (int) $this->option('batch'));

        if ($this->option('optimize') && ! $aplicar) {
            $this->error('[flag:audit-compactar] --optimize só vale junto com --apply');

            return self::FAILURE;
        }

        $this->info($aplicar
            ? '[flag:audit-compactar] APLICANDO'
            : '[flag:audit-compactar] dry-run (nada será escrito)');

        $backupPath = null;
        $backup = null;
        if ($aplicar) {
            $dir = storage_path('app/backups');
            if (! is_dir($dir) && ! mkdir($dir, 0750, true) && ! is_dir($dir)) {
                $this->error("[flag:audit-compactar] não consegui criar {$dir} — nada escrito");

                return self::FAILURE;
            }
            $backupPath = $dir.'/feature_flag_audits-'.now()->format('Ymd-His').'.jsonl.gz';
            $backup = gzopen($backupPath, 'wb6');
            if ($backup === false) {
                $this->error("[flag:audit-compactar] não consegui abrir o backup {$backupPath} — nada escrito");

                return self::FAILURE;
            }
        }

        $n = ['enxugadas' => 0, 'ja_enxutas' => 0, 'outras_acoes' => 0, 'sem_regra_no_resumo' => 0];
        $bytesAntes = 0;
        $bytesDepois = 0;
        $semRegra = [];
        $ultimo = 0;

        while (true) {
            $rows = DB::table('feature_flag_audits')
                ->where('id', '>', $ultimo)
                ->orderBy('id')
                ->limit($batch)
                ->get(['id', 'action', 'diff_summary', 'payload_before', 'payload_after']);

            if ($rows->isEmpty()) {
                break;
            }

            $lote = [];

            foreach ($rows as $r) {
                $ultimo = (int) $r->id;

                if (! in_array($r->action, ['rule_upsert', 'rule_remove'], true)) {
                    $n['outras_acoes']++;

                    continue;
                }

                $antes = json_decode((string) $r->payload_before, true);
                $depois = json_decode((string) $r->payload_after, true);

                if (! is_array($antes) || ! array_key_exists('rules', $antes)) {
                    $n['ja_enxutas']++;

                    continue;
                }

                $ruleId = self::regraDoResumo((string) $r->diff_summary);
                if ($ruleId === null) {
                    $n['sem_regra_no_resumo']++;
                    $semRegra[] = (int) $r->id;

                    continue;
                }

                $novoAntes = json_encode(
                    GrowthBookAdminService::ruleSnapshot((array) ($antes['rules'] ?? []), $ruleId),
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                );
                $novoDepois = json_encode(
                    GrowthBookAdminService::ruleSnapshot((array) (($depois['rules'] ?? null) ?: []), $ruleId),
                    JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR
                );

                $bytesAntes += strlen((string) $r->payload_before) + strlen((string) $r->payload_after);
                $bytesDepois += strlen($novoAntes) + strlen($novoDepois);
                $n['enxugadas']++;

                $lote[] = [
                    'id' => (int) $r->id,
                    'original_before' => $r->payload_before,
                    'original_after' => $r->payload_after,
                    'before' => $novoAntes,
                    'after' => $novoDepois,
                ];
            }

            if ($aplicar && $lote !== []) {
                // Backup ANTES do UPDATE: se a escrita falhar no meio, o backup já
                // tem as linhas do lote; se o backup falhar, nada do lote é escrito.
                foreach ($lote as $l) {
                    $linha = json_encode([
                        'id' => $l['id'],
                        'payload_before' => $l['original_before'],
                        'payload_after' => $l['original_after'],
                    ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n";

                    if (gzwrite($backup, $linha) === false) {
                        gzclose($backup);
                        $this->error("[flag:audit-compactar] falha ao gravar o backup na linha #{$l['id']} — lote não escrito");

                        return self::FAILURE;
                    }
                }

                DB::transaction(function () use ($lote): void {
                    foreach ($lote as $l) {
                        DB::table('feature_flag_audits')->where('id', $l['id'])->update([
                            'payload_before' => $l['before'],
                            'payload_after' => $l['after'],
                        ]);
                    }
                });
            }
        }

        if ($backup !== null) {
            gzclose($backup);
        }

        $this->line(sprintf('  linhas %s: %d', $aplicar ? 'enxugadas' : 'a enxugar', $n['enxugadas']));
        $this->line(sprintf('  payload: %.2f MB -> %.2f MB', $bytesAntes / 1048576, $bytesDepois / 1048576));
        $this->line(sprintf('  já enxutas: %d · outras ações (não tocadas): %d · sem regra no resumo (puladas): %d',
            $n['ja_enxutas'], $n['outras_acoes'], $n['sem_regra_no_resumo']));

        if ($semRegra !== []) {
            $this->warn('  ids pulados por não dizerem qual regra mudou: '.implode(', ', array_slice($semRegra, 0, 20)));
        }

        if ($backupPath !== null) {
            $this->line("  backup: {$backupPath}");
        }

        if ($aplicar && $this->option('optimize')) {
            $this->line('  OPTIMIZE TABLE feature_flag_audits ...');
            DB::statement('OPTIMIZE TABLE feature_flag_audits');
            $this->line('  OPTIMIZE concluído');
        }

        if (! $aplicar) {
            $this->warn('[flag:audit-compactar] dry-run — rode com --apply para gravar (e --optimize para devolver o espaço)');
        }

        return self::SUCCESS;
    }

    /**
     * Id da regra a partir do `diff_summary` que o próprio GrowthBookAdminService
     * escreve: "Rule biz-4 setada (value=true)" / "Rule biz-4 removida".
     */
    public static function regraDoResumo(string $resumo): ?string
    {
        return preg_match('/^Rule (\S+) (setada|removida)\b/u', $resumo, $m) === 1 ? $m[1] : null;
    }
}

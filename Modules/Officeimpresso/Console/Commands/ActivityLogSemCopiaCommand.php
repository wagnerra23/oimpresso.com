<?php

declare(strict_types=1);

namespace Modules\Officeimpresso\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Officeimpresso\Entities\LicencaLog;

/**
 * `php artisan officeimpresso:activity-log-sem-copia [--apply] [--optimize]`
 *
 * Apaga do `activity_log` as cópias ANTIGAS de linhas de `licenca_log` que não
 * são ação de admin. Desde 2026-12-22 o model `LicencaLog` só copia para lá o
 * que vem de `LicencaLog::FONTES_COM_HISTORICO`; este comando limpa o que
 * entrou antes disso.
 *
 * ── POR QUE EXISTE ───────────────────────────────────────────────────────────
 * Medido em produção em 2026-12-22: 82.017 cópias de `licenca_log` no
 * `activity_log` (~119 MB, numa tabela de 226 MB), das quais só 3 eram ação de
 * admin. O resto era chamada da API do Delphi e login do Passport, que já estão
 * inteiros em `licenca_log` (append-only). O banco da Hostinger tem cota de 2 GB
 * e já tinha cortado a escrita do app naquele dia.
 *
 * ── O QUE SE PERDE E O QUE FICA ──────────────────────────────────────────────
 * Só sai a cópia cuja linha de origem AINDA EXISTE em `licenca_log`. Cópia de
 * linha que não existe mais fica, porque aí ela é o único registro. A cópia de
 * ação de admin também fica. Antes de cada lote, as linhas apagadas vão inteiras
 * para `storage/app/backups/` (jsonl.gz).
 *
 *  · sem `--apply`: só mede; não escreve nada.
 *  · `--apply`: para cada lote, grava o backup e depois apaga numa transação.
 *  · `--optimize` (só com `--apply`): `OPTIMIZE TABLE activity_log` no fim, para
 *    o arquivo encolher e a cota baixar. Trava as escritas na tabela durante a
 *    reconstrução.
 *
 * `activity_log` é auditoria do sistema inteiro; o filtro é por `subject_type`
 * e pela origem em `licenca_log`, não por empresa.
 */
class ActivityLogSemCopiaCommand extends Command
{
    protected $signature = 'officeimpresso:activity-log-sem-copia
                            {--apply : apaga (sem esta flag só mede)}
                            {--optimize : com --apply, roda OPTIMIZE TABLE no fim para devolver o espaço}
                            {--batch=1000 : linhas por lote}';

    protected $description = 'Apaga do activity_log as cópias de licenca_log que não são ação de admin (dry-run por padrão, com backup)';

    public function handle(): int
    {
        $aplicar = (bool) $this->option('apply');
        $batch = max(1, (int) $this->option('batch'));
        $tag = '[officeimpresso:activity-log-sem-copia]';

        if ($this->option('optimize') && ! $aplicar) {
            $this->error("{$tag} --optimize só vale junto com --apply");

            return self::FAILURE;
        }

        $this->info($aplicar ? "{$tag} APLICANDO" : "{$tag} dry-run (nada será apagado)");

        $total = DB::table('activity_log')->where('subject_type', LicencaLog::class)->count();
        $mantidas = $total - (clone $this->copias())->count();

        $backupPath = null;
        $backup = null;
        if ($aplicar) {
            $dir = storage_path('app/backups');
            if (! is_dir($dir) && ! mkdir($dir, 0750, true) && ! is_dir($dir)) {
                $this->error("{$tag} não consegui criar {$dir} — nada apagado");

                return self::FAILURE;
            }
            $backupPath = $dir.'/activity_log-licenca_log-'.now()->format('Ymd-His').'.jsonl.gz';
            $backup = gzopen($backupPath, 'wb6');
            if ($backup === false) {
                $this->error("{$tag} não consegui abrir o backup {$backupPath} — nada apagado");

                return self::FAILURE;
            }
        }

        $apagadas = 0;
        $bytes = 0;
        $ultimo = 0;

        while (true) {
            $rows = (clone $this->copias())
                ->where('a.id', '>', $ultimo)
                ->orderBy('a.id')
                ->limit($batch)
                ->get(['a.*']);

            if ($rows->isEmpty()) {
                break;
            }

            $ultimo = (int) $rows->last()->id;

            foreach ($rows as $r) {
                $bytes += strlen((string) $r->properties) + strlen((string) $r->description);
            }
            $apagadas += $rows->count();

            if (! $aplicar) {
                continue;
            }

            // Backup ANTES do DELETE: se o backup falhar, nada do lote é apagado.
            foreach ($rows as $r) {
                if (gzwrite($backup, json_encode((array) $r, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR)."\n") === false) {
                    gzclose($backup);
                    $this->error("{$tag} falha ao gravar o backup na linha #{$r->id} — lote não apagado");

                    return self::FAILURE;
                }
            }

            $ids = $rows->pluck('id')->all();
            DB::transaction(fn () => DB::table('activity_log')->whereIn('id', $ids)->delete());
        }

        if ($backup !== null) {
            gzclose($backup);
        }

        $this->line(sprintf('  cópias de licenca_log no activity_log: %d', $total));
        $this->line(sprintf('  %s: %d (%.1f MB de properties) · mantidas: %d (ação de admin ou origem já apagada)',
            $aplicar ? 'apagadas' : 'a apagar', $apagadas, $bytes / 1048576, $mantidas));

        if ($backupPath !== null) {
            $this->line("  backup: {$backupPath}");
        }

        if ($aplicar && $this->option('optimize')) {
            $this->line('  OPTIMIZE TABLE activity_log ...');
            DB::statement('OPTIMIZE TABLE activity_log');
            $this->line('  OPTIMIZE concluído');
        }

        if (! $aplicar) {
            $this->warn("{$tag} dry-run — rode com --apply para apagar (e --optimize para devolver o espaço)");
        }

        return self::SUCCESS;
    }

    /** Cópias com origem ainda em licenca_log e fonte fora de FONTES_COM_HISTORICO. */
    private function copias(): \Illuminate\Database\Query\Builder
    {
        return DB::table('activity_log as a')
            ->join('licenca_log as l', 'l.id', '=', 'a.subject_id')
            ->where('a.subject_type', LicencaLog::class)
            ->where(fn ($q) => $q->whereNotIn('l.source', LicencaLog::FONTES_COM_HISTORICO)->orWhereNull('l.source'));
    }
}

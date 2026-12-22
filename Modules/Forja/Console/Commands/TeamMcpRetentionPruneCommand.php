<?php

declare(strict_types=1);

namespace Modules\Forja\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * Retenção do corpus de sessões Claude Code: apaga de `mcp_cc_messages` e
 * `mcp_cc_blobs` o que passou do prazo declarado em `Config/retention-mcp.php`.
 *
 * ── POR QUE EXISTE ───────────────────────────────────────────────────────────
 * A config de retenção existe desde 2026-05-16, mas o comando que a cumpre
 * nunca foi escrito. Em 2026-12-22 `mcp_cc_messages` chegou a 1.035 MB
 * (895.914 linhas), o banco passou do limite de 2 GB do plano Hostinger e a
 * escrita do app foi cortada às 05:30 BRT. A tabela foi esvaziada à mão; sem
 * este comando ela volta a crescer e o corte se repete.
 *
 * ── O QUE FAZ ────────────────────────────────────────────────────────────────
 *  · mensagens: DELETE onde `ts` < hoje − N dias (N = entities.mcp_cc_messages)
 *  · blobs: DELETE onde `last_used_at` < hoje − N dias (N = entities.mcp_cc_blobs)
 *    E nenhuma mensagem restante aponta pro blob. O blob é deduplicado por hash
 *    e o ingest atualiza `last_used_at` a cada reuso, então um blob velho que
 *    voltou a ser usado não sai.
 *
 * Em lotes pequenos (`--batch`, padrão 1000) com pausa entre eles: o banco é
 * compartilhado no Hostinger e um DELETE único de centenas de milhares de linhas
 * seguraria lock e log de transação. `--max-batches` limita o trabalho por
 * execução; o que sobrar sai na execução do dia seguinte.
 *
 * ── APAGA, NÃO ANONIMIZA ─────────────────────────────────────────────────────
 * A `strategy` da config (padrão `anonymize`) é a regra das tabelas de
 * identidade. Para estas duas o motivo é volume: anonimizar mantém a linha e não
 * libera espaço. E transcript de sessão não tem métrica agregada a preservar —
 * custo e tokens por sessão ficam em `mcp_cc_sessions`, que tem prazo próprio
 * (180 dias) e não é tocada aqui.
 *
 * ── LIGAR ────────────────────────────────────────────────────────────────────
 * Com `TEAM_MCP_RETENTION_ENABLED` desligado (padrão), o comando só conta o que
 * apagaria e não escreve nada. Ligar é decisão do [W].
 *
 * Multi-tenant: estas tabelas são do time MCP (repo-wide), não de cliente.
 * `business_id` delas é nullable e o prazo vale para todas as linhas, por isso
 * a consulta é direta na tabela, sem escopo por empresa.
 * // SUPERADMIN: retenção global do corpus de transcripts do time MCP.
 *
 * Espaço em disco: o InnoDB reaproveita as páginas liberadas pelo DELETE para as
 * linhas novas, então a tabela para de crescer, mas o arquivo não encolhe. Para
 * devolver espaço ao plano de uma vez é preciso `OPTIMIZE TABLE`, que não roda
 * aqui de propósito (trava a tabela; é operação para decidir na hora).
 *
 * @see Modules/Forja/Config/retention-mcp.php
 * @see Modules/Jana/Console/Commands/HealthCheckCommand.php  check db_storage_quota
 */
class TeamMcpRetentionPruneCommand extends Command
{
    protected $signature = 'team-mcp:retention-prune
                            {--dry-run : só conta o que apagaria, mesmo com a retenção ligada}
                            {--batch=1000 : linhas por lote}
                            {--max-batches=200 : lotes por tabela nesta execução}
                            {--sleep-ms=50 : pausa entre lotes, em milissegundos}';

    protected $description = 'Apaga de mcp_cc_messages e mcp_cc_blobs o que passou do prazo de retention-mcp.php (só conta com a retenção desligada)';

    public function handle(): int
    {
        $ligado = (bool) config('retention_mcp.enabled', false);
        $apagar = $ligado && ! $this->option('dry-run');

        $batch = max(1, (int) $this->option('batch'));
        $maxBatches = max(1, (int) $this->option('max-batches'));
        $sleepUs = max(0, (int) $this->option('sleep-ms')) * 1000;

        $diasMsg = (int) config('retention_mcp.entities.mcp_cc_messages', 0);
        $diasBlob = (int) config('retention_mcp.entities.mcp_cc_blobs', 0);

        if ($diasMsg <= 0 || $diasBlob <= 0) {
            // Prazo ausente não pode virar "apaga tudo" (cutoff = agora).
            $this->error('[team-mcp:retention-prune] prazo de mcp_cc_messages/mcp_cc_blobs ausente ou zero em retention-mcp.php — nada feito');

            return self::FAILURE;
        }

        if (! Schema::hasTable('mcp_cc_messages') || ! Schema::hasTable('mcp_cc_blobs')) {
            $this->error('[team-mcp:retention-prune] tabela mcp_cc_messages ou mcp_cc_blobs ausente — nada medido');

            return self::FAILURE;
        }

        $this->info($apagar
            ? '[team-mcp:retention-prune] APAGANDO'
            : ($ligado
                ? '[team-mcp:retention-prune] dry-run (--dry-run): nada será apagado'
                : '[team-mcp:retention-prune] retenção DESLIGADA (TEAM_MCP_RETENTION_ENABLED): só conta, nada será apagado'));

        $corteMsg = now()->subDays($diasMsg);
        $corteBlob = now()->subDays($diasBlob);

        $msgs = $this->podarMensagens($corteMsg, $apagar, $batch, $maxBatches, $sleepUs);
        // Blobs depois das mensagens: só fica órfão o blob cuja última mensagem saiu.
        $blobs = $this->podarBlobs($corteBlob, $apagar, $batch, $maxBatches, $sleepUs);

        $verbo = $apagar ? 'apagadas' : 'a apagar';
        $this->line(sprintf('  mcp_cc_messages: %d %s (ts < %s, %d dias)%s',
            $msgs['n'], $verbo, $corteMsg->toDateString(), $diasMsg,
            $msgs['restam'] ? ' — limite de lotes atingido, o resto sai na próxima execução' : ''));
        $this->line(sprintf('  mcp_cc_blobs:    %d %s (last_used_at < %s sem mensagem, %d dias)%s',
            $blobs['n'], $apagar ? 'apagados' : 'a apagar', $corteBlob->toDateString(), $diasBlob,
            $blobs['restam'] ? ' — limite de lotes atingido, o resto sai na próxima execução' : ''));

        Log::channel('single')->info('team-mcp:retention-prune', [
            'apagou' => $apagar,
            'ligado' => $ligado,
            'mcp_cc_messages' => $msgs['n'],
            'mcp_cc_blobs' => $blobs['n'],
            'restam' => $msgs['restam'] || $blobs['restam'],
        ]);

        return self::SUCCESS;
    }

    /** @return array{n: int, restam: bool} */
    private function podarMensagens(Carbon $corte, bool $apagar, int $batch, int $maxBatches, int $sleepUs): array
    {
        $base = fn () => DB::table('mcp_cc_messages')->where('ts', '<', $corte);

        if (! $apagar) {
            return ['n' => (int) $base()->count(), 'restam' => false];
        }

        return $this->emLotes($base, 'mcp_cc_messages', $batch, $maxBatches, $sleepUs);
    }

    /** @return array{n: int, restam: bool} */
    private function podarBlobs(Carbon $corte, bool $apagar, int $batch, int $maxBatches, int $sleepUs): array
    {
        $base = fn () => DB::table('mcp_cc_blobs')
            ->where('last_used_at', '<', $corte)
            ->whereNotExists(function ($q) {
                $q->select(DB::raw(1))
                    ->from('mcp_cc_messages')
                    ->whereColumn('mcp_cc_messages.blob_id', 'mcp_cc_blobs.id');
            });

        if (! $apagar) {
            return ['n' => (int) $base()->count(), 'restam' => false];
        }

        return $this->emLotes($base, 'mcp_cc_blobs', $batch, $maxBatches, $sleepUs);
    }

    /**
     * Busca os ids do lote e apaga por id: o DELETE fica pequeno e usa a chave
     * primária, em vez de um DELETE ... WHERE ts < ? que varre e trava a faixa.
     *
     * @param  callable(): \Illuminate\Database\Query\Builder  $base
     * @return array{n: int, restam: bool}
     */
    private function emLotes(callable $base, string $tabela, int $batch, int $maxBatches, int $sleepUs): array
    {
        $total = 0;

        for ($i = 0; $i < $maxBatches; $i++) {
            $ids = $base()->limit($batch)->pluck('id')->all();

            if ($ids === []) {
                return ['n' => $total, 'restam' => false];
            }

            $total += DB::table($tabela)->whereIn('id', $ids)->delete();

            if ($sleepUs > 0) {
                usleep($sleepUs);
            }
        }

        return ['n' => $total, 'restam' => $base()->exists()];
    }
}

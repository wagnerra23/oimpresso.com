<?php

declare(strict_types=1);

namespace Modules\KB\Console\Commands;

use App\Util\OtelHelper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Process;

/**
 * kb:drift-detector — Wave 23 KB §G4 — drift documentos KB vs git log.
 *
 * Cron cruza os nós KB do business (`git log --diff-filter=DR --since=30d`) em
 * DUAS fontes de texto:
 *   - editáveis (type=article/is_editable): `kb_nodes.body_blocks`;
 *   - bridge canônico (ADR/session/charter/…, is_editable=false, Fase A2):
 *     `mcp_memory_documents.content_md` do doc linkado por `source_doc_id`.
 *
 * Alert (+ persiste `code_drift_state`) se um doc cita arquivo deletado/movido
 * no git nos últimos 30 dias — é o doc↔código estilo Swimm pro corpus canônico.
 *
 * Tier 0 multi-tenant: roda por business (--business-id obrigatório) —
 * commands CLI fora de HTTP, session() null.
 *
 * Uso:
 *   php artisan kb:drift-detector --business-id=1
 *   php artisan kb:drift-detector --business-id=1 --since=7d
 *   php artisan kb:drift-detector --business-id=1 --detail
 *   php artisan kb:drift-detector --business-id=1 --mock  # CI safe (sem git real)
 *
 * Exit code:
 *   0 = nenhum drift detectado (o `git log` rodou e foi medido)
 *   1 = drift detectado (artigos referem paths deletados/movidos)
 *   2 = NÃO MEDIU: o `git log` falhou (binário ausente, cwd sem repo, timeout).
 *       Antes de 2026-12-22 este caso caía em "Nenhum path deletado" + exit 0 —
 *       verde sem medir (proibicoes §5 2026-07-29). Agora falha visível + log error.
 *
 * Seam de teste: `config('kb.drift.git_binary')` (default `git`) — o bite-test
 * aponta pra um binário inexistente e exige exit 2.
 *
 * Tier 0 multi-tenant: --business-id obrigatório (ADR 0093 §"Commands & Jobs sem HTTP context").
 *
 * @see Modules/KB/Services/KbRagService.php
 * @see Wave 22 FICHA KB §G4 Drift detector artigo KB vs git log
 */
class KbDriftDetectorCommand extends Command
{
    protected $signature = 'kb:drift-detector
                            {--business-id= : Business ID (obrigatório — Tier 0 ADR 0093)}
                            {--since=30d : Janela git log (ex: 7d, 14d, 30d)}
                            {--detail : Log detalhado por artigo}
                            {--mock : Skipa git real, usa paths injetados (CI safe)}';

    protected $description = 'Drift detector KB — alerta se artigos citam arquivos deletados/movidos no git recentemente.';

    public function handle(): int
    {
        $bizId = (int) $this->option('business-id');
        if ($bizId <= 0) {
            $this->error('--business-id obrigatório (multi-tenant Tier 0 ADR 0093).');

            return self::FAILURE;
        }
        if ($bizId === 4) {
            $this->error('biz=4 (ROTA LIVRE prod) NUNCA em scripts (ADR 0101). Use biz=1.');

            return self::FAILURE;
        }

        return OtelHelper::span('kb.drift_detector', [
            'module' => 'KB',
            'business_id' => $bizId,
        ], function () use ($bizId) {
            return $this->doHandle($bizId);
        });
    }

    private function doHandle(int $bizId): int
    {
        $since = (string) $this->option('since');
        $mock = (bool) $this->option('mock');
        $detail = (bool) $this->option('detail');

        // 1) Lista paths deletados/movidos no git (last $since).
        // null = o git NÃO respondeu: não dá pra afirmar "nada mudou".
        $deletedPaths = $mock
            ? $this->mockDeletedPaths()
            : $this->gitDeletedPaths($since);

        if ($deletedPaths === null) {
            $this->error("NÃO MEDIU: git log falhou — drift do business {$bizId} não foi verificado.");

            return 2;
        }

        if (empty($deletedPaths)) {
            $this->info("Nenhum path deletado/movido no git nos últimos {$since}.");

            return self::SUCCESS;
        }

        // 2) Busca artigos KB do business que referenciam esses paths
        $drifts = $this->findArticleReferences($bizId, $deletedPaths);

        if ($detail) {
            $rows = [];
            foreach ($drifts as $d) {
                $rows[] = [
                    'node_id' => $d['node_id'],
                    'slug' => $d['slug'],
                    'path_deletado' => mb_substr($d['path'], 0, 60),
                    'tipo_drift' => $d['drift_type'],
                ];
            }
            $this->table(['Node', 'Slug', 'Path', 'Type'], $rows);
        }

        $report = [
            'ran_at' => now()->toIso8601String(),
            'business_id' => $bizId,
            'since' => $since,
            'deleted_paths_count' => count($deletedPaths),
            'drifts_detected' => count($drifts),
            'mock_mode' => $mock,
        ];

        $this->line(json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

        if (! empty($drifts)) {
            Log::channel('copiloto-ai')->warning('[KB drift-detector] ALERT artigos citam paths deletados', $report + [
                'drifts' => $drifts,
            ]);
            $this->error('DRIFT: '.count($drifts).' artigos referenciam paths deletados no git');

            return self::FAILURE;
        }

        Log::channel('copiloto-ai')->info('[KB drift-detector] OK', $report);
        $this->info('OK: nenhum drift detectado');

        return self::SUCCESS;
    }

    /**
     * Lista paths deletados/movidos via `git log --diff-filter=DR --since=<since> --name-only`.
     *
     * Devolve null quando o git não respondeu (exceção ou exit≠0) — o chamador
     * trata como "não mediu", nunca como "nenhum path".
     *
     * @return array<int,string>|null
     */
    private function gitDeletedPaths(string $since): ?array
    {
        $gitBinary = (string) config('kb.drift.git_binary', 'git');

        $process = new Process(
            [$gitBinary, 'log', '--diff-filter=DR', "--since={$since}", '--name-only', '--pretty=format:'],
            base_path()
        );
        $process->setTimeout(30);

        try {
            $process->run();
        } catch (\Throwable $e) {
            Log::channel('copiloto-ai')->error('[KB drift-detector] git log falhou — NÃO MEDIU', [
                'error' => $e->getMessage(),
            ]);

            return null;
        }

        if (! $process->isSuccessful()) {
            Log::channel('copiloto-ai')->error('[KB drift-detector] git log falhou — NÃO MEDIU', [
                'exit_code' => $process->getExitCode(),
                'stderr' => mb_substr(trim($process->getErrorOutput()), 0, 500),
            ]);

            return null;
        }

        $lines = array_filter(array_map('trim', explode("\n", $process->getOutput())));

        return array_values(array_unique($lines));
    }

    /**
     * @return array<int,string>
     */
    private function mockDeletedPaths(): array
    {
        // Pra testes — paths conhecidos que NÃO existem mais.
        return [
            'memory/decisions/0000-deleted-test.md',
            'Modules/Removed/Service.php',
        ];
    }

    /**
     * Procura kb_nodes que mencionam qualquer path deletado, em DUAS fontes de texto:
     *   - Editável (type=article/is_editable): varre `kb_nodes.body_blocks`.
     *   - Bridge canônico (ADR/session/charter/…, is_editable=false): varre o
     *     `mcp_memory_documents.content_md` do doc linkado por `source_doc_id`
     *     (o bridge tem body_blocks NULL; o conteúdo vive no doc canônico — ADR 0061).
     * Match simples por substring (defense in depth) sobre o alias `haystack`.
     *
     * Fase A2 (2026-07-23): a cobertura dos bridges é o que faz o doc↔código valer
     * pro corpus de governança — um ADR/session que cita arquivo deletado acende.
     *
     * Efeito colateral (Fase A1): persiste o veredito por nó em
     * `kb_nodes.code_drift_state` pra surfacar na KB (HealthPanel/NodeReader):
     *   - com match  → {checked_at, refs:[{path, drift_type}]}
     *   - sem match  → NULL (limpa flag anterior — self-healing quando o doc é corrigido)
     * A escrita é raw (DB::table), só quando o CONJUNTO de paths muda, e fica fora
     * do KbNodeObserver + activity-log (sem ruído de audit por cron).
     *
     * @param  array<int,string>  $deletedPaths
     * @return array<int,array<string,mixed>>
     */
    private function findArticleReferences(int $bizId, array $deletedPaths): array
    {
        // Schema KB pode não estar bootstrapped em CI puro — graceful skip
        if (! \Illuminate\Support\Facades\Schema::hasTable('kb_nodes')) {
            return [];
        }

        $canPersist = \Illuminate\Support\Facades\Schema::hasColumn('kb_nodes', 'code_drift_state');

        // Fonte 1 — editáveis: o texto a varrer é body_blocks (aliased `haystack`).
        $editables = DB::table('kb_nodes')
            ->where('business_id', $bizId)
            ->whereNull('deleted_at')
            ->where(function ($q) {
                $q->where('type', 'article')
                  ->orWhere('is_editable', 1)
                  ->orWhere('is_editable', true);
            })
            ->select('id', 'slug', 'title', 'code_drift_state', DB::raw('body_blocks as haystack'))
            ->limit(5000)
            ->get();

        // Fonte 2 — bridges canônicos: o texto vive no mcp_memory_documents.content_md
        // do doc linkado. Join escopado pelo business_id do NÓ (Tier 0 ADR 0093).
        $bridges = collect();
        if (\Illuminate\Support\Facades\Schema::hasTable('mcp_memory_documents')) {
            $bridges = DB::table('kb_nodes as n')
                ->join('mcp_memory_documents as d', 'd.id', '=', 'n.source_doc_id')
                ->where('n.business_id', $bizId)
                ->whereNull('n.deleted_at')
                ->where('n.is_editable', 0)
                ->whereNotNull('n.source_doc_id')
                ->select('n.id', 'n.slug', 'n.title', 'n.code_drift_state', DB::raw('d.content_md as haystack'))
                ->limit(5000)
                ->get();
        }

        $candidates = $editables->concat($bridges);

        $now = now()->toIso8601String();
        $drifts = [];

        foreach ($candidates as $node) {
            $body = (string) ($node->haystack ?? '');

            // Todos os paths deletados que este nó referencia (não só o 1º).
            $matched = [];
            foreach ($deletedPaths as $path) {
                if ($path === '') {
                    continue;
                }
                // JSON escape converte '/' em '\/'. Cobrimos ambas variantes.
                $pathEscaped = str_replace('/', '\/', $path);
                if (str_contains($body, $path) || str_contains($body, $pathEscaped)) {
                    $matched[] = ['path' => $path, 'drift_type' => 'reference_deleted_path'];
                }
            }

            if ($canPersist) {
                $this->persistDriftState($node, $matched, $now);
            }

            if (! empty($matched)) {
                // Report/exit-code preservam a forma legada: 1 linha por nó.
                $drifts[] = [
                    'node_id' => (int) $node->id,
                    'slug' => (string) $node->slug,
                    'title' => (string) $node->title,
                    'path' => $matched[0]['path'],
                    'drift_type' => 'reference_deleted_path',
                ];
            }
        }

        return $drifts;
    }

    /**
     * Grava o veredito de drift do nó só quando o CONJUNTO de paths mudou
     * (evita churn de UPDATE a cada cron). checked_at só refresca na mudança.
     *
     * @param  object  $node  row com id + code_drift_state (json string|null)
     * @param  array<int,array{path:string,drift_type:string}>  $matched
     */
    private function persistDriftState(object $node, array $matched, string $now): void
    {
        // Paths atualmente persistidos.
        $currentPaths = [];
        if (! empty($node->code_drift_state)) {
            $decoded = json_decode((string) $node->code_drift_state, true);
            foreach ((array) ($decoded['refs'] ?? []) as $ref) {
                if (isset($ref['path'])) {
                    $currentPaths[] = (string) $ref['path'];
                }
            }
        }

        $newPaths = array_map(static fn ($m) => $m['path'], $matched);

        $a = $currentPaths;
        $b = $newPaths;
        sort($a);
        sort($b);
        if ($a === $b) {
            return; // conjunto idêntico — nada a fazer
        }

        DB::table('kb_nodes')
            ->where('id', $node->id)
            ->update([
                'code_drift_state' => empty($matched)
                    ? null
                    : json_encode(['checked_at' => $now, 'refs' => $matched], JSON_UNESCAPED_UNICODE),
            ]);
    }
}

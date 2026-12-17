<?php

declare(strict_types=1);

namespace Modules\Governance\Services\Concerns;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use Symfony\Component\Process\ExecutableFinder;
use Throwable;

/**
 * Shell-out para uma sonda Node das linhas do Daily Brief, guardando POR QUE não mediu.
 *
 * Antes, cada *BriefLineService devolvia null quando `node` não existia ou a sonda não
 * produzia JSON — e null também é "nada digno de nota". A linha sumia calada e o brief
 * não distinguia ausência de medição de saúde (§5 proibicoes 2026-07-29, LC-33). No cron
 * do Hostinger, onde `node` não está no PATH (Kernel.php, medido 2026-08-08), 8 linhas
 * sumiam assim. Agora quem chama usa {@see linhaNaoMedida()} e o brief diz "não medido".
 */
trait RodaSondaNode
{
    private ?string $motivoNaoMedido = null;

    /**
     * Roda `node <args>` na raiz e devolve o JSON decodificado; null quando não mediu,
     * com o motivo em $motivoNaoMedido. O exit code sozinho não decide: as sondas saem
     * ≠ 0 quando acham problema e ainda imprimem o JSON — o que decide é haver JSON.
     *
     * @param  array<int, string>  $args
     * @return array<string, mixed>|null
     */
    private function rodarSondaNode(array $args, int $timeoutSegundos, string $tag): ?array
    {
        $this->motivoNaoMedido = null;

        try {
            $result = Process::path(base_path())->timeout($timeoutSegundos)->run([self::binarioNode(), ...$args]);
        } catch (Throwable $e) {
            Log::debug("[{$tag}] shell-out falhou: ".$e->getMessage());
            $this->motivoNaoMedido = 'node indisponível: '.mb_substr($e->getMessage(), 0, 80);

            return null;
        }

        $saida = trim($result->output());
        $decoded = $saida === '' ? null : json_decode($saida, true);

        if (is_array($decoded)) {
            return $decoded;
        }

        $exit = $result->exitCode();
        $this->motivoNaoMedido = match (true) {
            $exit === 127 => 'node ausente (exit 127)',
            $saida === '' => "sonda sem saída (exit {$exit})",
            default => "sonda sem JSON legível (exit {$exit})",
        };

        return null;
    }

    /**
     * Caminho do node que a sonda vai usar, sem spawnar processo (Process::fake segue valendo).
     *
     * Ordem: config `governance.node_binary` → PATH → nvm do usuário (maior versão) → 'node'.
     * A config não tem chave em Config/config.php de propósito: um env() lá subiria o baseline
     * do Larastan (noEnvCallsOutsideOfConfig). Fica nula; serve a teste e a override explícito.
     * O brief:generate roda no cron do Hostinger, que NÃO herda o PATH do nvm: lá o node
     * só existe em ~/.nvm/versions/node/v<x>/bin/ (medido 2026-12-17 com `env -i`, as 7
     * sondas de repo devolveram JSON pelo caminho absoluto). Chamar 'node' cru dava exit 127.
     * É um processo por sonda que termina sozinho — não é daemon (ADR 0062).
     */
    private static function binarioNode(): string
    {
        $configurado = config('governance.node_binary');
        if (is_string($configurado) && $configurado !== '') {
            return $configurado;
        }

        $noPath = (new ExecutableFinder())->find('node');
        if (is_string($noPath) && $noPath !== '') {
            return $noPath;
        }

        $home = getenv('HOME');
        if (($home === false || $home === '') && function_exists('posix_getpwuid') && function_exists('posix_geteuid')) {
            $home = posix_getpwuid(posix_geteuid())['dir'] ?? '';
        }

        if (is_string($home) && $home !== '') {
            $candidatos = glob(rtrim($home, '/').'/.nvm/versions/node/v*/bin/node') ?: [];
            usort($candidatos, static fn (string $a, string $b): int => version_compare(
                ltrim(basename(dirname($b, 2)), 'v'),
                ltrim(basename(dirname($a, 2)), 'v'),
            ));
            foreach ($candidatos as $candidato) {
                if (is_executable($candidato)) {
                    return $candidato;
                }
            }
        }

        return 'node';
    }

    /** "⚪ <rótulo>: não medido (<motivo>)", ou null se a última sonda não falhou. */
    private function linhaNaoMedida(string $rotulo): ?string
    {
        return $this->motivoNaoMedido === null
            ? null
            : "⚪ {$rotulo}: não medido ({$this->motivoNaoMedido})";
    }
}

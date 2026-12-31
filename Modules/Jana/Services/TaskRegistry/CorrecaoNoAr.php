<?php

declare(strict_types=1);

namespace Modules\Jana\Services\TaskRegistry;

use Illuminate\Support\Facades\Process;
use Modules\Jana\Entities\Mcp\McpTask;
use RuntimeException;

/**
 * A correção de uma tarefa já está no ar? Quem responde é o código que roda aqui: o merge de cada PR
 * deixa "(#123)" no fim do título do commit, e o deploy leva o servidor até ele. Sem chave do GitHub.
 */
class CorrecaoNoAr
{
    private const PR = '~^https://github\.com/wagnerra23/oimpresso\.com/pull/(\d+)(?:[/?#]|$)~i';

    /** O PR que a entrega da tarefa informa; nulo quando não há o que esperar entrar no ar. */
    public static function prDe(?McpTask $tarefa): ?int
    {
        $campos = $tarefa?->custom_fields;
        $link = is_array($campos) && is_array($campos['entrega'] ?? null) ? ($campos['entrega']['link'] ?? null) : null;

        return is_string($link) && preg_match(self::PR, trim($link), $m) ? (int) $m[1] : null;
    }

    /**
     * Os PRs que estão no ar. O que foi desfeito por um "Revert" não conta.
     *
     * @return array<int, true>
     *
     * @throws RuntimeException  o git não respondeu: não dá para afirmar que algo está no ar
     */
    public function prs(): array
    {
        $r = Process::path(base_path())->timeout(60)->run(['git', 'log', '--format=%s']);
        if (! $r->successful() || trim($r->output()) === '') {
            throw new RuntimeException('Não deu para ler o que está no ar (git log).');
        }

        $noAr = $desfeitos = [];
        // Do mais novo para o mais antigo: o PR refeito depois do "Revert" tem outro número.
        foreach (explode("\n", $r->output()) as $titulo) {
            if (preg_match('/\(#(\d+)\)\s*$/', $titulo, $m)) {
                $noAr[(int) $m[1]] = true;
            }
            if (preg_match('/^Revert ".*\(#(\d+)\)"/', $titulo, $m)) {
                $desfeitos[(int) $m[1]] = true;
            }
        }

        return array_diff_key($noAr, $desfeitos);
    }
}

<?php

declare(strict_types=1);

namespace Modules\Jana\Services\TaskRegistry;

use Carbon\CarbonInterface;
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

    /** Quantas linhas um envio pode levar às Novidades, e o tamanho de cada uma. */
    public const LINHAS_POR_ENVIO = 20;

    public const LETRAS_POR_LINHA = 160;

    /** @param  ?string  $pasta  onde está o `.git`; nulo = o código que roda aqui */
    public function __construct(private readonly ?string $pasta = null) {}

    /**
     * Os PRs que estão no ar. O que foi desfeito não conta: pelo "Revert" do GitHub ou por um
     * `revert: ... desfaz #123`.
     *
     * @return array<int, true>
     *
     * @throws RuntimeException  o git não respondeu: não dá para afirmar que algo está no ar
     */
    public function prs(): array
    {
        $saida = $this->git(['--format=%s']);
        if (trim($saida) === '') {
            throw new RuntimeException('Não deu para ler o que está no ar (git log).');
        }

        $noAr = $desfeitos = [];
        // Do mais novo para o mais antigo: o PR refeito depois do "Revert" tem outro número.
        foreach (explode("\n", $saida) as $titulo) {
            if (preg_match('/\(#(\d+)\)\s*$/', $titulo, $m)) {
                $noAr[(int) $m[1]] = true;
            }
            if (preg_match('/^Revert ".*\(#(\d+)\)"/', $titulo, $m)) {
                $desfeitos[(int) $m[1]] = true;
                // O "(#123)" do fim é o número do próprio envio, não o do que ele desfez.
            } elseif (preg_match('/^revert\b[^#]*\bdesfaz\b[^#]*((?:#\d+(?:,\s*|\s+e\s+)?)+)/iu', (string) preg_replace('/\s*\(#\d+\)\s*$/', '', $titulo), $m)) {
                preg_match_all('/#(\d+)/', $m[1], $n);
                $desfeitos += array_fill_keys(array_map(static fn (string $x): int => (int) $x, $n[1]), true);
            }
        }

        return array_diff_key($noAr, $desfeitos);
    }

    /**
     * O que cada envio diz ao cliente, do mais antigo ao mais novo. A linha vem na mensagem do commit, que o
     * merge leva para o main; por isso chega aqui sem tarefa e sem perguntar ao GitHub.
     *
     * @return list<array{pr: int, por: int, novo: list<string>, corrigido: list<string>}>  `por` é o envio que trouxe a linha
     *
     * @throws RuntimeException  o git não respondeu
     */
    public function novidades(CarbonInterface $desde): array
    {
        $envios = [];
        $saida = $this->git(['--since=' . $desde->toIso8601String(), '-E', '--grep=^(\* )?(Novidade|Corrigido)( no #[0-9]+)?:', '--format=%x1e%s%x1f%b']);
        foreach (array_reverse(explode("\x1e", $saida)) as $commit) {
            [$titulo, $corpo] = explode("\x1f", $commit, 2) + [1 => ''];
            if (! preg_match('/\(#(\d+)\)\s*$/', $titulo, $m)) {
                continue;
            }
            foreach (self::linhasDa($corpo) as $outro => $linhas) {
                $envios[] = ['pr' => $outro ?: (int) $m[1], 'por' => (int) $m[1]] + $linhas;
            }
        }

        return $envios;
    }

    /**
     * As linhas para o cliente numa mensagem de commit. `scripts/governance/linha-do-cliente.mjs` lê igual no
     * GitHub; os dois respondem aos mesmos exemplos (`linha-do-cliente.exemplos.json`).
     *
     * @return array<int, array{novo: list<string>, corrigido: list<string>}>  por PR; 0 = o próprio envio
     */
    public static function linhasDa(string $mensagem): array
    {
        // A linha quebrada pelo editor continua na de baixo, recuada.
        $mensagem = (string) preg_replace('/\r?\n[ \t]+(?=\S)/', ' ', $mensagem);
        preg_match_all('/^(?:\* )?(Novidade|Corrigido)(?: no #(\d+))?:[ \t]*(\S.*)$/mu', $mensagem, $achadas, PREG_SET_ORDER);

        $saida = $quantas = [];
        foreach ($achadas as [, $tipo, $pr, $texto]) {
            $texto = trim((string) preg_replace('/\s+/u', ' ', $texto));
            // Quem diz que o cliente não percebe, ou que a linha está na tarefa, não traz linha.
            if (preg_match('/^((o )?cliente n[ãa]o percebe\b.*|na tarefa\.?)$/iu', $texto)) {
                continue;
            }
            $texto = mb_strlen($texto) > self::LETRAS_POR_LINHA ? rtrim(mb_substr($texto, 0, self::LETRAS_POR_LINHA - 1)) . '…' : $texto;
            $pr = (int) $pr;
            $saida[$pr] ??= ['novo' => [], 'corrigido' => []];
            $onde = $tipo === 'Novidade' ? 'novo' : 'corrigido';
            if (! in_array($texto, $saida[$pr][$onde], true) && ($quantas[$pr] = ($quantas[$pr] ?? 0) + 1) <= self::LINHAS_POR_ENVIO) {
                $saida[$pr][$onde][] = $texto;
            }
        }

        return $saida;
    }

    /** @param  list<string>  $args */
    private function git(array $args): string
    {
        $r = Process::path($this->pasta ?? base_path())->timeout(60)->run(['git', 'log', ...$args]);
        if (! $r->successful()) {
            throw new RuntimeException('Não deu para ler o que está no ar (git log).');
        }

        return $r->output();
    }
}

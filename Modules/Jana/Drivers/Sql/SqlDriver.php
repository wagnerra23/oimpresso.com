<?php

namespace Modules\Jana\Drivers\Sql;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Contracts\CalculaMeta;
use Modules\Jana\Entities\Meta;

/**
 * SqlDriver — apura métricas via query parametrizada contra o banco local.
 *
 * Regras de segurança (adr/tech/0001):
 * - Query deve começar com SELECT ou WITH (case-insensitive, ignora whitespace + comentários).
 * - Binds :business_id, :data_ini, :data_fim injetados via PDO — nunca interpolação.
 * - Meta de empresa: cada SELECT filtra por `business_id = :business_id` ({@see filtraPelaEmpresa()}).
 * - business_id NULL (meta da plataforma) → bind com NULL.
 * - Timeout configurável via config('copiloto.apuracao.sql_timeout_seconds').
 */
class SqlDriver implements CalculaMeta
{
    public function apurar(Meta $meta, Carbon $dataIni, Carbon $dataFim): float
    {
        $fonte = $meta->fonte;

        if (! $fonte || $fonte->driver !== 'sql') {
            throw new \RuntimeException("Meta #{$meta->id} não tem fonte SQL configurada.");
        }

        $config = $fonte->config_json;
        $query  = $config['query'] ?? '';

        $this->validarQuery($query, $meta);

        $timeout = config('copiloto.apuracao.sql_timeout_seconds', 10);

        // Timeout via statement SET
        try {
            DB::statement("SET SESSION MAX_EXECUTION_TIME = " . ($timeout * 1000));
        } catch (\Throwable $e) {
            // SQLite / driver sem suporte a max_execution_time — ignora silenciosamente
        }

        $binds = array_merge(
            $config['binds_extra'] ?? [],
            [
                'business_id' => $meta->business_id, // NULL para meta de plataforma
                'data_ini'    => $dataIni->toDateString(),
                'data_fim'    => $dataFim->toDateString(),
            ]
        );

        // Filtra apenas os binds realmente referenciados na query (evita erros PDO
        // com drivers que rejeitam parâmetros não utilizados, como SQLite).
        preg_match_all('/:[a-zA-Z_][a-zA-Z0-9_]*/', $query, $paramMatches);
        $usedParams = array_map(fn($p) => ltrim($p, ':'), $paramMatches[0]);
        $binds      = array_filter($binds, fn($k) => in_array($k, $usedParams, true), ARRAY_FILTER_USE_KEY);

        $resultado = DB::selectOne($query, $binds);

        if ($resultado === null) {
            return 0.0;
        }

        // Primeiro campo do resultado é o valor
        $valor = array_values((array) $resultado)[0];

        return (float) ($valor ?? 0.0);
    }

    /**
     * Calcula o hash único desta apuração (query + binds ordenados).
     */
    public static function calcularHash(string $query, array $binds): string
    {
        ksort($binds);

        return hash('sha256', $query . json_encode($binds));
    }

    /**
     * Valida que a query é segura para execução.
     *
     * @throws \InvalidArgumentException se a query for inválida.
     */
    public function validarQuery(string $query, Meta $meta): void
    {
        // Remove whitespace e comentários de linha/bloco do início
        $stripped = $this->removerComentariosLeading($query);
        $stripped = ltrim($stripped);

        if (! preg_match('/^(SELECT|WITH)\b/i', $stripped)) {
            throw new \InvalidArgumentException(
                "Query de apuração deve começar com SELECT ou WITH. Recebido: " . substr($stripped, 0, 50)
            );
        }

        // Proibir keywords destrutivas em qualquer parte
        $proibidos = ['DROP', 'DELETE', 'UPDATE', 'INSERT', 'TRUNCATE', 'ALTER', 'CREATE', 'REPLACE'];
        foreach ($proibidos as $keyword) {
            if (preg_match('/\b' . $keyword . '\b/i', $stripped)) {
                throw new \InvalidArgumentException(
                    "Query contém keyword proibida: {$keyword}"
                );
            }
        }

        if ($meta->business_id !== null && ! self::filtraPelaEmpresa($query)) {
            throw new \InvalidArgumentException(
                'Query de meta com business_id deve filtrar cada SELECT por business_id = :business_id para garantir isolamento.'
            );
        }
    }

    /**
     * O bind presente não basta: `SELECT SUM(x), :business_id` leria todas as empresas. Cada SELECT precisa do filtro
     * `business_id = :business_id` como condição obrigatória, então nada que o torne opcional passa (OR, UNION, NOT, parênteses).
     * Recusar uma consulta certa é falha visível; aceitar uma errada mostraria o dado de outra empresa.
     */
    public static function filtraPelaEmpresa(string $query): bool
    {
        // Texto entre aspas e comentário não são condição: `'business_id = :business_id'` não filtra nada. Numa passada só,
        // da esquerda para a direita como o banco lê, para uma aspa dentro de comentário não esconder o que vem depois.
        // `--` só é comentário seguido de espaço, e `/*!` o banco executa: os dois ficam no texto e reprovam.
        $sql = (string) preg_replace_callback(
            '~\'(?:[^\'\\\\]|\\\\.|\'\')*\'|"(?:[^"\\\\]|\\\\.|"")*"|/\*(?!M?!).*?\*/|(?:--(?=\s|$)|#)[^\n]*~s',
            static fn (array $m): string => $m[0][0] === "'" || $m[0][0] === '"' ? "''" : ' ',
            $query,
        );
        if (preg_match('~;|/\*|\b(OR|XOR|UNION|INTERSECT|EXCEPT|INFORMATION_SCHEMA)\b|\|\||\bNOT\s*\(~i', $sql) === 1) {
            return false;
        }
        // Sem FROM não há tabela: é um número fixo, que não é de empresa nenhuma.
        if (preg_match('/\b(FROM|JOIN|TABLE|LOAD_FILE)\b/i', $sql) !== 1) {
            return true;
        }
        // `WITH base AS (…filtrado…) SELECT … FROM base`: o último SELECT lê só o que o WITH já filtrou. Só ele, porque dentro
        // do próprio WITH o mesmo nome ainda é a tabela de verdade.
        if (preg_match('/^\s*WITH\s/i', $sql) === 1 && preg_match_all('/\bWITH\b/i', $sql) === 1
            && preg_match('/^(.*)\bSELECT\b(?:(?!\bSELECT\b).)*?\bFROM\s+(\w+)\s*(?:$|\b(?:WHERE|GROUP|ORDER|LIMIT)\b(?!.*\b(?:JOIN|FROM)\b).*$)/is', $sql, $m) === 1
            && preg_match('/(?:\bWITH\s+|\)\s*,\s*)'.$m[2].'\s+AS\s*\(/i', $m[1]) === 1) {
            $sql = $m[1];
        }
        // De cada WHERE, só as condições soltas dele: o que está entre parênteses pode virar outra coisa (`(… ) = 0`).
        $filtrados = 0;
        foreach (array_slice(preg_split('/\bWHERE\b/i', $sql) ?: [], 1) as $trecho) {
            do {
                $trecho = (string) preg_replace('/\([^()]*\)/', ' 0 ', $trecho, -1, $trocas);
            } while ($trocas > 0);
            $condicoes = preg_split('/\)|\b(?:SELECT|GROUP|ORDER|HAVING|LIMIT)\b/i', $trecho)[0];
            foreach (preg_split('/\bAND\b/i', $condicoes) ?: [] as $condicao) {
                if (preg_match('/^\s*(?:`?\w+`?\.)?`?business_id`?\s*=\s*:business_id\s*$/i', $condicao) === 1) {
                    $filtrados++;
                    break;
                }
            }
        }

        return $filtrados > 0 && $filtrados >= preg_match_all('/\bSELECT\b/i', $sql);
    }

    /**
     * Remove comentários -- de linha e blocos slash-star do início da string.
     */
    protected function removerComentariosLeading(string $sql): string
    {
        // Remove blocos /* ... */ e comentários -- até fim de linha
        $sql = preg_replace('/\/\*.*?\*\//s', '', $sql);
        $sql = preg_replace('/--[^\n]*/', '', $sql);

        return $sql;
    }
}

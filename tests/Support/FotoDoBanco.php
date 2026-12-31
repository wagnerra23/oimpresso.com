<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * O banco inteiro antes e depois de uma ação. Não escolhe tabela: se a edição de uma venda mexe no estoque, na conta
 * ou no cadastro do cliente, aparece, mesmo que ninguém tenha pensado nisso ao escrever o teste.
 */
final class FotoDoBanco
{
    /** Só registro de quem fez o quê: linha NOVA aqui é o esperado de um salvar. Linha mudada ou apagada continua contando. */
    private const HISTORICO = ['activity_log', 'mcp_audit_log', 'acesso_leituras', 'acesso_aparelhos', 'usabilidade_eventos', 'licenca_log', 'sessions', 'jobs', 'cache', 'cache_locks'];

    /** @var array<string, array<string, array<string, mixed>>> */
    private array $linhas = [];

    /** @var ?list<string> */
    private ?array $so = null;

    private function __construct() {}

    /** Faz a ação e diz em que tabelas ela gravou, pelo SQL que passou. @return list<string> */
    public static function gravadas(\Closure $acao): array
    {
        $tabelas = [];
        $ouvindo = true;
        DB::listen(function ($q) use (&$tabelas, &$ouvindo): void {
            if ($ouvindo && preg_match('/^\s*(?:insert(?:\s+ignore)?\s+into|replace\s+into|update|delete\s+(?:`?\w+`?\s+)?from)\s+`?(\w+)`?/i', $q->sql, $m)) {
                $tabelas[$m[1]] = true;
            }
        });
        $acao();
        $ouvindo = false;

        return array_keys($tabelas);
    }

    /** @param  ?list<string>  $so  só estas tabelas, quando já se sabe quais a ação gravou */
    public static function tirar(?array $so = null): self
    {
        $foto = new self;
        $foto->so = $so;
        foreach (self::tabelas() as $tabela => $chave) {
            if ($so !== null && ! in_array($tabela, $so, true)) {
                continue;
            }
            foreach (DB::select("select * from `{$tabela}`") as $i => $linha) {
                $linha = (array) $linha;
                $foto->linhas[$tabela][$chave === [] ? 'linha '.md5(serialize($linha)) : implode('-', array_map(fn ($c) => (string) $linha[$c], $chave))] = $linha;
            }
        }

        return $foto;
    }

    /**
     * O que mudou desta foto para a outra, uma linha de texto por lugar.
     *
     * @param  list<string>  $podeMudar  `tabela.coluna` ou `tabela` (linha nova), com o porquê ao lado, no caso
     * @return array<string, string> `tabela.coluna` (ou `tabela`) => a primeira mudança, com o de antes e o de depois
     */
    public function mudancas(self $depois, array $podeMudar = []): array
    {
        return array_map(fn (array $ds): string => self::emTexto($ds[0]), array_diff_key($this->diferencas($depois), array_flip($podeMudar)));
    }

    /**
     * Cada mudança, por lugar. Nulo ≡ vazio, `updated_at` e linha nova em tabela de histórico não contam.
     *
     * @return array<string, list<array{onde: string, id: string, tipo: 'nova'|'apagada'|'mudou', de: mixed, para: mixed}>> numa linha nova ou apagada, de/para é a linha
     */
    public function diferencas(self $depois): array
    {
        $achados = [];
        foreach ($depois->so ?? array_unique([...array_keys($this->linhas), ...array_keys($depois->linhas)]) as $tabela) {
            $a = $this->linhas[$tabela] ?? [];
            $d = $depois->linhas[$tabela] ?? [];
            foreach (array_diff_key($a, $d) as $id => $linha) {
                $achados[$tabela][] = ['onde' => $tabela, 'id' => (string) $id, 'tipo' => 'apagada', 'de' => $linha, 'para' => null];
            }
            foreach (in_array($tabela, self::HISTORICO, true) ? [] : array_diff_key($d, $a) as $id => $linha) {
                $achados[$tabela][] = ['onde' => $tabela, 'id' => (string) $id, 'tipo' => 'nova', 'de' => null, 'para' => $linha];
            }
            foreach (array_intersect_key($a, $d) as $id => $linha) {
                foreach ($linha as $coluna => $valor) {
                    if (! self::igual($valor, $d[$id][$coluna]) && $coluna !== 'updated_at') {
                        $achados["{$tabela}.{$coluna}"][] = ['onde' => "{$tabela}.{$coluna}", 'id' => (string) $id, 'tipo' => 'mudou', 'de' => $valor, 'para' => $d[$id][$coluna]];
                    }
                }
            }
        }

        return $achados;
    }

    /** @param  array{onde: string, id: string, tipo: string, de: mixed, para: mixed}  $d */
    public static function emTexto(array $d): string
    {
        [$tabela, $coluna] = array_pad(explode('.', $d['onde'], 2), 2, '');

        return match ($d['tipo']) {
            'apagada' => "{$tabela}#{$d['id']}: a linha foi apagada",
            'nova' => "{$tabela}#{$d['id']}: linha nova",
            default => "{$tabela}#{$d['id']}.{$coluna}: ".self::curto($d['de']).' virou '.self::curto($d['para']),
        };
    }

    /** Linhas novas, mudadas ou apagadas: só as colunas que mudaram, mais o id. @return list<array{string, array<string, mixed>}> tabela e colunas */
    public function linhasMexidas(self $depois): array
    {
        $mexidas = [];
        foreach ($depois->so ?? array_unique([...array_keys($this->linhas), ...array_keys($depois->linhas)]) as $tabela) {
            foreach (($depois->linhas[$tabela] ?? []) + ($this->linhas[$tabela] ?? []) as $id => $linha) {
                $antes = isset($depois->linhas[$tabela][$id]) ? $this->linhas[$tabela][$id] ?? [] : [];
                $mudou = array_filter($linha, fn ($v, $c): bool => ! array_key_exists($c, $antes) || $antes[$c] !== $v, ARRAY_FILTER_USE_BOTH);
                if ($mudou !== []) {
                    $mexidas[] = [$tabela, ['id' => $linha['id'] ?? null] + $mudou];
                }
            }
        }

        return $mexidas;
    }

    /** Nulo e texto vazio são o mesmo para quem usa; em coluna de JSON, chave que surge vazia também. */
    private static function igual(mixed $a, mixed $b): bool
    {
        if ($a === $b) {
            return true;
        }
        $cheio = function (mixed $v) use (&$cheio): mixed {
            if (is_string($v) && in_array($v[0] ?? '', ['{', '['], true)) {
                $v = json_decode($v, true) ?? $v;
            }
            if (is_array($v)) {
                $v = array_filter(array_map($cheio, $v), fn ($x) => $x !== null);
                ksort($v);
            }

            return $v === '' || $v === [] ? null : $v;
        };

        return $cheio($a) === $cheio($b);
    }

    private static function curto(mixed $v): string
    {
        return $v === null ? 'nulo' : '"'.mb_strimwidth((string) $v, 0, (int) (getenv('FOTO_LARGURA') ?: 90), '…').'"';
    }

    /** @return array<string, list<string>> tabela => colunas da chave */
    private static function tabelas(): array
    {
        static $tabelas = null;
        if ($tabelas === null) {
            $tabelas = [];
            foreach (DB::select("select t.table_name t, k.column_name c from information_schema.tables t left join information_schema.key_column_usage k
                on k.table_schema = t.table_schema and k.table_name = t.table_name and k.constraint_name = 'PRIMARY'
                where t.table_schema = database() and t.table_type = 'BASE TABLE' order by t.table_name, k.ordinal_position") as $l) {
                $tabelas[$l->t] ??= [];
                if ($l->c !== null) {
                    $tabelas[$l->t][] = $l->c;
                }
            }
        }

        return $tabelas;
    }
}

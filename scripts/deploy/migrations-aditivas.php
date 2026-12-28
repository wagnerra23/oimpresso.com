<?php

/**
 * O código ANTERIOR continua funcionando com o banco depois destas migrations?
 *
 * Usado por scripts/deploy/volta-remota.sh: quando a publicação falha depois do migrate, só
 * dá para voltar o código sozinho se o que mudou no banco foi ADIÇÃO que o código antigo
 * ignora. `migrate:rollback` nunca roda aqui: o down() apaga coluna e tabela com dado dentro.
 *
 * É lista do que PODE, não do que não pode: o que não for reconhecido conta como não aditivo,
 * e a volta automática para e chama uma pessoa. Aditivo aqui é:
 *   - Schema::create de tabela nova;
 *   - em tabela existente, coluna nova que o INSERT antigo pode omitir (nullable ou com
 *     default) e índice comum.
 * Fica de fora: drop, rename, change, unique/foreign/primary em tabela existente, SQL cru,
 * gravação de dado e chamada a método próprio.
 *
 * Só tokens, sem bootar o Laravel nem rodar o arquivo. Uso:
 *   php migrations-aditivas.php <arquivo.php>...
 * Sai 0 se todas são aditivas, 3 se alguma não é, 2 se não conseguiu ler.
 */

const COLUNAS = ['bigincrements', 'biginteger', 'binary', 'boolean', 'char', 'date', 'datetime', 'datetimetz', 'decimal',
    'double', 'enum', 'float', 'foreignid', 'foreignuuid', 'foreignulid', 'integer', 'ipaddress', 'json', 'jsonb', 'longtext',
    'macaddress', 'mediuminteger', 'mediumtext', 'set', 'smallinteger', 'string', 'text', 'time', 'timestamp', 'timestamptz',
    'tinyinteger', 'tinytext', 'ulid', 'unsignedbiginteger', 'unsignedinteger', 'unsignedmediuminteger',
    'unsignedsmallinteger', 'unsignedtinyinteger', 'uuid', 'year'];
/** Já nascem anuláveis. */
const COLUNAS_NULAS = ['timestamps', 'nullabletimestamps', 'softdeletes', 'softdeletestz', 'remembertoken', 'nullablemorphs'];
const SCHEMA_OK = ['hastable', 'hascolumn', 'hascolumns', 'hasindex', 'create', 'table'];
const FUNCAO_OK = ['in_array', 'count', 'is_null', 'empty', 'isset', 'array_merge', 'array_values', 'str_contains', 'strtolower'];

/** @return list<array{0:int|string,1:string}> tokens sem espaço nem comentário */
function tokens(string $fonte): array
{
    $saida = [];
    foreach (token_get_all($fonte) as $t) {
        if (! is_array($t)) {
            $saida[] = [$t, $t];
        } elseif (! in_array($t[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT, T_OPEN_TAG], true)) {
            $saida[] = [$t[0], $t[1]];
        }
    }

    return $saida;
}

/** Índice do fechamento do par que abre em $i. */
function fecha(array $t, int $i): int
{
    $n = 0;
    for ($k = $i, $m = count($t); $k < $m; $k++) {
        if (in_array($t[$k][1], ['(', '[', '{', '${'], true) || $t[$k][0] === T_CURLY_OPEN) {
            $n++;
        } elseif (in_array($t[$k][1], [')', ']', '}'], true) && ! is_int($t[$k][0]) && --$n === 0) {
            return $k;
        }
    }
    throw new RuntimeException('parênteses ou chaves sem fechamento');
}

/** @return ?string motivo de NÃO ser aditiva, ou null */
function motivo(string $fonte): ?string
{
    $t = tokens($fonte);
    $ini = null;
    foreach ($t as $i => $x) {
        if ($x[0] === T_FUNCTION && strtolower($t[$i + 1][1] ?? '') === 'up') {
            for ($ini = $i; $t[$ini][1] !== '{'; $ini++);
            break;
        }
    }
    if ($ini === null) {
        return 'não achei o up()';
    }

    return bloco(array_slice($t, $ini + 1, fecha($t, $ini) - $ini - 1), null);
}

/** $tabela: null fora de closure de Schema; 'create' ou 'table' dentro dela. */
function bloco(array $t, ?string $tabela): ?string
{
    for ($i = 0, $m = count($t); $i < $m; $i++) {
        [$id, $txt] = $t[$i];
        $prox = $t[$i + 1][1] ?? '';
        if (in_array($id, [T_NEW, T_EVAL, T_INCLUDE, T_REQUIRE, T_INCLUDE_ONCE, T_REQUIRE_ONCE, T_THROW], true)) {
            return "usa `$txt`";
        }
        if (in_array($id, [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) && $prox === '::') {
            $classe = ltrim(strrchr('\\'.$txt, '\\'), '\\');
            $metodo = strtolower($t[$i + 2][1] ?? '');
            if (($t[$i + 3][1] ?? '') !== '(') {
                continue; // constante de classe
            }
            // Só pergunta qual é o banco: DB::getDriverName() e DB::connection()->getDriverName().
            if ($classe === 'DB' && $metodo === 'getdrivername') {
                $i += 2;

                continue;
            }
            if ($classe === 'DB' && $metodo === 'connection' && ($t[$i + 4][1] ?? '') === ')'
                && strtolower($t[$i + 6][1] ?? '') === 'getdrivername') {
                $i += 8;

                continue;
            }
            if ($classe !== 'Schema' || ! in_array($metodo, SCHEMA_OK, true)) {
                return "chama {$classe}::{$t[$i + 2][1]}";
            }
            if ($metodo === 'create' || $metodo === 'table') {
                $fim = fecha($t, $i + 3);
                for ($a = $i + 3; $a < $fim && $t[$a][1] !== '{'; $a++);
                if ($a >= $fim) {
                    return "Schema::$metodo sem função anônima com chaves";
                }
                if ($r = bloco(array_slice($t, $a + 1, fecha($t, $a) - $a - 1), $metodo)) {
                    return $r;
                }
                $i = $fim;
            } else {
                $i += 2; // pergunta sobre o schema; os argumentos seguem sendo lidos
            }

            continue;
        }
        if ($id === T_VARIABLE && in_array($prox, ['->', '?->'], true)) {
            // cadeia: $t->string('x')->nullable()->after('y')
            $cadeia = [];
            for ($k = $i + 1; in_array($t[$k][1] ?? '', ['->', '?->'], true); ) {
                $nome = strtolower($t[$k + 1][1] ?? '');
                if (($t[$k + 2][1] ?? '') !== '(') {
                    return "acessa {$txt}->{$nome}";
                }
                $cadeia[] = $nome;
                $k = fecha($t, $k + 2) + 1;
            }
            if ($tabela === null) {
                return "chama {$txt}->{$cadeia[0]}()";
            }
            if ($tabela === 'table' && ($r = colunaNova($cadeia))) {
                return $r;
            }
            $i = $k - 1;

            continue;
        }
        if ($id === T_STRING && $prox === '(' && ! in_array(strtolower($txt), FUNCAO_OK, true)) {
            return "chama {$txt}()";
        }
    }

    return null;
}

/** Em tabela que já existe: o INSERT do código antigo continua valendo? */
function colunaNova(array $c): ?string
{
    $o = $c[0];
    if (in_array($o, ['index', 'fulltext', 'rawindex', 'spatialindex'], true) || in_array($o, COLUNAS_NULAS, true)) {
        return null;
    }
    if (! in_array($o, COLUNAS, true)) {
        return "{$o}() em tabela existente";
    }
    if (array_intersect($c, ['change', 'primary', 'autoincrement'])) {
        return "{$o}() com change/primary em tabela existente";
    }
    $nula = in_array('nullable', $c, true);
    if (! $nula && ! array_intersect($c, ['default', 'usecurrent', 'virtualas', 'storedas'])) {
        return "coluna {$o} obrigatória sem default em tabela existente";
    }
    if (in_array('unique', $c, true) && (! $nula || in_array('default', $c, true))) {
        return "coluna {$o} única com default em tabela existente";
    }

    return null;
}

$ruins = 0;
foreach (array_slice($argv, 1) as $arq) {
    $fonte = @file_get_contents($arq);
    if ($fonte === false) {
        fwrite(STDERR, "não consegui ler $arq\n");
        exit(2);
    }
    try {
        $r = motivo($fonte);
    } catch (Throwable $e) {
        $r = $e->getMessage();
    }
    echo $r === null ? "aditiva      $arq\n" : "NÃO ADITIVA  $arq: $r\n";
    $ruins += $r !== null;
}
exit($ruins ? 3 : 0);

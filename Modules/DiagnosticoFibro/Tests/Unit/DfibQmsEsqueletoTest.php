<?php

declare(strict_types=1);
// @covers-us US-DFIB-001

/**
 * Esqueleto do sistema de qualidade em `memory/requisitos/DiagnosticoFibro/qms/` (ADR 0458 D11, D14.1).
 * O código do núcleo nasce sob esse plano, então os documentos têm de existir.
 *
 * Regra da comparação byte a byte de `qms/finalidade.md`: o arquivo é a frase do D2 seguida de
 * EXATAMENTE um "\n" (LF), sem BOM, sem "\r" e sem nada antes ou depois. A frase vem de
 * `Config/config.php`, chave `uso_pretendido` — o mesmo arquivo que o ServiceProvider funde em
 * `config('diagnosticofibro')`, logo é o valor de `config('diagnosticofibro.uso_pretendido')`. Lido por
 * `require` (como no DfibLinguagemTest) para o teste ficar puro, sem app nem banco. O LF final é
 * exigido porque o `.gitattributes` do repo normaliza texto para LF e editores salvam com a quebra;
 * qualquer outra diferença (aspas tipográficas, espaço duplo, acento) reprova.
 *
 * Os nomes `plano-desenvolvimento-iec62304.md`, `plano-risco-iso14971.md` e `soup.md` são pontos de
 * entrada para os documentos numerados (02, 03/04, 05): o teste exige o ponto de entrada E o alvo.
 * O modelo `mudancas/CR-DFIB-NNNN.md` tem de bater com o qms/06 §3 (`###` → `##`).
 */
function dfibQmsDir(): string
{
    return dirname(__DIR__, 4).'/memory/requisitos/DiagnosticoFibro/qms';
}

function dfibUsoPretendido(): string
{
    return (string) (require dirname(__DIR__, 2).'/Config/config.php')['uso_pretendido'];
}

function dfibFinalidadeConfere(string $bytes, string $frase): bool
{
    return $frase !== '' && $bytes === $frase."\n";
}

it('US-DFIB-001 · controle: a regra byte a byte aceita só frase + um LF', function (string $bytes, bool $aceita) {
    expect(dfibFinalidadeConfere($bytes, 'Frase fixa.'))->toBe($aceita);
})->with([
    'frase + LF' => ["Frase fixa.\n", true],
    'sem LF final' => ['Frase fixa.', false],
    'CRLF' => ["Frase fixa.\r\n", false],
    'dois LF' => ["Frase fixa.\n\n", false],
    'BOM' => ["\u{FEFF}Frase fixa.\n", false],
    'espaço a mais' => ["Frase  fixa.\n", false],
]);

it('US-DFIB-001 · existem os documentos do esqueleto e os alvos dos pontos de entrada', function () {
    $dir = dfibQmsDir();
    $exigidos = [
        'finalidade.md', 'plano-desenvolvimento-iec62304.md', 'plano-risco-iso14971.md', 'soup.md',
        'mudancas/CR-DFIB-NNNN.md', '01-finalidade-de-uso.md', '02-plano-de-desenvolvimento.md',
        '03-plano-de-gestao-de-risco.md', '04-analise-de-risco.md', '05-lista-soup.md', '06-envelope-de-mudancas.md',
    ];
    $faltando = array_values(array_filter($exigidos, fn (string $f) => ! is_file("{$dir}/{$f}")));
    expect(is_dir("{$dir}/mudancas"))->toBeTrue()->and($faltando)->toBe([]);

    $alvos = [
        'plano-desenvolvimento-iec62304.md' => ['02-plano-de-desenvolvimento.md'],
        'plano-risco-iso14971.md' => ['03-plano-de-gestao-de-risco.md', '04-analise-de-risco.md'],
        'soup.md' => ['05-lista-soup.md'],
    ];
    $semLink = [];
    foreach ($alvos as $entrada => $docs) {
        $texto = (string) file_get_contents("{$dir}/{$entrada}");
        foreach ($docs as $doc) {
            if (! str_contains($texto, "]({$doc})")) {
                $semLink[] = "{$entrada} → {$doc}";
            }
        }
    }
    expect($semLink)->toBe([]);
});

it('US-DFIB-001 · finalidade.md é a frase do D2 da config, byte a byte', function () {
    $frase = dfibUsoPretendido();
    $bytes = (string) file_get_contents(dfibQmsDir().'/finalidade.md');
    expect(mb_strlen($frase))->toBeGreaterThan(100)
        ->and(dfibFinalidadeConfere($bytes, $frase))->toBeTrue();
});

it('US-DFIB-001 · o documento 01 §1 traz a mesma frase (fora o blockquote e o itálico)', function () {
    $md = (string) file_get_contents(dfibQmsDir().'/01-finalidade-de-uso.md');
    preg_match('/^## 1\..*?\R((?:\R|>[^\n]*\R)+)/m', $md, $m);
    $linhas = array_map(fn (string $l) => trim(ltrim($l, '>')), preg_split('/\R/', $m[1] ?? '') ?: []);
    $texto = trim(str_replace('*', '', implode(' ', array_filter($linhas, fn (string $l) => $l !== ''))));
    expect(preg_replace('/\s+/u', ' ', $texto))->toBe(dfibUsoPretendido());
});

it('US-DFIB-001 · o plano IEC 62304 registra classe B com A como alternativa', function () {
    $entrada = (string) file_get_contents(dfibQmsDir().'/plano-desenvolvimento-iec62304.md');
    $plano = (string) file_get_contents(dfibQmsDir().'/02-plano-de-desenvolvimento.md');
    expect(preg_match('/Classe de segurança de software: B\*\*, com \*\*A como alternativa/u', $entrada))->toBe(1)
        ->and(preg_match('/B provisória; A defensável/u', $plano))->toBe(1);
});

it('US-DFIB-001 · o modelo CR-DFIB-NNNN.md bate com o qms/06 §3', function () {
    $envelope = (string) file_get_contents(dfibQmsDir().'/06-envelope-de-mudancas.md');
    $modelo = (string) file_get_contents(dfibQmsDir().'/mudancas/CR-DFIB-NNNN.md');
    $ini = strpos($envelope, '### Identificação');
    $fim = strpos($envelope, 'Para T3: número e data da petição.');
    $bloco = ($ini !== false && $fim !== false) ? substr($envelope, $ini, (int) strpos($envelope, "\n", $fim) + 1 - $ini) : '';
    // Âncora no início de linha: o cabeçalho do modelo cita `## Identificação` em prosa.
    $p = strpos($modelo, "\n## Identificação\n");
    $corpo = $p === false ? '' : substr($modelo, $p + 1);
    expect($bloco)->not->toBe('')
        ->and($corpo)->toBe(str_replace('### ', '## ', $bloco));
});

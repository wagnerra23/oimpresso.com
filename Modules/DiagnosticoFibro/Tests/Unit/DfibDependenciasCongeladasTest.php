<?php

declare(strict_types=1);
// @covers-us US-DFIB-009

/**
 * O componente regulado congela as dependências visuais (ADR 0458 D3): a lista
 * `Resources/js/Regulado/DEPENDENCIAS-CONGELADAS.txt` tem de bater com o que os .tsx de Regulado/
 * alcançam pelos imports (arquivos `@/...` e pacotes npm), com cada pacote na versão do lock.
 * Atualizar um pacote ou importar um componente novo reprova até a lista mudar, e mudar a lista é
 * tocar o núcleo (o gate dfib-dispositivo-gate pede registro de mudança).
 */
function dfibRaiz(): string
{
    return dirname(__DIR__, 4);
}

/** @return array{arquivos: list<string>, npm: list<string>} o que os imports alcançam a partir de $entradas */
function dfibAlcance(array $entradas, string $raiz): array
{
    $vistos = [];
    $npm = [];
    $fila = $entradas;
    while ($fila !== []) {
        $rel = array_shift($fila);
        if (isset($vistos[$rel])) {
            continue;
        }
        $vistos[$rel] = true;
        preg_match_all('/(?:import|export)\s[^\'"]*?from\s+[\'"]([^\'"]+)[\'"]|import\s+[\'"]([^\'"]+)[\'"]/', (string) file_get_contents("{$raiz}/{$rel}"), $m);
        foreach (array_map(fn ($a, $b) => $a !== '' ? $a : $b, $m[1], $m[2]) as $spec) {
            if (str_starts_with($spec, '@/')) {
                $base = 'resources/js/'.substr($spec, 2);
                $achado = array_values(array_filter(["{$base}.tsx", "{$base}.ts", "{$base}/index.ts", "{$base}/index.tsx"], fn ($c) => is_file("{$raiz}/{$c}")));
                expect($achado)->not->toBe([], "import {$spec} em {$rel} não resolve");
                $fila[] = $achado[0];
            } elseif (! str_starts_with($spec, '.')) {
                $partes = explode('/', $spec);
                $npm[str_starts_with($spec, '@') ? $partes[0].'/'.($partes[1] ?? '') : $partes[0]] = true;
            }
        }
    }
    $arquivos = array_values(array_diff(array_keys($vistos), $entradas));
    sort($arquivos);
    $pacotes = array_keys($npm);
    sort($pacotes);

    return ['arquivos' => $arquivos, 'npm' => $pacotes];
}

/** @return list<string> */
function dfibLista(string $raiz): array
{
    $txt = (string) file_get_contents("{$raiz}/Modules/DiagnosticoFibro/Resources/js/Regulado/DEPENDENCIAS-CONGELADAS.txt");

    return array_values(array_filter(array_map(fn ($l) => trim((string) preg_replace('/#.*/', '', $l)), explode("\n", $txt))));
}

it('US-DFIB-009 · controle positivo: o alcance segue imports @/ e separa pacotes npm com escopo', function () {
    $dir = sys_get_temp_dir().'/dfib-alcance-'.bin2hex(random_bytes(4));
    mkdir("{$dir}/resources/js/Components", 0777, true);
    file_put_contents("{$dir}/resources/js/Components/a.tsx", "import { x } from '@scope/pkg/sub';\nimport y from 'lib';\n");
    file_put_contents("{$dir}/entrada.tsx", "import { a } from '@/Components/a';\nimport { b } from './local';\n");
    expect(dfibAlcance(['entrada.tsx'], $dir))->toEqual(['arquivos' => ['resources/js/Components/a.tsx'], 'npm' => ['@scope/pkg', 'lib']]);
    array_map('unlink', ["{$dir}/resources/js/Components/a.tsx", "{$dir}/entrada.tsx"]);
});

it('US-DFIB-009 · a lista de dependências congeladas é o que o componente regulado importa', function () {
    $raiz = dfibRaiz();
    $entradas = array_map(fn ($p) => substr($p, strlen($raiz) + 1), glob("{$raiz}/Modules/DiagnosticoFibro/Resources/js/Regulado/*.tsx") ?: []);
    expect($entradas)->not->toBe([]);
    $alcance = dfibAlcance($entradas, $raiz);
    $lista = dfibLista($raiz);
    $npmLista = array_map(fn ($l) => (string) preg_replace('/@[^@]+$/', '', substr($l, 4)), array_values(array_filter($lista, fn ($l) => str_starts_with($l, 'npm:'))));
    sort($npmLista);
    $arquivosLista = array_values(array_filter($lista, fn ($l) => str_starts_with($l, 'resources/js/')));
    sort($arquivosLista);

    expect($arquivosLista)->toEqual($alcance['arquivos'])
        ->and($npmLista)->toEqual($alcance['npm']);
});

it('US-DFIB-009 · cada pacote congelado está na versão do lock e cada arquivo listado existe', function () {
    $raiz = dfibRaiz();
    $lock = json_decode((string) file_get_contents("{$raiz}/package-lock.json"), true);
    foreach (dfibLista($raiz) as $l) {
        if (str_starts_with($l, 'npm:')) {
            expect(preg_match('/^npm:(.+)@([^@]+)$/', $l, $m))->toBe(1, "formato inválido: {$l}");
            expect($lock['packages']["node_modules/{$m[1]}"]['version'] ?? null)->toBe($m[2], "versão de {$m[1]} diverge do package-lock.json");
        } else {
            expect(is_file("{$raiz}/{$l}"))->toBeTrue("arquivo congelado inexistente: {$l}");
        }
    }
});

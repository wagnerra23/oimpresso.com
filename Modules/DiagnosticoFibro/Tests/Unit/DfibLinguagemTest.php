<?php

declare(strict_types=1);
// @covers-us US-DFIB-009

/**
 * O software apoia a verificação dos critérios do ACR 2016; não diagnostica (ADR 0458 D2). Nenhum
 * texto do módulo usa os termos de `config('diagnosticofibro.termos_proibidos')`. Varre telas,
 * componente regulado, traduções, controllers, serviços e os valores da própria config (menos a
 * lista). Fica de fora Tests/, que precisa citar os termos para provar o detector.
 */
function dfibConfig(): array
{
    return require dirname(__DIR__, 2).'/Config/config.php';
}

/** @return list<string> termos encontrados em $texto, como palavra inteira e sem diferenciar caixa */
function dfibTermosEm(string $texto, array $termos): array
{
    return array_values(array_filter($termos, fn (string $t) => preg_match('/(?<!\p{L})'.preg_quote($t, '/').'(?!\p{L})/iu', $texto) === 1));
}

it('US-DFIB-009 · controle positivo: o detector acusa os termos e poupa o texto permitido', function (string $texto, bool $acusa) {
    expect(dfibTermosEm($texto, dfibConfig()['termos_proibidos']) !== [])->toBe($acusa);
})->with([
    'diagnostica' => ['O sistema diagnostica a doença.', true],
    'caixa alta' => ['DETECTA FIBROMIALGIA em segundos', true],
    'você tem' => ['Resultado: você tem fibromialgia.', true],
    'frase de apoio' => ['Apoio à verificação dos critérios do ACR 2016; a decisão é do médico.', false],
    'nome do módulo' => ['Modules\\DiagnosticoFibro\\Core', false],
    'apoio ao diagnóstico' => ['módulo de apoio ao diagnóstico de fibromialgia', false],
]);

it('US-DFIB-009 · a lista de termos proibidos existe e cobre os do uso pretendido', function () {
    expect(dfibConfig()['termos_proibidos'])->toContain('diagnostica')
        ->and(dfibConfig()['termos_proibidos'])->toContain('detecta fibromialgia');
});

it('US-DFIB-009 · nenhum texto do módulo usa termo proibido', function () {
    $modulo = dirname(__DIR__, 2);
    $config = dfibConfig();
    $termos = $config['termos_proibidos'];
    unset($config['termos_proibidos']);
    $achados = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($modulo, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $rel = substr($f->getPathname(), strlen($modulo) + 1);
        if (str_starts_with($rel, 'Tests') || $rel === 'Config'.DIRECTORY_SEPARATOR.'config.php' || ! preg_match('/\.(php|tsx?|json|md|txt)$/', $rel)) {
            continue;
        }
        foreach (dfibTermosEm((string) file_get_contents($f->getPathname()), $termos) as $t) {
            $achados[] = "{$rel}: {$t}";
        }
    }
    foreach (dfibTermosEm((string) json_encode($config, JSON_UNESCAPED_UNICODE), $termos) as $t) {
        $achados[] = "Config/config.php: {$t}";
    }
    expect(count($termos))->toBeGreaterThan(5)->and($achados)->toBe([]);
});

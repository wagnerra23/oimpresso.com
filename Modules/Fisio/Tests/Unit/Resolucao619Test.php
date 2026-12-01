<?php

declare(strict_types=1);
// @covers-us US-FISIO-083
// Cobre UC-FPS-55 (Fisio/Pacientes/Show.casos.md).

/**
 * Telessaúde na fisioterapia: a Res. COFFITO 619/2025 revogou a 516/2020 (ADR 0437; ADR 0461).
 * Nenhum código, texto, termo ou tela do módulo cita a 516; quem fala de telessaúde cita a 619.
 * Teste estático: lê os arquivos do módulo, sem DB.
 */
it('UC-FPS-55 · nenhuma referência à Res. COFFITO 516/2020 no módulo Fisio', function () {
    $raiz = dirname(__DIR__, 2);
    $achados = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $arq) {
        /** @var SplFileInfo $arq */
        if (! $arq->isFile() || ! in_array($arq->getExtension(), ['php', 'ts', 'tsx', 'md', 'json'], true)
            || str_ends_with($arq->getPathname(), 'Resolucao619Test.php')) {
            continue;
        }
        $texto = (string) file_get_contents($arq->getPathname());
        if (preg_match('/516\s*\/\s*2020|Resolu[çc][ãa]o\s+(COFFITO\s+)?(n[º°.]?\s*)?516\b|Res\.\s*(COFFITO\s+)?516\b/iu', $texto)) {
            $achados[] = substr($arq->getPathname(), strlen($raiz) + 1);
        }
    }

    expect($achados)->toBe([]);
});

it('UC-FPS-55 · o prontuário cita a Res. COFFITO 619/2025', function () {
    expect((string) file_get_contents(dirname(__DIR__, 2).'/Entities/Record.php'))->toContain('619/2025');
});
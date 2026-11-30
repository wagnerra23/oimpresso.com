<?php

declare(strict_types=1);
// @covers-us US-DFIB-006

/**
 * O núcleo é PHP puro (ADR 0458 D3): nenhum arquivo de Core/ usa banco, sessão, request, auth,
 * config, facade ou classe do Laravel, nem depende de outro módulo. Mede o CÓDIGO: comentários
 * saem antes (token_get_all), senão a citação da origem no docblock seria acusada.
 */
function dfibViolacoes(string $php): array
{
    $codigo = '';
    foreach (token_get_all($php) as $t) {
        if (! is_array($t) || ! in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            $codigo .= is_array($t) ? $t[1] : $t;
        }
    }
    $proibidos = [
        '/\bDB::/', '/Eloquent/', '/\bsession\s*\(/', '/\brequest\s*\(/', '/\bauth\s*\(/', '/\bconfig\s*\(/',
        '/\bapp\s*\(/', '/Illuminate\\\\/', '/Facades\\\\/', '/Modules\\\\(?!DiagnosticoFibro\\\\Core\b)/',
    ];

    return array_values(array_filter($proibidos, fn (string $re) => preg_match($re, $codigo) === 1));
}

it('US-DFIB-006 · controle positivo: o detector acusa código impuro e ignora comentário', function (string $php, bool $impuro) {
    expect(dfibViolacoes("<?php\n".$php) !== [])->toBe($impuro);
})->with([
    'DB' => ['DB::table("x");', true],
    'sessão' => ['$b = session("business");', true],
    'request' => ['$x = request()->input("x");', true],
    'auth' => ['$id = auth()->id();', true],
    'facade' => ['use Illuminate\Support\Facades\Cache;', true],
    'outro módulo' => ['use Modules\Fisio\Services\X;', true],
    'o próprio núcleo' => ['namespace Modules\DiagnosticoFibro\Core;', false],
    'só em comentário' => ['/* migrado de Modules\Fisio; nada de config() aqui */ $a = 1;', false],
]);

it('US-DFIB-006 · nenhum arquivo de Core/ é impuro', function () {
    $arquivos = glob(__DIR__.'/../../Core/*.php') ?: [];
    expect($arquivos)->not->toBe([]);
    foreach ($arquivos as $f) {
        expect(dfibViolacoes((string) file_get_contents($f)))->toBe([], basename($f));
    }
});

<?php

declare(strict_types=1);
// @covers-us US-DFIB-008

/**
 * Fronteira do núcleo regulado (ADR 0458 D3): só o adaptador do módulo chama `Core/`. Assim, mudar
 * código fora do adaptador (Fisio, Jana, app/, telas do próprio módulo) nunca é mudar o dispositivo.
 *
 * Complementa o DfibNucleoPurezaTest, que olha o caminho inverso (Core/ não depende de nada de fora).
 *
 * Quem PODE referenciar `Modules\DiagnosticoFibro\Core`:
 *  - o próprio `Core/`;
 *  - o adaptador declarado, `Services/DfibConfirmacao.php` (ele reexporta as constantes que a tela
 *    e a config precisam: `ITENS` e `VERSAO_NUCLEO`);
 *  - os testes unitários do núcleo, em `Tests/Unit/` (testar o núcleo não muda o dispositivo).
 *
 * Varre todo `.php` do repositório fora de vendor/, node_modules/, storage/ e pastas ocultas. Mede o
 * CÓDIGO: comentários saem antes (token_get_all), então citar o núcleo num docblock não reprova.
 * Pega `use`, FQCN inline, `::class` e o nome da classe em string (com barra simples ou dupla).
 * Fora do alcance, declarado: nome de classe montado em tempo de execução (concatenação).
 * Puro (sem DB nem TestCase): o veredito é a lane verticais-pest.
 */
const DFIB_FRONTEIRA_PERMITIDOS = [
    'Modules/DiagnosticoFibro/Core/',
    'Modules/DiagnosticoFibro/Services/DfibConfirmacao.php',
    'Modules/DiagnosticoFibro/Tests/Unit/',
];

function dfibFronteiraRaiz(): string
{
    return dirname(__DIR__, 4);
}

/** O código (sem comentários) cita uma classe do núcleo? */
function dfibCitaNucleo(string $php): bool
{
    if (! str_contains($php, 'DiagnosticoFibro')) {
        return false;
    }
    $codigo = '';
    foreach (token_get_all($php) as $t) {
        if (! is_array($t) || ! in_array($t[0], [T_COMMENT, T_DOC_COMMENT], true)) {
            $codigo .= is_array($t) ? $t[1] : $t;
        }
    }

    return preg_match('/DiagnosticoFibro\\\\{1,2}Core\b/', $codigo) === 1;
}

/**
 * Caminho relativo à raiz → conteúdo. Devolve os caminhos fora da lista permitida que citam o núcleo.
 *
 * @param  array<string, string>  $arquivos
 * @return list<string>
 */
function dfibFronteiraVazamentos(array $arquivos): array
{
    $fora = [];
    foreach ($arquivos as $caminho => $php) {
        $permitido = false;
        foreach (DFIB_FRONTEIRA_PERMITIDOS as $p) {
            if (str_ends_with($p, '/') ? str_starts_with($caminho, $p) : $caminho === $p) {
                $permitido = true;
                break;
            }
        }
        if (! $permitido && dfibCitaNucleo($php)) {
            $fora[] = $caminho;
        }
    }
    sort($fora);

    return $fora;
}

/** @return array<string, string> todo .php do repositório que menciona o módulo */
function dfibFronteiraRepositorio(): array
{
    $raiz = dfibFronteiraRaiz();
    $pular = ['vendor', 'node_modules', 'storage'];
    $dir = new RecursiveDirectoryIterator($raiz, FilesystemIterator::SKIP_DOTS);
    $filtro = new RecursiveCallbackFilterIterator($dir, function (SplFileInfo $f) use ($raiz, $pular) {
        if ($f->isDir()) {
            $nome = $f->getFilename();
            $nivelRaiz = $f->getPath() === $raiz;

            return ! str_starts_with($nome, '.') && ! ($nivelRaiz && in_array($nome, $pular, true));
        }

        return str_ends_with($f->getFilename(), '.php');
    });
    $arquivos = [];
    foreach (new RecursiveIteratorIterator($filtro) as $f) {
        $php = (string) file_get_contents($f->getPathname());
        if (str_contains($php, 'DiagnosticoFibro')) {
            $rel = str_replace('\\', '/', substr($f->getPathname(), strlen($raiz) + 1));
            $arquivos[$rel] = $php;
        }
    }

    return $arquivos;
}

it('US-DFIB-008 · controle positivo: chamada indevida ao núcleo reprova', function (string $caminho, string $php, bool $vaza) {
    expect(dfibFronteiraVazamentos([$caminho => "<?php\n".$php]))->toBe($vaza ? [$caminho] : []);
})->with([
    'Fisio com use' => ['Modules/Fisio/Services/X.php', 'use Modules\DiagnosticoFibro\Core\CalculoAcr2016;', true],
    'Jana com FQCN inline' => ['Modules/Jana/Ai/X.php', '$r = (new \Modules\DiagnosticoFibro\Core\CalculoAcr2016)->calcular([]);', true],
    'app/ com ::class' => ['app/Http/X.php', '$c = app(\Modules\DiagnosticoFibro\Core\CalculoAcr2016::class);', true],
    'string com barra dupla' => ['app/X.php', '$c = "Modules\\\\DiagnosticoFibro\\\\Core\\\\VersaoNucleo";', true],
    'controller do próprio módulo' => ['Modules/DiagnosticoFibro/Http/Controllers/X.php', 'use Modules\DiagnosticoFibro\Core\VersaoNucleo;', true],
    'teste de Feature do módulo' => ['Modules/DiagnosticoFibro/Tests/Feature/X.php', 'use Modules\DiagnosticoFibro\Core\VersaoNucleo;', true],
    'o adaptador declarado' => ['Modules/DiagnosticoFibro/Services/DfibConfirmacao.php', 'use Modules\DiagnosticoFibro\Core\CalculoAcr2016;', false],
    'o próprio núcleo' => ['Modules/DiagnosticoFibro/Core/X.php', 'namespace Modules\DiagnosticoFibro\Core;', false],
    'só em comentário' => ['Modules/Fisio/X.php', '/* migrado para Modules\DiagnosticoFibro\Core\CalculoAcr2016 */ $a = 1;', false],
    'chamar o adaptador' => ['Modules/Fisio/X.php', 'use Modules\DiagnosticoFibro\Services\DfibConfirmacao;', false],
]);

it('US-DFIB-008 · o adaptador real cita o núcleo e passa por estar declarado', function () {
    $caminho = 'Modules/DiagnosticoFibro/Services/DfibConfirmacao.php';
    $php = (string) file_get_contents(dfibFronteiraRaiz().'/'.$caminho);
    expect(dfibCitaNucleo($php))->toBeTrue()
        ->and(dfibFronteiraVazamentos([$caminho => $php]))->toBe([]);
});

it('US-DFIB-008 · nenhum arquivo fora do adaptador chama o núcleo', function () {
    $arquivos = dfibFronteiraRepositorio();
    // Anti-vácuo: a varredura achou o adaptador e o núcleo, logo andou pelo repositório.
    expect($arquivos)->toHaveKey('Modules/DiagnosticoFibro/Services/DfibConfirmacao.php')
        ->and($arquivos)->toHaveKey('Modules/DiagnosticoFibro/Core/CalculoAcr2016.php');
    expect(dfibFronteiraVazamentos($arquivos))->toBe([]);
});

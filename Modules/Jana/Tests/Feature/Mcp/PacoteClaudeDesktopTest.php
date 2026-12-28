<?php

declare(strict_types=1);

use Modules\Jana\Services\Mcp\PacoteClaudeDesktop;

uses(Tests\TestCase::class);

/**
 * @covers-us US-COPI-155
 *
 * O arquivo .dxt da equipe e o do cliente saem do mesmo lugar: manifesto e ponte com a chave dentro.
 */
it('monta um .dxt com o manifesto do Claude Desktop, a chave e a ponte', function () {
    $bytes = app(PacoteClaudeDesktop::class)->montar('oimpresso-teste', 'Oimpresso — Teste', 'Descrição', 'mcp_chave_de_teste');

    $arquivo = tempnam(sys_get_temp_dir(), 'dxt_teste_');
    file_put_contents($arquivo, $bytes);
    $zip = new ZipArchive();
    expect($zip->open($arquivo))->toBeTrue();
    $manifesto = json_decode((string) $zip->getFromName('manifest.json'), true);
    $ponte = (string) $zip->getFromName('server/index.js');
    $zip->close();
    @unlink($arquivo);

    expect($manifesto['name'])->toBe('oimpresso-teste')
        ->and($manifesto['display_name'])->toBe('Oimpresso — Teste')
        ->and($manifesto['description'])->toBe('Descrição')
        ->and($manifesto['server']['entry_point'])->toBe('server/index.js')
        ->and($manifesto['server']['mcp_config']['env']['MCP_AUTHORIZATION'])->toBe('Bearer mcp_chave_de_teste')
        ->and($ponte)->toContain('MCP_AUTHORIZATION')
        // A chave fica só no manifesto; a ponte a lê do ambiente.
        ->and($ponte)->not->toContain('mcp_chave_de_teste');
});

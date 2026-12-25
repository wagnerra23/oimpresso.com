<?php

declare(strict_types=1);

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Modules\Jana\Entities\Mcp\McpSkill;
use Modules\Jana\Entities\Mcp\McpSkillVersion;
use Modules\Jana\Services\Skills\PublicarSkillNoGitService;

uses(Tests\TestCase::class);

/**
 * Publicar skill no git (ADR 0076) chama a API do GitHub 5 vezes. Até 2026-12-22
 * nenhuma tinha prazo explícito e a falha de rede subia como ConnectionException
 * crua (auditoria da Jana 2026-12-22, P6.2). Sem DB: a version e a skill são
 * montadas em memória e o caminho testado lança antes do `$version->update()`.
 */
function versaoEmMemoria(): McpSkillVersion
{
    $skill = (new McpSkill())->forceFill(['id' => 1, 'slug' => 'skill-teste', 'git_path' => null]);
    $version = (new McpSkillVersion())->forceFill([
        'id' => 7,
        'skill_id' => 1,
        'version' => '1.0.0',
        'frontmatter_json' => ['name' => 'skill-teste'],
        'body_markdown' => 'corpo',
    ]);
    $version->setRelation('skill', $skill);

    return $version;
}

beforeEach(function () {
    config([
        'copiloto.dry_run' => false,
        'services.github.token' => 'token-ficticio-de-teste',
    ]);
});

test('falha de rede vira mensagem que diz a etapa, com a exceção original encadeada', function () {
    Http::fake(['*' => Http::failedConnection()]);

    try {
        app(PublicarSkillNoGitService::class)->publish(versaoEmMemoria());
        $this->fail('publish() deveria ter lançado');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toContain("etapa 'getBranchSha'");
        expect($e->getPrevious())->toBeInstanceOf(ConnectionException::class);
    }
});

test('falha de rede numa etapa do meio também é tratada (createBranch)', function () {
    Http::fake([
        'api.github.com/repos/*/git/ref/heads/*' => Http::response(['object' => ['sha' => 'abc123']], 200),
        'api.github.com/repos/*/git/refs' => Http::failedConnection(),
    ]);

    expect(fn () => app(PublicarSkillNoGitService::class)->publish(versaoEmMemoria()))
        ->toThrow(RuntimeException::class, "etapa 'createBranch'");
});

test('erro HTTP do GitHub sai com status e corpo cortado', function () {
    Http::fake([
        'api.github.com/repos/*/git/ref/heads/*' => Http::response(['object' => ['sha' => 'abc123']], 200),
        'api.github.com/repos/*/git/refs' => Http::response(str_repeat('x', 5000), 500),
    ]);

    try {
        app(PublicarSkillNoGitService::class)->publish(versaoEmMemoria());
        $this->fail('publish() deveria ter lançado');
    } catch (RuntimeException $e) {
        expect($e->getMessage())->toStartWith('createBranch falhou: 500');
        expect(mb_strlen($e->getMessage()))->toBeLessThan(400);
    }
});

test('o cliente do GitHub leva prazo explícito de conexão e de resposta', function () {
    $service = new PublicarSkillNoGitService();
    $pending = (fn (string $t) => $this->github($t))->call($service, 'token-ficticio-de-teste');

    expect($pending)->toBeInstanceOf(PendingRequest::class);
    $opcoes = $pending->getOptions();
    expect($opcoes['timeout'] ?? null)->toBe(15);
    expect($opcoes['connect_timeout'] ?? null)->toBe(5);
});

test('nenhuma chamada ao GitHub contorna o cliente com prazo', function () {
    $src = (string) file_get_contents(base_path('Modules/Jana/Services/Skills/PublicarSkillNoGitService.php'));

    // Uma única ocorrência de `Http::`: a de github(). Chamada nova direta reabre o P6.2.
    expect(substr_count($src, 'Http::'))->toBe(1);
});

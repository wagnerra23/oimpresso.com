<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Laravel\Mcp\Request as McpRequest;
use Modules\Forja\Mcp\Tools\BriefFetchTool;
use Modules\Jana\Entities\Mcp\McpAuditLog;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Auditoria Forja 2026-12-22 — o brief-fetch (endpoint HTTP e tool MCP).
 *
 * a1: a linha de auditoria nunca era gravada. O insert cru mandava `agent_id`/`updated_at` (colunas que
 *     não existem em `mcp_audit_log`) e omitia `endpoint` (enum NOT NULL); o try/catch engolia. Agora
 *     grava por `McpAuditLog::registrar` (append-only + hash-chain, ADR 0294) e a linha existe.
 * d3: `force_refresh` era liberado se o header `X-MCP-Agent-Id` contivesse "wagner" — texto que o
 *     próprio cliente manda. Agora é a permissão do usuário: `jana.mcp.usage.all` (plataforma) ou
 *     superadmin. O caso positivo para no limite diário (429) de propósito: prova que a permissão
 *     passou sem rodar o gerador do brief.
 *
 * Tenant 98 (ADR 0358). MySQL: `mcp_briefs` e `mcp_audit_log` são schema MCP (sem SQLite).
 * O middleware `mcp.auth` fica de fora (ele grava a própria linha por request, coberta à parte):
 * aqui só o controller.
 */
const BFA_ROTA = '/api/mcp/tools/brief-fetch';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: mcp_briefs/mcp_audit_log são schema MCP MySQL (ADR 0358).');
    }
    foreach (['mcp_briefs', 'mcp_audit_log', 'mcp_skill_telemetry'] as $tabela) {
        if (! Schema::hasTable($tabela)) {
            $this->markTestSkipped("Tabela {$tabela} ausente — schema MCP não aplicado.");
        }
    }

    $this->tenant = $this->seededTenant();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    Cache::forget('brief.current');

    // Os briefs de hoje que já existam no banco não contam: o teste controla o limite diário.
    DB::table('mcp_briefs')->whereDate('generated_at', today())->update(['generated_at' => now()->subDays(3)]);
    bfaBrief();
});

function bfaBrief(): void
{
    DB::table('mcp_briefs')->insert([
        'generated_at' => now(),
        'content'      => "# Brief de teste\n\nconteúdo fictício",
        'token_count'  => 42,
        'source_hash'  => str_repeat('a', 64),
        'valid'        => 1,
    ]);
}

/** Enche o limite diário (8) para o force_refresh parar no 429 depois da permissão. */
function bfaEncherLimite(): void
{
    for ($i = 0; $i < 8; $i++) {
        bfaBrief();
    }
}

it('a1 · o brief-fetch grava a linha de auditoria com endpoint, empresa e hash da cadeia', function () {
    $user = $this->usuarioComPermissoes([], $this->tenant);
    $this->actingAs($user);

    $this->withoutMiddleware()
        ->withHeaders(['X-MCP-Agent-Id' => 'sessao-teste-98'])
        ->postJson(BFA_ROTA, [])
        ->assertOk()
        ->assertJsonPath('meta.token_count', 42);

    $linhas = McpAuditLog::withoutGlobalScopes() // SUPERADMIN: o teste lê a linha que acabou de gravar
        ->where('user_id', $user->id)
        ->where('tool_or_resource', 'brief-fetch')
        ->get();

    expect($linhas)->toHaveCount(1);
    $linha = $linhas->first();
    expect($linha->endpoint)->toBe('tools/call')
        ->and($linha->status)->toBe('ok')
        ->and((int) $linha->business_id)->toBe((int) $this->tenant->id)
        ->and($linha->tokens_out)->toBe(42)
        ->and($linha->payload_summary['agent_id'])->toBe('sessao-teste-98')
        ->and($linha->payload_summary['force_refresh'])->toBeFalse()
        ->and($linha->hash)->toBeString()
        ->and(strlen((string) $linha->hash))->toBe(64);
});

it('a1 · a tool MCP brief-fetch também grava a linha de auditoria', function () {
    $user = $this->usuarioComPermissoes([], $this->tenant);
    $this->actingAs($user);

    (new BriefFetchTool())->handle(new McpRequest([]));

    $linha = McpAuditLog::withoutGlobalScopes() // SUPERADMIN: o teste lê a linha que acabou de gravar
        ->where('user_id', $user->id)
        ->where('tool_or_resource', 'brief-fetch')
        ->sole();

    expect($linha->endpoint)->toBe('tools/call')
        ->and((int) $linha->business_id)->toBe((int) $this->tenant->id)
        ->and($linha->hash)->toBeString();
});

it('d3 · o header com "wagner" não libera o force_refresh sem a permissão da plataforma', function () {
    bfaEncherLimite();
    // Dono de empresa: o Admin# passa em quase tudo, mas `jana.mcp.usage.all` é da plataforma.
    $dono = $this->usuarioComPermissoes([], $this->tenant);
    $this->actingAs($dono);

    $this->withoutMiddleware()
        ->withHeaders(['X-MCP-Agent-Id' => 'wagner-desktop'])
        ->postJson(BFA_ROTA, ['force_refresh' => true])
        ->assertForbidden();

    $resp = (new BriefFetchTool())->handle(new McpRequest(['force_refresh' => true]));
    expect((string) $resp->content())->toContain('restrito à plataforma');
});

it('d3 · com a permissão da plataforma o force_refresh passa da permissão e para no limite diário', function () {
    bfaEncherLimite();
    $plataforma = $this->usuarioComPermissoes(['jana.mcp.usage.all'], $this->tenant);
    $this->actingAs($plataforma);

    // Agent id sem "wagner": quem decide é a permissão, não o texto do header.
    $this->withoutMiddleware()
        ->withHeaders(['X-MCP-Agent-Id' => 'sessao-teste-98'])
        ->postJson(BFA_ROTA, ['force_refresh' => true])
        ->assertStatus(429);

    $resp = (new BriefFetchTool())->handle(new McpRequest(['force_refresh' => true]));
    expect((string) $resp->content())->toContain('Cap diário')
        ->and((string) $resp->content())->not->toContain('restrito à plataforma');
});

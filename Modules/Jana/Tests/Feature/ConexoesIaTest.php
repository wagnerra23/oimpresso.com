<?php

declare(strict_types=1);

use App\Http\Middleware\HandleInertiaRequests;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Entities\Mcp\McpAuditLog;
use Modules\Jana\Entities\Mcp\McpToken;
use Modules\Jana\Http\Middleware\McpAuthMiddleware;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * @covers-us US-COPI-156
 *
 * Conexões de IA (`/superadmin/conexoes-ia`): casos em `ConexoesIa.casos.md`.
 * Tenant 98 × 99 (ADR 0358). Só dá veredito na lane MySQL; em sqlite pula.
 * No teste, a operadora é a 99 e a 98 é a cliente: assim nenhum caso toca a empresa real.
 */
const CONIA_URL = '/superadmin/conexoes-ia';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('mcp_tokens') || ! Schema::hasTable('mcp_audit_log')) {
        $this->markTestSkipped('Exige MySQL com mcp_tokens e mcp_audit_log.');
    }

    $this->cliente = $this->seededTenant();                   // 98
    $this->operadora = $this->seededSupportClientTenant();    // 99
    $this->super = User::factory()->create(['business_id' => $this->operadora->id]);
    config([
        'constants.administrator_usernames' => $this->super->username,
        'constants.operator_business_id'    => $this->operadora->id,
    ]);

    $this->dono = User::factory()->create(['business_id' => $this->cliente->id, 'first_name' => 'Ana', 'last_name' => 'Dona']);
    $this->dono->assignRole(Role::firstOrCreate([
        'name' => 'Admin#'.$this->cliente->id, 'business_id' => $this->cliente->id, 'guard_name' => 'web',
    ]));
    coniaSessao($this->super);
});

function coniaSessao(User $user): void
{
    test()->actingAs($user);
    session(['user.business_id' => $user->business_id, 'user.id' => $user->id, 'business.id' => $user->business_id]);
}

/** A lista, como a tela recebe (prop adiada, pedida como o navegador pede). */
function coniaPedido(): \Illuminate\Testing\TestResponse
{
    return test()->get(CONIA_URL, [
        'X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(request()),
        'X-Inertia-Partial-Component' => 'Jana/ConexoesIa', 'X-Inertia-Partial-Data' => 'empresas',
    ]);
}

function coniaConsulta(McpToken $token, string $status, \DateTimeInterface $quando, string $endpoint = 'tools/call'): void
{
    McpAuditLog::registrar([
        'user_id' => $token->user_id, 'endpoint' => $endpoint, 'status' => $status, 'ts' => $quando, 'mcp_token_id' => $token->id,
    ]);
}

/** Uma pergunta do Claude ao servidor, pelo middleware real. */
function coniaPerguntar(string $chave): int
{
    $pedido = Request::create('/api/mcp', 'POST');
    $pedido->headers->set('Authorization', 'Bearer '.$chave);

    return (new McpAuthMiddleware())->handle($pedido, fn () => response()->json(['ok' => true]))->getStatusCode();
}

it('UC-CONIA-01 · mostra as ligadas na empresa certa, com o uso de 30 dias e sem a chave', function () {
    [$ligada, $chave] = McpToken::gerar($this->dono->id, 'Escritório');
    [$cortada] = McpToken::gerar($this->dono->id, 'Cortada');
    $cortada->revogar($this->dono->id);
    [$vencida] = McpToken::gerar($this->dono->id, 'Vencida');
    $vencida->forceFill(['expires_at' => now()->subDay()])->save();
    McpToken::gerar($this->super->id, 'Da equipe');

    coniaConsulta($ligada, 'ok', now()->subDay());
    coniaConsulta($ligada, 'ok', now()->subDays(29));
    // Nenhuma destas conta: antiga, recusada, e listar ferramentas não é consulta.
    coniaConsulta($ligada, 'ok', now()->subDays(31));
    coniaConsulta($ligada, 'denied', now()->subDay());
    coniaConsulta($ligada, 'ok', now()->subDay(), 'tools/list');

    $resposta = coniaPedido()->assertOk();
    $empresas = collect($resposta->json('props.empresas'));
    $cliente = $empresas->firstWhere('id', $this->cliente->id);
    $minhas = collect($cliente['conexoes'])->where('pessoa', 'Ana Dona')->values();

    expect($minhas->pluck('nome')->all())->toBe(['Escritório'])
        ->and($minhas[0]['consultas'])->toBe(2)
        ->and(array_keys($minhas[0]))->toBe(['id', 'nome', 'pessoa', 'usado_em', 'vale_ate', 'consultas'])
        ->and($cliente['equipe'])->toBeFalse()
        ->and($empresas->last()['equipe'])->toBeTrue()
        ->and(collect($empresas->last()['conexoes'])->pluck('nome')->all())->toContain('Da equipe')
        ->and((string) $resposta->getContent())->not->toContain($chave)
        ->and((string) $resposta->getContent())->not->toContain((string) $ligada->sha256_token);
});

it('UC-CONIA-02 · corta uma, grava quem cortou, e a outra segue', function () {
    [$sai] = McpToken::gerar($this->dono->id, 'Notebook');
    [$fica] = McpToken::gerar($this->dono->id, 'Escritório');

    $this->deleteJson(CONIA_URL.'/'.$sai->id)->assertOk();
    expect($sai->fresh()->revoked_at)->not->toBeNull()
        ->and((int) $sai->fresh()->revoked_by)->toBe((int) $this->super->id)
        ->and($fica->fresh()->revoked_at)->toBeNull();

    // Já cortada: não existe mais para a tela.
    $this->deleteJson(CONIA_URL.'/'.$sai->id)->assertNotFound();
});

it('UC-CONIA-03 · corta todas da empresa sem tocar nas outras; a da equipe é recusada', function () {
    $colega = User::factory()->create(['business_id' => $this->cliente->id]);
    [$a] = McpToken::gerar($this->dono->id, 'A');
    [$b] = McpToken::gerar($colega->id, 'B');
    [$equipe] = McpToken::gerar($this->super->id, 'Equipe');

    $this->deleteJson(CONIA_URL.'/empresa/'.$this->cliente->id)->assertOk();
    expect($a->fresh()->revoked_at)->not->toBeNull()
        ->and($b->fresh()->revoked_at)->not->toBeNull()
        ->and($equipe->fresh()->revoked_at)->toBeNull();

    // Nada para cortar não pode responder sucesso: repetido, sem empresa (0) e inexistente.
    foreach ([$this->cliente->id, 0, 999999999] as $semConexao) {
        $this->deleteJson(CONIA_URL.'/empresa/'.$semConexao)->assertStatus(422);
    }

    $this->deleteJson(CONIA_URL.'/empresa/'.$this->operadora->id)->assertStatus(422);
    expect($equipe->fresh()->revoked_at)->toBeNull();
});

it('UC-CONIA-04 · dono de empresa não abre nem corta, nem a da própria empresa', function () {
    [$token] = McpToken::gerar($this->dono->id, 'Minha');
    coniaSessao($this->dono);

    coniaPedido()->assertForbidden();
    $this->deleteJson(CONIA_URL.'/'.$token->id)->assertForbidden();
    $this->deleteJson(CONIA_URL.'/empresa/'.$this->cliente->id)->assertForbidden();
    expect($token->fresh()->revoked_at)->toBeNull();
});

it('UC-CONIA-02 · depois do corte o Claude é recusado, em até um minuto no outro servidor', function () {
    config(['copiloto.mcp.token_cache_ttl' => 60, 'copiloto.mcp.auth_cache_ttl' => 0]);
    [$token, $chave] = McpToken::gerar($this->dono->id, 'Notebook');
    expect(coniaPerguntar($chave))->toBe(200);
    // Cada uso grava "usado em" e apaga a cópia; a de uma pergunta em andamento nasce nesta busca.
    McpToken::encontrarPorRaw($chave);
    $guardado = Cache::get(McpToken::chaveToken($token->sha256_token));
    expect($guardado)->toBeArray();

    coniaSessao($this->super);
    $this->deleteJson(CONIA_URL.'/'.$token->id)->assertOk();
    expect(coniaPerguntar($chave))->toBe(401);

    // O site e o servidor do Claude são máquinas diferentes, cada uma com o seu cache: o corte não
    // limpa o de lá. Repõe a cópia antiga para reproduzir isso; ela dura no máximo 60 segundos.
    // Aqui a chave é só procurada: usá-la apagaria a cópia e o prazo não seria provado.
    Cache::put(McpToken::chaveToken($token->sha256_token), $guardado, 60);
    expect(McpToken::encontrarPorRaw($chave))->not->toBeNull();
    $this->travel(61)->seconds();
    expect(coniaPerguntar($chave))->toBe(401);
});

it('UC-CONIA-02 · conexão que vence com a tela aberta sai da lista e não é cortada', function () {
    $this->travelTo(now()->startOfSecond());
    [$token] = McpToken::gerar($this->dono->id, 'Vence já', now()->addSecond());
    $nomes = fn (): array => collect(coniaPedido()->assertOk()->json('props.empresas'))
        ->flatMap(fn (array $e): array => array_column($e['conexoes'], 'nome'))->all();
    expect($nomes())->toContain('Vence já');

    $this->travel(1)->seconds();
    $this->deleteJson(CONIA_URL.'/'.$token->id)->assertNotFound();
    expect($nomes())->not->toContain('Vence já')
        ->and($token->fresh()->revoked_at)->toBeNull();
});

it('UC-CONIA-04 · sem login vai para a entrada e não corta nada', function () {
    [$token] = McpToken::gerar($this->dono->id, 'Escritório');
    auth()->logout();
    $this->flushSession();

    $this->get(CONIA_URL)->assertRedirect(route('login'));
    $this->deleteJson(CONIA_URL.'/'.$token->id)->assertUnauthorized();
    $this->deleteJson(CONIA_URL.'/empresa/'.$this->cliente->id)->assertUnauthorized();
    expect($token->fresh()->revoked_at)->toBeNull();
});

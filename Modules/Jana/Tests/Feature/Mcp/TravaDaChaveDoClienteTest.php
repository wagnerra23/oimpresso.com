<?php

declare(strict_types=1);

use Illuminate\Auth\GenericUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Laravel\Mcp\Server\ServerContext;
use Laravel\Mcp\Server\Transport\FakeTransporter;
use Modules\Jana\Entities\Mcp\McpToken;
use Modules\Jana\Http\Middleware\McpAuthMiddleware;
use Modules\Jana\Mcp\OimpressoMcpServer;
use Modules\Jana\Mcp\Tools\Concerns\ToolDeNegocio;
use Modules\Jana\Mcp\Tools\DecisionsSearchTool;
use Modules\Jana\Mcp\Tools\FlagSetTool;
use Modules\Jana\Mcp\Tools\TasksListTool;
use Modules\Jana\Services\Mcp\EquipeDaPlataforma;

uses(Tests\TestCase::class);

/**
 * A chave do Claude de um cliente só alcança os dados da empresa dele.
 *
 * @covers-us US-COPI-154
 *
 * O dono de qualquer empresa passa em `jana.mcp.use`, então a permissão não separa cliente de
 * equipe: quem separa é a empresa operadora. Sem banco: a operadora aqui é a 98 e o cliente a 99.
 */
class UsuarioDaTravaMcp extends GenericUser
{
    /** Papel de dono da própria empresa; nunca superadmin. */
    public function hasRole($role): bool
    {
        return $role === 'Admin#'.$this->business_id;
    }

    public function can($abilities, $arguments = []): bool
    {
        return $abilities === 'jana.mcp.use';
    }

    /** O middleware carrega o usuário por aqui: 981 é da equipe (98), 991 é do cliente (99). */
    public static function find($id): ?self
    {
        $empresa = [981 => 98, 991 => 99][(int) $id] ?? null;

        return $empresa === null ? null : new self(['id' => (int) $id, 'business_id' => $empresa]);
    }
}

/** Põe o usuário como o McpAuthMiddleware põe: `Auth::user()` e `Request::user()` são o mesmo. */
function travaEntrar(?UsuarioDaTravaMcp $user): void
{
    app('auth')->resolveUsersUsing(fn ($guard = null) => $user);
    if ($user !== null) {
        app('auth')->setUser($user);
    }
}

function travaContexto(?UsuarioDaTravaMcp $user): ServerContext
{
    travaEntrar($user);

    return (new OimpressoMcpServer(new FakeTransporter()))->createContext();
}

/** @return list<class-string> O que o contexto entrega ao servidor, antes do shouldRegister. */
function travaLista(ServerContext $contexto, string $qual): array
{
    return (new ReflectionProperty(ServerContext::class, $qual))->getValue($contexto);
}

/** Passa pelo middleware real com a chave do usuário (token no memo, sem banco). */
function travaPedir(int $userId, string $url): int
{
    $raw = 'mcp_trava_'.$userId;
    Cache::put(McpToken::chaveToken(hash('sha256', $raw)), [
        'id' => $userId, 'user_id' => $userId, 'name' => 'teste',
        'last_used_at' => now()->toDateTimeString(), 'expires_at' => null, 'revoked_at' => null,
    ], 60);

    $request = Request::create($url, 'POST');
    $request->headers->set('Authorization', 'Bearer '.$raw);

    return (new McpAuthMiddleware())->handle($request, fn () => response()->json(['ok' => true]))->getStatusCode();
}

beforeEach(function () {
    config([
        'constants.operator_business_id' => 98,
        'auth.providers.users.model' => UsuarioDaTravaMcp::class,
        'copiloto.mcp.token_cache_ttl' => 60,
        'copiloto.mcp.auth_cache_ttl' => 0,
    ]);
});

afterEach(function () {
    app('auth')->resolveUsersUsing(fn ($guard = null) => null);
});

it('cliente recebe só as tools de negócio, sem recursos nem prompts da equipe', function () {
    $contexto = travaContexto(UsuarioDaTravaMcp::find(991));
    $tools = travaLista($contexto, 'tools');

    expect($tools)->toHaveCount(6);
    foreach ($tools as $tool) {
        expect(class_uses_recursive($tool))->toHaveKey(ToolDeNegocio::class);
    }
    expect(travaLista($contexto, 'resources'))->toBe([])
        ->and(travaLista($contexto, 'prompts'))->toBe([])
        ->and($contexto->instructions)->toContain('empresa do usuário conectado')
        ->and($contexto->instructions)->not->toContain('tasks-list')
        // O dono de fato as recebe na lista final (depois do shouldRegister).
        ->and($contexto->tools())->toHaveCount(6);
});

it('cliente não consegue chamar tarefa, decisão nem chave de liga e desliga da equipe', function (string $tool) {
    travaEntrar(UsuarioDaTravaMcp::find(991));

    OimpressoMcpServer::tool($tool)->assertHasErrors(['not found']);
})->with([[TasksListTool::class], [DecisionsSearchTool::class], [FlagSetTool::class]]);

it('equipe continua com tudo, inclusive depois de um cliente na mesma instância', function () {
    $servidor = new OimpressoMcpServer(new FakeTransporter());
    $todas = (new ReflectionClass(OimpressoMcpServer::class))->getProperty('tools')->getDefaultValue();

    travaEntrar(UsuarioDaTravaMcp::find(991));
    expect(travaLista($servidor->createContext(), 'tools'))->toHaveCount(6);

    travaEntrar(UsuarioDaTravaMcp::find(981));
    $contexto = $servidor->createContext();
    expect(travaLista($contexto, 'tools'))->toBe($todas)
        ->and(travaLista($contexto, 'resources'))->not->toBe([])
        ->and(travaLista($contexto, 'prompts'))->not->toBe([]);
});

it('na dúvida fecha: sem usuário, sem empresa ou sem operadora configurada não é equipe', function () {
    expect(travaLista(travaContexto(null), 'tools'))->toHaveCount(6)
        ->and(travaContexto(null)->tools())->toHaveCount(0)
        ->and(EquipeDaPlataforma::contem(null))->toBeFalse()
        ->and(EquipeDaPlataforma::contem((object) ['id' => 1]))->toBeFalse()
        ->and(EquipeDaPlataforma::contem((object) ['business_id' => 98]))->toBeTrue();

    config(['constants.operator_business_id' => null]);
    expect(EquipeDaPlataforma::contem((object) ['business_id' => 0]))->toBeFalse();
});

it('chave do cliente abre o servidor MCP e é recusada nos endereços da equipe', function () {
    expect(travaPedir(991, '/api/mcp'))->toBe(200);

    foreach (['/api/mcp/tools/brief-fetch', '/api/cc/ingest', '/api/mcp/kb/health', '/api/mcp/health/auth'] as $url) {
        expect(travaPedir(991, $url))->toBe(401, $url)
            ->and(travaPedir(981, $url))->toBe(200, $url);
    }
});

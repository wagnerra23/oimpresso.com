<?php

declare(strict_types=1);

// @covers-us US-CONN-021

namespace Modules\Connector\Tests\Feature;

use App\Business;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Laravel\Passport\Passport;
use Modules\Connector\Entities\WebhookDestino;
use Modules\Connector\Entities\WebhookEntrega;
use Modules\Connector\Services\WebhookSaida\DisparadorWebhookSaida;
use Modules\Connector\Services\WebhookSaida\ResolvedorDns;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

/**
 * ApiClientsPanelTest — prova mínima do painel /connector/client (Conector · API clients).
 * Thread 04 (2026-10-01): a lista é /connector/client (ClientController::index, Inertia
 * `Api/Index`); a cópia do Cowork usava /connector/api, que é outra tela (errata _saida-01).
 *
 * Escrito no F1 pelo [CC] a partir de Index.charter.md + Index.casos.md
 * (cowork-inbox/connector/). NASCE VERMELHO DE PROPÓSITO em quatro casos —
 * eles são os achados A2/A3/A6/A7 do charter, não regressão do protótipo:
 *
 *   UC-CONN-12  excluir revoga tokens em cadeia   ([W] D2 — ratificado)
 *   UC-CONN-14  rota /connector/regenerate removida ([W] D4 — ratificado)
 *   UC-CONN-15  /connector/client/create não dá 500 (view inexistente)
 *
 * Decisões [W] 2026-08-19 já refletidas: D1 fica em superadmin (UC-CONN-09 é caso
 * NEGATIVO: 403 é o correto e connector.access sai do catálogo) · D3 sem rotação
 * de segredo (nenhum teste de rotate) · D4 regenerar sai da tela e da rota.
 *
 * Rodar: php artisan test --filter=ApiClientsPanelTest
 */
uses(TestCase::class, DatabaseTransactions::class);


beforeEach(function () {
    // Adaptação [CL] na cópia do Cowork (registrada no _saida-01): o repo não tem
    // Business::factory — tenant fictício 98 + adversário 99 (ADR 0358), e o mesmo
    // guard de driver/schema do ClientControllerBaselineTest (a lane Modules Pest
    // roda em SQLite sem migrate; a prova real é MySQL).
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: Passport + schema UltimatePOS exigem MySQL (ADR 0358)');
    }
    foreach (['oauth_clients', 'oauth_access_tokens', 'business', 'users'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema incompleto — tabela {$t} ausente; rode migrate + seed mínimo");
        }
    }
    foreach (['superadmin', 'connector.access'] as $p) {
        Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
    }

    $this->business = $this->seededTenant();
    $this->superadmin = connUser($this->business);
    $this->superadmin->givePermissionTo('superadmin');
    $this->tecnico = connUser($this->business);
    session()->put('user.business_id', $this->business->id);
});

function connUser(Business $business): User
{
    return User::factory()->create([
        'business_id' => $business->id,
        'username' => 'conn_panel_'.uniqid(),
    ]);
}

function connClient(User $owner, string $name = 'WR Comercial — balcão'): object
{
    $client = Passport::client()->forceFill([
        'user_id' => $owner->id,
        'name' => $name,
        'secret' => Str::random(40),
        'redirect' => 'http://localhost',
        'personal_access_client' => 0,
        'password_client' => 1,
        'revoked' => false,
    ]);
    $client->save();

    return $client;
}

function connToken(object $client, User $padrao, bool $revoked = false, ?User $user = null, ?\DateTimeInterface $usadoEm = null, ?\DateTimeInterface $venceEm = null): string
{
    $id = Str::random(80);

    DB::table('oauth_access_tokens')->insert([
        'id' => $id,
        'user_id' => ($user ?? $padrao)->id,
        'client_id' => $client->id,
        'scopes' => '[]',
        'revoked' => $revoked,
        'created_at' => now(),
        'updated_at' => $usadoEm ?? now(),
        'expires_at' => $venceEm ?? now()->addDays(15),
    ]);

    return $id;
}

// ── UC-CONN-01 · a lista é do meu negócio ──────────────────────────────
it('UC-CONN-01 · index lista somente clients do negocio da sessao', function () {
    $meu = connClient($this->superadmin);

    $outroNegocio = $this->seededSupportClientTenant();
    $outroUser = connUser($outroNegocio);
    $alheio = connClient($outroUser, 'Client de outro negócio');

    $res = $this->actingAs($this->superadmin)->get('/connector/client');

    $res->assertOk();
    // Lido na prop, não no HTML: o data-page é JSON e escapa "—"/"ã" como —/ã,
    // então assertSee do nome falhava com o client na lista e assertDontSee passaria
    // por vácuo (medido 2026-10-01, 1º run da lane connector-pest).
    $nomes = collect($res->viewData('page')['props']['clients'] ?? [])->pluck('name')->all();
    $this->assertContains($meu->name, $nomes);
    $this->assertNotContains($alheio->name, $nomes);
});

// ── UC-CONN-02 ❌ segredo não é exibível ([W] D6) ───────────────────────
it('UC-CONN-02 · index nao imprime client secret no html', function () {
    $c = connClient($this->superadmin);

    $res = $this->actingAs($this->superadmin)->get('/connector/client');

    $res->assertOk();
    $res->assertDontSee($c->secret);
});

it('UC-CONN-02 · nenhuma rota do painel devolve o segredo', function () {
    $c = connClient($this->superadmin);

    // até a thread 03 (2026-10-01) o ClientController::index chamava makeVisible('secret')
    $lista = $this->actingAs($this->superadmin)->get('/connector/client')->getContent();
    $this->assertStringNotContainsString($c->secret, $lista);

    // show/edit nao tem tela: devolvem o painel (antes era 500 com a pagina de erro)
    foreach (["/connector/client/{$c->id}", "/connector/client/{$c->id}/edit"] as $rota) {
        $detalhe = $this->actingAs($this->superadmin)->get($rota);
        $detalhe->assertRedirect('/connector/client');
        $this->assertStringNotContainsString($c->secret, (string) $detalhe->getContent());
    }
});

/**
 * Restrição dura ([W] 2026-08-19): o Delphi já está instalado nos clientes e não pode
 * ser alterado — credencial emitida NUNCA para de autenticar.
 *
 * Errata [W] 2026-10-01: até essa data este teste se chamava
 * `test_segredo_nao_e_hasheado_credencial_em_campo_continua_valendo` e exigia o segredo
 * em texto puro (40 caracteres, sem `$2y$`). O contrato estava desatualizado — decisão
 * [W] 2026-10-01: "sim contrato desatualizado. porque eu descriptografo e gravo a senha
 * nova no php". O Passport 13 grava o hash ao salvar e confere o texto puro no login
 * (`Hash::check`), então o hash não invalida o desktop. O que segue valendo: o texto
 * puro entregue UMA vez na criação é o que autentica.
 */
it('UC-CONN-07 · segredo gravado com hash confere com o entregue na criacao', function () {
    $this->actingAs($this->superadmin)
        ->post('/connector/client', ['name' => 'App do balcão'])
        ->assertRedirect();

    $row = DB::table('oauth_clients')->where('name', 'App do balcão')->first();
    $entregue = (string) session('connector_credencial.secret');

    $this->assertNotNull($row);
    $this->assertSame(40, strlen($entregue), 'a criação entrega o segredo em texto puro, 40 caracteres');
    $this->assertNotSame($entregue, (string) $row->secret, 'o banco guarda o hash, não o texto puro');
    $this->assertTrue(Hash::check($entregue, (string) $row->secret), 'o texto puro entregue confere com o hash gravado');
});

it('client preexistente ainda obtem token', function () {
    $c = connClient($this->superadmin, name: 'WR Comercial instalado em campo');

    $res = $this->post('/oauth/token', [
        'grant_type' => 'password',
        'client_id' => $c->id,
        // Errata [W] 2026-10-01: até essa data mandava `$c->secret` — que, com o
        // segredo gravado em hash, é o HASH; o Delphi manda o texto puro.
        'client_secret' => $c->plainSecret,
        'username' => $this->superadmin->email,
        'password' => 'password',
    ]);

    // O que não pode acontecer nunca: credencial já instalada deixar de autenticar.
    $this->assertNotSame(401, $res->getStatusCode());
});

// ── UC-CONN-04/05 · validação do nome ──────────────────────────────────
it('UC-CONN-04 · store recusa nome vazio', function () {
    $this->actingAs($this->superadmin)
        ->post('/connector/client', ['name' => ''])
        ->assertSessionHasErrors('name');
});

it('UC-CONN-04 · store recusa nome acima de 191 caracteres', function () {
    $this->actingAs($this->superadmin)
        ->post('/connector/client', ['name' => str_repeat('a', 192)])
        ->assertSessionHasErrors('name');
});

// ── UC-CONN-07 · o client nasce com o formato do controller ────────────
it('UC-CONN-07 · store cria password client com secret de 40', function () {
    $this->actingAs($this->superadmin)
        ->post('/connector/client', ['name' => 'App do técnico'])
        ->assertRedirect();

    $row = DB::table('oauth_clients')->where('name', 'App do técnico')->first();

    $this->assertNotNull($row);
    // Errata [W] 2026-10-01: até essa data media strlen($row->secret) === 40. O banco
    // guarda o hash (decisão [W] 2026-10-01); os 40 caracteres são do texto puro entregue.
    $entregue = (string) session('connector_credencial.secret');
    $this->assertSame(40, strlen($entregue));
    $this->assertTrue(Hash::check($entregue, (string) $row->secret));
    $this->assertSame('http://localhost', $row->redirect);
    $this->assertEquals(1, $row->password_client);
    $this->assertEquals(0, $row->personal_access_client);
    $this->assertEquals(0, $row->revoked);
    $this->assertEquals($this->superadmin->id, $row->user_id);
});

// ── UC-CONN-08 · criar é de superadmin (fail-secure no FormRequest) ────
it('UC-CONN-08 · store recusa usuario sem superadmin', function () {
    $this->actingAs($this->tecnico)
        ->post('/connector/client', ['name' => 'Tentativa'])
        ->assertForbidden();
});

// ── UC-CONN-09 · não se delega por permissão ([W] D1) ─────────────────
it('UC-CONN-09 · connector access nao da acesso ao painel', function () {
    // A permissão é removida do catálogo (DataController::user_permissions);
    // mesmo que alguém a conceda, o painel continua sendo de superadmin.
    $this->tecnico->givePermissionTo('connector.access');

    $this->actingAs($this->tecnico)
        ->get('/connector/client')
        ->assertForbidden();
});

it('UC-CONN-09 · catalogo de permissoes do modulo nao declara connector access', function () {
    $chaves = collect((new \Modules\Connector\Http\Controllers\DataController())->user_permissions())
        ->pluck('value');

    // ❌ hoje declara — a chave sai do catálogo na onda de limpeza ([W] D1)
    $this->assertNotContains('connector.access', $chaves);
});

// ── UC-CONN-11 · excluir é do meu negócio ──────────────────────────────
it('UC-CONN-11 · destroy nao apaga client de outro negocio', function () {
    $outroNegocio = $this->seededSupportClientTenant();
    $outroUser = connUser($outroNegocio);
    $alheio = connClient($outroUser, 'Alheio');

    $this->actingAs($this->superadmin)->delete("/connector/client/{$alheio->id}");

    $this->assertDatabaseHas('oauth_clients', ['id' => $alheio->id]);
});

it('UC-CONN-11 · destroy apaga client do proprio negocio', function () {
    $c = connClient($this->superadmin);

    $this->actingAs($this->superadmin)->delete("/connector/client/{$c->id}");

    $this->assertDatabaseMissing('oauth_clients', ['id' => $c->id]);
});

// ── UC-CONN-12 ❌ excluir revoga em cadeia (A3 · [W] D2) ───────────────
it('UC-CONN-12 · destroy revoga tokens do client', function () {
    $c = connClient($this->superadmin);
    $tokenId = connToken($c, $this->superadmin);

    $this->actingAs($this->superadmin)->delete("/connector/client/{$c->id}");

    // ❌ hoje o token sobrevive à exclusão do client e vale até expires_at
    $this->assertEquals(1, DB::table('oauth_access_tokens')->where('id', $tokenId)->value('revoked'));
});

// ── UC-CONN-12 · a cadeia inclui o refresh token e a contagem volta ────
// [CL] thread 02: o WR Comercial usa password grant (access + refresh); revogar só o
// access deixaria o refresh renovar o acesso. Contagem = tokens ativos revogados.
it('UC-CONN-12 · destroy revoga refresh e devolve a contagem', function () {
    $c = connClient($this->superadmin);
    $ativo = connToken($c, $this->superadmin);
    connToken($c, $this->superadmin, revoked: true);
    DB::table('oauth_refresh_tokens')->insert([
        'id' => Str::random(80),
        'access_token_id' => $ativo,
        'revoked' => false,
        'expires_at' => now()->addDays(30),
    ]);

    $res = $this->actingAs($this->superadmin)->delete("/connector/client/{$c->id}");

    $this->assertEquals(1, $res->getSession()->get('status')['revoked_tokens'] ?? null);
    $this->assertEquals(1, DB::table('oauth_refresh_tokens')->where('access_token_id', $ativo)->value('revoked'));
    $this->assertDatabaseMissing('oauth_clients', ['id' => $c->id]);
});

it('UC-CONN-11 · destroy de client alheio nao revoga os tokens dele', function () {
    $outroNegocio = $this->seededSupportClientTenant();
    $alheio = connClient(connUser($outroNegocio), 'Alheio');
    $tokenId = connToken($alheio, $this->superadmin);

    $this->actingAs($this->superadmin)->delete("/connector/client/{$alheio->id}");

    $this->assertEquals(0, DB::table('oauth_access_tokens')->where('id', $tokenId)->value('revoked'));
});

// ── CONN-O2 · instalar/desinstalar/atualizar fora de GET ───────────────
it('get de uninstall nao desativa o modulo', function () {
    \App\System::addProperty('connector_version', '2.0');

    $this->actingAs($this->superadmin)->get('/connector/install/uninstall');

    $this->assertEquals('2.0', \App\System::getProperty('connector_version'));
});

it('acoes de instalacao aceitam post', function () {
    foreach (['connector/install', 'connector/install/uninstall', 'connector/install/update'] as $uri) {
        $post = collect(Route::getRoutes())->first(
            fn ($r) => $r->uri() === $uri && in_array('POST', $r->methods(), true)
        );
        $this->assertNotNull($post, "{$uri} precisa aceitar POST — a ação só roda no POST");
    }
});

// ── UC-CONN-03 · contagem de tokens ativos em 24 h ────────────────────
it('UC-CONN-03 · index conta apenas tokens ativos das ultimas 24h', function () {
    $c = connClient($this->superadmin);
    connToken($c, $this->superadmin);                 // ativo
    connToken($c, $this->superadmin, revoked: true);  // revogado — não conta

    $res = $this->actingAs($this->superadmin)->get('/connector/client');

    // Thread 04 (2026-10-01): a lista é Inertia `Api/Index`; só o token ativo conta.
    $res->assertOk()->assertInertia(fn (AssertableInertia $page) => $page->component('Api/Index')->has('clients'));
    $linha = collect($res->viewData('page')['props']['clients'])->firstWhere('id', $c->id);
    $this->assertNotNull($linha, 'o client do próprio negócio precisa estar na lista');
    $this->assertSame(1, $linha['active_tokens_24h']);
    $this->assertArrayNotHasKey('secret', $linha);
});

// ── UC-CONN-13/14 ❌ regenerar sai da tela e da rota ([W] D4) ──────────
it('UC-CONN-14 · rota de regenerate nao existe em nenhum verbo', function () {
    // ❌ hoje Route::get responde 302 — a rota e o ClientController::regenerate são removidos
    $this->actingAs($this->superadmin)->get('/connector/regenerate')->assertNotFound();
    $this->actingAs($this->superadmin)->post('/connector/regenerate')->assertNotFound();
});

it('UC-CONN-13 · nenhuma rota de ui do modulo chama passport install', function () {
    $this->assertFalse(
        method_exists(\Modules\Connector\Http\Controllers\ClientController::class, 'regenerate'),
        'ClientController::regenerate deve ser removido — regenerar chaves é operação de servidor ([W] D4).'
    );
});

// ── UC-CONN-15 ❌ rota de criação sem view (A6) ────────────────────────
it('UC-CONN-15 · rota de criacao do menu nao estoura', function () {
    $res = $this->actingAs($this->superadmin)->get('/connector/client/create');

    // ❌ hoje 500: create() devolve view('connector::create'), que não existe no módulo
    $this->assertNotEquals(500, $res->getStatusCode());
});

// ── UC-CONN-19 · catálogo bate com as rotas registradas ───────────────
it('UC-CONN-19 · api registra pelo menos 20 rotas no prefixo connector api', function () {
    $rotas = collect(Route::getRoutes())->filter(
        fn ($r) => str_starts_with($r->uri(), 'connector/api')
    );

    $this->assertGreaterThanOrEqual(20, $rotas->count());
});

// ── UC-CONN-19 · o catálogo da aba Documentação É o conjunto de rotas ────
// Thread 04 PR-b: o catálogo vem do arquivo de rotas, não de lista escrita à mão.
// Toda linha existe nas rotas e a contagem do KPI é a do catálogo.
it('UC-CONN-19 · catalogo da documentacao sao as rotas registradas', function () {
    $uris = collect(Route::getRoutes())
        ->filter(fn ($r) => str_starts_with($r->uri(), 'connector/api/'))
        ->map(fn ($r) => $r->uri());

    $res = $this->actingAs($this->superadmin)->get('/connector/client');

    $res->assertOk();
    $props = $res->viewData('page')['props'];
    $this->assertCount($uris->count(), $props['endpoints']);
    $this->assertSame($uris->count(), $props['endpoints_count']);
    foreach ($props['endpoints'] as $e) {
        $this->assertContains('connector/api/'.$e['rota'], $uris->all(), "rota do catálogo inexistente: {$e['rota']}");
        $this->assertNotSame('', $e['acao']);
    }
});

// ── UC-CONN-25 · a aba Módulo mostra o estado medido ──────────────────
it('UC-CONN-25 · aba modulo mostra versao e migracoes medidas', function () {
    $res = $this->actingAs($this->superadmin)->get('/connector/client');

    $res->assertOk();
    $modulo = $res->viewData('page')['props']['modulo'];
    $this->assertSame((string) config('connector.module_version', '2.0'), $modulo['versao']);
    $this->assertSame(count(glob(module_path('Connector', 'Database/Migrations/*.php')) ?: []), $modulo['migracoes']);
    $this->assertIsBool($modulo['instalado']);
});

// ── UC-CONN-21 · quem usa a credencial — só deste negócio ─────────────
it('UC-CONN-21 · quem usa lista so acessos abertos de usuarios do negocio', function () {
    $c = connClient($this->superadmin);
    $this->tecnico->forceFill(['first_name' => 'Tecnico', 'last_name' => 'Campo'])->save();
    $this->superadmin->forceFill(['first_name' => 'Admin', 'last_name' => 'Balcao'])->save();
    $alheio = connUser($this->seededSupportClientTenant());
    $alheio->forceFill(['first_name' => 'Alheio', 'last_name' => 'Outro'])->save();

    connToken($c, $this->superadmin, user: $this->tecnico, usadoEm: now()->subMinutes(5));
    connToken($c, $this->superadmin, user: $this->superadmin, usadoEm: now()->subHours(3));
    connToken($c, $this->superadmin, user: $alheio, usadoEm: now());                       // outro negócio
    connToken($c, $this->superadmin, revoked: true, user: $this->tecnico);                 // revogado
    connToken($c, $this->superadmin, user: $this->tecnico, venceEm: now()->subDay());      // vencido

    $res = $this->actingAs($this->superadmin)->get('/connector/client');

    $res->assertOk();
    $linha = collect($res->viewData('page')['props']['clients'])->firstWhere('id', $c->id);
    $this->assertNotNull($linha, 'o client do próprio negócio precisa estar na lista');
    $this->assertSame(['Tecnico Campo', 'Admin Balcao'], array_column($linha['tokens'], 'user_name'));
    $this->assertSame(0, $linha['tokens_resto']);
    $this->assertNotNull($linha['tokens'][0]['last_used_at']);
    $this->assertNotNull($linha['tokens'][0]['expires_at']);
    $this->assertStringNotContainsString('Alheio', json_encode($res->viewData('page')['props']['clients']));
});

// ── UC-CONN-21 · top 5 + contagem do resto ────────────────────────────
it('UC-CONN-21 · quem usa mostra cinco e conta o resto', function () {
    $c = connClient($this->superadmin);
    foreach (range(1, 7) as $i) {
        connToken($c, $this->superadmin, user: $this->tecnico, usadoEm: now()->subMinutes($i));
    }
    $vazio = connClient($this->superadmin, name: 'Sem uso');

    $res = $this->actingAs($this->superadmin)->get('/connector/client');

    $clients = collect($res->viewData('page')['props']['clients']);
    $linha = $clients->firstWhere('id', $c->id);
    $this->assertCount(5, $linha['tokens']);
    $this->assertSame(2, $linha['tokens_resto']);
    $this->assertSame([], $clients->firstWhere('id', $vazio->id)['tokens']);
    $this->assertSame(0, $clients->firstWhere('id', $vazio->id)['tokens_resto']);
});

// ── UC-CONN-27 · a aba Saúde lê o histórico publicado, só os últimos 14 dias ──
it('UC-CONN-27 · aba saude le o historico publicado dos ultimos 14 dias', function () {
    $p = sys_get_temp_dir().'/connector-health-'.uniqid().'.json';
    config(['connector.health_history_path' => $p]);
    $recente = ['executado_em' => now()->subDay()->toIso8601String(), 'ok' => false, 'issues' => ['licencas_recent_24h=0']];
    file_put_contents($p, json_encode([['executado_em' => now()->subDays(30)->toIso8601String(), 'ok' => true], $recente]));

    try {
        $res = $this->actingAs($this->superadmin)->get('/connector/client?aba=saude');
    } finally {
        @unlink($p);
    }

    $res->assertOk();
    $this->assertSame([$recente], $res->viewData('page')['props']['saude']);
});

// ── UC-CONN-16 · demonstração recusa ──────────────────────────────────
it('UC-CONN-16 · ambiente demo nao expoe clients', function () {
    config(['app.env' => 'demo']);
    $c = connClient($this->superadmin);

    $res = $this->actingAs($this->superadmin)->get('/connector/client');

    $res->assertOk();
    $res->assertDontSee($c->secret);
});

// ── Webhooks (US-CONN-021) · UC-CONN-30 a 35 ──────────────────────────
function whkDestino(Business $b, string $url, bool $ativo = true): WebhookDestino
{
    return WebhookDestino::withoutGlobalScopes()->create([
        'business_id' => $b->id, 'url' => $url, 'segredo' => 'segredo-de-teste-que-nao-sai', 'ativo' => $ativo,
        'eventos' => ['venda.finalizada'],
    ]);
}

function whkAviso(WebhookDestino $d, array $campos): WebhookEntrega
{
    return WebhookEntrega::withoutGlobalScopes()->create($campos + [
        'business_id' => $d->business_id, 'destino_id' => $d->id, 'entrega_uuid' => (string) Str::uuid(),
        'evento' => 'venda.finalizada', 'payload' => ['dados' => ['numero' => 'V-1042']], 'status' => WebhookEntrega::PENDENTE,
    ]);
}

/** DNS fixo: o teste não consulta a rede. */
function whkDns(string $ip): void
{
    app()->instance(ResolvedorDns::class, new class($ip) extends ResolvedorDns
    {
        public function __construct(private string $ip) {}

        public function ips(string $host): array
        {
            return [$this->ip];
        }
    });
}

function whkTotal(): int
{
    return WebhookDestino::withoutGlobalScopes()->count();
}

it('UC-CONN-30 · aba webhooks traz so a empresa da sessao, com o nome do registro e sem segredo', function () {
    $outra = $this->seededSupportClientTenant();
    $meu = whkDestino($this->business, 'https://meu.example/aviso');
    $dela = whkDestino($outra, 'https://dela.example/aviso');
    whkAviso($meu, []);
    whkAviso($dela, ['payload' => ['dados' => ['numero' => 'V-DA-OUTRA']]]);

    $res = $this->actingAs($this->superadmin)->get('/connector/client?aba=webhooks');

    $res->assertOk();
    $this->assertStringNotContainsString('segredo-de-teste-que-nao-sai', (string) $res->getContent());
    $props = $res->viewData('page')['props'];
    $destinos = collect($props['webhooks']['destinos']);
    $this->assertSame((string) $this->business->name, $destinos->firstWhere('id', $meu->id)['empresa']);
    $this->assertNull($destinos->firstWhere('id', $dela->id));
    $this->assertNotNull($destinos->firstWhere('id', $meu->id)['ultimo_aviso']);
    $avisos = collect($props['webhooks']['avisos'])->pluck('aviso');
    $this->assertContains('Venda V-1042 finalizada', $avisos);
    $this->assertNotContains('Venda V-DA-OUTRA finalizada', $avisos);
    $this->assertSame(['id' => $this->business->id, 'nome' => (string) $this->business->name], $props['empresa']);
});

it('UC-CONN-31 · cadastro com a empresa trocada em outra aba e recusado e nao grava', function () {
    whkDns('93.184.216.34');
    $antes = whkTotal();

    $this->actingAs($this->superadmin)
        ->post('/connector/webhooks', ['empresa_id' => $this->seededSupportClientTenant()->id, 'url' => 'https://erp.example/aviso'])
        ->assertSessionHasErrors('empresa_id');

    $this->assertSame($antes, whkTotal());
});

it('UC-CONN-32 · cadastro grava na empresa da sessao e o segredo aparece uma vez', function () {
    whkDns('93.184.216.34');

    $this->actingAs($this->superadmin)
        ->post('/connector/webhooks', ['empresa_id' => $this->business->id, 'url' => 'https://erp.example/aviso?token=abc'])
        ->assertSessionHasNoErrors()->assertRedirect();

    $destino = WebhookDestino::withoutGlobalScopes()->where('url', 'https://erp.example/aviso?token=abc')->sole();
    $segredo = (string) session('connector_webhook_segredo.segredo');
    $this->assertSame((int) $this->business->id, (int) $destino->business_id);
    $this->assertSame(40, strlen($segredo));
    $this->assertSame($segredo, $destino->segredo);
    $cru = (string) DB::table('connector_webhook_destinos')->where('id', $destino->id)->value('segredo');
    $this->assertStringNotContainsString($segredo, $cru);

    // Outro pedido no meio (a resposta aos cookies recarrega só `consent`) não gasta o segredo.
    $versao = (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $parcial = $this->get('/connector/client?aba=webhooks', ['X-Inertia' => 'true', 'X-Inertia-Version' => $versao,
        'X-Inertia-Partial-Component' => 'Api/Index', 'X-Inertia-Partial-Data' => 'consent'])->assertOk();
    $this->assertStringNotContainsString($segredo, (string) $parcial->getContent());

    $primeira = $this->get('/connector/client?aba=webhooks');
    $this->assertSame($segredo, $primeira->viewData('page')['props']['webhook_segredo']['segredo']);
    $this->assertStringNotContainsString($segredo, (string) $this->get('/connector/client?aba=webhooks')->getContent());

    $trilha = DB::table('activity_log')->where('description', 'connector_webhook_created')->where('subject_id', $destino->id)->sole();
    $this->assertStringContainsString('erp.example', (string) $trilha->properties);
    $this->assertStringNotContainsString($segredo, (string) $trilha->properties);
    $this->assertStringNotContainsString('token=abc', (string) $trilha->properties);
});

it('UC-CONN-33 · endereco sem https, de rede interna ou repetido e recusado', function (string $url, string $ip, string $msg) {
    whkDns($ip);
    whkDestino($this->business, 'https://repetido.example/aviso');
    $antes = whkTotal();

    $this->actingAs($this->superadmin)
        ->post('/connector/webhooks', ['empresa_id' => $this->business->id, 'url' => $url])
        ->assertSessionHasErrors(['url' => $msg]);

    $this->assertSame($antes, whkTotal());
})->with([
    'http' => ['http://erp.example/aviso', '93.184.216.34', 'Use um endereço completo que comece com https://'],
    'texto solto' => ['erp da loja', '93.184.216.34', 'Use um endereço completo que comece com https://'],
    'ip interno direto' => ['https://127.0.0.1/aviso', '93.184.216.34', 'Esse endereço aponta para uma rede interna.'],
    'rede interna' => ['https://interno.example/aviso', '10.0.0.5', 'Esse endereço aponta para uma rede interna.'],
    'repetido' => ['https://repetido.example/aviso', '93.184.216.34', 'Esse endereço já está cadastrado e ativo.'],
]);

it('UC-CONN-34 · sem superadmin nao ve, nao cadastra e nao desativa', function () {
    whkDns('93.184.216.34');
    $d = whkDestino($this->business, 'https://meu.example/aviso');
    $antes = whkTotal();
    $this->actingAs($this->tecnico);

    $this->get('/connector/client?aba=webhooks')->assertForbidden();
    $this->post('/connector/webhooks', ['empresa_id' => $this->business->id, 'url' => 'https://erp.example/aviso'])->assertForbidden();
    $this->delete("/connector/webhooks/{$d->id}")->assertForbidden();

    $this->assertSame($antes, whkTotal());
    $this->assertTrue($d->fresh()->ativo);
});

it('UC-CONN-34 · demonstracao nao lista, nao cadastra e nao desativa', function () {
    config(['app.env' => 'demo']);
    $d = whkDestino($this->business, 'https://meu.example/aviso');
    whkAviso($d, []);
    $this->actingAs($this->superadmin);

    $this->assertSame(['destinos' => [], 'avisos' => []], $this->get('/connector/client?aba=webhooks')->viewData('page')['props']['webhooks']);
    $this->post('/connector/webhooks', ['empresa_id' => $this->business->id, 'url' => 'https://erp.example/aviso'])->assertForbidden();
    $this->delete("/connector/webhooks/{$d->id}")->assertForbidden();
    $this->assertTrue($d->fresh()->ativo);
});

it('UC-CONN-35 · desativar so alcanca a propria empresa e guarda o historico', function () {
    $meu = whkDestino($this->business, 'https://meu.example/aviso');
    $dela = whkDestino($this->seededSupportClientTenant(), 'https://dela.example/aviso');
    whkAviso($meu, []);
    $this->actingAs($this->superadmin);

    $this->delete("/connector/webhooks/{$dela->id}")->assertRedirect();
    $this->delete("/connector/webhooks/{$meu->id}")->assertRedirect();

    $ativo = fn (WebhookDestino $d) => (bool) DB::table('connector_webhook_destinos')->where('id', $d->id)->value('ativo');
    $this->assertTrue($ativo($dela), 'destino de outra empresa não muda');
    $this->assertFalse($ativo($meu));
    $this->assertSame(1, WebhookEntrega::withoutGlobalScopes()->where('destino_id', $meu->id)->count());
});

it('UC-CONN-35 · lista os 20 avisos mais recentes com o resultado em palavras', function () {
    $d = whkDestino($this->business, 'https://meu.example/aviso');
    $velho = whkAviso($d, []);
    foreach (range(1, 17) as $ignorado) {
        whkAviso($d, []);
    }
    $ok = whkAviso($d, ['status' => WebhookEntrega::ENTREGUE, 'http_status' => 200, 'duracao_ms' => 310, 'tentativas' => 1]);
    $falhou = whkAviso($d, ['status' => WebhookEntrega::FALHOU, 'ultimo_erro' => 'erro de conexão: ConnectException', 'tentativas' => 5]);
    $espera = whkAviso($d, ['ultimo_erro' => 'HTTP 503', 'tentativas' => 2]);

    $avisos = collect($this->actingAs($this->superadmin)->get('/connector/client?aba=webhooks')->viewData('page')['props']['webhooks']['avisos']);

    $this->assertCount(20, $avisos);
    $this->assertNull($avisos->firstWhere('id', $velho->id));
    $this->assertSame('HTTP 200 em 0,3 s', $avisos->firstWhere('id', $ok->id)['detalhe']);
    $this->assertSame('Sem resposta do endereço', $avisos->firstWhere('id', $falhou->id)['detalhe']);
    $this->assertSame('HTTP 503 · tenta de novo sozinho', $avisos->firstWhere('id', $espera->id)['detalhe']);
});

it('UC-CONN-36 · cada destino recebe so o que foi escolhido, e a tela so oferece o que esta versao emite', function () {
    whkDns('93.184.216.34');
    $this->actingAs($this->superadmin);
    $cadastra = fn (string $url, array $mais) => $this->post('/connector/webhooks', ['empresa_id' => $this->business->id, 'url' => $url] + $mais);
    $antes = whkTotal();

    $cadastra('https://nada.example/aviso', ['eventos' => []])->assertSessionHasErrors(['eventos' => 'Escolha pelo menos um aviso.']);
    $cadastra('https://inventado.example/aviso', ['eventos' => ['estoque.zerado']])->assertSessionHasErrors(['eventos.0' => 'Esse aviso não existe nesta versão. Recarregue a página.']);
    $this->assertSame($antes, whkTotal());

    foreach (DisparadorWebhookSaida::EVENTOS as $i => $evento) {
        $cadastra("https://so{$i}.example/aviso", ['eventos' => [$evento, $evento]])->assertSessionHasNoErrors();
        $this->assertSame([$evento], WebhookDestino::withoutGlobalScopes()->where('url', "https://so{$i}.example/aviso")->sole()->eventos);
    }

    $props = $this->get('/connector/client?aba=webhooks')->viewData('page')['props'];
    $this->assertSame(DisparadorWebhookSaida::EVENTOS, array_column($props['webhook_eventos'], 'chave'));
    foreach ($props['webhook_eventos'] as $e) {
        $this->assertNotSame($e['chave'], $e['nome'], 'evento sem nome para a tela');
        $this->assertNotSame('', $e['vai']);
    }
    $this->assertSame(['Venda finalizada'], collect($props['webhooks']['destinos'])->firstWhere('url', 'https://so0.example/aviso')['avisa']);
});

it('UC-CONN-36 · aviso de conversa aparece em palavras, sem virar venda', function (string $oQue, string $texto) {
    $d = whkDestino($this->business, 'https://meu.example/aviso');
    whkAviso($d, ['evento' => 'conversa.situacao', 'recurso_id' => 41, 'payload' => ['dados' => ['conversa_id' => 41, 'o_que' => $oQue]]]);

    $avisos = $this->actingAs($this->superadmin)->get('/connector/client?aba=webhooks')->viewData('page')['props']['webhooks']['avisos'];

    $this->assertSame($texto, $avisos[0]['aviso']);
})->with([['nova', 'Conversa 41 começou'], ['cliente_voltou', 'Conversa 41 reaberta pelo cliente'], ['responsavel', 'Conversa 41 mudou de responsável'], ['situacao', 'Conversa 41 mudou de situação']]);

it('UC-CONN-36 · aviso de nota fiscal aparece em palavras, sem virar venda', function (string $evento, string $tipo, string $situacao, string $texto) {
    $d = whkDestino($this->business, 'https://meu.example/aviso');
    whkAviso($d, ['evento' => $evento, 'recurso_id' => 12, 'payload' => ['dados' => ['tipo' => $tipo, 'numero' => '345', 'situacao' => $situacao]]]);

    $avisos = $this->actingAs($this->superadmin)->get('/connector/client?aba=webhooks')->viewData('page')['props']['webhooks']['avisos'];

    $this->assertSame($texto, $avisos[0]['aviso']);
})->with([['nota.autorizada', 'nfe', 'autorizada', 'NF-e 345 autorizada'], ['nota.recusada', 'nfce', 'recusada', 'NFC-e 345 recusada'], ['nfse.cancelada', 'nfse', 'cancelada', 'NFS-e 345 cancelada']]);

it('UC-CONN-36 · aviso de contrato e de fatura aparece em palavras, sem virar venda', function (string $evento, ?string $numero, string $texto) {
    $d = whkDestino($this->business, 'https://meu.example/aviso');
    whkAviso($d, ['evento' => $evento, 'recurso_id' => 12, 'payload' => ['dados' => ['numero' => $numero]]]);

    $avisos = $this->actingAs($this->superadmin)->get('/connector/client?aba=webhooks')->viewData('page')['props']['webhooks']['avisos'];

    $this->assertSame($texto, $avisos[0]['aviso']);
})->with([['contrato.criado', null, 'Contrato 12 criado'], ['contrato.cancelado', null, 'Contrato 12 cancelado'], ['fatura.gerada', 'RB-7', 'Fatura RB-7 gerada'], ['fatura.paga', null, 'Fatura 12 paga']]);

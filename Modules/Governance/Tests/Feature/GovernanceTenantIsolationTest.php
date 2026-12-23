<?php

declare(strict_types=1);

use App\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\CustosService;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Support\WithSeededTenant;

/**
 * Isolamento multi-tenant Tier 0 do módulo Governance (ADR 0093, Garantia 4) — 98 × 99.
 *
 * Nasceu como esqueleto de 3 `->todo()` na auditoria RBAC de 2026-11-14. Ativado no lote
 * L1.3 da auditoria de 2026-11-19, depois de medir ONDE o módulo lê dado de empresa:
 *
 *   - `CustosController` (/governance/custos): empresa da SESSÃO, `business_id` do request
 *     ignorado. É o único leitor do módulo com escopo por empresa → casos 1 e 2.
 *     A prova HTTP desse controller já existe (UC-GCUS-01, GovernanceCustosContratoTest, na
 *     lane jana-pest); aqui a prova é na camada do serviço, que é onde o filtro mora.
 *   - `mcp_observability_spans` TEM `business_id`, mas nenhum leitor do módulo filtra por
 *     ele: o `ObservabilitySnapshotService` agrega por módulo, entre empresas, por desenho
 *     (docblock da classe). Não há isolamento a provar ali — afirmar o contrário seria teste
 *     de mentira. Fica registrado, não testado.
 *   - Rotas com id na URL: só `policies/{id}/toggle`, sobre `mcp_governance_rules`, que é
 *     tabela da plataforma (sem `business_id`). O caso 3 trava isso: rota nova com id de
 *     dado de empresa tem de nascer com teste de 404 cruzado.
 *   - Painel, Políticas e Auditoria leem dado de TODAS as empresas por desenho. O
 *     isolamento ali é de acesso, não de filtro: [W] decidiu em 2026-12-22 que o Governance
 *     é só da plataforma (ADR 0508), então o dono de uma empresa recebe 403 → casos 4 e 5.
 *
 * Sempre o par: controle negativo (99 não aparece) + controle positivo (98 aparece).
 */

uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

const GOV_ISO_PERMISSOES = ['governance.dashboard.view', 'governance.policies.edit', 'governance.audit.view'];

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql'
        || ! Schema::hasTable('jana_conversas')
        || ! Schema::hasTable('jana_mensagens')) {
        $this->markTestSkipped('Requer o schema MySQL da lane governance-pest (jana_conversas/jana_mensagens).');
    }

    $this->bizA = $this->seededTenant();                 // 98
    $this->bizB = $this->seededSupportClientTenant();    // 99
    expect((int) $this->bizA->id)->not->toBe((int) $this->bizB->id);
});

/** Grava uma conversa com 1 mensagem de `$tokensIn + $tokensOut` tokens na empresa dada. */
function govIsoConsumo(int $businessId, int $tokensIn, int $tokensOut): void
{
    $quando = '2001-02-10 10:00:00';
    $userId = User::factory()->create([
        'business_id' => $businessId,
        'username' => 'gov_iso_'.uniqid(),
        'user_type' => 'user',
    ])->id;

    $conversaId = DB::table('jana_conversas')->insertGetId([
        'business_id' => $businessId,
        'user_id' => $userId,
        'titulo' => '__test_gov_iso__'.uniqid(),
        'status' => 'ativa',
        'iniciada_em' => $quando,
        'created_at' => $quando,
        'updated_at' => $quando,
    ]);

    DB::table('jana_mensagens')->insert([
        'conversa_id' => $conversaId,
        'role' => 'user',
        'content' => 'fixture isolamento governance',
        'tokens_in' => $tokensIn,
        'tokens_out' => $tokensOut,
        'created_at' => $quando,
    ]);
}

function govIsoPainel(int $businessId): array
{
    return app(CustosService::class)->painel(
        $businessId,
        Carbon::parse('2001-02-01 00:00:00'),
        Carbon::parse('2001-02-28 23:59:59'),
    );
}

it('Governance · Custos da empresa 98 não somam o consumo da 99 (com controle positivo)', function () {
    govIsoConsumo((int) $this->bizA->id, 1200, 300);
    govIsoConsumo((int) $this->bizB->id, 50000, 50000);

    $kpisA = govIsoPainel((int) $this->bizA->id)['kpis'];
    $kpisB = govIsoPainel((int) $this->bizB->id)['kpis'];

    // positivo: o consumo da 98 aparece na 98
    expect($kpisA['tokens'])->toBe(1500)->and($kpisA['mensagens'])->toBe(1);
    // negativo: o da 99 não entra na 98, e vice-versa
    expect($kpisB['tokens'])->toBe(100000)->and($kpisB['mensagens'])->toBe(1);
});

it('Governance · empresa sem consumo no período não herda o consumo de outra (com controle positivo)', function () {
    govIsoConsumo((int) $this->bizB->id, 700, 300);

    // positivo: a 99 vê o próprio consumo
    expect(govIsoPainel((int) $this->bizB->id)['kpis']['tokens'])->toBe(1000);
    // negativo: a 98, sem nada no período, fica zerada
    expect(govIsoPainel((int) $this->bizA->id)['kpis']['tokens'])->toBe(0);
});

it('Governance · nenhuma rota com id na URL lê dado de empresa (a única é o toggle de policy, tabela da plataforma)', function () {
    $comParametro = collect(\Route::getRoutes()->getRoutes())
        ->filter(fn ($r) => str_starts_with((string) $r->getName(), 'governance.'))
        ->filter(fn ($r) => $r->parameterNames() !== [])
        ->map(fn ($r) => $r->getName())
        ->values()
        ->all();

    // positivo: o toggle existe e é a rota com {id}
    expect($comParametro)->toBe(['governance.policies.toggle']);
    // a tabela que ele escreve não tem business_id (dado da plataforma, ADR 0363)
    if (Schema::hasTable('mcp_governance_rules')) {
        expect(Schema::hasColumn('mcp_governance_rules', 'business_id'))->toBeFalse();
    }
});

/** Dono da empresa: só o papel `Admin#{id}`, sem nenhuma governance.* concedida de verdade. */
function govIsoDono(int $businessId): User
{
    $papel = Role::firstOrCreate(['name' => 'Admin#'.$businessId, 'guard_name' => 'web', 'business_id' => $businessId]);
    foreach (GOV_ISO_PERMISSOES as $permissao) {
        Permission::findOrCreate($permissao, 'web');
        $papel->revokePermissionTo($permissao);
    }
    $dono = User::factory()->create(['business_id' => $businessId]);
    $dono->assignRole($papel);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return User::findOrFail($dono->id);
}

function govIsoSessao(User $user, int $businessId)
{
    return test()->actingAs($user)
        ->withSession(['user.business_id' => $businessId, 'user' => ['business_id' => $businessId, 'id' => $user->id]]);
}

it('Governance · o dono de uma empresa recebe 403 nas telas de plataforma (com controle positivo)', function (string $url, string $permissao) {
    $biz = (int) $this->bizA->id;
    $dono = govIsoDono($biz);

    // Controle: o papel de dono está vivo no Gate; o 403 não vem de papel não reconhecido.
    expect($dono->can('gov-iso-controle-sem-permission'))->toBeTrue();

    govIsoSessao($dono, $biz)->get($url)->assertStatus(403);

    // Positivo: a mesma requisição abre para quem recebeu a permission da plataforma.
    govIsoSessao($this->usuarioComPermissoes([$permissao], $this->bizA), $biz)->get($url)->assertStatus(200);
})->with([
    'auditoria' => ['/governance/audit', 'governance.audit.view'],
    'painel' => ['/governance/dashboard', 'governance.dashboard.view'],
    'políticas' => ['/governance/policies', 'governance.dashboard.view'],
]);

it('Governance · o dono de uma empresa não alterna política global', function () {
    $biz = (int) $this->bizA->id;
    $regra = DB::table('mcp_governance_rules')->insertGetId([
        'rule_key' => 'teste-iso-'.uniqid(),
        'name' => 'Regra de teste isolamento',
        'description' => 'fixture do GovernanceTenantIsolationTest',
        'category' => 'review',
        'condition' => '{}',
        'action' => '{}',
        'enabled' => 1,
        'created_by' => 'teste',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    govIsoSessao(govIsoDono($biz), $biz)
        ->post("/governance/policies/{$regra}/toggle", ['enabled' => false])
        ->assertStatus(403);
    expect((int) DB::table('mcp_governance_rules')->where('id', $regra)->value('enabled'))->toBe(1);

    // Positivo: com a permission de verdade, o mesmo POST muda a regra.
    govIsoSessao($this->usuarioComPermissoes(['governance.policies.edit'], $this->bizA), $biz)
        ->post("/governance/policies/{$regra}/toggle", ['enabled' => false])
        ->assertStatus(302);
    expect((int) DB::table('mcp_governance_rules')->where('id', $regra)->value('enabled'))->toBe(0);
});

<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Entities\Mcp\McpToken;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * @covers-us US-COPI-155
 *
 * Conectar meu Claude (`/ia/conectar-claude`): casos em `ConectarClaude.casos.md`.
 * Tenant 98 × 99 (ADR 0358). Só dá veredito na lane MySQL; em sqlite pula.
 */
const CLAUDE_URL = '/ia/conectar-claude';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('mcp_tokens')) {
        $this->markTestSkipped('Exige MySQL com mcp_tokens.');
    }

    $this->empresa = $this->seededTenant();                 // 98
    $this->outra = $this->seededSupportClientTenant();      // 99
    claudePacote($this->empresa, true);

    $this->dono = claudeDono($this->empresa);
    claudeSessao($this->dono, $this->empresa);
});

function claudeDono(Business $empresa): User
{
    $user = User::factory()->create(['business_id' => $empresa->id]);
    $papel = Role::firstOrCreate(['name' => 'Admin#'.$empresa->id, 'business_id' => $empresa->id, 'guard_name' => 'web']);
    Permission::findOrCreate('jana.access', 'web');
    $user->assignRole($papel);
    $user->givePermissionTo('jana.access');
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    return User::findOrFail($user->id);
}

function claudeSessao(User $user, Business $empresa): void
{
    test()->actingAs($user);
    session([
        'user.business_id' => $empresa->id,
        'user.id'          => $user->id,
        'business'         => ['id' => $empresa->id, 'name' => $empresa->name],
    ]);
}

function claudePacote(Business $empresa, bool $comJana): void
{
    // O pacote só vale para módulo instalado, e o CI não roda os instaladores. Sem o Superadmin,
    // `hasThePermissionInSubscription` libera tudo e o caso "sem pacote" não provaria nada.
    foreach (['jana_version' => config('copiloto.module_version', '0.1'), 'superadmin_version' => config('superadmin.module_version', '4.0')] as $chave => $versao) {
        if (! \App\System::getProperty($chave)) {
            \App\System::addProperty($chave, (string) $versao);
        }
    }
    Subscription::query()->where('business_id', $empresa->id)->delete();
    $pacote = Package::query()->first() ?: Package::query()->forceCreate([
        'name' => 'Pacote de teste', 'description' => 'fixture', 'location_count' => 0, 'user_count' => 0,
        'product_count' => 0, 'invoice_count' => 0, 'interval' => 'months', 'interval_count' => 1,
        'trial_days' => 0, 'price' => 0, 'custom_permissions' => [], 'created_by' => $empresa->owner_id, 'is_active' => 1,
    ]);
    Subscription::query()->forceCreate([
        'business_id' => $empresa->id, 'package_id' => $pacote->id,
        'start_date' => now()->subDay()->toDateString(), 'end_date' => now()->addMonth()->toDateString(),
        'package_price' => 0, 'package_details' => $comJana ? ['jana_module' => 1] : [],
        'created_id' => $empresa->owner_id, 'status' => 'approved',
    ]);
}

function claudeAtivas(User $user): int
{
    return McpToken::query()->where('user_id', $user->id)->whereNull('revoked_at')->count();
}

/** As conexões que a tela recebe (prop adiada, pedida como o navegador pede). */
function claudeLista(): \Illuminate\Testing\TestResponse
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    return test()->get(CLAUDE_URL, [
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Jana/ConectarClaude', 'X-Inertia-Partial-Data' => 'conexoes',
    ])->assertOk();
}

it('UC-CLAUDE-01 · o dono baixa o arquivo e a conexão é dele', function () {
    $resposta = $this->postJson(CLAUDE_URL, ['nome' => '  Balcão da loja '])
        ->assertOk()
        ->assertHeader('Content-Disposition', 'attachment; filename="oimpresso-balcao-da-loja.dxt"');

    expect(substr((string) $resposta->getContent(), 0, 2))->toBe('PK')
        ->and((string) $resposta->headers->get('Cache-Control'))->toContain('no-store');

    $token = McpToken::query()->where('user_id', $this->dono->id)->sole();
    expect($token->name)->toBe('Balcão da loja')
        ->and($token->expires_at)->not->toBeNull();
});

it('UC-CLAUDE-01 · sem nome recusa e não cria chave; id de usuário no pedido é ignorado', function () {
    $this->postJson(CLAUDE_URL, ['nome' => '   '])->assertStatus(422)->assertJsonValidationErrors('nome');
    expect(claudeAtivas($this->dono))->toBe(0);

    $alheio = claudeDono($this->outra);
    $this->postJson(CLAUDE_URL, ['nome' => 'Meu', 'user_id' => $alheio->id, 'business_id' => $this->outra->id])->assertOk();
    expect(claudeAtivas($alheio))->toBe(0)->and(claudeAtivas($this->dono))->toBe(1);
});

it('UC-CLAUDE-02 · a lista traz só as ligadas do próprio usuário, sem chave nem hash', function () {
    $colega = claudeDono($this->empresa);
    $alheio = claudeDono($this->outra);
    [$minha, $chave] = McpToken::gerar($this->dono->id, 'Minha');
    McpToken::gerar($colega->id, 'Do colega');
    McpToken::gerar($alheio->id, 'De outra empresa');
    [$desligada] = McpToken::gerar($this->dono->id, 'Desligada');
    $desligada->revogar($this->dono->id);
    [$vencida] = McpToken::gerar($this->dono->id, 'Vencida');
    $vencida->forceFill(['expires_at' => now()->subDay()])->save();

    $resposta = claudeLista();
    $conexoes = $resposta->json('props.conexoes');

    expect(array_column($conexoes, 'nome'))->toBe(['Minha'])
        ->and(array_keys($conexoes[0]))->toBe(['id', 'nome', 'usado_em', 'vale_ate'])
        ->and((string) $resposta->getContent())->not->toContain($chave)
        ->and((string) $resposta->getContent())->not->toContain((string) $minha->sha256_token);
});

it('UC-CLAUDE-03 · desliga só a própria conexão; a de outra pessoa ou empresa é 404 e segue ligada', function () {
    $colega = claudeDono($this->empresa);
    $alheio = claudeDono($this->outra);
    [$perdida] = McpToken::gerar($this->dono->id, 'Notebook perdido');
    McpToken::gerar($this->dono->id, 'Escritório');
    [$doColega] = McpToken::gerar($colega->id, 'Do colega');
    [$deFora] = McpToken::gerar($alheio->id, 'De fora');

    $this->deleteJson(CLAUDE_URL.'/'.$doColega->id)->assertNotFound();
    $this->deleteJson(CLAUDE_URL.'/'.$deFora->id)->assertNotFound();
    $this->deleteJson(CLAUDE_URL.'/'.$perdida->id)->assertOk();

    expect(claudeAtivas($this->dono))->toBe(1)
        ->and(claudeAtivas($colega))->toBe(1)
        ->and(claudeAtivas($alheio))->toBe(1)
        ->and((int) $perdida->fresh()->revoked_by)->toBe((int) $this->dono->id);
});

it('UC-CLAUDE-04 · funcionário com acesso à Jana recebe 403 e nada é gravado', function () {
    $funcionario = $this->usuarioComPermissoes(['jana.access'], $this->empresa);
    [$token] = McpToken::gerar($funcionario->id, 'Antigo');
    claudeSessao($funcionario, $this->empresa);

    $this->get(CLAUDE_URL)->assertForbidden();
    $this->postJson(CLAUDE_URL, ['nome' => 'X'])->assertForbidden();
    $this->deleteJson(CLAUDE_URL.'/'.$token->id)->assertForbidden();
    expect(claudeAtivas($funcionario))->toBe(1);
});

it('UC-CLAUDE-04 · dono sem a Jana no pacote, ou com a sessão em outra empresa, recebe 403', function () {
    claudeSessao($this->dono, $this->outra);
    $this->postJson(CLAUDE_URL, ['nome' => 'X'])->assertForbidden();

    claudeSessao($this->dono, $this->empresa);
    claudePacote($this->empresa, false);
    $this->postJson(CLAUDE_URL, ['nome' => 'X'])->assertForbidden();

    // Controle: com o pacote de volta, o mesmo pedido passa.
    claudePacote($this->empresa, true);
    $this->postJson(CLAUDE_URL, ['nome' => 'X'])->assertOk();
    expect(claudeAtivas($this->dono))->toBe(1);
});

it('UC-CLAUDE-05 · a sexta conexão é recusada até desligar uma', function () {
    foreach (range(1, 5) as $n) {
        [$ultima] = McpToken::gerar($this->dono->id, "PC {$n}");
    }
    $this->postJson(CLAUDE_URL, ['nome' => 'Sexto'])->assertStatus(422)
        ->assertJsonPath('message', 'Desligue uma conexão antes de criar outra.');
    expect(claudeAtivas($this->dono))->toBe(5);

    $ultima->revogar($this->dono->id);
    $this->postJson(CLAUDE_URL, ['nome' => 'Sexto'])->assertOk();
});

it('UC-CONIA-05 · cortado pela plataforma, o dono só conecta de novo enquanto tiver a Jana no pacote', function () {
    $super = User::factory()->create(['business_id' => $this->outra->id]);
    config(['constants.administrator_usernames' => $super->username, 'constants.operator_business_id' => $this->outra->id]);
    $cortarTudo = function () use ($super) {
        claudeSessao($super, $this->outra);
        $this->deleteJson('/superadmin/conexoes-ia/empresa/'.$this->empresa->id)->assertOk();
        claudeSessao($this->dono, $this->empresa);
    };
    McpToken::gerar($this->dono->id, 'Notebook');

    $cortarTudo();
    expect(claudeAtivas($this->dono))->toBe(0);
    $this->postJson(CLAUDE_URL, ['nome' => 'De novo'])->assertOk();
    expect(claudeAtivas($this->dono))->toBe(1);

    // Tirar a Jana do pacote não desliga a que já existe; é o corte que desliga, e aí não volta.
    claudePacote($this->empresa, false);
    expect(claudeAtivas($this->dono))->toBe(1);
    $cortarTudo();
    $this->postJson(CLAUDE_URL, ['nome' => 'Outra vez'])->assertForbidden();
    expect(claudeAtivas($this->dono))->toBe(0);
});

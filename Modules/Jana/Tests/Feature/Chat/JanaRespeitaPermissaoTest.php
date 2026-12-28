<?php

declare(strict_types=1);

// @covers-us US-COPI-141

use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Ai\Agents\ChatCopilotoAgent;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Support\ContextoNegocio;
use Modules\Jana\Support\DoQuePode;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Empresa de teste 98 (ADR 0358). */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('users') || ! Schema::hasTable('permissions')) {
        $this->markTestSkipped('Requer o schema MySQL do UltimatePOS.');
    }
    config(['constants.administrator_usernames' => 'ninguem_jana_test']);
    $this->seededTenant();
    app(RegrasDaEmpresa::class)->salvar(98, ['conferir_jana' => true]);
});

function janaPessoa(int $empresa = 98): User
{
    return User::factory()->create(['business_id' => $empresa, 'status' => 'active', 'allow_login' => 1, 'user_type' => 'user']);
}

function janaContexto(): ContextoNegocio
{
    return new ContextoNegocio(businessId: 98, businessName: 'Empresa Teste', faturamento90d: [['mes' => '2026-12', 'valor' => 7321.0, 'bruto' => 7321.0, 'liquido' => 7321.0, 'caixa' => 7321.0]],
        clientesAtivos: 12, modulosAtivos: ['Vendas'], metasAtivas: [['nome' => 'Meta', 'valor_alvo' => 9876.0, 'realizado' => 1.0]]);
}

function janaTexto(User $u): string
{
    $c = new Conversa(['business_id' => 98, 'user_id' => $u->id, 'titulo' => 'x', 'status' => 'ativa']);

    return (string) (new ChatCopilotoAgent($c, '', DoQuePode::contexto(janaContexto(), (int) $u->id)))->instructions();
}

/** @return list<string> */
function janaConsultas(int $userId): array
{
    config(['copiloto.chat_tools.enabled' => true, 'copiloto.chat_motor.enabled' => false]);
    $c = new Conversa(['business_id' => 98, 'user_id' => $userId ?: null, 'titulo' => 'x', 'status' => 'ativa']);

    return array_values(array_filter(array_map(fn ($t) => class_basename($t), iterator_to_array((fn () => yield from (new ChatCopilotoAgent($c))->tools())())),
        fn ($n) => in_array($n, ['VendasPeriodoTool', 'InadimplenciaTool', 'TicketsTopTool', 'NfeStatusTool', 'OportunidadesTool'], true)));
}

it('UC-JCHAT-19 sem a permissão, nenhum número da empresa vai para a conversa', function () {
    $sem = janaPessoa();
    app(RegrasDaEmpresa::class)->salvar(98, ['conferir_jana' => false]);
    expect(janaTexto($sem))->toContain('7.321')->and(janaConsultas($sem->id))->toHaveCount(5); // desligada, como sempre
    DB::table('jana_conversas')->insert(['business_id' => 98, 'user_id' => $sem->id, 'titulo' => 'x', 'status' => 'ativa', 'iniciada_em' => now(), 'created_at' => now(), 'updated_at' => now()]);
    expect(collect(app(\App\Services\Acesso\QuemMudaria::class)->daEmpresa(98)['conferir_jana']))->toHaveCount(1);

    app(RegrasDaEmpresa::class)->salvar(98, ['conferir_jana' => true]);
    expect(janaTexto($sem))->not->toContain('7.321')->not->toContain('9.876')->toContain('não tem permissão para ver faturamento')
        ->and(janaConsultas($sem->id))->toBe([]);

    $sem->givePermissionTo(Permission::findOrCreate('dashboard.data', 'web'));
    expect(janaTexto($sem->fresh()))->toContain('7.321')->toContain('9.876');
});

it('UC-JCHAT-19 cada consulta segue a sua permissão; o administrador tem todas e outra empresa nenhuma', function () {
    $u = janaPessoa();
    $u->givePermissionTo(Permission::findOrCreate('sell.view', 'web'));
    expect(janaConsultas($u->id))->toBe(['VendasPeriodoTool', 'OportunidadesTool']);

    $dona = janaPessoa();
    $dona->assignRole(Role::firstOrCreate(['name' => 'Admin#98', 'guard_name' => 'web'], ['business_id' => 98]));
    $this->actingAs($dona);
    session(['user.business_id' => 98, 'business.id' => 98]);
    expect(janaConsultas($dona->id))->toHaveCount(5)->and(janaTexto($dona))->toContain('7.321');

    $fora = janaPessoa(99);
    $fora->givePermissionTo(Permission::findOrCreate('dashboard.data', 'web'));
    expect(janaTexto($fora))->not->toContain('7.321')->and(janaConsultas($fora->id))->toBe([]);
});

it('UC-JCHAT-19 sem pessoa na conversa, o resumo do sistema não muda', function () {
    expect(DoQuePode::contexto(janaContexto(), null)->faturamento90d)->not->toBe([])
        ->and(janaConsultas(0))->toHaveCount(5);
});

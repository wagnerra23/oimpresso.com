<?php

declare(strict_types=1);

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\TestResponse;
use Modules\AssetManagement\Entities\Asset;
use Modules\AssetManagement\Entities\AssetTransaction;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * UC-ALOC-10 · cada ação sobre a alocação pede a permissão dela ([W] 2026-12-31).
 *
 * Antes, só excluir alocação pedia `asset.delete`; ver, alocar, editar, devolver e excluir devolução
 * bastavam a assinatura do módulo. Cada ação é medida nas duas pontas: com TODAS as permissões de
 * patrimônio MENOS a dela dá 403 e o banco fica como estava; só com ela (e a de ver, nas telas) passa.
 *
 * Empresa fictícia 98, adversária 99 (ADR 0358). Transação revertida por caso.
 *
 * @see resources/js/Pages/Patrimonio/Alocacoes.casos.md
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('asset_transactions')) {
        $this->markTestSkipped('Models AssetManagement exigem o schema MySQL UltimatePOS.');
    }
    $moduleUtil = Mockery::mock(ModuleUtil::class)->makePartial();
    $moduleUtil->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(ModuleUtil::class, $moduleUtil);

    $this->empresa = $this->seededTenant();
    $this->dono = $this->usuarioComPermissoes([], $this->empresa);
    $this->cenario = aloPermCenario((int) $this->empresa->id, (int) $this->dono->id);
});

/** Um bem com uma alocação de 4 e uma devolução de 1. */
function aloPermCenario(int $empresa, int $pessoa): array
{
    $bem = Asset::create(['business_id' => $empresa, 'name' => 'ALO-PERM bem', 'asset_code' => 'ALO-PERM-'.uniqid(), 'quantity' => 10,
        'unit_price' => 100, 'is_allocatable' => 1, 'purchase_type' => 'owned', 'created_by' => $pessoa]);
    $linha = fn (string $tipo, int $qtd, ?int $pai = null) => (int) AssetTransaction::create(['business_id' => $empresa, 'asset_id' => $bem->id,
        'transaction_type' => $tipo, 'ref_no' => 'ALO-PERM-'.uniqid(), 'receiver' => $pessoa, 'quantity' => $qtd,
        'transaction_datetime' => now()->subDay(), 'parent_id' => $pai, 'created_by' => $pessoa])->id;
    $alocacao = $linha('allocate', 4);

    return ['bem' => (int) $bem->id, 'pessoa' => $pessoa, 'alocacao' => $alocacao, 'devolucao' => $linha('revoke', 1, $alocacao)];
}

/** As oito ações, como o navegador manda. */
function aloPermAgir(User $user, string $acao, array $c): TestResponse
{
    test()->flushHeaders();
    $req = test()->actingAs($user)->withSession([
        'user.business_id' => $user->business_id, 'user.id' => $user->id, 'user' => ['business_id' => $user->business_id, 'id' => $user->id],
        'business.date_format' => 'd/m/Y', 'business.time_format' => 24,
    ])->from('/asset/allocation')->withHeaders(['X-Requested-With' => 'XMLHttpRequest', 'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) app(App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);
    $corpo = ['asset_id' => $c['bem'], 'receiver' => $c['pessoa'], 'quantity' => '2', 'transaction_datetime' => '30/09/2026 14:05', 'reason' => 'x'];

    return match ($acao) {
        'ver' => $req->get('/asset/allocation'),
        'abrir alocar' => $req->get('/asset/allocation/create'),
        'alocar' => $req->post('/asset/allocation', $corpo),
        'abrir editar' => $req->get("/asset/allocation/{$c['alocacao']}/edit"),
        'editar' => $req->put("/asset/allocation/{$c['alocacao']}", $corpo),
        'excluir' => $req->delete("/asset/allocation/{$c['alocacao']}"),
        'abrir devolver' => $req->get("/asset/revocation/create?id={$c['alocacao']}"),
        'devolver' => $req->post('/asset/revocation', ['parent_id' => $c['alocacao'], 'quantity' => '1', 'transaction_datetime' => '30/09/2026 14:05']),
        'excluir devolucao' => $req->delete("/asset/revocation/{$c['devolucao']}"),
    };
}

/** Retrato das linhas do bem: id => quantidade. */
function aloPermRetrato(array $c): array
{
    return DB::table('asset_transactions')->where('asset_id', $c['bem'])->orderBy('id')->pluck('quantity', 'id')->map(fn ($q) => (float) $q)->all();
}

dataset('acoes_da_alocacao', [
    'ver'               => ['ver', 'asset.view', 200, false],
    'abrir alocar'      => ['abrir alocar', 'asset.create', 200, false],
    'alocar'            => ['alocar', 'asset.create', 302, true],
    'abrir editar'      => ['abrir editar', 'asset.update', 200, false],
    'editar'            => ['editar', 'asset.update', 302, true],
    'excluir'           => ['excluir', 'asset.delete', 200, true],
    'abrir devolver'    => ['abrir devolver', 'asset.update', 200, false],
    'devolver'          => ['devolver', 'asset.update', 302, true],
    'excluir devolucao' => ['excluir devolucao', 'asset.delete', 302, true],
]);

it('UC-ALOC-10 · sem a permissão da ação dá 403 e nada muda; com ela passa', function (string $acao, string $permissao, int $esperado, bool $grava) {
    $todas = ['asset.view', 'asset.create', 'asset.update', 'asset.delete'];
    $antes = aloPermRetrato($this->cenario);
    expect($antes)->toHaveCount(2);

    $sem = $this->usuarioComPermissoes(array_values(array_diff($todas, [$permissao])), $this->empresa);
    aloPermAgir($sem, $acao, $this->cenario)->assertForbidden();
    expect(aloPermRetrato($this->cenario))->toBe($antes);

    $com = $this->usuarioComPermissoes(array_values(array_unique(['asset.view', $permissao])), $this->empresa);
    $status = aloPermAgir($com, $acao, $this->cenario)->getStatusCode();
    // O middleware do Inertia troca 302 por 303 em PUT e DELETE.
    expect($status === 303 ? 302 : $status)->toBe($esperado)
        ->and(aloPermRetrato($this->cenario) !== $antes)->toBe($grava);
})->with('acoes_da_alocacao');

it('UC-ALOC-10 · abrir o formulário traz a lista: sem ver, dá 403 mesmo com a permissão de gravar', function () {
    $u = $this->usuarioComPermissoes(['asset.create', 'asset.update'], $this->empresa);

    foreach (['abrir alocar', 'abrir editar', 'abrir devolver'] as $acao) {
        aloPermAgir($u, $acao, $this->cenario)->assertForbidden();
    }
});

it('UC-ALOC-10 · a tela só oferece o botão do que o usuário pode', function () {
    $botoes = fn (array $p) => aloPermAgir($this->usuarioComPermissoes($p, $this->empresa), 'ver', $this->cenario)->assertOk()->json('props.permissoes');

    expect($botoes(['asset.view']))->toBe(['alocar' => false, 'editar' => false, 'excluir' => false, 'devolver' => false])
        ->and($botoes(['asset.view', 'asset.update']))->toBe(['alocar' => false, 'editar' => true, 'excluir' => false, 'devolver' => true])
        ->and($botoes(['asset.view', 'asset.create', 'asset.delete']))->toBe(['alocar' => true, 'editar' => false, 'excluir' => true, 'devolver' => false]);
});

it('UC-ALOC-10 · administrador da empresa faz tudo, sem permissão avulsa', function () {
    $admin = $this->usuarioComPermissoes([], $this->empresa);
    $admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(
        ['name' => 'Admin#'.$this->empresa->id, 'guard_name' => 'web'], ['business_id' => $this->empresa->id]));

    foreach (['ver', 'abrir alocar', 'alocar', 'abrir editar', 'editar', 'abrir devolver', 'devolver', 'excluir devolucao', 'excluir'] as $acao) {
        expect(aloPermAgir($admin, $acao, $this->cenario)->getStatusCode())->toBeIn([200, 302, 303], $acao);
    }
    expect(DB::table('asset_transactions')->where('id', $this->cenario['alocacao'])->exists())->toBeFalse();
});

it('UC-ALOC-10 · com todas as permissões, alocação e devolução de outra empresa são recusadas', function () {
    $adversaria = $this->seededSupportClientTenant();
    $alheio = aloPermCenario((int) $adversaria->id, (int) $this->usuarioComPermissoes([], $adversaria)->id);
    $u = $this->usuarioComPermissoes(['asset.view', 'asset.create', 'asset.update', 'asset.delete'], $this->empresa);
    $antes = aloPermRetrato($alheio);

    foreach (['abrir editar', 'editar', 'abrir devolver', 'devolver', 'excluir devolucao'] as $acao) {
        expect(aloPermAgir($u, $acao, $alheio)->getStatusCode())->toBe(404, $acao);
    }
    aloPermAgir($u, 'excluir', $alheio);
    expect($antes)->toHaveCount(2)->and(aloPermRetrato($alheio))->toBe($antes);
});

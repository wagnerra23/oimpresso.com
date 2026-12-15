<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Services\ParametrosDaEmpresa;
use Modules\Ponto\Tests\Feature\PontoTestCase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

uses(PontoTestCase::class);

/**
 * Contrato da configuração do Ponto por empresa (D-CFG-POR-BUSINESS · US-PONTO-022).
 *
 *   Configuracoes/Index.casos.md → UC-CFGIDX-04..07
 *
 * Empresa de teste 98 e o adversário fictício 99 (PontoTestCase::garantirBizAlheio cria a 99). Nunca 1 nem 4.
 *
 * Asserts sobre o ESTADO GRAVADO em `ponto_configuracoes` e sobre o valor que a apuração lê
 * (`ParametrosDaEmpresa::valor`), não sobre o status HTTP.
 *
 * @covers-us US-PONTO-022
 *
 * @see \Modules\Ponto\Http\Controllers\ConfiguracaoController::update
 * @see \Modules\Ponto\Services\ParametrosDaEmpresa
 */

const CFGE_BIZ_TESTE = 98;

const CFGE_BIZ_ALHEIO = 99;

function cfgePrecisaDe(): void
{
    if (! Schema::hasTable('ponto_configuracoes')) {
        test()->markTestSkipped('Tabela ponto_configuracoes ausente — schema do Ponto não migrado nesta lane.');
    }
}

/** Instância nova do serviço (ele guarda cache por empresa dentro da requisição). */
function cfgeParametros(): ParametrosDaEmpresa
{
    app()->forgetScopedInstances();

    return app(ParametrosDaEmpresa::class);
}

function cfgeLimpa(): void
{
    DB::table('ponto_configuracoes')->whereIn('business_id', [CFGE_BIZ_TESTE, CFGE_BIZ_ALHEIO])->delete();
}

beforeEach(function () {
    cfgePrecisaDe();

    $this->business = Business::query()->whereKey(CFGE_BIZ_TESTE)->first();
    if (! $this->business) {
        $this->markTestSkipped('Empresa de teste 98 ausente (seed do pest-mysql-setup).');
    }
    // Usuário de teste PRÓPRIO, com permissões diretas: dar o papel Admin#98 ao 1º usuário da
    // empresa vazava para os testes irmãos que usam esse usuário (o Fechamento passava a vê-lo
    // com `ponto.fechar`). Apagado no afterEach.
    $u = User::factory()->create([
        'business_id' => $this->business->id,
        'user_type'   => 'user',
        'username'    => 'cfge-adm-' . uniqid(),
        'allow_login' => 1,
    ]);
    foreach (['ponto.access', 'ponto.configuracoes.manage'] as $perm) {
        Permission::findOrCreate($perm, 'web');
        $u->givePermissionTo($perm);
    }
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->admin = $u->fresh();
    session([
        'user.business_id' => $this->business->id,
        'user.id'          => $this->admin->id,
        'business.id'      => $this->business->id,
        'business.name'    => $this->business->name,
        'is_admin'         => true,
    ]);
    $this->actingAs($this->admin);
    $this->garantirBizAlheio();
    cfgeLimpa();
});

afterEach(function () {
    if (isset($this->admin)) {
        try {
            $this->admin->syncPermissions([]);
            $this->admin->delete();
        } catch (\Throwable $e) {
            // best-effort
        }
    }
    try {
        cfgeLimpa();
    } catch (\Throwable $e) {
        // schema ausente — cleanup best-effort, igual aos irmãos do módulo.
    }
});

it('UC-CFGIDX-04 · empresa que não ajustou nada segue exatamente o padrão do sistema', function () {
    $p = cfgeParametros();

    // Dois caminhos independentes: o valor que a apuração lê e o bloco que a tela recebe, os dois
    // contra o config de arquivo, chave por chave.
    foreach (array_keys(ParametrosDaEmpresa::EDITAVEIS) as $chave) {
        expect($p->valor(CFGE_BIZ_TESTE, $chave))->toEqual(config('pontowr2.' . $chave));
    }
    expect($p->ajustadas(CFGE_BIZ_TESTE))->toBe([]);

    $resp = $this->inertiaGet('/ponto/configuracoes');
    $resp->assertStatus(200);
    expect((int) $resp->json('props.config.clt.interjornada_minima_horas'))
        ->toBe((int) config('pontowr2.clt.interjornada_minima_horas'));
    expect($resp->json('props.editavel.ajustadas'))->toBe([]);
});

it('UC-CFGIDX-05 · o ajuste vale só para a empresa que gravou e volta ao padrão quando igualado', function () {
    $padraoTol = (int) config('pontowr2.clt.tolerancia_minutos_por_marcacao');
    $novoTol = $padraoTol === 3 ? 4 : 3;

    $this->put('/ponto/configuracoes', ['valores' => [
        'clt__tolerancia_minutos_por_marcacao' => $novoTol,
        'banco_horas__prazo_compensacao_meses' => 3,
    ]])->assertSessionHasNoErrors();

    $p = cfgeParametros();
    expect($p->valor(CFGE_BIZ_TESTE, 'clt.tolerancia_minutos_por_marcacao'))->toBe($novoTol);
    expect($p->valor(CFGE_BIZ_TESTE, 'banco_horas.prazo_compensacao_meses'))->toBe(3);
    // A empresa 99 não gravou nada: segue o padrão.
    expect($p->valor(CFGE_BIZ_ALHEIO, 'clt.tolerancia_minutos_por_marcacao'))->toEqual($padraoTol);
    expect(DB::table('ponto_configuracoes')->where('business_id', CFGE_BIZ_ALHEIO)->count())->toBe(0);

    $resp = $this->inertiaGet('/ponto/configuracoes');
    expect((int) $resp->json('props.config.clt.tolerancia_minutos_por_marcacao'))->toBe($novoTol);
    expect($resp->json('props.editavel.ajustadas'))->toContain('clt.tolerancia_minutos_por_marcacao');

    // Gravar o valor do padrão apaga o ajuste.
    $this->put('/ponto/configuracoes', ['valores' => [
        'clt__tolerancia_minutos_por_marcacao' => $padraoTol,
    ]])->assertSessionHasNoErrors();
    expect(DB::table('ponto_configuracoes')
        ->where('business_id', CFGE_BIZ_TESTE)->where('chave', 'clt.tolerancia_minutos_por_marcacao')->exists())->toBeFalse();
    expect(cfgeParametros()->valor(CFGE_BIZ_TESTE, 'clt.tolerancia_minutos_por_marcacao'))->toEqual($padraoTol);
});

it('UC-CFGIDX-06 · valor fora da faixa legal não grava nada', function (string $campo, mixed $valor) {
    $antes = DB::table('ponto_configuracoes')->where('business_id', CFGE_BIZ_TESTE)->count();

    $this->put('/ponto/configuracoes', ['valores' => [$campo => $valor]])->assertSessionHasErrors();

    expect(DB::table('ponto_configuracoes')->where('business_id', CFGE_BIZ_TESTE)->count())->toBe($antes);
})->with([
    'tolerância acima de 5 min (Art. 58 §1º)' => ['clt__tolerancia_minutos_por_marcacao', 6],
    'interjornada abaixo de 11 h (Art. 66)'   => ['clt__interjornada_minima_horas', 10],
    'intervalo abaixo de 30 min (Art. 71)'    => ['clt__intrajornada_minima_minutos', 20],
    'adicional noturno abaixo de 20% (Art. 73)' => ['clt__adicional_noturno_percentual', 10],
    'adicional de HE abaixo de 50%'           => ['clt__adicional_he_percentual', 40],
    'prazo do banco acima de 12 meses'        => ['banco_horas__prazo_compensacao_meses', 13],
    'texto no lugar de número'                => ['clt__limite_he_diaria_horas', 'duas'],
]);

it('UC-CFGIDX-07 · sem a permissão de gerenciar, salvar é negado e nada grava', function () {
    $leitor = User::factory()->create([
        'business_id' => $this->business->id,
        'user_type'   => 'user',
        'username'    => 'cfge-leitor-' . uniqid(),
        'allow_login' => 1,
    ]);
    $leitor->givePermissionTo('ponto.access');
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $leitor = $leitor->fresh();
    expect($leitor->can('ponto.configuracoes.manage'))->toBeFalse();

    $this->actingAs($leitor);
    // Controle positivo: o leitor abre a tela (passou do middleware do módulo) e não vê o botão.
    $tela = $this->inertiaGet('/ponto/configuracoes');
    $tela->assertStatus(200);
    expect($tela->json('props.editavel.pode_editar'))->toBeFalse();

    $this->put('/ponto/configuracoes', ['valores' => ['clt__interjornada_minima_horas' => 12]])->assertStatus(403);
    expect(DB::table('ponto_configuracoes')->where('business_id', CFGE_BIZ_TESTE)->count())->toBe(0);

    try {
        $leitor->delete();
    } catch (\Throwable $e) {
        // best-effort
    }
});

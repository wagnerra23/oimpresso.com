<?php

declare(strict_types=1);
// @covers-us US-LC-001
// @covers-us US-LC-004
// Cobre UC-LC-00..03 (resources/js/Pages/LinhaCuidado/Index.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Acesso;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Http\Controllers\DataController;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as A;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Lista e criaÃ§Ã£o de planos de cuidado (US-LC-001/004 Â· ADR 0461 D2/D3/D4). Isolamento nos dois
 * eixos: entre empresas (98 Ã— 99, ADR 0358) e dentro da empresa (sem a carteira, o profissional
 * vÃª sÃ³ os planos em que estÃ¡ na equipe). âš ï¸ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/LinhaCuidado e do Modules/Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === A::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->gestor = $this->usuarioComPermissoes([A::PERMISSAO, A::PERMISSAO_EDITAR, A::PERMISSAO_CARTEIRA], $this->seededTenant());
    $this->prof = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([A::PERMISSAO, A::PERMISSAO_EDITAR, A::PERMISSAO_CARTEIRA], $this->seededSupportClientTenant());

    $this->pac = F::paciente($this->b98, (int) $this->gestor->id);
    $this->pac2 = F::paciente($this->b98, (int) $this->gestor->id);
    $this->pac99 = F::paciente($this->b99, (int) $this->u99->id);

    $this->planoA = lcPlanoFixture($this->b98, (int) $this->pac->id);
    $this->planoB = lcPlanoFixture($this->b98, (int) $this->pac2->id);
    $this->plano99 = lcPlanoFixture($this->b99, (int) $this->pac99->id);
    // SUPERADMIN: fixture pÃµe o profissional sÃ³ na equipe do plano A.
    Membro::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'plano_id' => $this->planoA->id, 'tipo' => 'profissional', 'papel' => 'fisioterapeuta',
        'user_id' => $this->prof->id, 'conselho' => 'CREFITO', 'registro' => '1234-F', 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
    ]);
});

function lcComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function lcPlanoFixture(int $biz, int $pacienteId): Plano
{
    // SUPERADMIN: fixture grava na empresa do teste; o alcance Ã© provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $biz, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);

    // SUPERADMIN: idem.
    return Plano::withoutGlobalScopes()->create([
        'business_id' => $biz, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pacienteId,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
    ]);
}

/** @return list<int> ids da prop deferida `planos`. */
function lcIdsDaLista($t): array
{
    $ids = null;
    $t->get('/linha-cuidado')->assertOk()->assertInertia(function (AssertableInertia $p) use (&$ids) {
        $p->component('LinhaCuidado/Index')
            ->loadDeferredProps(function (AssertableInertia $r) use (&$ids) {
                $ids = array_map(fn ($l) => (int) $l['id'], $r->toArray()['props']['planos']);
            });
    });
    expect($ids)->toBeArray();

    return $ids;
}

it('UC-LC-00 Â· o menu Linha de cuidado aparece com pacote e permissÃ£o; sem permissÃ£o ou sem pacote, 403', function () {
    lcComo($this, $this->prof);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    $item = collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Linha de cuidado');
    $this->assertNotNull($item, 'o item Linha de cuidado deveria estar na sidebar');
    expect(parse_url((string) $item['href'], PHP_URL_PATH))->toBe('/linha-cuidado');
    $this->get('/linha-cuidado')->assertOk();

    // Controle negativo 1: mesma empresa, sem linhacuidado.access â†’ sem menu e 403.
    $sem = $this->usuarioComPermissoes([], $this->seededTenant());
    lcComo($this, $sem);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    expect(array_column((new \App\Services\LegacyMenuAdapter())->build(), 'label'))->not->toContain('Linha de cuidado');
    $this->get('/linha-cuidado')->assertForbidden();

    // Controle negativo 2: com a permissÃ£o, mas a empresa sem o pacote â†’ 403.
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')->andReturn(false);
    app()->instance(ModuleUtil::class, $fake);
    lcComo($this, $this->prof);
    $this->get('/linha-cuidado')->assertForbidden();
});

it('UC-LC-01 Â· a carteira vÃª os planos da empresa; o profissional sÃ³ os da equipe dele; a 99 nunca', function () {
    lcComo($this, $this->gestor);
    expect(lcIdsDaLista($this))->toContain((int) $this->planoA->id)->toContain((int) $this->planoB->id)
        ->not->toContain((int) $this->plano99->id);

    lcComo($this, $this->prof);
    expect(lcIdsDaLista($this))->toBe([(int) $this->planoA->id]);

    lcComo($this, $this->u99);
    expect(lcIdsDaLista($this))->toContain((int) $this->plano99->id)->not->toContain((int) $this->planoA->id);
});

it('UC-LC-02 Â· criar plano: paciente e cuidador entram na equipe; paciente de outra empresa e 2Âº plano aberto sÃ£o recusados', function () {
    $novo = F::paciente($this->b98, (int) $this->gestor->id);
    lcComo($this, $this->gestor);
    $this->post('/linha-cuidado', [
        'paciente_id' => $novo->id, 'titulo' => 'Plano de cuidado â€” Fibromialgia', 'inicio' => now()->toDateString(), 'cuidador_nome' => 'Cuidadora Fixture',
    ])->assertRedirect()->assertSessionHasNoErrors();

    $plano = Plano::query()->where('paciente_id', $novo->id)->firstOrFail();
    expect((int) $plano->business_id)->toBe($this->b98)
        ->and($plano->situacao)->toBe('ativo')
        ->and($plano->linha->codigo)->toBe('fibromialgia')
        ->and(Membro::query()->where('plano_id', $plano->id)->pluck('tipo')->sort()->values()->all())->toBe(['cuidador', 'paciente']);

    // 2Âº plano aberto do mesmo paciente na mesma linha â†’ recusado.
    $this->from('/linha-cuidado')->post('/linha-cuidado', ['paciente_id' => $novo->id, 'titulo' => 'Outro', 'inicio' => now()->toDateString()])
        ->assertSessionHasErrors('paciente_id');
    // Paciente da 99 â†’ recusado (o Model do dono nÃ£o o enxerga).
    $this->from('/linha-cuidado')->post('/linha-cuidado', ['paciente_id' => $this->pac99->id, 'titulo' => 'X', 'inicio' => now()->toDateString()])
        ->assertSessionHasErrors('paciente_id');
    expect(Plano::withoutGlobalScopes()->where('paciente_id', $this->pac99->id)->count())->toBe(1); // SUPERADMIN: conta sÃ³ a fixture da 99.

    // Sem linhacuidado.editar â†’ 403.
    lcComo($this, $this->prof);
    $this->post('/linha-cuidado', ['paciente_id' => $this->pac2->id, 'titulo' => 'X', 'inicio' => now()->toDateString()])->assertForbidden();
});

it('UC-LC-03 Â· criar e abrir o plano fica no log de acesso', function () {
    $novo = F::paciente($this->b98, (int) $this->gestor->id);
    lcComo($this, $this->gestor);
    $this->post('/linha-cuidado', ['paciente_id' => $novo->id, 'titulo' => 'Plano', 'inicio' => now()->toDateString()])->assertRedirect();
    $plano = Plano::query()->where('paciente_id', $novo->id)->firstOrFail();
    $this->get("/linha-cuidado/planos/{$plano->id}")->assertOk();

    $acoes = Acesso::query()->where('plano_id', $plano->id)->orderBy('id')->pluck('acao')->all();
    expect($acoes)->toBe(['plano_criado', 'plano_visto'])
        ->and(Acesso::query()->where('plano_id', $plano->id)->pluck('user_id')->unique()->values()->all())->toBe([(int) $this->gestor->id]);
});

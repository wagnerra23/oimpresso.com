<?php

declare(strict_types=1);
// @covers-us US-SS-001
// @covers-us US-SS-003
// Cobre UC-SS-00..03 (resources/js/Pages/ServicoSocial/Index.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Entities\Perfil;
use Modules\ServicoSocial\Http\Controllers\DataController;
use Modules\ServicoSocial\Services\ServicoSocialAcesso as SS;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tela inicial do Serviço social (US-SS-001/003): menu no grupo Saúde, laudos no alcance do
 * usuário, planos para iniciar o laudo e perfis CRESS. Isolamento 98 × 99 (ADR 0358) e dentro da
 * empresa. ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('ss_laudos') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do ServicoSocial, LinhaCuidado e Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === SS::PACOTE && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);

    $this->gestor = $this->usuarioComPermissoes([SS::PERMISSAO, SS::PERMISSAO_GERIR, LC::PERMISSAO_CARTEIRA], $this->seededTenant());
    $this->social = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->medico = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->fora = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([SS::PERMISSAO, SS::PERMISSAO_GERIR, LC::PERMISSAO_CARTEIRA], $this->seededSupportClientTenant());

    $this->plano = ssiPlano($this->b98, (int) F::paciente($this->b98, (int) $this->gestor->id)->id);
    $this->plano99 = ssiPlano($this->b99, (int) F::paciente($this->b99, (int) $this->u99->id)->id);
    foreach ([[$this->social, 'assistente_social', 'CRESS'], [$this->medico, 'medico', 'CRM']] as [$u, $papel, $conselho]) {
        // SUPERADMIN: fixture monta a equipe na empresa 98.
        Membro::withoutGlobalScopes()->create([
            'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'tipo' => 'profissional', 'papel' => $papel, 'user_id' => $u->id,
            'conselho' => $conselho, 'registro' => '1234', 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
        ]);
    }
    // SUPERADMIN: perfil CRESS do assistente social.
    Perfil::withoutGlobalScopes()->create(['business_id' => $this->b98, 'user_id' => $this->social->id, 'cress_numero' => '1234', 'cress_regiao' => '12ª Região', 'uf' => 'SC']);
});

function ssiPlano(int $biz, int $pacienteId): Plano
{
    // SUPERADMIN: fixture grava na empresa do teste; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $biz, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);

    // SUPERADMIN: idem.
    return Plano::withoutGlobalScopes()->create([
        'business_id' => $biz, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pacienteId,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
    ]);
}

function ssiComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function ssiLaudo(int $biz, Plano $plano): Laudo
{
    // SUPERADMIN: fixture grava o laudo na empresa do plano.
    return Laudo::withoutGlobalScopes()->create(['business_id' => $biz, 'fhir_id' => (string) Str::uuid(), 'plano_id' => $plano->id, 'paciente_id' => $plano->paciente_id]);
}

/** @return list<int> ids da prop deferida `laudos`. */
function ssiIdsDaLista($t): array
{
    $ids = null;
    $t->get('/servico-social')->assertOk()->assertInertia(function (AssertableInertia $p) use (&$ids) {
        $p->component('ServicoSocial/Index')->loadDeferredProps(function (AssertableInertia $r) use (&$ids) {
            $ids = array_map(fn ($l) => (int) $l['id'], $r->toArray()['props']['laudos']);
        });
    });
    expect($ids)->toBeArray();

    return $ids;
}

it('UC-SS-00 · o menu Serviço social aparece no grupo Saúde com pacote e permissão; sem permissão ou sem pacote, 403', function () {
    ssiComo($this, $this->social);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    $item = collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Serviço social');
    $this->assertNotNull($item, 'o item Serviço social deveria estar na sidebar');
    expect(parse_url((string) $item['href'], PHP_URL_PATH))->toBe('/servico-social')->and($item['group'] ?? null)->toBe('saude');
    $this->get('/servico-social')->assertOk();

    $sem = $this->usuarioComPermissoes([], $this->seededTenant());
    ssiComo($this, $sem);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    expect(array_column((new \App\Services\LegacyMenuAdapter())->build(), 'label'))->not->toContain('Serviço social');
    $this->get('/servico-social')->assertForbidden();

    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')->andReturn(false);
    app()->instance(ModuleUtil::class, $fake);
    ssiComo($this, $this->social);
    $this->get('/servico-social')->assertForbidden();
});

it('UC-SS-01 · a lista traz os laudos no alcance: a equipe e a carteira veem; fora da equipe e a 99 não', function () {
    $laudo = ssiLaudo($this->b98, $this->plano);
    $laudo99 = ssiLaudo($this->b99, $this->plano99);
    foreach ([$this->gestor, $this->social, $this->medico] as $u) {
        ssiComo($this, $u);
        expect(ssiIdsDaLista($this))->toContain((int) $laudo->id)->not->toContain((int) $laudo99->id);
    }
    ssiComo($this, $this->fora);
    expect(ssiIdsDaLista($this))->toBe([]);
    ssiComo($this, $this->u99);
    expect(ssiIdsDaLista($this))->toBe([(int) $laudo99->id]);
});

it('UC-SS-02 · iniciar o laudo: o assistente social vê o plano para iniciar; o médico não', function () {
    ssiComo($this, $this->social);
    $this->get('/servico-social')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('perfil.cress_numero', '1234')
        ->reloadOnly('planos', fn (AssertableInertia $r) => $r->where('planos.0.id', (int) $this->plano->id)->count('planos', 1)));
    ssiComo($this, $this->medico);
    $this->get('/servico-social')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('perfil', null)
        ->reloadOnly('planos', fn (AssertableInertia $r) => $r->count('planos', 0)));
});

it('UC-SS-03 · só o gestor vê e registra os perfis CRESS; o perfil é da empresa', function () {
    ssiComo($this, $this->gestor);
    $this->get('/servico-social')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('pode_gerir', true)->count('perfis', 1)->where('perfis.0.situacao', 'ativo'));
    $this->from('/servico-social')->post('/servico-social/perfis', ['user_id' => $this->u99->id, 'cress_numero' => '9', 'cress_regiao' => 'X', 'uf' => 'SC'])
        ->assertSessionHasErrors('user_id');
    $this->from('/servico-social')->post('/servico-social/perfis', ['user_id' => $this->medico->id, 'cress_numero' => '77', 'cress_regiao' => '12ª Região', 'uf' => 'SC'])
        ->assertSessionHasNoErrors();
    expect(Perfil::query()->where('user_id', $this->medico->id)->value('situacao'))->toBe('ativo');

    ssiComo($this, $this->social);
    $this->get('/servico-social')->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('pode_gerir', false)->count('perfis', 0));
    $this->post('/servico-social/perfis', ['user_id' => $this->medico->id, 'cress_numero' => '1', 'cress_regiao' => 'X', 'uf' => 'SC'])->assertForbidden();
});

<?php

declare(strict_types=1);
// @covers-us US-MED-001
// @covers-us US-MED-005
// Cobre UC-MED-00..02 (resources/js/Pages/Medicina/Index.casos.md).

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
use Modules\Medicina\Entities\Acesso;
use Modules\Medicina\Entities\Medico;
use Modules\Medicina\Http\Controllers\DataController;
use Modules\Medicina\Services\MedicinaAcesso as M;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Entrada do Medicina (US-MED-001/005 · ADR 0461): menu no grupo SAÚDE atrás dos dois pacotes,
 * pacientes no alcance do LinhaCuidado e cadastro do médico com CRM só pela gestão.
 * Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('med_medicos') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Medicina, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    medIdxPacotes($this, [M::PACOTE, 'linhacuidado_module']);

    $acesso = [M::PERMISSAO, 'linhacuidado.access'];
    $this->gestor = $this->usuarioComPermissoes(array_merge($acesso, [M::PERMISSAO_GERIR, 'linhacuidado.carteira']), $this->seededTenant());
    $this->medico = $this->usuarioComPermissoes($acesso, $this->seededTenant());
    $this->novo = $this->usuarioComPermissoes($acesso, $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes(array_merge($acesso, [M::PERMISSAO_GERIR, 'linhacuidado.carteira']), $this->seededSupportClientTenant());

    $this->planoA = medIdxPlano($this->b98, (int) F::paciente($this->b98, (int) $this->gestor->id)->id);
    $this->planoB = medIdxPlano($this->b98, (int) F::paciente($this->b98, (int) $this->gestor->id)->id);
    $this->plano99 = medIdxPlano($this->b99, (int) F::paciente($this->b99, (int) $this->u99->id)->id);
    // SUPERADMIN: fixture põe o médico só na equipe do plano A.
    Membro::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'plano_id' => $this->planoA->id, 'tipo' => 'profissional', 'papel' => 'medico',
        'user_id' => $this->medico->id, 'conselho' => 'CRM', 'registro' => '12345', 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
    ]);
});

function medIdxPacotes($t, array $pacotes): void
{
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $pacotes, true) && in_array((int) $biz, [$t->b98, $t->b99], true));
    app()->instance(ModuleUtil::class, $fake);
}

function medIdxComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function medIdxPlano(int $biz, int $pacienteId): Plano
{
    // SUPERADMIN: fixture grava na empresa do teste; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $biz, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);

    // SUPERADMIN: idem.
    return Plano::withoutGlobalScopes()->create([
        'business_id' => $biz, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pacienteId,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
    ]);
}

/** @return list<int> ids da prop deferida `planos`. */
function medIdxIds($t): array
{
    $ids = null;
    $t->get('/medicina')->assertOk()->assertInertia(function (AssertableInertia $p) use (&$ids) {
        $p->component('Medicina/Index')
            ->loadDeferredProps(function (AssertableInertia $r) use (&$ids) {
                $ids = array_map(fn ($l) => (int) $l['id'], $r->toArray()['props']['planos']);
            });
    });
    expect($ids)->toBeArray();

    return $ids;
}

it('UC-MED-00 · o menu Medicina fica no grupo SAÚDE com os dois pacotes e a permissão; sem eles, 403', function () {
    medIdxComo($this, $this->medico);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    $item = collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Medicina');
    $this->assertNotNull($item, 'o item Medicina deveria estar na sidebar');
    expect(parse_url((string) $item['href'], PHP_URL_PATH))->toBe('/medicina')
        ->and($item['group'] ?? null)->toBe('saude');
    $this->get('/medicina')->assertOk();

    // Controle negativo 1: mesma empresa, sem medicina.access → sem menu e 403.
    $sem = $this->usuarioComPermissoes(['linhacuidado.access'], $this->seededTenant());
    medIdxComo($this, $sem);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    expect(array_column((new \App\Services\LegacyMenuAdapter())->build(), 'label'))->not->toContain('Medicina');
    $this->get('/medicina')->assertForbidden();

    // Controle negativo 2: sem o pacote do Medicina → 403. 3: sem o da Linha de cuidado → 403.
    medIdxComo($this, $this->medico);
    medIdxPacotes($this, ['linhacuidado_module']);
    $this->get('/medicina')->assertForbidden();
    medIdxPacotes($this, [M::PACOTE]);
    $this->get('/medicina')->assertForbidden();
});

it('UC-MED-01 · a lista segue o alcance do LinhaCuidado: carteira vê a empresa, o médico só a equipe dele, a 99 nunca', function () {
    medIdxComo($this, $this->gestor);
    expect(medIdxIds($this))->toContain((int) $this->planoA->id)->toContain((int) $this->planoB->id)
        ->not->toContain((int) $this->plano99->id);

    medIdxComo($this, $this->medico);
    expect(medIdxIds($this))->toBe([(int) $this->planoA->id]);

    medIdxComo($this, $this->u99);
    expect(medIdxIds($this))->toBe([(int) $this->plano99->id]);
});

it('UC-MED-02 · só a gestão cadastra o médico com CRM; usuário da 99 e CRM repetido recusados; desativar não apaga', function () {
    medIdxComo($this, $this->gestor);
    $this->from('/medicina')->post('/medicina/medicos', ['user_id' => $this->medico->id, 'crm_numero' => '12345', 'crm_uf' => 'sc', 'especialidade' => 'reumatologia'])
        ->assertSessionHasNoErrors();
    $m = Medico::query()->where('user_id', $this->medico->id)->firstOrFail();
    expect($m->crm())->toBe('CRM 12345/SC')->and((int) $m->business_id)->toBe($this->b98)->and($m->ativo)->toBeTrue();

    $this->from('/medicina')->post('/medicina/medicos', ['user_id' => $this->novo->id, 'crm_numero' => '12345', 'crm_uf' => 'SC', 'especialidade' => 'psiquiatria'])
        ->assertSessionHasErrors('crm_numero');
    $this->from('/medicina')->post('/medicina/medicos', ['user_id' => $this->u99->id, 'crm_numero' => '999', 'crm_uf' => 'SC', 'especialidade' => 'psiquiatria'])
        ->assertSessionHasErrors('user_id');
    $this->from('/medicina')->post('/medicina/medicos', ['user_id' => $this->novo->id, 'crm_numero' => '12A', 'crm_uf' => 'XX', 'especialidade' => 'cardio'])
        ->assertSessionHasErrors(['crm_numero', 'crm_uf', 'especialidade']);

    $this->post("/medicina/medicos/{$m->id}/desativar")->assertRedirect();
    expect($m->fresh()->ativo)->toBeFalse()->and(Medico::query()->whereKey($m->id)->exists())->toBeTrue();
    expect(Acesso::query()->whereIn('acao', ['medico_cadastrado', 'medico_desativado'])->count())->toBe(2);

    // Sem medicina.gerir: o médico não se declara sozinho.
    medIdxComo($this, $this->novo);
    $this->post('/medicina/medicos', ['user_id' => $this->novo->id, 'crm_numero' => '777', 'crm_uf' => 'SC', 'especialidade' => 'reumatologia'])->assertForbidden();
    // A 99 não desativa médico da 98.
    medIdxComo($this, $this->u99);
    $this->post("/medicina/medicos/{$m->id}/desativar")->assertNotFound();
});

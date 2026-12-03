<?php

declare(strict_types=1);
// @covers-us US-TO-001
// Cobre UC-TO-00..01 (resources/js/Pages/TerapiaOcupacional/Index.casos.md) e UC-TOP-01..04 (ProntuarioTo.casos.md).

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
use Modules\TerapiaOcupacional\Entities\Registro;
use Modules\TerapiaOcupacional\Http\Controllers\DataController;
use Modules\TerapiaOcupacional\Services\TerapiaOcupacionalAcesso as TO;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Prontuário de TO (US-TO-001 · ADR 0461 D4 · Res. COFFITO 415/2012). Sigilo nos dois eixos: entre empresas
 * (98 × 99, ADR 0358) e dentro da equipe (só a TO do plano abre; o fisioterapeuta — também CREFITO — e a
 * carteira do LinhaCuidado, não). Só quem tem CREFITO escreve; todo registro sai assinado.
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('to_registros') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do TerapiaOcupacional, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    toPPacotes($this, [TO::PACOTE, LC::PACOTE]);

    $this->to = $this->usuarioComPermissoes([TO::PERMISSAO], $this->seededTenant());
    $this->semCrefito = $this->usuarioComPermissoes([TO::PERMISSAO], $this->seededTenant());
    $this->fisio = $this->usuarioComPermissoes([TO::PERMISSAO, LC::PERMISSAO], $this->seededTenant());
    $this->carteira = $this->usuarioComPermissoes([TO::PERMISSAO, LC::PERMISSAO, LC::PERMISSAO_CARTEIRA, LC::PERMISSAO_EDITAR], $this->seededTenant());
    $this->to99 = $this->usuarioComPermissoes([TO::PERMISSAO], $this->seededSupportClientTenant());

    $this->pac = F::paciente($this->b98, (int) $this->to->id);
    $this->pac2 = F::paciente($this->b98, (int) $this->to->id);
    $this->pac99 = F::paciente($this->b99, (int) $this->to99->id);
    $this->plano = toPPlano($this->b98, (int) $this->pac->id);
    $this->planoB = toPPlano($this->b98, (int) $this->pac2->id);
    $this->plano99 = toPPlano($this->b99, (int) $this->pac99->id);

    toPMembro($this->plano, $this->to, 'terapeuta_ocupacional', 'CREFITO', '12345-TO', 'SC');
    toPMembro($this->plano, $this->semCrefito, 'terapeuta_ocupacional', 'CREFITO', null, null);
    toPMembro($this->plano, $this->fisio, 'fisioterapeuta', 'CREFITO', '1234-F', 'SC');
    toPMembro($this->planoB, $this->fisio, 'fisioterapeuta', 'CREFITO', '1234-F', 'SC');
    toPMembro($this->plano99, $this->to99, 'terapeuta_ocupacional', 'CREFITO', '999-TO', 'PR');
});

/** Empresas 98 e 99 com os pacotes dados; nenhuma outra. */
function toPPacotes($t, array $pacotes): void
{
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $pacotes, true) && in_array((int) $biz, [$t->b98, $t->b99], true));
    app()->instance(ModuleUtil::class, $fake);
}

function toPComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function toPPlano(int $biz, int $pacienteId): Plano
{
    // SUPERADMIN: fixture grava na empresa do teste; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $biz, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);

    // SUPERADMIN: idem.
    return Plano::withoutGlobalScopes()->create([
        'business_id' => $biz, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pacienteId,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
    ]);
}

function toPMembro(Plano $plano, $user, string $papel, string $conselho, ?string $registro, ?string $uf): Membro
{
    // SUPERADMIN: idem.
    return Membro::withoutGlobalScopes()->create([
        'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'tipo' => 'profissional', 'papel' => $papel,
        'user_id' => $user->id, 'conselho' => $conselho, 'registro' => $registro, 'uf' => $uf, 'entrou_em' => now()->toDateString(),
    ]);
}

/** @return list<int> planos da lista /terapia-ocupacional. */
function toPPlanosDaLista($t): array
{
    $ids = null;
    $t->get('/terapia-ocupacional')->assertOk()->assertInertia(function (AssertableInertia $p) use (&$ids) {
        $p->component('TerapiaOcupacional/Index');
        $ids = array_map(fn ($l) => (int) $l['plano_id'], $p->toArray()['props']['pacientes']);
    });

    return $ids;
}
it('UC-TO-00 · o menu Terapia ocupacional aparece no grupo SAÚDE com pacote e permissão; sem um deles, 403', function () {
    toPComo($this, $this->to);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    $item = collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Terapia ocupacional');
    $this->assertNotNull($item, 'o item Terapia ocupacional deveria estar na sidebar');
    expect(parse_url((string) $item['href'], PHP_URL_PATH))->toBe('/terapia-ocupacional');
    $this->get('/terapia-ocupacional')->assertOk();

    // Controle negativo 1: mesma empresa, sem terapiaocupacional.access → sem menu e 403.
    $sem = $this->usuarioComPermissoes([], $this->seededTenant());
    toPComo($this, $sem);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    expect(array_column((new \App\Services\LegacyMenuAdapter())->build(), 'label'))->not->toContain('Terapia ocupacional');
    $this->get('/terapia-ocupacional')->assertForbidden();

    // Controle negativo 2: sem o pacote do TerapiaOcupacional → 403. Controle negativo 3: sem o do LinhaCuidado → 403.
    toPComo($this, $this->to);
    toPPacotes($this, [LC::PACOTE]);
    $this->get('/terapia-ocupacional')->assertForbidden();
    toPPacotes($this, [TO::PACOTE]);
    $this->get('/terapia-ocupacional')->assertForbidden();
});

it('UC-TO-01 · a lista traz só os planos em que o usuário é terapeuta ocupacional; a 99 nunca', function () {
    toPComo($this, $this->to);
    expect(toPPlanosDaLista($this))->toBe([(int) $this->plano->id]);

    // Fisioterapeuta das duas equipes (também CREFITO) e carteira do LinhaCuidado: nenhum prontuário de TO.
    toPComo($this, $this->fisio);
    expect(toPPlanosDaLista($this))->toBe([]);
    toPComo($this, $this->carteira);
    expect(toPPlanosDaLista($this))->toBe([]);

    toPComo($this, $this->to99);
    expect(toPPlanosDaLista($this))->toBe([(int) $this->plano99->id]);
});

it('UC-TOP-01 · só a TO do plano abre o prontuário; fisioterapeuta, carteira e 99 → 404', function () {
    toPComo($this, $this->to);
    $this->get("/terapia-ocupacional/planos/{$this->plano->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('TerapiaOcupacional/ProntuarioTo')
        ->where('plano.id', (int) $this->plano->id)
        ->where('perfil.pode_escrever', true)
        ->where('perfil.registro', '12345-TO'));

    foreach ([$this->fisio, $this->carteira, $this->to99] as $u) {
        toPComo($this, $u);
        $this->get("/terapia-ocupacional/planos/{$this->plano->id}")->assertNotFound();
        $this->post("/terapia-ocupacional/planos/{$this->plano->id}/registros", ['tipo' => 'evolucao', 'texto' => 'Tentativa'])->assertNotFound();
    }
    expect(Registro::withoutGlobalScopes()->where('plano_id', $this->plano->id)->count())->toBe(0); // SUPERADMIN: nada gravou.
});

it('UC-TOP-02 · perfil ocupacional, diagnóstico, prognóstico e evolução assinados com o CREFITO e guarda de 5 anos', function () {
    toPComo($this, $this->to);
    foreach (['perfil_ocupacional', 'diagnostico', 'prognostico', 'evolucao'] as $tipo) {
        $this->post("/terapia-ocupacional/planos/{$this->plano->id}/registros", ['tipo' => $tipo, 'texto' => "Texto de {$tipo}"])
            ->assertRedirect()->assertSessionHasNoErrors();
    }
    $regs = Registro::query()->where('plano_id', $this->plano->id)->orderBy('id')->get();
    expect($regs->pluck('tipo')->all())->toBe(['perfil_ocupacional', 'diagnostico', 'prognostico', 'evolucao'])
        ->and($regs->pluck('crefito_registro')->unique()->values()->all())->toBe(['12345-TO'])
        ->and($regs->pluck('crefito_uf')->unique()->values()->all())->toBe(['SC'])
        ->and($regs->pluck('paciente_id')->unique()->values()->all())->toBe([(int) $this->pac->id])
        ->and($regs->every(fn (Registro $r) => $r->assinaturaConfere()))->toBeTrue()
        ->and($regs->first()->guardar_ate->toDateString())->toBe(now()->addYears(5)->toDateString())
        ->and((int) $regs->first()->business_id)->toBe($this->b98);

    // A tela mostra a assinatura conferida e o CREFITO do autor.
    $this->get("/terapia-ocupacional/planos/{$this->plano->id}")->assertInertia(fn (AssertableInertia $p) => $p
        ->where('registros.0.assinatura_confere', true)
        ->where('registros.0.crefito', 'CREFITO 12345-TO/SC'));

    // Tipo fora da Res. 415 e texto vazio → erro de validação.
    $this->from("/terapia-ocupacional/planos/{$this->plano->id}")->post("/terapia-ocupacional/planos/{$this->plano->id}/registros", ['tipo' => 'receita', 'texto' => 'xyz'])
        ->assertSessionHasErrors('tipo');
    $this->from("/terapia-ocupacional/planos/{$this->plano->id}")->post("/terapia-ocupacional/planos/{$this->plano->id}/registros", ['tipo' => 'evolucao', 'texto' => ''])
        ->assertSessionHasErrors('texto');
});

it('UC-TOP-03 · corrigir é retificar: o original fica e a retificação aponta para ele', function () {
    toPComo($this, $this->to);
    $this->post("/terapia-ocupacional/planos/{$this->plano->id}/registros", ['tipo' => 'diagnostico', 'texto' => 'Diagnóstico com erro'])->assertRedirect();
    $original = Registro::query()->where('plano_id', $this->plano->id)->firstOrFail();
    $this->post("/terapia-ocupacional/planos/{$this->plano->id}/registros", ['tipo' => 'evolucao', 'texto' => 'Diagnóstico corrigido', 'retifica_id' => $original->id])
        ->assertRedirect()->assertSessionHasNoErrors();

    $regs = Registro::query()->where('plano_id', $this->plano->id)->orderBy('id')->get();
    expect($regs)->toHaveCount(2)
        ->and($regs[0]->texto)->toBe('Diagnóstico com erro')
        ->and((int) $regs[1]->retifica_id)->toBe((int) $original->id)
        ->and($regs[1]->tipo)->toBe('diagnostico');

    // Retificar registro de outro plano (da 99) → recusado.
    // SUPERADMIN: fixture de registro no plano da 99.
    $alheio = Registro::withoutGlobalScopes()->create([
        'business_id' => $this->b99, 'plano_id' => $this->plano99->id, 'paciente_id' => $this->pac99->id, 'tipo' => 'evolucao',
        'texto' => 'Alheio', 'autor_id' => $this->to99->id, 'crefito_registro' => '999-TO', 'crefito_uf' => 'PR',
    ]);
    $this->from("/terapia-ocupacional/planos/{$this->plano->id}")
        ->post("/terapia-ocupacional/planos/{$this->plano->id}/registros", ['tipo' => 'evolucao', 'texto' => 'Tentativa', 'retifica_id' => $alheio->id])
        ->assertSessionHasErrors('retifica_id');
});

it('UC-TOP-04 · só TO com CREFITO completo escreve e aplica instrumento; sem CREFITO lê e recebe 403', function () {
    toPComo($this, $this->semCrefito);
    $this->get("/terapia-ocupacional/planos/{$this->plano->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('perfil.pode_escrever', false));
    $this->post("/terapia-ocupacional/planos/{$this->plano->id}/registros", ['tipo' => 'evolucao', 'texto' => 'Evolução'])->assertForbidden();
    $this->post("/terapia-ocupacional/planos/{$this->plano->id}/instrumentos", ['instrumento' => 'lawton', 'aplicado_em' => now()->toDateString(), 'respostas' => ['telefone' => 1]])
        ->assertForbidden();

    // Fisioterapeuta da mesma equipe, também CREFITO e com terapiaocupacional.access: nem enxerga (404).
    toPComo($this, $this->fisio);
    $this->post("/terapia-ocupacional/planos/{$this->plano->id}/registros", ['tipo' => 'evolucao', 'texto' => 'Evolução'])->assertNotFound();
    expect(app(TO::class)->podeEscrever(Plano::query()->findOrFail($this->plano->id), $this->fisio))->toBeFalse();
    expect(Registro::withoutGlobalScopes()->where('plano_id', $this->plano->id)->count())->toBe(0); // SUPERADMIN: nada gravou.
});
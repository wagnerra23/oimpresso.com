<?php

declare(strict_types=1);
// @covers-us US-NUT-001
// @covers-us US-NUT-002
// @covers-us US-NUT-005
// Cobre UC-NUT-00..01 (resources/js/Pages/Nutricao/Index.casos.md) e UC-NUTP-01..05 (Prontuario.casos.md).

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
use Modules\Nutricao\Entities\Antropometria;
use Modules\Nutricao\Entities\Registro;
use Modules\Nutricao\Http\Controllers\DataController;
use Modules\Nutricao\Services\NutricaoAcesso as N;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Prontuário nutricional e antropometria (US-NUT-001/002/005 · ADR 0461 D4 · Res. CFN 594/2017).
 * Sigilo nos dois eixos: entre empresas (98 × 99, ADR 0358) e dentro da equipe (só o nutricionista
 * do plano abre; fisioterapeuta e carteira do LinhaCuidado, não). Só quem tem CRN escreve.
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('nut_registros') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Nutricao, do LinhaCuidado e do Fisio (ADR 0358).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    nutPacotes($this, [N::PACOTE, LC::PACOTE]);

    $this->nutri = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededTenant());
    $this->semCrn = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededTenant());
    $this->fisio = $this->usuarioComPermissoes([N::PERMISSAO, LC::PERMISSAO], $this->seededTenant());
    $this->carteira = $this->usuarioComPermissoes([N::PERMISSAO, LC::PERMISSAO, LC::PERMISSAO_CARTEIRA, LC::PERMISSAO_EDITAR], $this->seededTenant());
    $this->nutri99 = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededSupportClientTenant());

    $this->pac = F::paciente($this->b98, (int) $this->nutri->id);
    $this->pac2 = F::paciente($this->b98, (int) $this->nutri->id);
    $this->pac99 = F::paciente($this->b99, (int) $this->nutri99->id);
    $this->plano = nutPlano($this->b98, (int) $this->pac->id);
    $this->planoB = nutPlano($this->b98, (int) $this->pac2->id);
    $this->plano99 = nutPlano($this->b99, (int) $this->pac99->id);

    nutMembro($this->plano, $this->nutri, 'nutricionista', 'CRN', '12345', 'SC');
    nutMembro($this->plano, $this->semCrn, 'nutricionista', 'CRN', null, null);
    nutMembro($this->plano, $this->fisio, 'fisioterapeuta', 'CREFITO', '1234-F', 'SC');
    nutMembro($this->planoB, $this->fisio, 'fisioterapeuta', 'CREFITO', '1234-F', 'SC');
    nutMembro($this->plano99, $this->nutri99, 'nutricionista', 'CRN', '999', 'PR');
});

/** Empresas 98 e 99 com os pacotes dados; nenhuma outra. */
function nutPacotes($t, array $pacotes): void
{
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $pacotes, true) && in_array((int) $biz, [$t->b98, $t->b99], true));
    app()->instance(ModuleUtil::class, $fake);
}

function nutComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function nutPlano(int $biz, int $pacienteId): Plano
{
    // SUPERADMIN: fixture grava na empresa do teste; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $biz, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);

    // SUPERADMIN: idem.
    return Plano::withoutGlobalScopes()->create([
        'business_id' => $biz, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pacienteId,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
    ]);
}

function nutMembro(Plano $plano, $user, string $papel, string $conselho, ?string $registro, ?string $uf): Membro
{
    // SUPERADMIN: idem.
    return Membro::withoutGlobalScopes()->create([
        'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'tipo' => 'profissional', 'papel' => $papel,
        'user_id' => $user->id, 'conselho' => $conselho, 'registro' => $registro, 'uf' => $uf, 'entrou_em' => now()->toDateString(),
    ]);
}

/** @return list<int> planos da lista /nutricao. */
function nutPlanosDaLista($t): array
{
    $ids = null;
    $t->get('/nutricao')->assertOk()->assertInertia(function (AssertableInertia $p) use (&$ids) {
        $p->component('Nutricao/Index');
        $ids = array_map(fn ($l) => (int) $l['plano_id'], $p->toArray()['props']['pacientes']);
    });

    return $ids;
}
it('UC-NUT-00 · o menu Nutrição aparece no grupo SAÚDE com pacote e permissão; sem um deles, 403', function () {
    nutComo($this, $this->nutri);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    $item = collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Nutrição');
    $this->assertNotNull($item, 'o item Nutrição deveria estar na sidebar');
    expect(parse_url((string) $item['href'], PHP_URL_PATH))->toBe('/nutricao');
    $this->get('/nutricao')->assertOk();

    // Controle negativo 1: mesma empresa, sem nutricao.access → sem menu e 403.
    $sem = $this->usuarioComPermissoes([], $this->seededTenant());
    nutComo($this, $sem);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    expect(array_column((new \App\Services\LegacyMenuAdapter())->build(), 'label'))->not->toContain('Nutrição');
    $this->get('/nutricao')->assertForbidden();

    // Controle negativo 2: sem o pacote do Nutricao → 403. Controle negativo 3: sem o do LinhaCuidado → 403.
    nutComo($this, $this->nutri);
    nutPacotes($this, [LC::PACOTE]);
    $this->get('/nutricao')->assertForbidden();
    nutPacotes($this, [N::PACOTE]);
    $this->get('/nutricao')->assertForbidden();
});

it('UC-NUT-01 · a lista traz só os planos em que o usuário é nutricionista; a 99 nunca', function () {
    nutComo($this, $this->nutri);
    expect(nutPlanosDaLista($this))->toBe([(int) $this->plano->id]);

    // Fisioterapeuta das duas equipes e carteira do LinhaCuidado: nenhum prontuário nutricional.
    nutComo($this, $this->fisio);
    expect(nutPlanosDaLista($this))->toBe([]);
    nutComo($this, $this->carteira);
    expect(nutPlanosDaLista($this))->toBe([]);

    nutComo($this, $this->nutri99);
    expect(nutPlanosDaLista($this))->toBe([(int) $this->plano99->id]);
});

it('UC-NUTP-01 · só o nutricionista do plano abre o prontuário; outra profissão, carteira e 99 → 404', function () {
    nutComo($this, $this->nutri);
    $this->get("/nutricao/planos/{$this->plano->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('Nutricao/Prontuario')
        ->where('plano.id', (int) $this->plano->id)
        ->where('perfil.pode_escrever', true)
        ->where('perfil.registro', '12345'));

    foreach ([$this->fisio, $this->carteira, $this->nutri99] as $u) {
        nutComo($this, $u);
        $this->get("/nutricao/planos/{$this->plano->id}")->assertNotFound();
        $this->post("/nutricao/planos/{$this->plano->id}/registros", ['tipo' => 'anamnese', 'texto' => 'Tentativa'])->assertNotFound();
    }
    expect(Registro::withoutGlobalScopes()->where('plano_id', $this->plano->id)->count())->toBe(0); // SUPERADMIN: nada gravou.
});

it('UC-NUTP-02 · anamnese, diagnóstico nutricional, conduta e evolução com o CRN do autor', function () {
    nutComo($this, $this->nutri);
    foreach (['anamnese', 'diagnostico', 'conduta', 'evolucao'] as $tipo) {
        $this->post("/nutricao/planos/{$this->plano->id}/registros", ['tipo' => $tipo, 'texto' => "Texto de {$tipo}"])
            ->assertRedirect()->assertSessionHasNoErrors();
    }
    $regs = Registro::query()->where('plano_id', $this->plano->id)->orderBy('id')->get();
    expect($regs->pluck('tipo')->all())->toBe(['anamnese', 'diagnostico', 'conduta', 'evolucao'])
        ->and($regs->pluck('crn_registro')->unique()->values()->all())->toBe(['12345'])
        ->and($regs->pluck('crn_uf')->unique()->values()->all())->toBe(['SC'])
        ->and($regs->pluck('paciente_id')->unique()->values()->all())->toBe([(int) $this->pac->id])
        ->and((int) $regs->first()->business_id)->toBe($this->b98);

    // Tipo fora da Res. 594 e texto vazio → erro de validação.
    $this->from("/nutricao/planos/{$this->plano->id}")->post("/nutricao/planos/{$this->plano->id}/registros", ['tipo' => 'receita', 'texto' => 'xyz'])
        ->assertSessionHasErrors('tipo');
    $this->from("/nutricao/planos/{$this->plano->id}")->post("/nutricao/planos/{$this->plano->id}/registros", ['tipo' => 'conduta', 'texto' => ''])
        ->assertSessionHasErrors('texto');
});
it('UC-NUTP-03 · corrigir é retificar: o original fica e a retificação aponta para ele', function () {
    nutComo($this, $this->nutri);
    $this->post("/nutricao/planos/{$this->plano->id}/registros", ['tipo' => 'diagnostico', 'texto' => 'Diagnóstico com erro'])->assertRedirect();
    $original = Registro::query()->where('plano_id', $this->plano->id)->firstOrFail();
    $this->post("/nutricao/planos/{$this->plano->id}/registros", ['tipo' => 'evolucao', 'texto' => 'Diagnóstico corrigido', 'retifica_id' => $original->id])
        ->assertRedirect()->assertSessionHasNoErrors();

    $regs = Registro::query()->where('plano_id', $this->plano->id)->orderBy('id')->get();
    expect($regs)->toHaveCount(2)
        ->and($regs[0]->texto)->toBe('Diagnóstico com erro')
        ->and((int) $regs[1]->retifica_id)->toBe((int) $original->id)
        ->and($regs[1]->tipo)->toBe('diagnostico'); // a retificação herda o tipo do original

    // Retificar registro de outro plano (da 99) → recusado.
    // SUPERADMIN: fixture de registro no plano da 99.
    $alheio = Registro::withoutGlobalScopes()->create([
        'business_id' => $this->b99, 'plano_id' => $this->plano99->id, 'paciente_id' => $this->pac99->id, 'tipo' => 'anamnese',
        'texto' => 'Alheio', 'autor_id' => $this->nutri99->id, 'crn_registro' => '999', 'crn_uf' => 'PR',
    ]);
    $this->from("/nutricao/planos/{$this->plano->id}")
        ->post("/nutricao/planos/{$this->plano->id}/registros", ['tipo' => 'anamnese', 'texto' => 'Tentativa', 'retifica_id' => $alheio->id])
        ->assertSessionHasErrors('retifica_id');
});

it('UC-NUTP-04 · só nutricionista com CRN completo escreve e prescreve (US-NUT-005)', function () {
    // Nutricionista da equipe sem número de registro: lê, mas não escreve.
    nutComo($this, $this->semCrn);
    $this->get("/nutricao/planos/{$this->plano->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->where('perfil.pode_escrever', false));
    $this->post("/nutricao/planos/{$this->plano->id}/registros", ['tipo' => 'conduta', 'texto' => 'Prescrição'])->assertForbidden();
    $this->post("/nutricao/planos/{$this->plano->id}/antropometria", ['medido_em' => now()->toDateString(), 'peso_kg' => 70, 'altura_cm' => 170])->assertForbidden();
    expect(app(N::class)->podePrescrever(Plano::query()->findOrFail($this->plano->id), $this->semCrn))->toBeFalse();

    // Fisioterapeuta da mesma equipe, com nutricao.access: nem enxerga (404).
    nutComo($this, $this->fisio);
    $this->post("/nutricao/planos/{$this->plano->id}/registros", ['tipo' => 'conduta', 'texto' => 'Prescrição'])->assertNotFound();
    expect(app(N::class)->podePrescrever(Plano::query()->findOrFail($this->plano->id), $this->fisio))->toBeFalse();

    nutComo($this, $this->nutri);
    expect(app(N::class)->podePrescrever(Plano::query()->findOrFail($this->plano->id), $this->nutri))->toBeTrue();
    expect(Registro::withoutGlobalScopes()->where('plano_id', $this->plano->id)->count())->toBe(0); // SUPERADMIN: nada gravou.
    expect(Antropometria::withoutGlobalScopes()->where('plano_id', $this->plano->id)->count())->toBe(0); // SUPERADMIN: idem.
});

it('UC-NUTP-05 · antropometria: IMC calculado, faixas plausíveis e série por data na tela', function () {
    nutComo($this, $this->nutri);
    $url = "/nutricao/planos/{$this->plano->id}/antropometria";
    $this->post($url, ['medido_em' => now()->toDateString(), 'peso_kg' => 68.4, 'altura_cm' => 165, 'cintura_cm' => 80])->assertRedirect()->assertSessionHasNoErrors();
    $this->post($url, ['medido_em' => now()->subWeeks(4)->toDateString(), 'peso_kg' => 72, 'altura_cm' => 165])->assertRedirect()->assertSessionHasNoErrors();

    // Data futura e peso fora da faixa → recusados.
    $this->from("/nutricao/planos/{$this->plano->id}")->post($url, ['medido_em' => now()->addDay()->toDateString(), 'peso_kg' => 70, 'altura_cm' => 165])
        ->assertSessionHasErrors('medido_em');
    $this->from("/nutricao/planos/{$this->plano->id}")->post($url, ['medido_em' => now()->toDateString(), 'peso_kg' => 7, 'altura_cm' => 165])
        ->assertSessionHasErrors('peso_kg');
    expect(Antropometria::query()->where('plano_id', $this->plano->id)->count())->toBe(2);

    $medidas = null;
    $this->get("/nutricao/planos/{$this->plano->id}")->assertOk()->assertInertia(function (AssertableInertia $p) use (&$medidas) {
        $medidas = $p->toArray()['props']['medidas'];
    });
    expect($medidas)->toHaveCount(2)
        ->and((float) $medidas[0]['peso_kg'])->toBe(72.0)
        ->and((float) $medidas[0]['imc'])->toBe(26.4)
        ->and($medidas[0]['faixa_imc'])->toBe('sobrepeso')
        ->and((float) $medidas[1]['peso_kg'])->toBe(68.4)
        ->and((float) $medidas[1]['imc'])->toBe(25.1)
        ->and((float) $medidas[1]['cintura_cm'])->toBe(80.0);
});
<?php

declare(strict_types=1);
// @covers-us US-LC-002
// @covers-us US-LC-004
// Cobre UC-LCP-01..06 (resources/js/Pages/LinhaCuidado/Plano.casos.md).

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
use Modules\LinhaCuidado\Entities\Meta;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as A;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Plano compartilhado: equipe por papel de conselho, coordenador do caso e metas com responsável
 * e prazo (US-LC-002/004 · ADR 0461 D3/D4). Isolamento 98 × 99 (ADR 0358) e dentro da empresa
 * (fora da equipe = 404). ⚠️ SKIP em SQLite: leia assertions (LC-13).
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
    $this->medico = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->fisio = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->psi = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->fora = $this->usuarioComPermissoes([A::PERMISSAO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([A::PERMISSAO, A::PERMISSAO_EDITAR, A::PERMISSAO_CARTEIRA], $this->seededSupportClientTenant());

    $pac = F::paciente($this->b98, (int) $this->gestor->id);
    // SUPERADMIN: fixture grava na empresa 98; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b98, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $this->plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pac->id,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
    ]);
    // SUPERADMIN: idem.
    $this->mPaciente = Membro::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'tipo' => 'paciente', 'papel' => 'paciente', 'entrou_em' => now()->toDateString(),
    ]);
    $this->mMedico = lcEquipeMembro($this->b98, $this->plano->id, (int) $this->medico->id, 'medico', 'CRM');
    $this->mFisio = lcEquipeMembro($this->b98, $this->plano->id, (int) $this->fisio->id, 'fisioterapeuta', 'CREFITO');
});

function lcEquipeComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function lcEquipeMembro(int $biz, int $planoId, int $userId, string $papel, string $conselho, bool $coord = false): Membro
{
    // SUPERADMIN: fixture grava na empresa do teste.
    return Membro::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => $planoId, 'tipo' => 'profissional', 'papel' => $papel, 'user_id' => $userId,
        'conselho' => $conselho, 'registro' => (string) random_int(1000, 99999), 'uf' => 'SC', 'coordenador' => $coord, 'entrou_em' => now()->toDateString(),
    ]);
}

function lcUrl(Plano $p, string $resto = ''): string
{
    return "/linha-cuidado/planos/{$p->id}{$resto}";
}

it('UC-LCP-01 · quem está na equipe abre o plano; fora da equipe e a 99 recebem 404; abrir fica no log', function () {
    lcEquipeComo($this, $this->medico);
    $this->get(lcUrl($this->plano))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->component('LinhaCuidado/Plano')
        ->where('plano.id', (int) $this->plano->id)
        ->where('permissoes.gerir_equipe', false)
        ->where('permissoes.criar_meta', true)
        ->has('equipe', 3));
    expect(Acesso::query()->where('plano_id', $this->plano->id)->where('acao', 'plano_visto')->where('user_id', $this->medico->id)->exists())->toBeTrue();

    lcEquipeComo($this, $this->fora);
    $this->get(lcUrl($this->plano))->assertNotFound();
    lcEquipeComo($this, $this->u99);
    $this->get(lcUrl($this->plano))->assertNotFound();
    $this->post(lcUrl($this->plano, '/metas'), ['descricao' => 'X', 'prazo' => now()->toDateString(), 'responsavel_id' => $this->mMedico->id])->assertNotFound();
});

it('UC-LCP-02 · incluir profissional: o conselho sai do papel; registro e UF obrigatórios; usuário da 99 e repetido recusados', function () {
    lcEquipeComo($this, $this->gestor);
    $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, '/equipe'), ['papel' => 'psicologo', 'user_id' => $this->psi->id])
        ->assertSessionHasErrors(['registro', 'uf']);
    $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, '/equipe'), [
        'papel' => 'psicologo', 'user_id' => $this->psi->id, 'registro' => '12/34567', 'uf' => 'sc', 'conselho' => 'CRM',
    ])->assertRedirect()->assertSessionHasNoErrors();
    $m = Membro::query()->where('plano_id', $this->plano->id)->where('user_id', $this->psi->id)->firstOrFail();
    expect($m->conselho)->toBe('CRP')->and($m->registro)->toBe('12/34567')->and($m->uf)->toBe('SC')->and($m->tipo)->toBe('profissional');

    $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, '/equipe'), ['papel' => 'psicologo', 'user_id' => $this->psi->id, 'registro' => '1', 'uf' => 'SC'])
        ->assertSessionHasErrors('user_id');
    $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, '/equipe'), ['papel' => 'nutricionista', 'user_id' => $this->u99->id, 'registro' => '1', 'uf' => 'SC'])
        ->assertSessionHasErrors('user_id');
    $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, '/equipe'), ['papel' => 'paciente', 'user_id' => $this->psi->id, 'registro' => '1', 'uf' => 'SC'])
        ->assertSessionHasErrors('papel');
    // Cuidador entra com nome, sem conselho.
    $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, '/equipe'), ['papel' => 'cuidador', 'nome' => 'Cuidador Fixture'])->assertSessionHasNoErrors();
    expect(Membro::query()->where('plano_id', $this->plano->id)->where('tipo', 'cuidador')->value('conselho'))->toBeNull();
    expect(Acesso::query()->where('plano_id', $this->plano->id)->where('acao', 'membro_incluido')->count())->toBe(2);

    // Sem linhacuidado.editar e sem ser coordenador → 403.
    lcEquipeComo($this, $this->medico);
    $this->post(lcUrl($this->plano, '/equipe'), ['papel' => 'cuidador', 'nome' => 'Outro'])->assertForbidden();
});

it('UC-LCP-03 · um coordenador por plano; o coordenador gere a equipe sem linhacuidado.editar', function () {
    lcEquipeComo($this, $this->gestor);
    $this->post(lcUrl($this->plano, "/equipe/{$this->mMedico->id}/coordenador"))->assertRedirect();
    $this->post(lcUrl($this->plano, "/equipe/{$this->mFisio->id}/coordenador"))->assertRedirect();
    $coords = Membro::query()->where('plano_id', $this->plano->id)->where('coordenador', true)->pluck('id')->all();
    expect($coords)->toBe([(int) $this->mFisio->id]);
    // Paciente não coordena.
    $this->post(lcUrl($this->plano, "/equipe/{$this->mPaciente->id}/coordenador"))->assertNotFound();

    lcEquipeComo($this, $this->fisio);
    $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, '/equipe'), ['papel' => 'psicologo', 'user_id' => $this->psi->id, 'registro' => '555', 'uf' => 'SC'])
        ->assertSessionHasNoErrors();
    expect(Membro::query()->where('plano_id', $this->plano->id)->where('user_id', $this->psi->id)->exists())->toBeTrue();
});

it('UC-LCP-04 · metas de 3 profissionais no mesmo plano, cada uma com responsável, prazo e situação', function () {
    $mPsi = lcEquipeMembro($this->b98, $this->plano->id, (int) $this->psi->id, 'psicologo', 'CRP');
    lcEquipeComo($this, $this->gestor);
    foreach ([[$this->mMedico, 'Revisar a medicação'], [$this->mFisio, 'Caminhar 20 minutos 3x por semana'], [$mPsi, 'Treinar higiene do sono']] as [$resp, $desc]) {
        $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, '/metas'), [
            'descricao' => $desc, 'prazo' => now()->addWeeks(12)->toDateString(), 'responsavel_id' => $resp->id,
        ])->assertSessionHasNoErrors();
    }
    $metas = Meta::query()->where('plano_id', $this->plano->id)->with('responsavel')->get();
    expect($metas)->toHaveCount(3)
        ->and($metas->pluck('responsavel.papel')->sort()->values()->all())->toBe(['fisioterapeuta', 'medico', 'psicologo'])
        ->and($metas->pluck('situacao')->unique()->values()->all())->toBe(['proposta']);

    // Prazo antes do início e responsável fora da equipe (paciente) → recusados.
    $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, '/metas'), ['descricao' => 'X', 'prazo' => now()->subYear()->toDateString(), 'responsavel_id' => $this->mMedico->id])
        ->assertSessionHasErrors('prazo');
    $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, '/metas'), ['descricao' => 'X', 'prazo' => now()->toDateString(), 'responsavel_id' => $this->mPaciente->id])
        ->assertSessionHasErrors('responsavel_id');

    // A equipe inteira vê as 3 metas.
    lcEquipeComo($this, $this->fisio);
    $this->get(lcUrl($this->plano))->assertOk()->assertInertia(fn (AssertableInertia $p) => $p->has('metas', 3));
});

it('UC-LCP-05 · o profissional cria e atualiza só as metas dele', function () {
    lcEquipeComo($this, $this->fisio);
    $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, '/metas'), ['descricao' => 'Fortalecer quadríceps', 'prazo' => now()->addWeeks(8)->toDateString(), 'responsavel_id' => $this->mFisio->id])
        ->assertSessionHasNoErrors();
    $this->post(lcUrl($this->plano, '/metas'), ['descricao' => 'Meta do médico', 'prazo' => now()->addWeeks(8)->toDateString(), 'responsavel_id' => $this->mMedico->id])
        ->assertForbidden();

    $minha = Meta::query()->where('responsavel_id', $this->mFisio->id)->firstOrFail();
    $this->from(lcUrl($this->plano))->put(lcUrl($this->plano, "/metas/{$minha->id}"), ['situacao' => 'em_andamento', 'responsavel_id' => $this->mMedico->id])
        ->assertSessionHasNoErrors();
    expect($minha->fresh()->situacao)->toBe('em_andamento')->and((int) $minha->fresh()->responsavel_id)->toBe((int) $this->mFisio->id);

    lcEquipeComo($this, $this->medico);
    $this->put(lcUrl($this->plano, "/metas/{$minha->id}"), ['situacao' => 'cancelada'])->assertForbidden();
    expect(Acesso::query()->where('plano_id', $this->plano->id)->whereIn('acao', ['meta_criada', 'meta_alterada'])->count())->toBe(2);
});

it('UC-LCP-06 · sair da equipe não apaga; com metas abertas é recusado; o paciente não sai', function () {
    lcEquipeComo($this, $this->gestor);
    $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, '/metas'), ['descricao' => 'Meta', 'prazo' => now()->addWeeks(4)->toDateString(), 'responsavel_id' => $this->mMedico->id])
        ->assertSessionHasNoErrors();
    $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, "/equipe/{$this->mMedico->id}/saida"))->assertSessionHasErrors('membro');
    $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, "/equipe/{$this->mPaciente->id}/saida"))->assertSessionHasErrors('membro');

    $this->from(lcUrl($this->plano))->post(lcUrl($this->plano, "/equipe/{$this->mFisio->id}/saida"))->assertSessionHasNoErrors();
    $saiu = Membro::query()->findOrFail($this->mFisio->id);
    expect($saiu->saiu_em)->not->toBeNull();

    // Quem saiu perde o acesso ao plano (fora do alcance = 404).
    lcEquipeComo($this, $this->fisio);
    $this->get(lcUrl($this->plano))->assertNotFound();
});

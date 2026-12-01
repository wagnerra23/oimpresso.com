<?php

declare(strict_types=1);
// @covers-us US-SS-001
// @covers-us US-SS-002
// Cobre UC-SSC-01..05 (resources/js/Pages/ServicoSocial/Caso.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\ServicoSocial\Entities\Auditoria;
use Modules\ServicoSocial\Entities\Documento;
use Modules\ServicoSocial\Entities\Perfil;
use Modules\ServicoSocial\Entities\Sigiloso;
use Modules\ServicoSocial\Entities\Transferencia;
use Modules\ServicoSocial\Services\ServicoSocialAcesso as SS;
use Modules\ServicoSocial\Tests\Support\IcpFixture as Icp;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Compartimento sigiloso do Serviço Social (US-SS-001 · Res. CFESS 556/2009) e estudo/parecer social
 * (US-SS-002). Só assistente social com perfil CRESS ativo abre; nem o gestor. Desligamento com
 * transferência formal. Isolamento 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('ss_sigilosos') || ! Schema::hasTable('lc_planos') || ! Schema::hasTable('fisio_patients')) {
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
    $this->social2 = $this->usuarioComPermissoes([SS::PERMISSAO, LC::PERMISSAO_CARTEIRA], $this->seededTenant());
    $this->medico = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([SS::PERMISSAO, SS::PERMISSAO_GERIR, LC::PERMISSAO_CARTEIRA], $this->seededSupportClientTenant());

    $pac = F::paciente($this->b98, (int) $this->gestor->id);
    // SUPERADMIN: fixture grava na empresa 98; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b98, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $this->plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pac->id,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
    ]);
    foreach ([[$this->social, 'assistente_social', 'CRESS'], [$this->medico, 'medico', 'CRM']] as [$u, $papel, $conselho]) {
        // SUPERADMIN: fixture monta a equipe na empresa 98.
        Membro::withoutGlobalScopes()->create([
            'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'tipo' => 'profissional', 'papel' => $papel, 'user_id' => $u->id,
            'conselho' => $conselho, 'registro' => (string) random_int(1000, 99999), 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
        ]);
    }
});

function sscComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

function sscCaso($t): string
{
    return "/servico-social/casos/{$t->plano->id}";
}

/** O gestor registra o perfil CRESS do usuário pela tela (ninguém registra o próprio). */
function sscPerfil($t, $user, string $numero = '1234'): Perfil
{
    sscComo($t, $t->gestor);
    $t->from('/servico-social')->post('/servico-social/perfis', ['user_id' => $user->id, 'cress_numero' => $numero, 'cress_regiao' => '12ª Região', 'uf' => 'sc'])
        ->assertSessionHasNoErrors();

    return Perfil::query()->where('user_id', $user->id)->firstOrFail();
}

function sscEscrever($t, string $texto = 'Família sem renda fixa; violência relatada.'): Sigiloso
{
    sscComo($t, $t->social);
    $t->from(sscCaso($t))->post(sscCaso($t).'/sigiloso', ['tipo' => 'entrevista', 'texto' => $texto])->assertSessionHasNoErrors();

    return Sigiloso::query()->where('plano_id', $t->plano->id)->latest('id')->firstOrFail();
}

it('UC-SSC-01 · o assistente social do caso escreve e lê o sigiloso; o texto fica cifrado no banco e o acesso na auditoria', function () {
    sscPerfil($this, $this->social);
    $s = sscEscrever($this);
    $bruto = DB::table('ss_sigilosos')->where('id', $s->id)->value('texto');
    expect($bruto)->not->toContain('violência')
        ->and((int) $s->custodiante_user_id)->toBe((int) $this->social->id);

    $props = $this->get(sscCaso($this))->assertOk()->viewData('page')['props'];
    expect($props['sigilosos'])->toHaveCount(1)
        ->and($props['sigilosos'][0]['texto'])->toBe('Família sem renda fixa; violência relatada.')
        ->and($props['pode_escrever'])->toBeTrue();
    expect(Auditoria::query()->where('plano_id', $this->plano->id)->whereIn('acao', ['sigiloso_criado', 'sigiloso_visto'])->pluck('acao')->sort()->values()->all())
        ->toBe(['sigiloso_criado', 'sigiloso_visto']);
    // O registro não muda nem se apaga.
    expect(fn () => $s->fill(['texto' => 'outro'])->save())->toThrow(LogicException::class);
    expect(fn () => $s->delete())->toThrow(LogicException::class);
});

it('UC-SSC-02 · nenhum outro papel lê o sigiloso — nem o médico da equipe, nem o gestor; a tentativa fica na auditoria; a 99 recebe 404', function () {
    sscPerfil($this, $this->social);
    sscEscrever($this);
    foreach ([$this->medico, $this->gestor] as $u) {
        sscComo($this, $u);
        $this->get(sscCaso($this))->assertForbidden();
        $this->post(sscCaso($this).'/sigiloso', ['tipo' => 'anotacao', 'texto' => 'x'])->assertForbidden();
    }
    // Perfil CRESS ativo, mas fora do caso e sem custódia: também 403.
    sscPerfil($this, $this->social2, '5678');
    sscComo($this, $this->social2);
    $this->get(sscCaso($this))->assertForbidden();
    expect(Auditoria::query()->where('plano_id', $this->plano->id)->where('acao', 'sigiloso_negado')->count())->toBe(5);

    sscComo($this, $this->u99);
    $this->get(sscCaso($this))->assertNotFound();
    // Ninguém registra o próprio perfil CRESS.
    sscComo($this, $this->gestor);
    $this->from('/servico-social')->post('/servico-social/perfis', ['user_id' => $this->gestor->id, 'cress_numero' => '1', 'cress_regiao' => 'X', 'uf' => 'SC'])
        ->assertSessionHasErrors('user_id');
});

it('UC-SSC-03 · no desligamento, a transferência formal passa o sigiloso ao substituto; quem saiu perde o acesso', function () {
    $perfil = sscPerfil($this, $this->social);
    $s = sscEscrever($this);
    sscPerfil($this, $this->social2, '5678');

    sscComo($this, $this->gestor);
    $this->from('/servico-social')->post("/servico-social/perfis/{$perfil->id}/desligamento", ['destino' => 'assistente_social', 'para_user_id' => $this->medico->id, 'motivo' => 'Fim do contrato'])
        ->assertSessionHasErrors('para_user_id');
    $this->from('/servico-social')->post("/servico-social/perfis/{$perfil->id}/desligamento", ['destino' => 'assistente_social', 'para_user_id' => $this->social2->id, 'motivo' => 'Fim do contrato'])
        ->assertSessionHasNoErrors();

    $t = Transferencia::query()->where('perfil_id', $perfil->id)->firstOrFail();
    expect($t->registros)->toBe(1)->and((int) $t->para_user_id)->toBe((int) $this->social2->id)->and((int) $t->feita_por)->toBe((int) $this->gestor->id)
        ->and((int) $s->fresh()->custodiante_user_id)->toBe((int) $this->social2->id)
        ->and($perfil->fresh()->situacao)->toBe('desligado');

    sscComo($this, $this->social);
    $this->get(sscCaso($this))->assertForbidden();
    sscComo($this, $this->social2);
    $props = $this->get(sscCaso($this))->assertOk()->viewData('page')['props'];
    expect(collect($props['sigilosos'])->pluck('id')->all())->toBe([(int) $s->id])->and($props['pode_escrever'])->toBeFalse();
    expect(Auditoria::query()->where('acao', 'desligamento')->where('alvo_id', $perfil->id)->exists())->toBeTrue();
});

it('UC-SSC-04 · sem substituto, o sigiloso fica lacrado para o CRESS e ninguém mais abre', function () {
    $perfil = sscPerfil($this, $this->social);
    $s = sscEscrever($this);
    sscComo($this, $this->gestor);
    $this->from('/servico-social')->post("/servico-social/perfis/{$perfil->id}/desligamento", ['destino' => 'lacrado', 'motivo' => 'Sem substituto'])
        ->assertSessionHasNoErrors();
    expect($s->fresh()->lacrado)->toBeTrue()->and($s->fresh()->custodiante_user_id)->toBeNull();

    // Um novo assistente social entra no caso: o lacrado não aparece para ele.
    sscPerfil($this, $this->social2, '5678');
    // SUPERADMIN: fixture põe o novo assistente social na equipe.
    Membro::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'tipo' => 'profissional', 'papel' => 'assistente_social', 'user_id' => $this->social2->id,
        'conselho' => 'CRESS', 'registro' => '5678', 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
    ]);
    sscComo($this, $this->social2);
    expect($this->get(sscCaso($this))->assertOk()->viewData('page')['props']['sigilosos'])->toBe([]);
});

it('UC-SSC-05 · estudo social e parecer social: só o assistente social escreve; assinado com ICP-Brasil, não muda mais', function () {
    sscPerfil($this, $this->social);
    sscComo($this, $this->social);
    $campos = ['demanda' => 'Pedido de carteira da FCEE.', 'procedimentos' => 'Entrevista e visita.', 'situacao' => 'Renda per capita baixa.', 'analise' => 'Barreiras de transporte.', 'consideracoes' => 'Encaminhar.'];
    $this->from(sscCaso($this))->post(sscCaso($this).'/documentos', ['tipo' => 'estudo_social', 'campos' => $campos])->assertSessionHasNoErrors();
    $this->from(sscCaso($this))->post(sscCaso($this).'/documentos', ['tipo' => 'parecer_social', 'campos' => ['demanda' => 'D', 'analise' => 'A', 'parecer' => 'P']])->assertSessionHasNoErrors();
    $estudo = Documento::query()->where('plano_id', $this->plano->id)->where('tipo', 'estudo_social')->firstOrFail();
    expect($estudo->campos['analise'])->toBe('Barreiras de transporte.')
        ->and(DB::table('ss_documentos')->where('id', $estudo->id)->value('campos'))->not->toContain('Barreiras');

    $props = $this->get(sscCaso($this))->assertOk()->viewData('page')['props'];
    expect($props['documentos'])->toHaveCount(2);
    $doc = collect($props['documentos'])->firstWhere('id', $estudo->id)['documento'];
    expect($doc)->toContain('CRESS')->toContain('Barreiras de transporte.');
    $this->from(sscCaso($this))->post("/servico-social/documentos/{$estudo->id}/assinatura", ['assinatura' => Icp::assinar($doc)])->assertSessionHasNoErrors();
    expect($estudo->fresh()->assinado_em)->not->toBeNull()->and($estudo->fresh()->documento_hash)->toBe(hash('sha256', $doc));
    $this->from(sscCaso($this))->put("/servico-social/documentos/{$estudo->id}", ['campos' => $campos])->assertSessionHasErrors('campos');

    // O médico não escreve nem lê estudo social.
    sscComo($this, $this->medico);
    $this->post(sscCaso($this).'/documentos', ['tipo' => 'parecer_social', 'campos' => ['parecer' => 'x']])->assertForbidden();
    $this->put("/servico-social/documentos/{$estudo->id}", ['campos' => $campos])->assertForbidden();
});

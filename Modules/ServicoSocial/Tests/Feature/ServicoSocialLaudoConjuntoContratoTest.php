<?php

declare(strict_types=1);
// @covers-us US-SS-003
// Cobre UC-SSL-01..06 (resources/js/Pages/ServicoSocial/Laudo.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Fisio\Entities\LaudoBiopsicossocial;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\ServicoSocial\Entities\Assinatura;
use Modules\ServicoSocial\Entities\Auditoria;
use Modules\ServicoSocial\Entities\Laudo;
use Modules\ServicoSocial\Entities\Perfil;
use Modules\ServicoSocial\Entities\Secao;
use Modules\ServicoSocial\Services\ServicoSocialAcesso as SS;
use Modules\ServicoSocial\Tests\Support\IcpFixture as Icp;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Laudo biopsicossocial conjunto em seções (US-SS-003 · Res. CFESS 557/2009). Critério de pronto do
 * MVP: 4 seções assinadas por 4 profissionais e a conclusão com todas as assinaturas. Isolamento
 * 98 × 99 (ADR 0358) e dentro da empresa (fora da equipe = 404). ⚠️ SKIP em SQLite: leia assertions.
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
    $this->medico = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->social = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->psi = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->fisio = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->fora = $this->usuarioComPermissoes([SS::PERMISSAO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([SS::PERMISSAO, SS::PERMISSAO_GERIR, LC::PERMISSAO_CARTEIRA], $this->seededSupportClientTenant());

    $this->pac = F::paciente($this->b98, (int) $this->gestor->id);
    // SUPERADMIN: fixture grava na empresa 98; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $this->b98, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $this->plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $this->pac->id,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
    ]);
    foreach ([[$this->medico, 'medico', 'CRM'], [$this->social, 'assistente_social', 'CRESS'], [$this->psi, 'psicologo', 'CRP'], [$this->fisio, 'fisioterapeuta', 'CREFITO']] as [$u, $papel, $conselho]) {
        // SUPERADMIN: fixture monta a equipe na empresa 98.
        Membro::withoutGlobalScopes()->create([
            'business_id' => $this->b98, 'plano_id' => $this->plano->id, 'tipo' => 'profissional', 'papel' => $papel, 'user_id' => $u->id,
            'conselho' => $conselho, 'registro' => (string) random_int(1000, 99999), 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
        ]);
    }
    // SUPERADMIN: perfil CRESS do assistente social do caso.
    Perfil::withoutGlobalScopes()->create(['business_id' => $this->b98, 'user_id' => $this->social->id, 'cress_numero' => '1234', 'cress_regiao' => '12ª Região', 'uf' => 'SC']);
});

function sslComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** @return array<string, mixed> props da tela do laudo */
function sslProps($t, Laudo $laudo): array
{
    return $t->get("/servico-social/laudos/{$laudo->id}")->assertOk()->viewData('page')['props'];
}

/** @return array<string, mixed> a seção da profissão nas props */
function sslSecao(array $props, string $profissao): array
{
    return collect($props['secoes'])->firstWhere('profissao', $profissao);
}

function sslIniciar($t): Laudo
{
    sslComo($t, $t->social);
    $t->post('/servico-social/laudos', ['plano_id' => $t->plano->id, 'profissoes' => ['psicologo', 'fisioterapeuta']])->assertRedirect()->assertSessionHasNoErrors();

    return Laudo::query()->where('plano_id', $t->plano->id)->latest('id')->firstOrFail();
}

/** Escreve e assina a seção da profissão como o usuário dado. */
function sslAssinarSecao($t, Laudo $laudo, $user, string $profissao): void
{
    sslComo($t, $user);
    $id = sslSecao(sslProps($t, $laudo), $profissao)['id'];
    $t->from("/servico-social/laudos/{$laudo->id}")->put("/servico-social/laudos/{$laudo->id}/secoes/{$id}", ['texto' => "Avaliação da profissão {$profissao}."])->assertSessionHasNoErrors();
    $doc = sslSecao(sslProps($t, $laudo), $profissao)['documento'];
    $t->from("/servico-social/laudos/{$laudo->id}")->post("/servico-social/laudos/{$laudo->id}/secoes/{$id}/assinatura", ['assinatura' => Icp::assinar($doc)])->assertSessionHasNoErrors();
}

it('UC-SSL-01 · o assistente social inicia o laudo com as seções obrigatórias e as escolhidas; fora da equipe e a 99 recebem 404', function () {
    $laudo = sslIniciar($this);
    expect(Secao::query()->where('laudo_id', $laudo->id)->pluck('profissao')->sort()->values()->all())
        ->toBe(['assistente_social', 'fisioterapeuta', 'medico', 'psicologo'])
        ->and((int) $laudo->business_id)->toBe($this->b98)
        ->and((int) $laudo->paciente_id)->toBe((int) $this->pac->id);
    // Um laudo em andamento por plano.
    $this->from('/servico-social')->post('/servico-social/laudos', ['plano_id' => $this->plano->id])->assertSessionHasErrors('plano_id');
    expect(Auditoria::query()->where('acao', 'laudo_criado')->where('alvo_id', $laudo->id)->exists())->toBeTrue();

    // O médico, sem ser coordenador nem assistente social, não inicia (403).
    sslComo($this, $this->medico);
    $this->post('/servico-social/laudos', ['plano_id' => $this->plano->id])->assertForbidden();
    // Fora da equipe e a 99: o plano e o laudo não existem para eles.
    sslComo($this, $this->fora);
    $this->get("/servico-social/laudos/{$laudo->id}")->assertNotFound();
    sslComo($this, $this->u99);
    $this->get("/servico-social/laudos/{$laudo->id}")->assertNotFound();
    $this->post('/servico-social/laudos', ['plano_id' => $this->plano->id])->assertNotFound();
});

it('UC-SSL-02 · cada seção é editável só pelo seu profissional; travada para os demais', function () {
    $laudo = sslIniciar($this);
    sslComo($this, $this->medico);
    $props = sslProps($this, $laudo);
    $medica = sslSecao($props, 'medico');
    expect($medica['pode_editar'])->toBeTrue()
        ->and(sslSecao($props, 'psicologo')['pode_editar'])->toBeFalse()
        ->and(sslSecao($props, 'assistente_social')['pode_editar'])->toBeFalse();
    $this->from("/servico-social/laudos/{$laudo->id}")->put("/servico-social/laudos/{$laudo->id}/secoes/{$medica['id']}", ['texto' => 'Dor difusa há 5 anos.'])
        ->assertSessionHasNoErrors();
    expect(Secao::query()->findOrFail($medica['id'])->texto)->toBe('Dor difusa há 5 anos.');

    // A psicóloga e o gestor (com a carteira, fora da equipe) não escrevem na seção do médico.
    sslComo($this, $this->psi);
    $this->put("/servico-social/laudos/{$laudo->id}/secoes/{$medica['id']}", ['texto' => 'Outro texto'])->assertForbidden();
    sslComo($this, $this->gestor);
    $this->put("/servico-social/laudos/{$laudo->id}/secoes/{$medica['id']}", ['texto' => 'Outro texto'])->assertForbidden();
    expect(Secao::query()->findOrFail($medica['id'])->texto)->toBe('Dor difusa há 5 anos.');
    // A equipe inteira lê a seção.
    sslComo($this, $this->psi);
    expect(sslSecao(sslProps($this, $laudo), 'medico')['texto'])->toBe('Dor difusa há 5 anos.');
});

it('UC-SSL-03 · a seção assinada com ICP-Brasil trava; certificado fora da ICP-Brasil e documento adulterado são recusados', function () {
    $laudo = sslIniciar($this);
    sslComo($this, $this->medico);
    $id = sslSecao(sslProps($this, $laudo), 'medico')['id'];
    $this->from("/servico-social/laudos/{$laudo->id}")->put("/servico-social/laudos/{$laudo->id}/secoes/{$id}", ['texto' => 'Avaliação médica.'])->assertSessionHasNoErrors();
    $doc = sslSecao(sslProps($this, $laudo), 'medico')['documento'];
    $url = "/servico-social/laudos/{$laudo->id}/secoes/{$id}/assinatura";

    $this->from("/servico-social/laudos/{$laudo->id}")->post($url, ['assinatura' => Icp::assinar($doc, 'AC Qualquer')])->assertSessionHasErrors('assinatura');
    $this->from("/servico-social/laudos/{$laudo->id}")->post($url, ['assinatura' => Icp::assinar($doc.' ')])->assertSessionHasErrors('assinatura');
    $this->from("/servico-social/laudos/{$laudo->id}")->post($url, ['assinatura' => 'nao-e-base64!'])->assertSessionHasErrors('assinatura');
    expect(Auditoria::query()->where('acao', 'assinatura_recusada')->where('alvo', 'secao')->where('alvo_id', $id)->count())->toBe(3);

    // A psicóloga não assina a seção do médico.
    sslComo($this, $this->psi);
    $this->post($url, ['assinatura' => Icp::assinar($doc)])->assertForbidden();

    sslComo($this, $this->medico);
    $this->from("/servico-social/laudos/{$laudo->id}")->post($url, ['assinatura' => Icp::assinar($doc)])->assertSessionHasNoErrors();
    $secao = Secao::query()->findOrFail($id);
    $a = Assinatura::query()->findOrFail($secao->assinatura_id);
    expect($secao->assinada_em)->not->toBeNull()
        ->and($secao->documento_hash)->toBe(hash('sha256', $doc))
        ->and($a->conselho)->toBe('CRM')->and((int) $a->user_id)->toBe((int) $this->medico->id)
        ->and($a->cadeia_verificada)->toBeFalse();
    // Depois de assinada, nem o próprio médico muda.
    $this->from("/servico-social/laudos/{$laudo->id}")->put("/servico-social/laudos/{$laudo->id}/secoes/{$id}", ['texto' => 'Mudança'])->assertSessionHasErrors('texto');
    expect(sslSecao(sslProps($this, $laudo), 'medico')['pode_editar'])->toBeFalse();
    expect(fn () => $secao->fill(['texto' => 'x'])->save())->toThrow(LogicException::class);
});

it('UC-SSL-04 · 4 seções assinadas por 4 profissionais; a conclusão conjunta só fecha com todas as assinaturas', function () {
    $laudo = sslIniciar($this);
    sslAssinarSecao($this, $laudo, $this->medico, 'medico');

    // Com seção pendente, a conclusão não abre.
    $resp = ['impedimento_longo_prazo' => true, 'barreiras_participacao' => true, 'recomenda_encaminhamento' => true];
    $this->from("/servico-social/laudos/{$laudo->id}")->put("/servico-social/laudos/{$laudo->id}/conclusao", ['respostas' => $resp, 'texto' => 'Conclusão'])
        ->assertSessionHasErrors('conclusao');

    sslAssinarSecao($this, $laudo, $this->social, 'assistente_social');
    sslAssinarSecao($this, $laudo, $this->psi, 'psicologo');
    sslAssinarSecao($this, $laudo, $this->fisio, 'fisioterapeuta');
    expect(Secao::query()->where('laudo_id', $laudo->id)->whereNotNull('assinada_em')->count())->toBe(4);

    sslComo($this, $this->social);
    expect(sslProps($this, $laudo)['laudo']['situacao'])->toBe('em_conclusao');
    $this->from("/servico-social/laudos/{$laudo->id}")->put("/servico-social/laudos/{$laudo->id}/conclusao", ['respostas' => $resp, 'texto' => 'A equipe conclui pelo encaminhamento.'])
        ->assertSessionHasNoErrors();

    $assinantes = [$this->social, $this->medico, $this->psi, $this->fisio];
    foreach ($assinantes as $i => $u) {
        sslComo($this, $u);
        $props = sslProps($this, $laudo);
        expect($props['conclusao']['pode_assinar'])->toBeTrue();
        $this->from("/servico-social/laudos/{$laudo->id}")->post("/servico-social/laudos/{$laudo->id}/conclusao/assinatura", ['assinatura' => Icp::assinar($props['conclusao']['documento'])])
            ->assertSessionHasNoErrors();
        $fresco = Laudo::query()->findOrFail($laudo->id);
        if ($i < 3) {
            expect($fresco->concluido_em)->toBeNull();
        }
        if ($i === 0) {
            // Depois da 1ª assinatura, o texto da conclusão não muda.
            $this->from("/servico-social/laudos/{$laudo->id}")->put("/servico-social/laudos/{$laudo->id}/conclusao", ['respostas' => $resp, 'texto' => 'Outro'])
                ->assertSessionHasErrors('conclusao');
            // A mesma profissão não assina duas vezes.
            $this->from("/servico-social/laudos/{$laudo->id}")->post("/servico-social/laudos/{$laudo->id}/conclusao/assinatura", ['assinatura' => Icp::assinar($props['conclusao']['documento'])])
                ->assertSessionHasErrors('assinatura');
        }
    }
    $fim = Laudo::query()->findOrFail($laudo->id);
    expect($fim->concluido_em)->not->toBeNull()
        ->and(Assinatura::query()->where('alvo', 'conclusao')->where('alvo_id', $laudo->id)->pluck('profissao')->sort()->values()->all())
        ->toBe(['assistente_social', 'fisioterapeuta', 'medico', 'psicologo']);
    sslComo($this, $this->medico);
    expect(sslProps($this, $laudo)['laudo']['situacao'])->toBe('concluido');
    // Quem está fora da equipe do laudo não assina a conclusão.
    sslComo($this, $this->gestor);
    $this->post("/servico-social/laudos/{$laudo->id}/conclusao/assinatura", ['assinatura' => 'x'])->assertForbidden();
});

it('UC-SSL-05 · a seção do fisio lê o laudo SES-SC pelo Model do Fisio; seções sem módulo são texto livre; o laudo antigo segue intacto', function () {
    // Desde a US-MED-004 (2026-12-08) a Medicina registra a fonte da seção do médico
    // (SecaoMedicaDoLaudo, pelo provider dela): o médico deixou de ser seção sem módulo.
    // O psicólogo segue sem fonte (config `servicosocial.secoes.psicologo.fonte` = null).
    // SUPERADMIN: fixture grava o laudo SES-SC finalizado do Fisio na empresa 98.
    $antigo = LaudoBiopsicossocial::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'patient_id' => $this->pac->id, 'modelo' => 'ses-sc-cipf-1.0', 'dados' => [],
        'created_by' => $this->fisio->id, 'finalizado_por' => $this->fisio->id, 'finalizado_em' => now()->subDay(),
    ]);
    $laudo = sslIniciar($this);
    sslComo($this, $this->fisio);
    $props = sslProps($this, $laudo);
    expect(sslSecao($props, 'fisioterapeuta')['fonte'])->toBe('modulo')
        ->and(sslSecao($props, 'medico')['fonte'])->toBe('modulo')
        ->and(sslSecao($props, 'psicologo')['fonte'])->toBe('texto_livre');
    $id = sslSecao($props, 'fisioterapeuta')['id'];
    $this->from("/servico-social/laudos/{$laudo->id}")->put("/servico-social/laudos/{$laudo->id}/secoes/{$id}", ['texto' => 'Força e marcha.'])->assertSessionHasNoErrors();
    expect(Secao::query()->findOrFail($id)->dados_modulo['referencia'])->toBe('fisio_laudos_bps#'.$antigo->id);

    // O laudo do Fisio continua lá, finalizado e sem alteração.
    // SUPERADMIN: conferência da fixture.
    $relido = LaudoBiopsicossocial::withoutGlobalScopes()->findOrFail($antigo->id);
    expect($relido->estaFinalizado())->toBeTrue()->and($relido->modelo)->toBe('ses-sc-cipf-1.0');
});

it('UC-SSL-06 · o laudo sai como subsídio técnico, nunca como certificação da deficiência', function () {
    $laudo = sslIniciar($this);
    $props = sslProps($this, $laudo);
    expect($props['laudo']['aviso'])->toContain('Subsídio técnico')->toContain('Não é certificação da deficiência');
    sslComo($this, $this->medico);
    $id = sslSecao(sslProps($this, $laudo), 'medico')['id'];
    $this->from("/servico-social/laudos/{$laudo->id}")->put("/servico-social/laudos/{$laudo->id}/secoes/{$id}", ['texto' => 'Texto.'])->assertSessionHasNoErrors();
    expect(sslSecao(sslProps($this, $laudo), 'medico')['documento'])->toContain('Não é certificação da deficiência');
});

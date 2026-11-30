<?php

declare(strict_types=1);
// @covers-us US-DFIB-017
// Casos: memory/requisitos/Fisio/_telas/laudo-biopsicossocial.casos.md (UC-FBP-17..21)

use App\Contracts\Prontuario\ForneceAvaliacaoAssinada;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\DiagnosticoFibro\Entities\Avaliacao;
use Modules\DiagnosticoFibro\Services\DfibConfirmacao;
use Modules\DiagnosticoFibro\Services\DfibModos;
use Modules\DiagnosticoFibro\Tests\Support\DfibCenario as C;
use Modules\Fisio\Entities\LaudoBiopsicossocial;
use Modules\Fisio\Services\Laudo\LaudoBiopsicossocialDocumento;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-DFIB-017 (ADR 0458 D13 · Lei 15.176/2025): o laudo biopsicossocial do Fisio recebe, como
 * sugestão do rascunho, o critério, a data e os escores da avaliação ASSINADA, pelo contrato do núcleo
 * App\Contracts\Prontuario\ForneceAvaliacaoAssinada. A matriz IFBr-M e a conclusão ficam com a equipe.
 * A avaliação, o registro e a assinatura saem do código sob teste (rotas do médico); a fixture cria só
 * pacote, modo, CRM, contato e paciente. Tenant 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: lane MySQL.
 */
beforeEach(function () {
    if ($motivo = C::motivoDeSkip() ?? F::motivoDeSkip(['fisio_laudos_bps', 'fisio_laudos_bps_equipe'])) {
        $this->markTestSkipped($motivo);
    }
    if (! \Illuminate\Support\Facades\Schema::hasTable('dfib_assinaturas')) {
        $this->markTestSkipped('Exige a migration dfib_assinaturas (US-DFIB-012).');
    }
    F::configurar();
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    // Os dois pacotes no mesmo mock: o do Fisio para as duas; o do DiagnosticoFibro também (o modo decide).
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, [DfibModos::PACOTE, F::PACOTE], true) && in_array((int) $biz, [$this->b98, $this->b99], true));
    app()->instance(ModuleUtil::class, $fake);
    $modos = Mockery::mock(DfibModos::class)->makePartial();
    $modos->shouldReceive('planoCobrado')->andReturn(false);
    app()->instance(DfibModos::class, $modos);
    C::pesquisa($modos, $this->b98); // a 99 fica desligada

    $this->medico = $this->usuarioComPermissoes([DfibModos::PERMISSAO], $this->seededTenant());
    C::crm($this->b98, $this->medico->id);
    $this->fisio = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    $this->contato = F::contato($this->b98, $this->fisio->id);
    $this->paciente = F::paciente($this->b98, $this->fisio->id, ['contact_id' => $this->contato]);
    // SUPERADMIN: fixture grava a avaliação (respostas do paciente) na empresa do argumento.
    $this->avaliacao = Avaliacao::withoutGlobalScopes()->create(['business_id' => $this->b98, 'contact_id' => $this->contato, 'itens_paciente' => C::PACIENTE]);

    $this->registrarComoMedico = function (bool $assinar) {
        $this->actingAs($this->medico);
        session(['user.business_id' => $this->b98]);
        $url = "/diagnostico-fibro/avaliacoes/{$this->avaliacao->id}";
        $this->post("{$url}/registro", ['itens' => C::itens(), 'diferenciais' => C::diferenciais(), 'decisao' => 'concorda'])->assertSessionHasNoErrors();
        if ($assinar) {
            $this->post("{$url}/assinatura", ['confirmo' => true])->assertSessionHasNoErrors();
        }
        F::como($this, $this->fisio);
    };
    F::como($this, $this->fisio);
    $this->laudoId = (int) $this->postJson("/fisio/pacientes/{$this->paciente->id}/laudos-bps")->assertCreated()->json('id');
    $this->apoio = "/fisio/laudos-bps/{$this->laudoId}/apoio-diagnostico";
});

it('UC-FBP-17 · só avaliação assinada pré-preenche: registrada sem assinatura não aparece; assinada traz critério, escores e origem', function () {
    ($this->registrarComoMedico)(false);
    $this->getJson($this->apoio)->assertOk()->assertJsonPath('sugestao', null);
    $this->postJson($this->apoio, ['confirmo' => true])->assertStatus(422)->assertJsonValidationErrors('apoio_diagnostico');

    $this->actingAs($this->medico);
    session(['user.business_id' => $this->b98]);
    $this->post("/diagnostico-fibro/avaliacoes/{$this->avaliacao->id}/assinatura", ['confirmo' => true])->assertSessionHasNoErrors();
    F::como($this, $this->fisio);

    $s = $this->getJson($this->apoio)->assertOk()->json('sugestao');
    expect($s)->toMatchArray(['criterio' => 'ACR 2016', 'criterio_atendido' => true, 'decisao_medico' => 'concorda', 'versao_nucleo' => DfibConfirmacao::VERSAO_NUCLEO])
        ->and($s['escores'])->toEqual(['wpi' => 7, 'sss' => 6])
        ->and($s['medico'])->toEqual(['nome' => $this->medico->nome_exibicao, 'crm_numero' => '000000', 'crm_uf' => 'SC'])
        ->and($s['assinado_em'])->toStartWith(now()->format('Y-m-d'))
        // Nada da matriz IFBr-M nem da conclusão sai do módulo.
        ->and($s)->not->toHaveKey('matriz')->and($s)->not->toHaveKey('conclusao');
});

it('UC-FBP-18 · confirmar leva data, critério e escores; a matriz IFBr-M e a conclusão ficam vazias e seguem editáveis pela equipe', function () {
    ($this->registrarComoMedico)(true);
    $this->postJson($this->apoio, [])->assertStatus(422)->assertJsonValidationErrors('confirmo');
    $this->postJson($this->apoio, ['confirmo' => true])->assertOk()->assertJsonPath('diagnostico_acr_data', now()->format('Y-m-d'));

    $dados = (array) LaudoBiopsicossocial::query()->where('business_id', $this->b98)->findOrFail($this->laudoId)->dados;
    expect($dados['identificacao']['diagnostico_acr_data'])->toBe(now()->format('Y-m-d'))
        ->and($dados['apoio_diagnostico'])->toMatchArray(['criterio' => 'ACR 2016', 'confirmado_por' => $this->fisio->id])
        ->and($dados['apoio_diagnostico']['escores'])->toEqual(['wpi' => 7, 'sss' => 6])
        ->and($dados)->not->toHaveKey('matriz')
        ->and($dados)->not->toHaveKey('conclusao');

    // A equipe pontua e conclui pelo caminho de sempre; a sugestão não é sobrescrita.
    $this->putJson("/fisio/laudos-bps/{$this->laudoId}", ['conclusao' => ['barreiras' => false]])->assertOk();
    $dados = (array) LaudoBiopsicossocial::query()->where('business_id', $this->b98)->findOrFail($this->laudoId)->dados;
    expect($dados['conclusao'])->toEqual(['barreiras' => false])->and($dados['apoio_diagnostico']['criterio'])->toBe('ACR 2016');

    // Sem fisio.editar não confirma.
    $leitor = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant());
    F::como($this, $leitor);
    $this->postJson($this->apoio, ['confirmo' => true])->assertForbidden();
});

it('UC-FBP-19 · laudo finalizado não recebe sugestão', function () {
    ($this->registrarComoMedico)(true);
    // SUPERADMIN: estado inicial (laudo já finalizado) na 98; o trigger só barra quem já estava finalizado.
    LaudoBiopsicossocial::withoutGlobalScopes()->where('business_id', $this->b98)->whereKey($this->laudoId)
        ->update(['finalizado_em' => now(), 'finalizado_por' => $this->fisio->id]);

    $this->getJson($this->apoio)->assertOk()->assertJsonPath('sugestao', null);
    $this->postJson($this->apoio, ['confirmo' => true])->assertStatus(422)->assertJsonValidationErrors('laudo');
    expect((array) LaudoBiopsicossocial::query()->where('business_id', $this->b98)->findOrFail($this->laudoId)->dados)->not->toHaveKey('apoio_diagnostico');
});

it('UC-FBP-20 · a avaliação da 98 não aparece para a 99; com o módulo desligado nada sai', function () {
    ($this->registrarComoMedico)(true);
    $fonte = app(ForneceAvaliacaoAssinada::class);
    // Âncora positiva: na 98, a assinada aparece.
    expect($fonte->assinadaMaisRecente($this->b98, $this->contato))->not->toBeNull()
        ->and($fonte->assinadaMaisRecente($this->b99, $this->contato))->toBeNull();

    $fisio99 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededSupportClientTenant());
    F::como($this, $fisio99);
    $this->getJson($this->apoio)->assertNotFound();
    $this->postJson($this->apoio, ['confirmo' => true])->assertNotFound();
    $p99 = F::paciente($this->b99, $fisio99->id);
    $laudo99 = (int) $this->postJson("/fisio/pacientes/{$p99->id}/laudos-bps")->assertCreated()->json('id');
    $this->getJson("/fisio/laudos-bps/{$laudo99}/apoio-diagnostico")->assertOk()->assertJsonPath('sugestao', null);
});

it('UC-FBP-21 · os escores ficam no rascunho da equipe: o documento do laudo (o mesmo PDF da clínica e do portal) não os leva', function () {
    ($this->registrarComoMedico)(true);
    $this->postJson($this->apoio, ['confirmo' => true])->assertOk();
    $doc = LaudoBiopsicossocial::query()->where('business_id', $this->b98)->findOrFail($this->laudoId);
    // Âncora positiva: o rascunho guarda os escores.
    expect(json_encode($doc->dados))->toContain('"wpi":7');

    $impresso = app(LaudoBiopsicossocialDocumento::class)->montar($doc, $this->b98);
    $json = (string) json_encode($impresso);
    expect($impresso)->not->toHaveKey('apoio_diagnostico')
        ->and($json)->not->toContain('"wpi"')
        ->and($json)->not->toContain('"sss"')
        // A data do diagnóstico, campo oficial do modelo SES-SC, sai no documento.
        ->and($impresso['identificacao']['diagnostico_acr_data'])->toBe(now()->format('Y-m-d'));
});

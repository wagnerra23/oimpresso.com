<?php

declare(strict_types=1);
// @covers-us US-LC-016
// @covers-us US-LC-017
// @covers-us US-LC-018
// Cobre C3-07 (aba Comercialização do plano VivaFibro · ADR 0472) pelas rotas reais, ponta a
// ponta no servidor. A versão no navegador é e2e/c3-profissional-associacoes.spec.ts.

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\AssinaturaDocumento;
use Modules\LinhaCuidado\Entities\RegistroConselho;
use Modules\LinhaCuidado\Entities\VinculoProfissional;
use Modules\LinhaCuidado\Services\Assinatura\Drivers\AssinadorDeTeste;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\LinhaCuidado\Tests\Support\ProfissionaisFixtures as P;
use Modules\Nutricao\Entities\Registro;
use Modules\Nutricao\Services\NutricaoAcesso as N;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (! P::tabelasProntas()) {
        $this->markTestSkipped('Exige MySQL com as migrations do LinhaCuidado, do Nutricao e do Fisio (ADR 0358).');
    }
    config([
        'linhacuidado.conselho.exigir_conferencia' => true,
        'linhacuidado.conselho.driver' => 'teste',
        'linhacuidado.assinatura.driver' => 'teste',
    ]);
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    P::pacotes([N::PACOTE, LC::PACOTE], [$this->b98, $this->b99]);
});

it('C3-07 · UC-NUTP-06 · E2E: profissional entra, escolhe a associação, registra evolução e assina', function () {
    // A associação 99 convida a nutricionista que entra pela 98, monta a equipe e confere o CRN.
    $prof = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededTenant());
    $gestor = $this->usuarioComPermissoes([LC::PERMISSAO, LC::PERMISSAO_PROFISSIONAIS], $this->seededSupportClientTenant());
    P::como($this, $gestor);
    $this->post('/linha-cuidado/profissionais/vinculos', ['login' => $prof->username])->assertRedirect()->assertSessionHasNoErrors();
    // SUPERADMIN: leitura de conferência do teste.
    $vinculo = VinculoProfissional::withoutGlobalScopes()->where('origem_user_id', $prof->id)->firstOrFail();
    $prof99 = P::darPermissoes(User::query()->findOrFail($vinculo->user_id), [N::PERMISSAO]);
    $plano = P::plano($this->b99, (int) F::paciente($this->b99, (int) $gestor->id)->id);
    P::membro($plano, $prof99, 'nutricionista', 'CRN', '4321', 'SC');
    $this->post('/linha-cuidado/profissionais/registros', ['user_id' => $prof99->id, 'conselho' => 'CRN', 'numero' => '4321', 'uf' => 'SC'])
        ->assertRedirect()->assertSessionHasNoErrors();
    expect(RegistroConselho::query()->where('user_id', $prof99->id)->firstOrFail()->situacao)->toBe('ativo');

    // 1. A profissional entra com o login dela.
    P::como($this, $prof);
    // 2. Escolhe a associação no seletor de empresa.
    expect(collect($this->getJson('/profissional/empresas')->assertOk()->json('empresas'))->pluck('business_id')->all())->toContain($this->b99);
    $this->post("/profissional/empresas/{$this->b99}/entrar")->assertRedirect('/home');
    expect((int) auth()->id())->toBe((int) $prof99->id);

    // 3. Registra a evolução no prontuário do paciente da associação.
    $this->from("/nutricao/planos/{$plano->id}")
        ->post("/nutricao/planos/{$plano->id}/registros", ['tipo' => 'evolucao', 'texto' => 'Evolução fictícia: plano alimentar ajustado.'])
        ->assertRedirect()->assertSessionHasNoErrors();
    $registro = Registro::query()->where('plano_id', $plano->id)->firstOrFail();
    expect((int) $registro->business_id)->toBe($this->b99)->and((int) $registro->autor_id)->toBe((int) $prof99->id);

    // 4. Assina: baixa o documento exato e envia a assinatura do fornecedor.
    $url = "/assinaturas/nutricao-registro/{$registro->id}";
    $doc = $this->get("{$url}/documento")->assertOk()->assertHeader('Cache-Control')->getContent();
    expect($doc)->toContain('Evolução fictícia: plano alimentar ajustado.')->toContain('"crn":{"registro":"4321","uf":"SC"}');
    $this->from("/nutricao/planos/{$plano->id}")->post($url, ['assinatura' => base64_encode(AssinadorDeTeste::assinar($doc))])
        ->assertRedirect()->assertSessionHasNoErrors();
    $this->getJson($url)->assertOk()->assertJson(['situacao' => 'valida', 'versao' => 1]);
    $assinatura = AssinaturaDocumento::query()->where('alvo', 'nutricao-registro')->where('alvo_id', $registro->id)->firstOrFail();
    expect((int) $assinatura->business_id)->toBe($this->b99)
        ->and($assinatura->conselho)->toBe('CRN')
        ->and($assinatura->documento_hash)->toBe(hash('sha256', $doc));

    // A tela do prontuário mostra a assinatura do registro.
    $this->get("/nutricao/planos/{$plano->id}")->assertOk()->assertInertia(fn ($p) => $p
        ->component('Nutricao/Prontuario')
        ->where('registros.0.assinatura.situacao', 'valida')
        ->where('registros.0.assinatura.versao', 1));

    // Quem não escreveu o registro não assina por ele.
    $colega = $this->usuarioComPermissoes([N::PERMISSAO], $this->seededSupportClientTenant());
    P::membro($plano, $colega, 'nutricionista', 'CRN');
    P::registro($colega, 'CRN');
    P::como($this, $colega);
    $this->get("{$url}/documento")->assertForbidden();
});
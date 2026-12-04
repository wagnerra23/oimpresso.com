<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-011
// Cobre UC-JURAPP-00..06 (resources/js/Pages/Juridico/AppAutorizar.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * O próprio associado autoriza e revoga o advogado no app do paciente (US-JURIDICO-011 · LGPD art. 8º §5º, 18 IX e
 * 37). Mesma regra da equipe (Autorizacoes::validarEscolha); lista alfabética sem destaque (Lei 8.906/94 art. 1º II,
 * Provimento 205/2021); revogação vale na próxima requisição do advogado; o registro diz que foi o titular. O app
 * é o do NucleoPaciente (ADR 0485 D4): entra-se com o link + PIN + consentimento pelas rotas públicas reais.
 * Isolamento 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['jr_autorizacoes', 'lc_planos', 'np_pacientes', 'fisio_portal_devices'])) {
        $this->markTestSkipped($motivo);
    }
    if (! Schema::hasColumn('jr_autorizacoes', 'revogada_pelo_associado')) {
        $this->markTestSkipped('Migration 2026_12_04_000100 do Juridico não rodou.');
    }
    F::configurar();
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [F::PACOTE, JUR::PACOTE, LC::PACOTE]);

    $this->equipe = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededTenant());
    $this->equipe99 = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededSupportClientTenant());

    $this->advZeca = jrAppAdvogado($this, $this->b98, 'Zeca', '30001');
    $this->advAna = jrAppAdvogado($this, $this->b98, 'Ana', '30002');
    $this->advDesligado = jrAppAdvogado($this, $this->b98, 'Bruno', '30003', 'desligado');
    $this->adv99 = jrAppAdvogado($this, $this->b99, 'Carla', '99001');

    $this->pac = F::paciente($this->b98, (int) $this->equipe->id);
    $this->outro = F::paciente($this->b98, (int) $this->equipe->id);
    $this->pac99 = F::paciente($this->b99, (int) $this->equipe99->id);
    $this->plano = J::plano($this->b98, (int) $this->pac->id);
    $this->planoOutro = J::plano($this->b98, (int) $this->outro->id);
    $this->plano99 = J::plano($this->b99, (int) $this->pac99->id);
});

/** @return array{user: \App\User, perfil: Advogado} */
function jrAppAdvogado($t, int $biz, string $nome, string $oab, string $situacao = 'ativo'): array
{
    $business = $biz === $t->b98 ? $t->seededTenant() : $t->seededSupportClientTenant();
    $user = $t->usuarioComPermissoes([JUR::PERMISSAO], $business);
    DB::table('users')->where('id', $user->id)->update(['first_name' => $nome.' Fixture', 'last_name' => 'Adv']);
    $perfil = J::advogado($user->fresh(), $oab);
    if ($situacao !== 'ativo') {
        // SUPERADMIN: fixture desliga o perfil na empresa do teste.
        Advogado::withoutGlobalScopes()->whereKey($perfil->id)->update(['situacao' => $situacao]);
    }

    return ['user' => $user->fresh(), 'perfil' => $perfil->fresh() ?? $perfil];
}

/** Props da tela do Juridico no app (visita Inertia como o cliente manda, sem login). */
function jrAppProps($t, string $token): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->get('/juridico/p/'.$token, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $r->assertOk();
    $t->assertSame('Juridico/AppAutorizar', $r->json('component'), 'a rota do app deve renderizar a tela Juridico/AppAutorizar');

    return (array) $r->json('props');
}

/** Cartões do início do app do paciente (`/paciente/{token}`, dono NucleoPaciente). */
function jrAppCartoes($t, string $token): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->get('/paciente/'.$token, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $r->assertOk();
    $t->assertSame('inicio', $r->json('props.etapa'), 'o app tem de estar no início (PIN e consentimento dados)');

    return (array) $r->json('props.cartoes');
}

function jrAppAutorizar($t, string $token, array $extra = [])
{
    return $t->postJson("/juridico/p/{$token}/autorizacoes", array_merge([
        'advogado_id' => $t->advAna['perfil']->id, 'escopo' => ['dossie', 'cnis'],
    ], $extra));
}

it('UC-JURAPP-00 · o cartão "Meu advogado" só aparece com o pacote do Juridico e advogado ativo', function () {
    $token = F::portalPronto($this, $this->pac);
    $cartao = collect(jrAppCartoes($this, $token))->firstWhere('chave', 'juridico-autorizar');
    $this->assertNotNull($cartao, 'com pacote, plano aberto e advogado ativo o cartão tem de aparecer');
    $this->assertSame('/juridico/p/'.rawurlencode($token), $cartao['href'], 'o cartão leva à tela do Juridico com o mesmo token');

    // Sem advogado ativo (e sem autorização ativa): sem cartão.
    // SUPERADMIN: fixture desliga os perfis da empresa 98.
    Advogado::withoutGlobalScopes()->where('business_id', $this->b98)->update(['situacao' => 'desligado']);
    $this->assertNull(collect(jrAppCartoes($this, $token))->firstWhere('chave', 'juridico-autorizar'), 'sem advogado ativo não há cartão');

    // Sem o pacote do Juridico: sem cartão, e a tela não abre.
    // SUPERADMIN: idem — religa.
    Advogado::withoutGlobalScopes()->whereKey($this->advAna['perfil']->id)->update(['situacao' => 'ativo']);
    J::pacotes([$this->b98, $this->b99], [F::PACOTE, LC::PACOTE]);
    $this->assertNull(collect(jrAppCartoes($this, $token))->firstWhere('chave', 'juridico-autorizar'), 'sem o pacote do Juridico não há cartão');
    $this->assertSame('indisponivel', jrAppProps($this, $token)['erro'], 'sem o pacote a tela fica indisponível');
});

it('UC-JURAPP-01 · lista alfabética, só id, nome e OAB, só ativos da mesma associação, com o aviso fixo', function () {
    $this->assertSame('link_invalido', jrAppProps($this, 'token-que-nao-existe')['erro'], 'link inválido não mostra nada');

    $token = F::portalPronto($this, $this->pac);
    $props = jrAppProps($this, $token);
    $this->assertNull($props['erro'], 'com PIN e consentimento a tela abre');
    $this->assertSame('Você pode levar o seu dossiê a qualquer advogado. A associação não indica advogado.', $props['aviso'], 'aviso fixo da OAB');

    $ids = array_column($props['advogados'], 'id');
    $this->assertContains((int) $this->advAna['perfil']->id, $ids, 'advogado ativo da associação aparece');
    $this->assertContains((int) $this->advZeca['perfil']->id, $ids, 'advogado ativo da associação aparece');
    $this->assertNotContains((int) $this->advDesligado['perfil']->id, $ids, 'advogado desligado não aparece');
    $this->assertNotContains((int) $this->adv99['perfil']->id, $ids, 'advogado de outra associação não aparece');
    $this->assertLessThan(
        array_search((int) $this->advZeca['perfil']->id, $ids, true),
        array_search((int) $this->advAna['perfil']->id, $ids, true),
        'Ana vem antes de Zeca: ordem alfabética, não ordem de cadastro'
    );
    $nomes = array_column($props['advogados'], 'nome');
    $ordenados = $nomes;
    natcasesort($ordenados);
    $this->assertSame(array_values($ordenados), $nomes, 'a lista inteira está em ordem alfabética');
    foreach ($props['advogados'] as $a) {
        $this->assertSame(['id', 'nome', 'oab'], array_keys($a), 'cada advogado só com id, nome e OAB — sem foto, nota ou contagem');
    }
});

it('UC-JURAPP-02 · autorizar pelo app cria a autorização meio=app e o caso, com a mesma validação da equipe', function () {
    $token = F::portalPronto($this, $this->pac);

    jrAppAutorizar($this, $token, ['escopo' => []])->assertStatus(422)->assertJsonValidationErrors('escopo');
    jrAppAutorizar($this, $token, ['escopo' => ['prontuario_medico']])->assertStatus(422)->assertJsonValidationErrors('escopo.0');
    $this->assertSame(0, Autorizacao::withoutGlobalScopes()->where('paciente_id', $this->pac->id)->count(), 'validação falha não grava nada'); // SUPERADMIN: prova sem sessão.

    jrAppAutorizar($this, $token)->assertCreated();
    // SUPERADMIN: leitura da prova, filtrada pela empresa do teste.
    $a = Autorizacao::withoutGlobalScopes()->where('business_id', $this->b98)->where('paciente_id', $this->pac->id)->firstOrFail();
    $this->assertSame('app', $a->meio, 'concessão pelo próprio associado grava meio=app');
    $this->assertNull($a->registrada_por, 'sem intermediário: ninguém da equipe registrou');
    $this->assertSame(['dossie', 'cnis'], $a->escopo, 'escopo marcado pelo associado');
    $this->assertSame((int) $this->plano->id, (int) $a->plano_id, 'no plano aberto do próprio associado');
    $this->assertSame(1, Caso::withoutGlobalScopes()->where('autorizacao_id', $a->id)->count(), 'nasce o caso'); // SUPERADMIN: idem.

    // Mesmo advogado de novo: o MESMO erro da equipe.
    jrAppAutorizar($this, $token)->assertStatus(422)->assertJsonValidationErrors('advogado_id');
    $this->assertStringContainsString('já autorizou este advogado', (string) jrAppAutorizar($this, $token)->json('errors.advogado_id.0'), 'mensagem da regra única');

    // Desligado ou de outra associação: 404, nada gravado.
    jrAppAutorizar($this, $token, ['advogado_id' => $this->advDesligado['perfil']->id])->assertNotFound();
    $this->assertSame(1, Autorizacao::withoutGlobalScopes()->where('paciente_id', $this->pac->id)->count(), 'nada além da primeira'); // SUPERADMIN: idem.
});

it('UC-JURAPP-03 · cancelar pelo app corta o acesso do advogado na próxima requisição', function () {
    $token = F::portalPronto($this, $this->pac);
    jrAppAutorizar($this, $token)->assertCreated();
    $caso = Caso::withoutGlobalScopes()->where('business_id', $this->b98)->where('paciente_id', $this->pac->id)->firstOrFail(); // SUPERADMIN: prova.

    J::como($this, $this->advAna['user']);
    $this->get("/juridico/casos/{$caso->id}")->assertOk();
    auth()->logout();

    $autorizacao = Autorizacao::withoutGlobalScopes()->findOrFail($caso->autorizacao_id); // SUPERADMIN: prova.
    $this->postJson("/juridico/p/{$token}/autorizacoes/{$autorizacao->id}/revogar")->assertOk();
    $fresca = Autorizacao::withoutGlobalScopes()->findOrFail($autorizacao->id); // SUPERADMIN: prova.
    $this->assertNotNull($fresca->revogada_em, 'revogada');
    $this->assertTrue($fresca->revogada_pelo_associado, 'revogada pelo próprio associado');
    $this->assertNull($fresca->revogada_por, 'sem usuário da equipe');
    $this->assertSame([], jrAppProps($this, $token)['autorizacoes'], 'sai de "Quem pode ver o seu caso"');

    J::como($this, $this->advAna['user']);
    $this->get("/juridico/casos/{$caso->id}")->assertNotFound();
    auth()->logout();

    $this->postJson("/juridico/p/{$token}/autorizacoes/{$autorizacao->id}/revogar")->assertStatus(422)->assertJsonValidationErrors('autorizacao');
});

it('UC-JURAPP-04 · jr_acessos registra o associado como ator em conceder e revogar; a equipe como equipe', function () {
    $token = F::portalPronto($this, $this->pac);
    jrAppAutorizar($this, $token)->assertCreated();
    $a = Autorizacao::withoutGlobalScopes()->where('paciente_id', $this->pac->id)->firstOrFail(); // SUPERADMIN: prova.
    $this->postJson("/juridico/p/{$token}/autorizacoes/{$a->id}/revogar")->assertOk();

    // SUPERADMIN: leitura do registro, filtrada pela empresa do teste.
    $log = Acesso::withoutGlobalScopes()->where('business_id', $this->b98)->where('autorizacao_id', $a->id)->orderBy('id')->get();
    $this->assertSame(['autorizacao_concedida', 'autorizacao_revogada'], $log->pluck('acao')->all(), 'as duas ações registradas');
    foreach ($log as $l) {
        $this->assertNull($l->user_id, 'ação do titular, sem usuário do sistema');
        $this->assertSame('associado', $l->detalhes['ator'] ?? null, 'ator = associado');
        $this->assertSame((int) $this->pac->id, (int) ($l->detalhes['paciente_id'] ?? 0), 'o titular fica no registro');
    }

    // A equipe registra a outra escolha: ator = equipe, com o usuário.
    J::membro($this->plano, $this->equipe);
    J::como($this, $this->equipe);
    $this->from('/juridico/autorizacoes')->post('/juridico/autorizacoes', [
        'plano_id' => $this->plano->id, 'advogado_id' => $this->advZeca['perfil']->id, 'escopo' => ['dossie'],
        'meio' => 'termo_assinado', 'tipo' => 'outro', 'confirmo' => '1',
    ])->assertSessionHasNoErrors();
    $daEquipe = Acesso::query()->where('acao', 'autorizacao_concedida')->where('user_id', $this->equipe->id)->latest('id')->firstOrFail();
    $this->assertSame('equipe', $daEquipe->detalhes['ator'] ?? null, 'ator = equipe quando a equipe registra');

    // A equipe não registra como se fosse o próprio associado.
    $this->from('/juridico/autorizacoes')->post('/juridico/autorizacoes', [
        'plano_id' => $this->plano->id, 'advogado_id' => $this->advAna['perfil']->id, 'escopo' => ['dossie'],
        'meio' => 'app', 'tipo' => 'outro', 'confirmo' => '1',
    ])->assertSessionHasErrors('meio');
});

it('UC-JURAPP-05 · o associado só vê e cancela as próprias autorizações', function () {
    $tokenOutro = F::portalPronto($this, $this->outro);
    jrAppAutorizar($this, $tokenOutro)->assertCreated();
    $doOutro = Autorizacao::withoutGlobalScopes()->where('paciente_id', $this->outro->id)->firstOrFail(); // SUPERADMIN: prova.

    $token = F::portalPronto($this, $this->pac);
    $this->assertSame([], jrAppProps($this, $token)['autorizacoes'], 'a autorização do outro associado não aparece');
    $this->postJson("/juridico/p/{$token}/autorizacoes/{$doOutro->id}/revogar")->assertNotFound();
    $this->assertNull(Autorizacao::withoutGlobalScopes()->findOrFail($doOutro->id)->revogada_em, 'nada muda na do outro'); // SUPERADMIN: prova.
});

it('UC-JURAPP-06 · isolamento 98 × 99: advogado e autorização da outra empresa dão 404', function () {
    $token99 = F::portalPronto($this, $this->pac99);
    $this->postJson("/juridico/p/{$token99}/autorizacoes", ['advogado_id' => $this->adv99['perfil']->id, 'escopo' => ['cnis']])->assertCreated();
    $de99 = Autorizacao::withoutGlobalScopes()->where('business_id', $this->b99)->firstOrFail(); // SUPERADMIN: prova.

    $token = F::portalPronto($this, $this->pac);
    $props = jrAppProps($this, $token);
    $this->assertNotContains((int) $this->adv99['perfil']->id, array_column($props['advogados'], 'id'), 'a tela da 98 não lista advogado da 99');
    jrAppAutorizar($this, $token, ['advogado_id' => $this->adv99['perfil']->id])->assertNotFound();
    $this->postJson("/juridico/p/{$token}/autorizacoes/{$de99->id}/revogar")->assertNotFound();
    $this->assertNull(Autorizacao::withoutGlobalScopes()->findOrFail($de99->id)->revogada_em, 'a da 99 continua ativa'); // SUPERADMIN: prova.
    $this->assertSame(0, Autorizacao::withoutGlobalScopes()->where('business_id', $this->b98)->count(), 'nada gravado na 98'); // SUPERADMIN: prova.
});

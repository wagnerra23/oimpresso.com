<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-011
// @covers-us US-JURIDICO-007
// Cobre UC-JURP-01..07 (resources/js/Pages/Juridico/Public/MeuAdvogado.casos.md) e UC-JURC-10 (CasoDoAssociado.casos.md).

use App\Contracts\Atendimento\AvisaClienteWhatsapp;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\PedidoAviso;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Services\AvisosDePrazo;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Services\Portal\CartaoMeuAdvogado;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\ExtensoesDoPortal;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * "Meu advogado" no app do paciente (US-JURIDICO-011) e o aviso de prazo pelo WhatsApp (US-JURIDICO-007).
 *
 * O próprio associado escolhe o advogado, marca o que ele vê e revoga, com as mesmas regras da equipe
 * (Autorizacoes): lista alfabética só com nome e OAB, confirmação de que a escolha é dele, revogar corta o acesso
 * na próxima requisição. O aviso só sai para quem pediu, uma vez por prazo, sem a descrição do prazo na mensagem.
 * Portões do app do NucleoPaciente (token e PIN). Isolamento 98 × 99 (ADR 0358). Hoje = quarta 09/12/2026.
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['jr_pedidos_aviso', 'jr_avisos_prazo', 'lc_planos', 'np_pacientes', 'fisio_portal_tokens'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Carbon::setTestNow('2026-12-09 08:00:00');
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE, LC::PACOTE, F::PACOTE]);

    $this->advA = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->advB = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->adv99 = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededSupportClientTenant());
    $this->equipe = $this->usuarioComPermissoes([JUR::PERMISSAO_AUTORIZAR, LC::PERMISSAO], $this->seededTenant());
    $this->perfilA = J::advogado($this->advA, '20001');
    $this->perfilB = J::advogado($this->advB, '10001');
    $this->perfil99 = J::advogado($this->adv99, '90001');

    $this->pac = F::paciente($this->b98, (int) $this->equipe->id);
    $this->plano = J::plano($this->b98, (int) $this->pac->id);
    $this->outro = F::paciente($this->b98, (int) $this->equipe->id);
    $this->planoOutro = J::plano($this->b98, (int) $this->outro->id);

    $GLOBALS['jr_avisos_enviados'] = [];
    app()->instance(AvisaClienteWhatsapp::class, new class implements AvisaClienteWhatsapp
    {
        public function avisar(int $businessId, int $contactId, string $texto): array
        {
            $GLOBALS['jr_avisos_enviados'][] = ['business_id' => $businessId, 'contact_id' => $contactId, 'texto' => $texto];

            return ['enviado' => true, 'motivo' => null];
        }
    });
});

afterEach(fn () => Carbon::setTestNow());

/** Token do app com o PIN aceito pela rota pública do app. */
function jrAppToken($t, $paciente): string
{
    $g = F::emitirPortal($paciente);
    $t->postJson('/fisio/p/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();

    return $g['token'];
}

/** Props da tela pública (visita Inertia, sem login). */
function jrAppProps($t, string $token): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->get('/juridico/p/'.$token, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $r->assertOk();
    expect($r->json('component'))->toBe('Juridico/Public/MeuAdvogado');

    return (array) $r->json('props');
}

function jrAppAutorizar($t, string $token, array $extra = [])
{
    return $t->postJson("/juridico/p/{$token}/autorizacoes", array_merge([
        'advogado_id' => $t->perfilA->id, 'escopo' => ['dossie', 'cnis'], 'tipo' => 'aposentadoria_pcd', 'confirmo' => true,
    ], $extra));
}

function jrAppCaso($t): Caso
{
    // SUPERADMIN: leitura do teste, na empresa 98.
    return Caso::withoutGlobalScopes()->where('business_id', $t->b98)->where('plano_id', $t->plano->id)->latest('id')->firstOrFail();
}

it('UC-JURP-01 · o cartão "Meu advogado" entra no app só com os pacotes e um plano de cuidado aberto', function () {
    $token = jrAppToken($this, $this->pac);
    $paciente = Paciente::withoutGlobalScopes()->findOrFail($this->pac->id);

    expect(config('nucleopaciente.portal_extensoes'))->toContain(CartaoMeuAdvogado::class);
    $cartao = collect(app(ExtensoesDoPortal::class)->cartoes($paciente, $token))->firstWhere('chave', 'juridico-advogado');
    expect($cartao)->not->toBeNull()
        ->and($cartao['href'])->toBe('/juridico/p/'.rawurlencode($token))
        ->and($cartao['alerta'])->toBeFalse();

    // Sem o pacote do Jurídico, ou no modo escritório: o cartão some e a tela fica indisponível.
    J::pacotes([$this->b98, $this->b99], [LC::PACOTE, F::PACOTE]);
    expect(app(CartaoMeuAdvogado::class)->cartao($paciente, $token))->toBeNull();
    expect(jrAppProps($this, $token)['erro'])->toBe('indisponivel');
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE, LC::PACOTE, F::PACOTE, JUR::PACOTE_ESCRITORIO]);
    expect(app(CartaoMeuAdvogado::class)->cartao($paciente, $token))->toBeNull();
});

it('UC-JURP-02 · sem PIN ou com link inválido nada aparece; com PIN, advogados da associação em ordem alfabética, só nome e OAB', function () {
    $g = F::emitirPortal($this->pac);
    $props = jrAppProps($this, $g['token']);
    expect($props['erro'])->toBe('pin_pendente')->and($props)->not->toHaveKey('advogados');
    expect(jrAppProps($this, 'invalido.abc')['erro'])->toBe('link_invalido');
    $this->postJson('/juridico/p/'.$g['token'].'/autorizacoes', ['advogado_id' => $this->perfilA->id, 'escopo' => ['dossie'], 'tipo' => 'bpc', 'confirmo' => true])->assertForbidden();

    $token = jrAppToken($this, $this->pac);
    $props = jrAppProps($this, $token);
    expect($props['erro'])->toBeNull();
    $ids = array_column($props['advogados'], 'id');
    expect($ids)->toContain((int) $this->perfilA->id)->toContain((int) $this->perfilB->id)->not->toContain((int) $this->perfil99->id);
    $nomes = array_column($props['advogados'], 'nome');
    $ordenados = $nomes;
    natcasesort($ordenados);
    expect($nomes)->toBe(array_values($ordenados));
    foreach ($props['advogados'] as $a) {
        expect(array_keys($a))->toBe(['id', 'nome', 'oab']);
    }
    expect($props['aviso'])->toContain('levar a qualquer advogado');
});

it('UC-JURP-03 · o associado autoriza no app: exige a confirmação dele; nasce o caso, sem usuário da equipe, e o advogado vê', function () {
    $token = jrAppToken($this, $this->pac);
    jrAppAutorizar($this, $token, ['confirmo' => false])->assertStatus(422)->assertJsonValidationErrors('confirmo');
    jrAppAutorizar($this, $token, ['escopo' => ['prontuario_medico']])->assertStatus(422);
    jrAppAutorizar($this, $token, ['advogado_id' => $this->perfil99->id])->assertNotFound();
    // SUPERADMIN: leitura do teste.
    expect(Autorizacao::withoutGlobalScopes()->where('plano_id', $this->plano->id)->count())->toBe(0);

    jrAppAutorizar($this, $token)->assertCreated();
    // SUPERADMIN: idem.
    $aut = Autorizacao::withoutGlobalScopes()->where('plano_id', $this->plano->id)->firstOrFail();
    expect($aut->meio)->toBe(Autorizacao::MEIO_APP)
        ->and($aut->registrada_por)->toBeNull()
        ->and((int) $aut->paciente_id)->toBe((int) $this->pac->id)
        ->and($aut->escopo)->toBe(['dossie', 'cnis']);
    $caso = jrAppCaso($this);
    // SUPERADMIN: idem.
    $registro = Acesso::withoutGlobalScopes()->where('autorizacao_id', $aut->id)->where('acao', 'autorizacao_concedida')->firstOrFail();
    expect($registro->user_id)->toBeNull()->and($registro->detalhes['por'] ?? null)->toBe('associado');

    jrAppAutorizar($this, $token)->assertStatus(422)->assertJsonValidationErrors('advogado_id');

    J::como($this, $this->advA);
    $this->get("/juridico/casos/{$caso->id}")->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('caso.meio', (string) config('juridico.meio_app')));
});

it('UC-JURP-04 · o associado revoga no app: o advogado perde o caso na hora; autorização de outro plano dá 404', function () {
    $token = jrAppToken($this, $this->pac);
    jrAppAutorizar($this, $token)->assertCreated();
    $caso = jrAppCaso($this);

    // A autorização do outro associado (mesma empresa) não se revoga por este link.
    $tokenOutro = jrAppToken($this, $this->outro);
    jrAppAutorizar($this, $tokenOutro, ['advogado_id' => $this->perfilB->id])->assertCreated();
    // SUPERADMIN: leitura do teste.
    $doOutro = Autorizacao::withoutGlobalScopes()->where('plano_id', $this->planoOutro->id)->firstOrFail();
    $this->postJson("/juridico/p/{$token}/autorizacoes/{$doOutro->id}/revogar")->assertNotFound();
    expect($doOutro->fresh()->revogada_em)->toBeNull();

    $this->postJson("/juridico/p/{$token}/autorizacoes/{$caso->autorizacao_id}/revogar", ['motivo' => 'mudei de ideia'])->assertOk();
    // SUPERADMIN: idem.
    $aut = Autorizacao::withoutGlobalScopes()->findOrFail($caso->autorizacao_id);
    expect($aut->revogada_em)->not->toBeNull()->and($aut->revogada_por)->toBeNull();
    $this->postJson("/juridico/p/{$token}/autorizacoes/{$aut->id}/revogar")->assertStatus(422);

    J::como($this, $this->advA);
    $this->get("/juridico/casos/{$caso->id}")->assertNotFound();
    expect(jrAppProps($this, $token)['autorizacoes'][0]['revogada_em'])->not->toBeNull();
});

it('UC-JURP-05 · UC-JURC-10 · o associado pede e cancela o aviso das datas; o advogado vê que ele pediu e pode marcar o prazo', function () {
    $token = jrAppToken($this, $this->pac);
    jrAppAutorizar($this, $token)->assertCreated();
    $caso = jrAppCaso($this);

    $this->postJson("/juridico/p/{$token}/autorizacoes/{$caso->autorizacao_id}/aviso", ['quero' => true])->assertOk();
    $this->postJson("/juridico/p/{$token}/autorizacoes/{$caso->autorizacao_id}/aviso", ['quero' => true])->assertOk();
    // SUPERADMIN: leitura do teste.
    expect(PedidoAviso::withoutGlobalScopes()->where('caso_id', $caso->id)->ativos()->count())->toBe(1);
    expect(jrAppProps($this, $token)['autorizacoes'][0]['aviso_pedido'])->toBeTrue();

    J::como($this, $this->advA);
    $this->get("/juridico/casos/{$caso->id}")->assertOk()
        ->assertInertia(fn (AssertableInertia $p) => $p->where('caso.aviso_pedido', true)->has('avisos_associado', 3));
    auth()->logout();

    $this->postJson("/juridico/p/{$token}/autorizacoes/{$caso->autorizacao_id}/aviso", ['quero' => false])->assertOk();
    expect(PedidoAviso::withoutGlobalScopes()->where('caso_id', $caso->id)->ativos()->count())->toBe(0)
        ->and(PedidoAviso::withoutGlobalScopes()->where('caso_id', $caso->id)->count())->toBe(1);
    expect(fn () => PedidoAviso::withoutGlobalScopes()->where('caso_id', $caso->id)->firstOrFail()->delete())->toThrow(LogicException::class);
});

it('UC-JURP-06 · aviso de prazo: só para quem pediu, só prazo marcado e não cumprido, uma vez, sem a descrição do prazo', function () {
    $token = jrAppToken($this, $this->pac);
    jrAppAutorizar($this, $token)->assertCreated();
    $caso = jrAppCaso($this);

    J::como($this, $this->advA);
    $this->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/prazos", [
        'tipo' => 'administrativo', 'descricao' => 'Estratégia: pedir perícia complementar', 'inicio' => '2026-12-01', 'dias' => 10,
        'aviso_associado' => 'pericia', 'levar' => 'documento com foto e laudos recentes',
    ])->assertRedirect()->assertSessionHasNoErrors();
    // SUPERADMIN: leitura do teste.
    $marcado = Prazo::withoutGlobalScopes()->where('caso_id', $caso->id)->firstOrFail();
    expect($marcado->aviso_associado)->toBe('pericia')->and($marcado->vence_em->toDateString())->toBe('2026-12-11');
    $this->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/prazos", [
        'tipo' => 'administrativo', 'descricao' => 'Sem aviso', 'inicio' => '2026-12-01', 'dias' => 10,
    ])->assertSessionHasNoErrors();
    $this->post("/juridico/casos/{$caso->id}/prazos", ['tipo' => 'administrativo', 'descricao' => 'x', 'inicio' => '2026-12-01', 'dias' => 10, 'aviso_associado' => 'consulta'])
        ->assertSessionHasErrors('aviso_associado');
    auth()->logout();

    // Sem o pedido do associado: nada sai.
    $this->artisan('juridico:avisar-prazos', ['--data' => '2026-12-09'])->assertSuccessful();
    expect($GLOBALS['jr_avisos_enviados'])->toBe([]);

    $this->postJson("/juridico/p/{$token}/autorizacoes/{$caso->autorizacao_id}/aviso", ['quero' => true])->assertOk();
    $this->artisan('juridico:avisar-prazos', ['--data' => '2026-12-08'])->assertSuccessful(); // vence em 3 dias: ainda não
    expect($GLOBALS['jr_avisos_enviados'])->toBe([]);

    $this->artisan('juridico:avisar-prazos', ['--data' => '2026-12-09'])->assertSuccessful();
    $this->artisan('juridico:avisar-prazos', ['--data' => '2026-12-09'])->assertSuccessful();
    expect($GLOBALS['jr_avisos_enviados'])->toHaveCount(1);
    $aviso = $GLOBALS['jr_avisos_enviados'][0];
    expect($aviso['business_id'])->toBe($this->b98)
        ->and($aviso['contact_id'])->toBe((int) $this->pac->contact_id)
        ->and($aviso['texto'])->toBe(AvisosDePrazo::texto((string) DB::table('business')->where('id', $this->b98)->value('name'), $marcado))
        ->and($aviso['texto'])->toContain('Perícia em 11/12/2026')->toContain('documento com foto')
        ->not->toContain('Estratégia')->not->toContain('aposentadoria')->not->toContain('OAB');
    expect(DB::table('jr_avisos_prazo')->where('prazo_id', $marcado->id)->value('resultado'))->toBe('enviado');
    // SUPERADMIN: leitura do teste.
    expect(Acesso::withoutGlobalScopes()->where('caso_id', $caso->id)->where('acao', 'aviso_prazo')->count())->toBe(1);
});

it('UC-JURP-07 · revogada a autorização ou cumprido o prazo, o aviso não sai; a 99 nunca recebe aviso da 98', function () {
    $token = jrAppToken($this, $this->pac);
    jrAppAutorizar($this, $token)->assertCreated();
    $caso = jrAppCaso($this);
    $this->postJson("/juridico/p/{$token}/autorizacoes/{$caso->autorizacao_id}/aviso", ['quero' => true])->assertOk();
    // SUPERADMIN: fixture grava na 98.
    $cumprido = Prazo::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'caso_id' => $caso->id, 'tipo' => 'administrativo', 'descricao' => 'cumprido', 'inicio' => '2026-12-02',
        'dias' => 10, 'contagem' => 'corridos', 'vence_em' => '2026-12-11', 'aviso_associado' => 'recurso', 'cumprido_em' => now(), 'created_by' => $this->advA->id,
    ]);
    // SUPERADMIN: idem.
    $aberto = Prazo::withoutGlobalScopes()->create([
        'business_id' => $this->b98, 'caso_id' => $caso->id, 'tipo' => 'administrativo', 'descricao' => 'aberto', 'inicio' => '2026-12-02',
        'dias' => 10, 'contagem' => 'corridos', 'vence_em' => '2026-12-11', 'aviso_associado' => 'audiencia', 'created_by' => $this->advA->id,
    ]);
    $this->postJson("/juridico/p/{$token}/autorizacoes/{$caso->autorizacao_id}/revogar")->assertOk();
    $this->postJson("/juridico/p/{$token}/autorizacoes/{$caso->autorizacao_id}/aviso", ['quero' => true])->assertStatus(409);

    $this->artisan('juridico:avisar-prazos', ['--data' => '2026-12-09'])->assertSuccessful();
    expect($GLOBALS['jr_avisos_enviados'])->toBe([])
        ->and(DB::table('jr_avisos_prazo')->whereIn('prazo_id', [$cumprido->id, $aberto->id])->count())->toBe(0);

    // O link da 98 não lista nem autoriza advogado da 99.
    jrAppAutorizar($this, $token, ['advogado_id' => $this->perfil99->id])->assertNotFound();
});

it('UC-JURP-08 · o aviso sai também na véspera, dizendo "amanhã", uma vez por antecedência', function () {
    expect(AvisosDePrazo::antecedencias())->toBe([2, 1]);
    $token = jrAppToken($this, $this->pac);
    jrAppAutorizar($this, $token)->assertCreated();
    $caso = jrAppCaso($this);

    J::como($this, $this->advA);
    $this->from("/juridico/casos/{$caso->id}")->post("/juridico/casos/{$caso->id}/prazos", [
        'tipo' => 'administrativo', 'descricao' => 'Perícia marcada', 'inicio' => '2026-12-01', 'dias' => 10,
        'aviso_associado' => 'pericia', 'levar' => 'laudos recentes',
    ])->assertSessionHasNoErrors();
    auth()->logout();
    $this->postJson("/juridico/p/{$token}/autorizacoes/{$caso->autorizacao_id}/aviso", ['quero' => true])->assertOk();
    // SUPERADMIN: leitura do teste.
    $prazo = Prazo::withoutGlobalScopes()->where('caso_id', $caso->id)->firstOrFail();

    $this->artisan('juridico:avisar-prazos', ['--data' => '2026-12-09'])->assertSuccessful(); // 2 dias antes
    $this->artisan('juridico:avisar-prazos', ['--data' => '2026-12-10'])->assertSuccessful(); // véspera
    $this->artisan('juridico:avisar-prazos', ['--data' => '2026-12-10'])->assertSuccessful(); // repetido: nada
    $this->artisan('juridico:avisar-prazos', ['--data' => '2026-12-11'])->assertSuccessful(); // no dia: nada

    expect($GLOBALS['jr_avisos_enviados'])->toHaveCount(2);
    [$doisDias, $vespera] = $GLOBALS['jr_avisos_enviados'];
    expect($doisDias['texto'])->toContain('Perícia em 11/12/2026')->not->toContain('amanhã')
        ->and($vespera['texto'])->toContain('Perícia amanhã, 11/12/2026')->toContain('laudos recentes')
        ->and(DB::table('jr_avisos_prazo')->where('prazo_id', $prazo->id)->orderByDesc('dias_antes')->pluck('dias_antes')->map('intval')->all())->toBe([2, 1]);
});

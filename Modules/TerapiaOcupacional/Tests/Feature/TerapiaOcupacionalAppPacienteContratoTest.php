<?php

declare(strict_types=1);
// @covers-us US-TO-004
// @covers-us US-TO-005
// @covers-us US-NP-016
// Cobre UC-TOD-01..06 (resources/js/Pages/TerapiaOcupacional/Public/Diario.casos.md) e UC-FPP-70 (Modules/Fisio/.../Public/Portal.casos.md).

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia;
use Modules\Fisio\Services\Whatsapp\EnvioWhatsappFisio;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso as LC;
use Modules\TerapiaOcupacional\Entities\PacingAlerta;
use Modules\TerapiaOcupacional\Entities\PacingRegistro;
use Modules\TerapiaOcupacional\Entities\Registro;
use Modules\TerapiaOcupacional\Entities\TermoEvento;
use Modules\TerapiaOcupacional\Services\TerapiaOcupacionalAcesso as TO;
use Modules\Whatsapp\Entities\WhatsappBusinessPhone;
use Modules\Whatsapp\Jobs\SendWhatsappMessageJob;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * App do paciente da TO (US-TO-004/005): cartão no portal do Fisio, termo de telessaúde (Res. COFFITO
 * 619/2025) aceito no app e diário de pacing com alerta de pico seguido de queda. Mesmos portões do portal
 * (token, PIN, consentimento) + pacotes e plano com TO. Hoje = quarta 14/10/2026. ⚠️ SKIP em SQLite.
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['fisio_portal_devices', 'to_termos', 'to_pacing_registros', 'lc_planos'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Carbon::setTestNow('2026-10-14 10:00:00');
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    toAPacotes($this, [F::PACOTE, TO::PACOTE, LC::PACOTE]);

    $this->to = $this->usuarioComPermissoes([TO::PERMISSAO, F::PERM_ACESSO], $this->seededTenant());
    $this->p = F::paciente($this->b98, (int) $this->to->id);
    $this->outro = F::paciente($this->b98, (int) $this->to->id);
    $this->plano = toAPlano($this->b98, (int) $this->p->id, $this->to, 'terapeuta_ocupacional');
    // O outro paciente tem plano, mas só com fisioterapeuta: sem TO, sem cartão nem diário.
    toAPlano($this->b98, (int) $this->outro->id, $this->to, 'fisioterapeuta');
});

afterEach(fn () => Carbon::setTestNow());

function toAPacotes($t, array $pacotes): void
{
    $GLOBALS['to_app_pacotes'] = $pacotes;
    $fake = Mockery::mock(ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $GLOBALS['to_app_pacotes'], true) && in_array((int) $biz, [$t->b98, $t->b99], true));
    app()->instance(ModuleUtil::class, $fake);
}

function toAPlano(int $biz, int $pacienteId, $user, string $papel): Plano
{
    // SUPERADMIN: fixture grava na empresa do teste; o alcance é provado nos asserts.
    $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $biz, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);
    // SUPERADMIN: idem.
    $plano = Plano::withoutGlobalScopes()->create([
        'business_id' => $biz, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pacienteId,
        'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => '2026-09-01',
    ]);
    // SUPERADMIN: idem.
    Membro::withoutGlobalScopes()->create([
        'business_id' => $biz, 'plano_id' => $plano->id, 'tipo' => 'profissional', 'papel' => $papel, 'user_id' => $user->id,
        'conselho' => 'CREFITO', 'registro' => '12345-TO', 'uf' => 'SC', 'entrou_em' => '2026-09-01',
    ]);

    return $plano;
}

function toAComo($t, $user): void
{
    $t->actingAs($user);
    session(['user.business_id' => (int) $user->business_id]);
}

/** Props da tela pública da TO (visita Inertia, sem auth). */
function toAProps($t, string $token): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $t->get('/terapia-ocupacional/p/'.$token, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    $r->assertOk();
    expect($r->json('component'))->toBe('TerapiaOcupacional/Public/Diario');

    return (array) $r->json('props');
}

/** TO emite o termo (staff) e o paciente aceita no app; devolve o token do portal pronto. */
function toATermoAceito($t, array $modalidades = ['tele_sincrona', 'tele_assincrona']): string
{
    toAComo($t, $t->to);
    $t->post("/terapia-ocupacional/planos/{$t->plano->id}/termo", ['modalidades' => $modalidades])->assertRedirect()->assertSessionHasNoErrors();
    auth()->logout();
    $token = F::portalPronto($t, $t->p);
    $t->postJson("/terapia-ocupacional/p/{$token}/termo", ['acao' => 'aceitar', 'nome' => 'Ana Fixture', 'papel' => 'paciente'])->assertCreated();

    return $token;
}

function toALancar($t, string $token, string $dia, string $periodo, int $energia, int $dor, int $blocos)
{
    return $t->postJson("/terapia-ocupacional/p/{$token}/pacing", ['dia' => $dia, 'periodo' => $periodo, 'energia' => $energia, 'dor' => $dor, 'blocos' => $blocos]);
}

/** EnvioWhatsappFisio falso: canal, consentimento e telefone conforme o cenário; o dia da clínica é o do relógio do teste. */
function toAWhatsapp(bool $canal, bool $consentimento = true): void
{
    $fake = Mockery::mock(EnvioWhatsappFisio::class);
    $fake->shouldReceive('hoje')->andReturnUsing(fn () => now()->toDateString());
    $tel = null;
    if ($canal) {
        $tel = new WhatsappBusinessPhone();
        $tel->id = 4242;
    }
    $fake->shouldReceive('canalAtivo')->andReturn($tel);
    $fake->shouldReceive('consentimentoVigente')->andReturn($consentimento);
    $fake->shouldReceive('telefoneDoPaciente')->andReturn('5548999990000');
    $fake->shouldReceive('primeiroNome')->andReturn('Ana');
    $fake->shouldReceive('nomeDaClinica')->andReturn('Clínica Fixture');
    $fake->shouldReceive('reservar')->andReturn(['saida' => now(), 'dados' => true]);
    app()->instance(EnvioWhatsappFisio::class, $fake);
}
it('UC-TOD-01 · UC-FPP-70 · o portal do Fisio mostra o cartão do diário só para paciente com TO no plano e com os pacotes', function () {
    $token = F::portalPronto($this, $this->p);
    $cartoes = F::portalProps($this, $token)['extensoes'];
    expect(array_column($cartoes, 'chave'))->toBe(['to-pacing'])
        ->and($cartoes[0]['href'])->toBe('/terapia-ocupacional/p/'.rawurlencode($token));

    // Paciente sem TO na equipe: nenhum cartão. Sem o pacote da TO: nenhum cartão.
    $outro = F::portalPronto($this, $this->outro);
    expect(F::portalProps($this, $outro)['extensoes'])->toBe([]);
    toAPacotes($this, [F::PACOTE, LC::PACOTE]);
    expect(F::portalProps($this, $token)['extensoes'])->toBe([]);
});

it('UC-TOD-02 · a tela da TO no app tem os portões do portal: link, PIN, consentimento e plano com TO', function () {
    expect(toAProps($this, 'token-que-nao-existe')['erro'])->toBe('link_invalido');

    $g = F::emitirPortal($this->p);
    expect(toAProps($this, $g['token'])['erro'])->toBe('pin_pendente');            // sem PIN
    $this->postJson('/fisio/p/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
    expect(toAProps($this, $g['token'])['erro'])->toBe('consentimento_pendente');  // sem teleatendimento
    $this->postJson('/fisio/p/'.$g['token'].'/consentimentos', ['purpose' => 'teleatendimento', 'aceito' => true])->assertCreated();
    $props = toAProps($this, $g['token']);
    expect($props['erro'])->toBeNull()->and($props['termo'])->toBeNull();

    // Sem termo aceito o diário não grava (telemonitoramento exige consentimento · Res. COFFITO 619/2025).
    toALancar($this, $g['token'], '2026-10-14', 'manha', 6, 4, 2)->assertForbidden()->assertJson(['erro' => 'termo_pendente']);

    // Paciente cujo plano não tem TO: indisponível.
    $outro = F::portalPronto($this, $this->outro);
    expect(toAProps($this, $outro)['erro'])->toBe('indisponivel');
    expect(PacingRegistro::withoutGlobalScopes()->count())->toBe(0); // SUPERADMIN: nada gravou.
});

it('UC-TOD-03 · termo de telessaúde: a TO emite, o paciente aceita no app e o atendimento remoto passa a valer', function () {
    // Sem termo, evolução por telessaúde é recusada; presencial segue normal.
    toAComo($this, $this->to);
    $url = "/terapia-ocupacional/planos/{$this->plano->id}/registros";
    $this->from("/terapia-ocupacional/planos/{$this->plano->id}")->post($url, ['tipo' => 'evolucao', 'texto' => 'Teleconsulta', 'modalidade' => 'tele_sincrona'])
        ->assertSessionHasErrors('modalidade');
    $this->post($url, ['tipo' => 'evolucao', 'texto' => 'Sessão presencial'])->assertSessionHasNoErrors();

    $token = toATermoAceito($this);
    $props = toAProps($this, $token);
    expect($props['termo']['situacao'])->toBe('aceito')
        ->and($props['termo']['norma'])->toBe('Res. COFFITO nº 619/2025')
        ->and($props['termo']['texto'])->toContain('619/2025')->not->toContain('516/2020');
    $evento = TermoEvento::withoutGlobalScopes()->latest('id')->firstOrFail(); // SUPERADMIN: conferência do aceite.
    expect($evento->tipo)->toBe('aceite')->and($evento->nome)->toBe('Ana Fixture')->and(strlen($evento->hash))->toBe(64)
        ->and((int) $evento->business_id)->toBe($this->b98);

    toAComo($this, $this->to);
    $this->post($url, ['tipo' => 'evolucao', 'texto' => 'Teleconsulta de acompanhamento', 'modalidade' => 'tele_sincrona'])->assertSessionHasNoErrors();
    $tele = Registro::query()->where('plano_id', $this->plano->id)->where('modalidade', 'tele_sincrona')->firstOrFail();
    expect($tele->termo_id)->not->toBeNull()->and($tele->assinaturaConfere())->toBeTrue();
    $this->get("/terapia-ocupacional/planos/{$this->plano->id}")->assertInertia(fn (AssertableInertia $p) => $p
        ->where('termo.situacao', 'aceito')->where('registros.0.modalidade', 'tele_sincrona'));

    // O paciente revoga: novo atendimento remoto volta a ser recusado.
    auth()->logout();
    $this->postJson("/terapia-ocupacional/p/{$token}/termo", ['acao' => 'revogar', 'nome' => 'Ana Fixture', 'papel' => 'paciente'])->assertCreated();
    toAComo($this, $this->to);
    $this->from("/terapia-ocupacional/planos/{$this->plano->id}")->post($url, ['tipo' => 'evolucao', 'texto' => 'Outra teleconsulta', 'modalidade' => 'tele_sincrona'])
        ->assertSessionHasErrors('modalidade');
});

it('UC-TOD-04 · diário de pacing: pico acima da cota seguido de queda vira alerta; WhatsApp só com canal e autorização', function () {
    toAComo($this, $this->to);
    $this->post("/terapia-ocupacional/planos/{$this->plano->id}/pacing/cota", ['blocos_dia' => 4, 'orientacao' => 'Pausa a cada bloco.'])->assertSessionHasNoErrors();
    $token = toATermoAceito($this);
    toAWhatsapp(canal: false);

    // Ontem: 7 blocos (pico, > 4 × 1,5) com energia 7; hoje energia 3 → queda.
    toALancar($this, $token, '2026-10-13', 'manha', 7, 3, 4)->assertCreated()->assertJson(['alerta' => false]);
    toALancar($this, $token, '2026-10-13', 'tarde', 7, 3, 3)->assertCreated();
    toALancar($this, $token, '2026-10-14', 'manha', 3, 4, 1)->assertCreated()->assertJson(['alerta' => true]);
    // Corrigir o mesmo período não duplica nem cria segundo alerta.
    toALancar($this, $token, '2026-10-14', 'manha', 2, 5, 1)->assertCreated()->assertJson(['alerta' => false]);

    $alertas = PacingAlerta::withoutGlobalScopes()->where('plano_id', $this->plano->id)->get(); // SUPERADMIN: conferência.
    expect($alertas)->toHaveCount(1)
        ->and($alertas[0]->dia_pico->toDateString())->toBe('2026-10-13')
        ->and($alertas[0]->blocos_pico)->toBe(7)
        ->and($alertas[0]->whatsapp)->toBe('sem_canal');
    expect(PacingRegistro::withoutGlobalScopes()->where('plano_id', $this->plano->id)->count())->toBe(3); // SUPERADMIN: idem.

    // Datas fora da janela (anteontem e amanhã) recusadas.
    toALancar($this, $token, '2026-10-12', 'noite', 5, 5, 1)->assertStatus(422)->assertJsonValidationErrors('dia');
    toALancar($this, $token, '2026-10-15', 'noite', 5, 5, 1)->assertStatus(422)->assertJsonValidationErrors('dia');

    // Com canal e autorização de WhatsApp: o aviso é enfileirado no módulo Whatsapp.
    Queue::fake();
    toAWhatsapp(canal: true);
    Carbon::setTestNow('2026-10-16 10:00:00');
    toALancar($this, $token, '2026-10-15', 'manha', 8, 2, 8)->assertCreated();
    toALancar($this, $token, '2026-10-16', 'manha', 8, 6, 1)->assertCreated()->assertJson(['alerta' => true]); // dor 2 → 6
    Queue::assertPushed(SendWhatsappMessageJob::class, fn (SendWhatsappMessageJob $j) => $j->businessId === $this->b98 && $j->to === '5548999990000'
        && str_contains((string) $j->payload['body'], 'cota combinada'));
    expect(PacingAlerta::withoutGlobalScopes()->where('plano_id', $this->plano->id)->latest('id')->first()->whatsapp)->toBe('enfileirado'); // SUPERADMIN: idem.
});

it('UC-TOD-05 · a TO vê cota, dias e alertas no prontuário; só ela combina a cota; a 99 não enxerga', function () {
    toAComo($this, $this->to);
    $this->post("/terapia-ocupacional/planos/{$this->plano->id}/pacing/cota", ['blocos_dia' => 4])->assertSessionHasNoErrors();
    $this->post("/terapia-ocupacional/planos/{$this->plano->id}/pacing/cota", ['blocos_dia' => 99])->assertSessionHasErrors('blocos_dia');
    $token = toATermoAceito($this);
    toAWhatsapp(canal: false);
    toALancar($this, $token, '2026-10-13', 'manha', 7, 3, 7)->assertCreated();
    toALancar($this, $token, '2026-10-14', 'manha', 3, 3, 1)->assertCreated();

    toAComo($this, $this->to);
    $this->get("/terapia-ocupacional/planos/{$this->plano->id}")->assertOk()->assertInertia(fn (AssertableInertia $p) => $p
        ->where('pacing.cota.blocos_dia', 4)
        ->has('pacing.dias', 2)
        ->has('pacing.alertas', 1)
        ->where('pacing.alertas.0.whatsapp', 'sem_canal'));

    // Outra profissão da 98 e a TO da 99: nem enxergam o plano (404), nem combinam cota.
    $fisio = $this->usuarioComPermissoes([TO::PERMISSAO], $this->seededTenant());
    $to99 = $this->usuarioComPermissoes([TO::PERMISSAO], $this->seededSupportClientTenant());
    foreach ([$fisio, $to99] as $u) {
        toAComo($this, $u);
        $this->post("/terapia-ocupacional/planos/{$this->plano->id}/pacing/cota", ['blocos_dia' => 2])->assertNotFound();
        $this->post("/terapia-ocupacional/planos/{$this->plano->id}/termo", ['modalidades' => ['tele_sincrona']])->assertNotFound();
    }
});

it('UC-TOD-06 · paciente só da TO, sem ficha no Fisio, entra pelo app do núcleo, vê o cartão e abre o diário (ADR 0485 D4)', function () {
    $paciente = \Modules\NucleoPaciente\Entities\Paciente::garantir($this->b98, F::contato($this->b98, (int) $this->to->id, 'Só TO'));
    toAPlano($this->b98, (int) $paciente->id, $this->to, 'terapeuta_ocupacional');
    $g = app(\Modules\NucleoPaciente\Services\Portal\AcessoDoPortal::class)->emitir($paciente);
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
    $this->postJson('/paciente/'.$g['token'].'/consentimentos', ['purpose' => 'teleatendimento', 'aceito' => true])->assertCreated();

    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $inicio = $this->get('/paciente/'.$g['token'], ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
    expect(array_column((array) $inicio->json('props.cartoes'), 'chave'))->toContain('to-pacing')
        ->not->toContain('fisioterapia');

    $props = toAProps($this, $g['token']);
    expect($props['erro'])->toBeNull()
        ->and($props['portal'])->toBe('/paciente/'.rawurlencode($g['token']));
});

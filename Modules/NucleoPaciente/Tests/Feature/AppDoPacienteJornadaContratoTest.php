<?php

declare(strict_types=1);
// @covers-us US-NP-015

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Modules\Clinica\Entities\Consulta;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;
use Modules\NucleoPaciente\Services\Portal\ConsentimentosDoApp;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Jornada do paciente (associado com fibromialgia) no app do núcleo — `/paciente/{token}` — pelo HTTP
 * real (US-NP-015 · ADR 0485 D4). Contrato: `App.casos.md` (UC-NPA-01..08) + SPEC US-NP-015 DoD.
 *
 * Completa, sem repetir:
 *  - AppDoPacienteContratoTest (UC-NPA-01..08): link inexistente, PIN pedido, termo antes de tudo,
 *    cartões + consultas em ordem, sem ficha no Fisio, consentimento compartilhado com o Fisio,
 *    redirect do `/fisio/p`, token forjado 99→98.
 *  - AppDoPacienteD4ContratoTest (UC-NPP-01..05): a trava do PIN pelo SERVIÇO, link único, pacote.
 *
 * Aqui: a trava do PIN pelo HTTP que o celular usa (422 com o que resta → 423), link vencido ou
 * substituído (o "expirado ou revogado" do UC-NPA-01, que só tinha o caso inexistente), os portões dos
 * consentimentos (sem PIN, finalidade fora da lista, aceite falso, repetir), e o Tier 0 DENTRO da mesma
 * empresa: o PIN de um paciente não abre o app de outro, e as consultas de outro paciente (98 ou 99)
 * nunca aparecem. Tenants 98 × 99 (ADR 0358). Nunca biz=4.
 * ⚠️ SKIP em SQLite (LC-13: leia as assertions).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['np_pacientes', 'fisio_portal_tokens', 'fisio_consents', 'clinica_consultas'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([], $this->seededTenant());
    F::pacote([$this->b98, $this->b99]);
    $this->acesso = app(AcessoDoPortal::class);
    $this->props = function (string $token): array {
        $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $r = $this->get('/paciente/'.$token, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
        $r->assertOk();
        expect($r->json('component'))->toBe('NucleoPaciente/Public/App');

        return (array) $r->json('props');
    };
    $this->novo = fn (int $biz, int $userId, string $nome = 'Paciente Jornada') => Paciente::garantir($biz, F::contato($biz, $userId, $nome.' '.substr(uniqid(), -4)));
    $this->entrar = function (array $g): void {
        $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
        $this->postJson('/paciente/'.$g['token'].'/consentimentos', ['purpose' => ConsentimentosDoApp::TELEATENDIMENTO, 'aceito' => true])->assertStatus(201);
    };
});

it('UC-NPA-02 · US-NP-015 · PIN errado pelo app: 4 avisos com o que resta, o 5º trava (423), nem o certo entra e a tela mostra 0', function () {
    $g = $this->acesso->emitir(($this->novo)($this->b98, (int) $this->u98->id));
    $errado = $g['pin'] === '0000' ? '1111' : '0000';

    for ($i = 4; $i >= 1; $i--) {
        $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $errado])->assertStatus(422)
            ->assertJsonPath('erro', 'pin_invalido')->assertJsonPath('tentativas_restantes', $i);
    }
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $errado])->assertStatus(423)->assertJsonPath('erro', 'bloqueado');
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertStatus(423);
    // Formato inválido também não passa (e não abre nada).
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => ['x']])->assertStatus(423);

    $p = ($this->props)($g['token']);
    expect($p['etapa'])->toBe('pin')->and($p['tentativas_restantes'])->toBe(0)
        ->and($p)->not->toHaveKey('primeiro_nome')->and($p)->not->toHaveKey('consultas');

    // Passada a trava, o certo entra (a trava acaba sozinha).
    $this->travel((int) config('nucleopaciente.portal.lockout_minutos', config('fisio.portal.lockout_minutos', 30)) + 1)->minutes();
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
    expect(($this->props)($g['token'])['etapa'])->toBe('consentimento');
});

it('UC-NPA-01 · US-NP-015 · link vencido ou substituído por um novo é "link inválido" sem dado, e o PIN responde 404', function () {
    $paciente = ($this->novo)($this->b98, (int) $this->u98->id);
    $velho = $this->acesso->emitir($paciente);
    $novo = $this->acesso->emitir($paciente);

    // Substituído: o anterior morre, o novo pede PIN.
    $p = ($this->props)($velho['token']);
    expect($p['erro'])->toBe('link_invalido')->and($p)->not->toHaveKey('clinica')->and($p)->not->toHaveKey('tentativas_restantes');
    $this->postJson('/paciente/'.$velho['token'].'/pin', ['pin' => $velho['pin']])->assertNotFound()->assertJsonPath('erro', 'link_invalido');
    expect(($this->props)($novo['token'])['etapa'])->toBe('pin');

    // Vencido: mesmo depois de entrar, o link para de abrir quando a validade passa.
    ($this->entrar)($novo);
    expect(($this->props)($novo['token'])['etapa'])->toBe('inicio');
    Carbon::setTestNow(Carbon::parse($novo['expires_at'])->addMinute());
    try {
        expect(($this->props)($novo['token'])['erro'])->toBe('link_invalido');
        $this->postJson('/paciente/'.$novo['token'].'/pin', ['pin' => $novo['pin']])->assertNotFound();
        $this->deleteJson('/paciente/'.$novo['token'].'/consentimentos/'.ConsentimentosDoApp::TELEATENDIMENTO)->assertNotFound();
    } finally {
        Carbon::setTestNow();
    }
});

it('UC-NPA-03 · UC-NPA-06 · US-NP-015 · consentimentos: sem PIN 403; finalidade fora da lista 422; aceite falso 422; aceitar de novo não duplica (200)', function () {
    $paciente = ($this->novo)($this->b98, (int) $this->u98->id);
    $g = $this->acesso->emitir($paciente);
    $tele = ConsentimentosDoApp::TELEATENDIMENTO;

    $this->postJson('/paciente/'.$g['token'].'/consentimentos', ['purpose' => $tele, 'aceito' => true])->assertForbidden()->assertJsonPath('erro', 'pin_pendente');
    $this->deleteJson('/paciente/'.$g['token'].'/consentimentos/'.$tele)->assertForbidden();

    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
    $this->postJson('/paciente/'.$g['token'].'/consentimentos', ['purpose' => 'inventada', 'aceito' => true])->assertStatus(422);
    $this->postJson('/paciente/'.$g['token'].'/consentimentos', ['purpose' => $tele, 'aceito' => false])->assertStatus(422);
    $this->deleteJson('/paciente/'.$g['token'].'/consentimentos/inventada')->assertStatus(422)->assertJsonPath('erro', 'finalidade_invalida');
    expect(app(ConsentimentosDoApp::class)->vigente($paciente, $tele))->toBeFalse()
        ->and(($this->props)($g['token'])['etapa'])->toBe('consentimento');

    $primeiro = $this->postJson('/paciente/'.$g['token'].'/consentimentos', ['purpose' => $tele, 'aceito' => true])->assertStatus(201);
    $segundo = $this->postJson('/paciente/'.$g['token'].'/consentimentos', ['purpose' => $tele, 'aceito' => true])->assertOk();
    expect($segundo->json('granted_at'))->toBe($primeiro->json('granted_at'))
        ->and($primeiro->json('version'))->toBe(app(ConsentimentosDoApp::class)->versaoVigente($tele));

    // O início lista as autorizações com o estado de cada uma.
    $p = ($this->props)($g['token']);
    expect($p['etapa'])->toBe('inicio')
        ->and(collect($p['consentimentos'])->firstWhere('purpose', $tele)['ativo'])->toBeTrue();
});

it('UC-NPA-08 · US-NP-015 · Tier 0 na mesma empresa: o PIN de A não abre o app de B, e o link de B sem PIN não revoga nada', function () {
    $a = ($this->novo)($this->b98, (int) $this->u98->id, 'Ana');
    $b = ($this->novo)($this->b98, (int) $this->u98->id, 'Bia');
    $ga = $this->acesso->emitir($a);
    $gb = $this->acesso->emitir($b);
    ($this->entrar)($ga);

    $pb = ($this->props)($gb['token']);
    expect($pb['etapa'])->toBe('pin')->and($pb)->not->toHaveKey('clinica')->and($pb)->not->toHaveKey('primeiro_nome');
    $this->postJson('/paciente/'.$gb['token'].'/consentimentos', ['purpose' => ConsentimentosDoApp::TELEATENDIMENTO, 'aceito' => true])->assertForbidden();
    $this->deleteJson('/paciente/'.$gb['token'].'/consentimentos/'.ConsentimentosDoApp::TELEATENDIMENTO)->assertForbidden();

    // Token forjado: o payload de A com o paciente trocado para B, mesma empresa, assinatura de A.
    [, $assinatura] = explode('.', $ga['token']);
    $forjado = rtrim(strtr(base64_encode(json_encode(['b' => $this->b98, 'p' => (int) $b->id, 'n' => str_repeat('a', 32)])), '+/', '-_'), '=').'.'.$assinatura;
    expect(($this->props)($forjado)['erro'])->toBe('link_invalido');
    $this->deleteJson('/paciente/'.$forjado.'/consentimentos/'.ConsentimentosDoApp::TELEATENDIMENTO)->assertNotFound();

    expect(app(ConsentimentosDoApp::class)->vigente($a, ConsentimentosDoApp::TELEATENDIMENTO))->toBeTrue()
        ->and(app(ConsentimentosDoApp::class)->vigente($b, ConsentimentosDoApp::TELEATENDIMENTO))->toBeFalse()
        ->and(($this->props)($ga['token'])['etapa'])->toBe('inicio');
});

it('UC-NPA-04 · UC-NPA-08 · Tier 0 · as consultas são só do próprio paciente: a de outro paciente da 98 e a da 99 nunca aparecem', function () {
    $a = ($this->novo)($this->b98, (int) $this->u98->id, 'Ana');
    $b = ($this->novo)($this->b98, (int) $this->u98->id, 'Bia');
    $u99 = $this->usuarioComPermissoes([], $this->seededSupportClientTenant());
    $p99 = ($this->novo)($this->b99, (int) $u99->id, 'Carla');

    $consulta = fn (int $biz, int $contato, int $prof, int $dias) => Consulta::withoutGlobalScopes()->create([ // SUPERADMIN: fixture em cada empresa do teste.
        'business_id' => $biz, 'contact_id' => $contato, 'profissional_user_id' => $prof,
        'inicio' => Carbon::now()->addDays($dias)->setTime(10, 0), 'duracao_min' => 30, 'situacao' => Consulta::MARCADA, 'marcada_por' => $prof,
    ]);
    $consulta($this->b98, (int) $a->contact_id, (int) $this->u98->id, 2);
    $consulta($this->b98, (int) $b->contact_id, (int) $this->u98->id, 1);
    $consulta($this->b98, (int) $b->contact_id, (int) $this->u98->id, 3);
    $consulta($this->b99, (int) $p99->contact_id, (int) $u99->id, 1);

    $g = $this->acesso->emitir($a);
    ($this->entrar)($g);
    $p = ($this->props)($g['token']);

    expect($p['etapa'])->toBe('inicio')
        ->and($p['consultas'])->toHaveCount(1)
        ->and($p['consultas'][0]['origem'])->toBe('clinica')
        ->and($p['primeiro_nome'])->toBe('Ana');
});

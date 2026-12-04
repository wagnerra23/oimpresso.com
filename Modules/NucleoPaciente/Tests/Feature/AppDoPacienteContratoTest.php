<?php

declare(strict_types=1);
// @covers-us US-NP-015

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Modules\Clinica\Entities\Consulta;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Entities\AppointmentType;
use Modules\Fisio\Services\Consentimentos;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\NucleoPaciente\Entities\Paciente;
use Modules\NucleoPaciente\Services\Portal\AcessoDoPortal;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-015 · ADR 0485 D4 (etapa 2): o app do paciente tem endereço no núcleo, `/paciente/{token}`.
 *
 * Contrato (App.casos.md, UC-NPA-01..07): link inválido não diz nada; link válido pede PIN e não
 * mostra dado; nada aparece sem o consentimento de teleatendimento; o início junta os cartões de cada
 * módulo e as consultas de todas as agendas; o consentimento dado aqui vale no Fisio (mesma tabela);
 * `/fisio/p/{token}` de quem não tem ficha leva ao app do núcleo; token da empresa 99 nunca abre
 * paciente da 98 (Tier 0 · ADR 0093). Tenants 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite (LC-13: leia as assertions).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['np_pacientes', 'fisio_portal_tokens', 'fisio_consents', 'fisio_appointments', 'clinica_consultas'])) {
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
    $this->entrar = function (string $token, string $pin): void {
        $this->postJson('/paciente/'.$token.'/pin', ['pin' => $pin])->assertOk();
        $this->postJson('/paciente/'.$token.'/consentimentos', ['purpose' => 'teleatendimento', 'aceito' => true])->assertStatus(201);
    };
});

it('UC-NPA-01: link inválido mostra o mesmo estado vazio, sem dado', function () {
    $p = ($this->props)('nao-existe.'.str_repeat('a', 64));

    expect($p['erro'])->toBe('link_invalido')
        ->and($p['etapa'])->toBeNull()
        ->and($p)->not->toHaveKey('cartoes')
        ->and($p)->not->toHaveKey('clinica');
});

it('UC-NPA-02: link válido pede o PIN e não mostra nada do paciente', function () {
    $paciente = Paciente::garantir($this->b98, F::contato($this->b98, (int) $this->u98->id, 'Maria Teste'));
    $g = $this->acesso->emitir($paciente);

    $p = ($this->props)($g['token']);
    expect($p['etapa'])->toBe('pin')
        ->and($p['tentativas_restantes'])->toBe(5)
        ->and($p)->not->toHaveKey('primeiro_nome')
        ->and($p)->not->toHaveKey('consultas');
});

it('UC-NPA-03: PIN certo sem consentimento de teleatendimento ainda não mostra cuidados nem consultas', function () {
    $paciente = Paciente::garantir($this->b98, F::contato($this->b98, (int) $this->u98->id));
    $g = $this->acesso->emitir($paciente);
    $this->postJson('/paciente/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();

    $p = ($this->props)($g['token']);
    expect($p['etapa'])->toBe('consentimento')
        ->and($p['consentimento']['purpose'])->toBe('teleatendimento')
        ->and($p)->not->toHaveKey('cartoes')
        ->and($p)->not->toHaveKey('consultas');
});

it('UC-NPA-04: o início junta o cartão da Fisioterapia e as consultas da Fisio e da clínica, em ordem', function () {
    $ficha = F::paciente($this->b98, (int) $this->u98->id);
    $g = F::emitirPortal($ficha);
    $tipo = AppointmentType::withoutGlobalScopes()->create(['business_id' => $this->b98, 'name' => 'Sessão', 'duration_min' => 50]);
    $inicio = Carbon::now()->addDays(3)->setTime(9, 0);
    Appointment::withoutGlobalScopes()->create(['business_id' => $this->b98, 'patient_id' => $ficha->id, 'professional_id' => $this->u98->id,
        'type_id' => $tipo->id, 'starts_at' => $inicio, 'ends_at' => $inicio->copy()->addMinutes(50), 'status' => 'agendado']);
    Consulta::withoutGlobalScopes()->create(['business_id' => $this->b98, 'contact_id' => $ficha->contact_id, 'profissional_user_id' => $this->u98->id,
        'inicio' => Carbon::now()->addDays(1)->setTime(10, 0), 'duracao_min' => 30, 'situacao' => Consulta::MARCADA, 'marcada_por' => $this->u98->id]);
    ($this->entrar)($g['token'], $g['pin']);

    $p = ($this->props)($g['token']);
    expect($p['etapa'])->toBe('inicio')
        ->and(array_column($p['cartoes'], 'chave'))->toContain('fisioterapia')
        // a da clínica é amanhã; a da Fisio, em 3 dias
        ->and(array_column($p['consultas'], 'origem'))->toBe(['clinica', 'fisioterapia']);
});

it('UC-NPA-05: paciente sem ficha no Fisio entra no app sem o cartão da Fisioterapia', function () {
    $paciente = Paciente::garantir($this->b98, F::contato($this->b98, (int) $this->u98->id));
    $g = $this->acesso->emitir($paciente);
    ($this->entrar)($g['token'], $g['pin']);

    $p = ($this->props)($g['token']);
    expect($p['etapa'])->toBe('inicio')
        ->and(array_column($p['cartoes'], 'chave'))->not->toContain('fisioterapia')
        ->and($p['consultas'])->toBe([]);
});

it('UC-NPA-06: consentimento dado no app vale no Fisio, e revogar pelo app desliga nos dois', function () {
    $ficha = F::paciente($this->b98, (int) $this->u98->id);
    $g = F::emitirPortal($ficha);
    ($this->entrar)($g['token'], $g['pin']);

    expect(app(Consentimentos::class)->vigente($ficha, 'teleatendimento'))->toBeTrue();

    $this->deleteJson('/paciente/'.$g['token'].'/consentimentos/teleatendimento')->assertOk()->assertJson(['revogados' => 1]);
    expect(app(Consentimentos::class)->vigente($ficha, 'teleatendimento'))->toBeFalse()
        ->and(($this->props)($g['token'])['etapa'])->toBe('consentimento');
});

it('UC-NPA-07: /fisio/p/{token} de paciente sem ficha leva ao app do núcleo; com ficha continua no Fisio', function () {
    $semFicha = Paciente::garantir($this->b98, F::contato($this->b98, (int) $this->u98->id));
    $t1 = $this->acesso->emitir($semFicha)['token'];
    $this->get('/fisio/p/'.$t1)->assertRedirect('/paciente/'.$t1);

    $ficha = F::paciente($this->b98, (int) $this->u98->id);
    $t2 = F::emitirPortal($ficha)['token'];
    $this->get('/fisio/p/'.$t2)->assertOk();
});

it('UC-NPA-08: Tier 0 — token da empresa 99 não abre o app de paciente da 98, e o PIN de uma não entra na outra', function () {
    $p98 = Paciente::garantir($this->b98, F::contato($this->b98, (int) $this->u98->id));
    $u99 = $this->usuarioComPermissoes([], $this->seededSupportClientTenant());
    $p99 = Paciente::garantir($this->b99, F::contato($this->b99, (int) $u99->id));
    $g98 = $this->acesso->emitir($p98);
    $g99 = $this->acesso->emitir($p99);

    [, $assinatura] = explode('.', $g99['token']);
    $forjado = rtrim(strtr(base64_encode(json_encode(['b' => $this->b98, 'p' => (int) $p98->id, 'n' => str_repeat('a', 32)])), '+/', '-_'), '=').'.'.$assinatura;
    expect(($this->props)($forjado)['erro'])->toBe('link_invalido');

    // O PIN aceito no link da 99 não destrava o link da 98.
    $this->postJson('/paciente/'.$g99['token'].'/pin', ['pin' => $g99['pin']])->assertOk();
    expect(($this->props)($g98['token'])['etapa'])->toBe('pin');
});

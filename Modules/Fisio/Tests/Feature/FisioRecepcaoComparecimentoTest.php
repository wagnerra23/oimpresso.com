<?php

declare(strict_types=1);
// @covers-us US-FISIO-085
// Cobre UC-FRC-01..UC-FRC-05 (Modules/Fisio/Resources/js/Pages/Fisio/Recepcao/Comparecimento.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Modules\Fisio\Contracts\CertificadoDaEmpresa;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Entities\AppointmentType;
use Modules\Fisio\Entities\DocumentoEmitido;
use Modules\Fisio\Http\Controllers\DataController;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Recepção: emite e reimprime a declaração de comparecimento com a permissão `fisio.recepcao`, SEM
 * `fisio.access` — e por isso sem abrir ficha, prontuário ou documento clínico. A tela só recebe
 * nome, data e horário. Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['activity_log', 'fisio_appointments', 'fisio_issued_documents'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->fisio = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    $this->rec = $this->usuarioComPermissoes(['fisio.recepcao'], $this->seededTenant());
    $this->rec99 = $this->usuarioComPermissoes(['fisio.recepcao'], $this->seededSupportClientTenant());
    F::pacote([$this->b98, $this->b99]);
    app()->instance(CertificadoDaEmpresa::class, new class implements CertificadoDaEmpresa
    {
        public function carregar(int $businessId): ?array
        {
            return null;
        }
    });
    $contato = F::contato($this->b98, $this->fisio->id, 'Maria Recepção Fixture');
    $this->p = F::paciente($this->b98, $this->fisio->id, ['contact_id' => $contato, 'main_complaint' => 'QUEIXA-NAO-VAI-A-RECEPCAO']);

    Carbon::setTestNow('2026-11-20 16:00:00');
    // SUPERADMIN: fixture de agenda; o escopo é provado nos asserts.
    $tipo = AppointmentType::withoutGlobalScopes()->create(['business_id' => $this->b98, 'name' => 'Sessão', 'duration_min' => 50]);
    $this->s1 = Appointment::withoutGlobalScopes()->create(['business_id' => $this->b98, 'patient_id' => $this->p->id, 'professional_id' => $this->fisio->id,
        'type_id' => $tipo->id, 'starts_at' => '2026-11-10 09:00:00', 'ends_at' => '2026-11-10 09:50:00', 'status' => 'realizado']);
});

afterEach(fn () => Carbon::setTestNow());

it('UC-FRC-01 · fisio.recepcao abre a tela sem fisio.access; a ficha segue fechada; sem permissão ou sem pacote 403', function () {
    F::como($this, $this->rec);
    $this->get('/fisio/recepcao')->assertOk();
    $this->get("/fisio/pacientes/{$this->p->id}")->assertForbidden();
    $this->get('/fisio')->assertForbidden();

    F::como($this, $this->usuarioComPermissoes([], $this->seededTenant()));
    $this->get('/fisio/recepcao')->assertForbidden();

    F::trocarPacote($this->b98, false);
    F::como($this, $this->rec);
    $this->get('/fisio/recepcao')->assertForbidden();
});

it('UC-FRC-02 · a busca devolve só id e nome; as sessões só data e horário', function () {
    $pacientes = F::props($this, $this->rec, '/fisio/recepcao?q=Recep', 'Fisio/Recepcao/Comparecimento', 'pacientes');
    // A fixture acrescenta um sufixo único ao nome do contato; o contrato é "só id e nome".
    expect($pacientes)->toHaveCount(1)
        ->and(array_keys($pacientes[0]))->toBe(['id', 'nome'])
        ->and($pacientes[0]['id'])->toBe($this->p->id)
        ->and($pacientes[0]['nome'])->toStartWith('Maria Recepção Fixture');

    $sessoes = F::props($this, $this->rec, "/fisio/recepcao?paciente={$this->p->id}", 'Fisio/Recepcao/Comparecimento', 'sessoes');
    expect($sessoes)->toBe([['id' => $this->s1->id, 'data' => '2026-11-10', 'dia' => '10/11/2026', 'entrada' => '09:00', 'saida' => '09:50']]);
    expect(json_encode([$pacientes, $sessoes]))->not->toContain('QUEIXA-NAO-VAI-A-RECEPCAO');
});

it('UC-FRC-03 · a recepção emite a declaração (sessão e período) com origem recepção; tipo clínico é recusado', function () {
    F::como($this, $this->rec);
    $r = $this->postJson('/fisio/recepcao/comparecimento', ['paciente_id' => $this->p->id, 'tipo' => 'comparecimento', 'modo' => 'sessao', 'atendimento_id' => $this->s1->id])->assertCreated();
    $doc = DocumentoEmitido::query()->findOrFail($r->json('documento.id'));
    expect($doc->origem)->toBe('recepcao')->and($doc->issued_crefito)->toBeNull()
        ->and($doc->conteudo['texto'])->toContain('em 10/11/2026, das 09:00 às 09:50');

    $this->postJson('/fisio/recepcao/comparecimento', ['paciente_id' => $this->p->id, 'tipo' => 'comparecimento', 'modo' => 'periodo', 'de' => '2026-11-01', 'ate' => '2026-11-20'])->assertCreated();
    $this->postJson('/fisio/recepcao/comparecimento', ['paciente_id' => $this->p->id, 'tipo' => 'atestado', 'crefito' => F::CREFITO])->assertStatus(422);
    // A rota da ficha continua fechada para a recepção.
    $this->postJson("/fisio/pacientes/{$this->p->id}/documentos-clinica", ['tipo' => 'comparecimento', 'modo' => 'sessao', 'atendimento_id' => $this->s1->id])->assertForbidden();
    expect(DocumentoEmitido::query()->count())->toBe(2);
});

it('UC-FRC-04 · reimprime só a declaração; documento clínico pela rota da recepção 404; outra empresa 404 [T0]', function () {
    F::como($this, $this->fisio);
    $clinico = $this->postJson("/fisio/pacientes/{$this->p->id}/documentos-clinica", ['tipo' => 'atestado', 'crefito' => F::CREFITO])->assertCreated();
    F::como($this, $this->rec);
    $decl = $this->postJson('/fisio/recepcao/comparecimento', ['paciente_id' => $this->p->id, 'tipo' => 'comparecimento', 'modo' => 'sessao', 'atendimento_id' => $this->s1->id])->assertCreated();

    $this->get($decl->json('pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get('/fisio/recepcao/documentos/'.$clinico->json('documento.id').'/pdf')->assertNotFound();
    $this->get('/fisio/documentos-clinica/'.$decl->json('documento.id').'/pdf')->assertForbidden();

    F::como($this, $this->rec99);
    $this->get($decl->json('pdf'))->assertNotFound();
    $this->postJson('/fisio/recepcao/comparecimento', ['paciente_id' => $this->p->id, 'tipo' => 'comparecimento', 'modo' => 'sessao', 'atendimento_id' => $this->s1->id])->assertNotFound();
    $this->get("/fisio/recepcao?paciente={$this->p->id}")->assertNotFound();
});

it('UC-FRC-05 · quem é só da recepção vê o Fisio com a aba Recepção; a permissão nasce desligada', function () {
    F::como($this, $this->rec);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    $fisio = collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Fisioterapia');

    expect(collect($fisio['ghosts'] ?? [])->pluck('href', 'key')->all())->toBe(['recepcao' => '/fisio/recepcao']);
    // No grupo SAÚDE, como o Fisio da clínica (ADR 0462) — não em COMERCIAL.
    expect($fisio['group'] ?? null)->toBe('saude');
    $perm = collect((new DataController())->user_permissions())->firstWhere('value', 'fisio.recepcao');
    expect($perm['default'])->toBeFalse();
});

it('UC-FRC-05 · a clínica (fisio.access) também vê a aba Recepção e abre a tela', function () {
    F::como($this, $this->fisio);
    \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
    (new DataController())->modifyAdminMenu();
    // [W] 2026-12-02: para a clínica o link chama "Fisioterapia" (quem é só da recepção segue vendo "Fisio").
    $fisio = collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Fisioterapia');

    expect(collect($fisio['ghosts'] ?? [])->pluck('key')->all())->toContain('recepcao');
    $this->get('/fisio/recepcao')->assertOk();
});

it('UC-FRC-03 · campo que a clínica pôs no modelo da declaração aparece para a recepção e é exigido na emissão', function () {
    F::como($this, $this->fisio);
    $this->putJson('/fisio/documentos-clinica/modelos/comparecimento', ['texto' => 'Declaramos que {paciente} compareceu {sessoes}, acompanhado de {{Acompanhante}}.'])->assertOk();

    $campos = F::props($this, $this->rec, "/fisio/recepcao?paciente={$this->p->id}", 'Fisio/Recepcao/Comparecimento', 'campos');
    expect($campos)->toBe([['rotulo' => 'Acompanhante', 'tipo' => 'texto', 'opcoes' => []]]);

    F::como($this, $this->rec);
    $corpo = ['paciente_id' => $this->p->id, 'tipo' => 'comparecimento', 'modo' => 'sessao', 'atendimento_id' => $this->s1->id];
    $this->postJson('/fisio/recepcao/comparecimento', $corpo)->assertStatus(422)->assertJsonValidationErrors('campos.0');
    $r = $this->postJson('/fisio/recepcao/comparecimento', $corpo + ['campos' => ['a mãe']])->assertCreated();
    expect(DocumentoEmitido::query()->findOrFail($r->json('documento.id'))->conteudo['texto'])->toContain('acompanhado de a mãe.');
});

it('UC-FRC-03 · a recepção avisa pelo WhatsApp só a declaração; documento clínico ou de outra empresa 404 [T0]', function () {
    app()->instance(\Modules\Fisio\Contracts\LinkDoPortal::class, new \Modules\Fisio\Tests\Support\LinkDoPortalFalso());
    F::como($this, $this->fisio);
    $clinico = $this->postJson("/fisio/pacientes/{$this->p->id}/documentos-clinica", ['tipo' => 'atestado', 'crefito' => F::CREFITO])->assertCreated();
    F::como($this, $this->rec);
    $decl = $this->postJson('/fisio/recepcao/comparecimento', ['paciente_id' => $this->p->id, 'tipo' => 'comparecimento', 'modo' => 'sessao', 'atendimento_id' => $this->s1->id, 'acompanhante' => 'Joana Teste'])->assertCreated();
    expect(DocumentoEmitido::query()->findOrFail($decl->json('documento.id'))->conteudo['acompanhante'])->toBe('Joana Teste');

    $this->postJson('/fisio/recepcao/documentos/'.$decl->json('documento.id').'/enviar')->assertStatus(422)->assertJson(['erro' => 'sem_consentimento_whatsapp']);
    F::consentir($this->p, 'whatsapp');
    $this->postJson('/fisio/recepcao/documentos/'.$decl->json('documento.id').'/enviar')->assertOk()->assertJson(['modo' => 'manual']);
    $this->postJson('/fisio/recepcao/documentos/'.$clinico->json('documento.id').'/enviar')->assertNotFound();
    F::como($this, $this->rec99);
    $this->postJson('/fisio/recepcao/documentos/'.$decl->json('documento.id').'/enviar')->assertNotFound();
});

<?php

declare(strict_types=1);
// @covers-us US-FISIO-100
// @covers-us US-NP-012
// Cobre E1-03, E1-06, E1-07 e E1-09 do PR E1 · ADR 0478
// (Fisio/Public/Escalas.casos.md · Fisio/Preparo.casos.md · Fisio/Prontuario/Portabilidade.casos.md).

use App\Contracts\Saude\EtapaDoLaudo;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Entities\AppointmentType;
use Modules\Fisio\Entities\BookingSettings;
use Modules\Fisio\Entities\EscalaPreConsulta;
use Modules\Fisio\Entities\EventoDaJornada;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Jobs\EnviarConfirmacaoConsultaJob;
use Modules\Fisio\Services\Agenda\AgendaService;
use Modules\Fisio\Services\Agenda\ConfirmacaoDaConsulta;
use Modules\Fisio\Services\Jornada\EscalasPreConsulta;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Importacao;
use Modules\NucleoPaciente\Support\ProntuarioPortatil;
use Modules\Whatsapp\Jobs\SendWhatsappMessageJob;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * A jornada que anda sozinha, do lado da clínica (PR E1 · ADR 0478). Rotas reais, tenant 98 × 99
 * (ADR 0358), WhatsApp com driver falso (Bus::fake do SendWhatsappMessageJob). Dados fictícios.
 * ⚠️ SKIP em SQLite (LC-13): leia as assertions.
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['fisio_appointments', 'fisio_booking_settings', 'fisio_escalas_pre_consulta', 'fisio_jornada_eventos', 'np_importacoes', 'whatsapp_business_phones'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    config(['fisio.confirmacao.horas_antes' => 72, 'fisio.confirmacao.minimo_horas' => 2]);
    $this->travelTo(Carbon::parse('next monday 07:00'));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    $this->outra98 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededSupportClientTenant());
    F::pacote([$this->b98, $this->b99]);
    F::telefoneWhatsapp($this->b98);
    $this->p = F::paciente($this->b98, $this->u98->id, ['responsible_user_id' => $this->u98->id]);
    F::consentir($this->p, 'teleatendimento');
    F::consentir($this->p, 'whatsapp');
    // SUPERADMIN: fixtures da empresa 98.
    $this->tipo = AppointmentType::withoutGlobalScopes()->create(['business_id' => $this->b98, 'name' => 'Sessão', 'duration_min' => 50, 'online_bookable' => true]);
    BookingSettings::daEmpresa($this->b98)->forceFill(['online_enabled' => true, 'who_can_book' => 'todos', 'cancel_min_hours' => 12,
        'open_slots' => ['3' => ['08:30', '10:00', '14:00'], '4' => ['09:00']]])->save();
    $this->quarta = now()->addDays(2)->toDateString();
    $this->marcar = fn (string $quando, ?int $prof = null, ?Patient $p = null): Appointment => app(AgendaService::class)->marcar($this->b98, [
        'patient_id' => ($p ?? $this->p)->id, 'professional_id' => $prof ?? $this->u98->id, 'type_id' => $this->tipo->id, 'starts_at' => Carbon::parse($quando),
    ]);
    $this->evolucao = function (Appointment $a): int {
        return (int) DB::table('fisio_records')->insertGetId([
            'business_id' => $a->business_id, 'patient_id' => $a->patient_id, 'kind' => 'evolucao', 'body' => json_encode(['texto' => 'Evolução fictícia']),
            'signed_by' => $this->u98->id, 'signed_crefito' => F::CREFITO, 'signed_at' => now(), 'created_at' => now(),
        ]);
    };
    $this->inertia = function (string $url, string $componente): array {
        $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $r = $this->get($url, ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao]);
        $r->assertOk();
        expect($r->json('component'))->toBe($componente);

        return (array) $r->json('props');
    };
});

it('E1-03 · UC-FESC-01 · UC-FESC-02 · o paciente responde dor, cansaço e função em 3 toques pelo link; responder de novo não muda nada', function () {
    $a = ($this->marcar)("{$this->quarta} 10:00");
    $link = app(EscalasPreConsulta::class)->link($a);

    $props = ($this->inertia)($link, 'Fisio/Public/Escalas');
    expect($props['situacao'])->toBe('aberta')
        ->and(collect($props['escalas'])->pluck('chave')->all())->toBe(['dor', 'fadiga', 'funcao'])
        ->and(json_encode($props))->not->toContain((string) DB::table('contacts')->where('id', $this->p->contact_id)->value('name'));

    $this->post($props['enviar'], ['dor' => 7, 'fadiga' => 8, 'funcao' => 3])->assertRedirect();
    $this->post($props['enviar'], ['dor' => 1, 'fadiga' => 1, 'funcao' => 9])->assertRedirect();
    // SUPERADMIN: leitura do teste na 98.
    $e = EscalaPreConsulta::withoutGlobalScopes()->where('appointment_id', $a->id)->get();
    expect($e)->toHaveCount(1)
        ->and($e[0]->only(['dor', 'fadiga', 'funcao']))->toBe(['dor' => 7, 'fadiga' => 8, 'funcao' => 3])
        ->and(($this->inertia)($link, 'Fisio/Public/Escalas')['situacao'])->toBe('respondida')
        // Entra na linha do tempo.
        ->and(EventoDaJornada::withoutGlobalScopes()->where('patient_id', $this->p->id)->where('tipo', 'escalas_respondidas')->count())->toBe(1);
    // Fora da faixa, sem assinatura ou adulterado: não grava.
    $b = ($this->marcar)("{$this->quarta} 14:00");
    $this->post(app(EscalasPreConsulta::class)->linkDeEnvio($b), ['dor' => 11, 'fadiga' => 1, 'funcao' => 1])->assertSessionHasErrors('dor');
    $this->get("/fisio/consulta/{$b->id}/escalas")->assertForbidden();
});

it('E1-03 · UC-FESC-03 · sem a autorização de teleatendimento (LGPD), o link não aceita resposta e o resumo não mostra o que veio do app', function () {
    $sem = F::paciente($this->b98, $this->u98->id);
    $a = ($this->marcar)("{$this->quarta} 10:00", null, $sem);
    $props = ($this->inertia)(app(EscalasPreConsulta::class)->link($a), 'Fisio/Public/Escalas');
    expect($props['situacao'])->toBe('sem_autorizacao');

    $this->post($props['enviar'], ['dor' => 5, 'fadiga' => 5, 'funcao' => 5])->assertRedirect();
    // SUPERADMIN: leitura do teste.
    expect(EscalaPreConsulta::withoutGlobalScopes()->where('patient_id', $sem->id)->count())->toBe(0)
        ->and(app(EscalasPreConsulta::class)->resumo($sem)['autorizado'])->toBeFalse();
});

it('E1-03 · UC-FPRP-01 · UC-FPRP-02 · o profissional vê, antes da consulta, as escalas e o que mudou desde a última vez — só números, sem interpretar', function () {
    $antes = ($this->marcar)("{$this->quarta} 08:30");
    app(EscalasPreConsulta::class)->registrar($antes, ['dor' => 8, 'fadiga' => 7, 'funcao' => 2]);
    $this->travelTo(Carbon::parse("{$this->quarta} 09:30"));
    app(AgendaService::class)->mudarStatus($antes, 'realizado', ($this->evolucao)($antes));
    F::checkin($this->p, null, now()->addDay()->toDateString(), [], 6);

    $agora = ($this->marcar)(now()->addDays(2)->toDateString().' 09:00');
    app(EscalasPreConsulta::class)->registrar($agora, ['dor' => 5, 'fadiga' => 7, 'funcao' => 4]);

    F::como($this, $this->u98);
    $props = ($this->inertia)("/fisio/agenda/atendimentos/{$agora->id}/preparo", 'Fisio/Preparo');
    expect($props['resumo']['atual'])->toMatchArray(['dor' => 5, 'fadiga' => 7, 'funcao' => 4])
        ->and($props['resumo']['anterior'])->toMatchArray(['dor' => 8, 'fadiga' => 7, 'funcao' => 2])
        ->and($props['resumo']['diferencas'])->toBe(['dor' => -3, 'fadiga' => 0, 'funcao' => 2])
        ->and($props['resumo']['desde'])->toBe($this->quarta)
        ->and($props['resumo']['checkins']['quantos'])->toBe(1)
        ->and(collect($props['linha_do_tempo'])->pluck('tipo')->all())->toContain('consulta_realizada');
    // RDC 657/2022: o resumo não traz juízo.
    expect(mb_strtolower(json_encode($props['resumo'], JSON_UNESCAPED_UNICODE)))->not->toContain('melhor')->not->toContain('pior')->not->toContain('diagn');

    // A 99 não abre o preparo de um atendimento da 98.
    F::como($this, $this->u99);
    $this->get("/fisio/agenda/atendimentos/{$agora->id}/preparo")->assertNotFound();
});

it('E1-06 · UC-FPP-71 · agendar em 3 toques: os próximos horários vêm de qualquer profissional da equipe, quem acompanha primeiro', function () {
    // A fisio que acompanha já tem as 10:00 de quarta; a outra da equipe está livre.
    ($this->marcar)("{$this->quarta} 10:00", $this->u98->id, F::paciente($this->b98, $this->u98->id));
    // O paciente já autorizou o teleatendimento no beforeEach: só o PIN.
    $g = F::emitirPortal($this->p);
    $this->postJson('/fisio/p/'.$g['token'].'/pin', ['pin' => $g['pin']])->assertOk();
    $token = $g['token'];
    $url = '/fisio/p/'.$token.'/agenda';

    $h = $this->getJson("{$url}/proximos?tipo={$this->tipo->id}")->assertOk()->json('horarios');
    $quarta10 = collect($h)->firstWhere('inicio', "{$this->quarta} 10:00");
    $quarta0830 = collect($h)->firstWhere('inicio', "{$this->quarta} 08:30");
    // Quem acompanha está ocupado às 10:00: o horário vem de outra pessoa da equipe (a 98 pode ter mais gente).
    expect($quarta10['profissional_id'])->not->toBe((int) $this->u98->id)
        ->and($quarta0830['profissional_id'])->toBe((int) $this->u98->id) // empate: quem acompanha
        ->and($quarta0830['acompanha'])->toBeTrue()
        ->and(collect($h)->pluck('inicio')->all())->toBe(collect($h)->pluck('inicio')->sort()->values()->all());

    // Toque 2 (escolher) + toque 3 (Agendar): a rota de sempre, com as regras de sempre.
    $this->postJson($url, ['tipo' => $this->tipo->id, 'profissional' => $quarta10['profissional_id'], 'inicio' => $quarta10['inicio']])->assertCreated();
    // SUPERADMIN: leitura do teste.
    expect(Appointment::withoutGlobalScopes()->where('patient_id', $this->p->id)->where('professional_id', $quarta10['profissional_id'])->exists())->toBeTrue();

    // Com mais de um tipo marcável, o "Marcar" já abre com o tipo da última sessão (os 3 toques valem).
    // SUPERADMIN: fixture na empresa 98.
    \Modules\Fisio\Entities\AppointmentType::withoutGlobalScopes()->create(['business_id' => $this->b98, 'name' => 'Avaliação Fixture E1', 'duration_min' => 60, 'online_bookable' => true]);
    $agenda = $this->getJson($url)->assertOk();
    expect(count($agenda->json('tipos')))->toBeGreaterThan(1)
        ->and($agenda->json('tipo_recente'))->toBe((int) $this->tipo->id);

    // App desligado: nenhum horário (nada de atalho em volta da regra).
    BookingSettings::daEmpresa($this->b98)->forceFill(['online_enabled' => false])->save();
    $this->getJson("{$url}/proximos?tipo={$this->tipo->id}")->assertOk()->assertJsonPath('horarios', []);
});

it('E1-06 · UC-FCF-07 · UC-FCF-08 · lembrete no WhatsApp com confirmação e remarcar de um toque; fora do prazo nada muda', function () {
    Bus::fake([SendWhatsappMessageJob::class]);
    $a = ($this->marcar)("{$this->quarta} 08:30");
    (new EnviarConfirmacaoConsultaJob($this->b98))->handle();
    $enviados = [];
    Bus::assertDispatched(SendWhatsappMessageJob::class, function ($job) use (&$enviados) {
        $enviados[] = $job;

        return true;
    });
    expect($enviados)->toHaveCount(1)->and((string) $enviados[0]->payload['body'])->toContain("/fisio/consulta/{$a->id}?");

    $props = ($this->inertia)(app(ConfirmacaoDaConsulta::class)->link($a), 'Fisio/Public/Confirmacao');
    expect($props['remarcar'])->not->toBeEmpty()->and(count($props['remarcar']))->toBeLessThanOrEqual(3)
        ->and($props['escalas'])->toContain("/fisio/consulta/{$a->id}/escalas");

    // Um toque: o link já traz horário e profissional. Corpo com outro horário/profissional é ignorado
    // (só vale a query assinada): remarca para a opção oferecida, não para o que veio no POST.
    $opcao = $props['remarcar'][0];
    $this->post($opcao['link'], ['inicio' => "{$this->quarta} 16:00", 'profissional' => $this->outra98->id])
        ->assertRedirect()->assertSessionHas('fisio_confirmacao_resultado', 'remarcado');
    // SUPERADMIN: leitura do teste.
    $novo = Appointment::withoutGlobalScopes()->where('rescheduled_from_id', $a->id)->firstOrFail();
    expect($a->fresh()->status)->toBe('cancelado')
        ->and($novo->starts_at->format('Y-m-d H:i'))->toBe($opcao['inicio'])
        ->and($novo->starts_at->format('H:i'))->not->toBe('16:00');
    // O mesmo toque de novo (link reenviado, dois toques juntos): não cria uma segunda sessão.
    $this->post($opcao['link'])->assertRedirect()->assertSessionHas('fisio_confirmacao_resultado', fn ($r) => $r !== 'remarcado');
    // SUPERADMIN: leitura do teste.
    expect(Appointment::withoutGlobalScopes()->where('rescheduled_from_id', $a->id)->count())->toBe(1);

    // Link adulterado não remarca; fora do prazo da política também não.
    $this->post(str_replace('inicio=', 'inicio=x', $opcao['link']))->assertForbidden();
    $perto = ($this->marcar)(now()->addHours(5)->format('Y-m-d').' 14:00');
    $this->travelTo($perto->starts_at->copy()->subHours(3));
    expect(($this->inertia)(app(ConfirmacaoDaConsulta::class)->link($perto), 'Fisio/Public/Confirmacao')['remarcar'])->toBe([]);
});

it('E1-07 · UC-FPRP-03 · UC-FPRP-04 · consulta realizada entra na linha do tempo e avança a etapa do laudo pelo contrato, uma vez só', function () {
    $chamadas = new ArrayObject;
    app()->instance(EtapaDoLaudo::class, new class($chamadas) implements EtapaDoLaudo {
        public function __construct(private readonly ArrayObject $chamadas) {}

        public function consultaRealizada(int $businessId, int $contactId): bool
        {
            $this->chamadas->append([$businessId, $contactId]);

            return true;
        }

        public function laudoPronto(int $businessId, int $contactId): bool
        {
            return false;
        }
    });
    $a = ($this->marcar)("{$this->quarta} 08:30");
    $this->travelTo(Carbon::parse("{$this->quarta} 09:30"));
    app(AgendaService::class)->mudarStatus($a, 'realizado', ($this->evolucao)($a));
    // Rodar o listener de novo não duplica a linha do tempo.
    event(new \Modules\Fisio\Events\ConsultaRealizada($this->b98, (int) $a->id));

    // SUPERADMIN: leitura do teste.
    $eventos = EventoDaJornada::withoutGlobalScopes()->where('patient_id', $this->p->id)->where('tipo', 'consulta_realizada')->get();
    expect($eventos)->toHaveCount(1)
        ->and($eventos[0]->titulo)->toBe('Consulta realizada')
        ->and(count($chamadas))->toBeGreaterThan(0)
        ->and($chamadas[0])->toBe([$this->b98, (int) $this->p->contact_id]);
});

/** Liga também o pacote do NucleoPaciente (o export/import FHIR é dele) para 98 e 99. */
function e1fNucleoLigado($t): void
{
    $fake = Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, [F::PACOTE, 'nucleopaciente_module'], true) && in_array((int) $biz, [$t->b98, $t->b99], true));
    app()->instance(\App\Utils\ModuleUtil::class, $fake);
}

it('E1-09 · UC-FPO-01 · UC-FPO-02 · UC-FPO-03 · exportar o prontuário em FHIR e PDF leva a autoria e a assinatura de cada atendimento; a 99 não exporta o da 98', function () {
    e1fNucleoLigado($this);
    $a = ($this->marcar)("{$this->quarta} 08:30");
    $record = ($this->evolucao)($a);
    F::como($this, $this->u98);

    $json = $this->get("/fisio/prontuario/{$this->p->id}/exportar.json")->assertOk()->assertHeader('Content-Type', 'application/fhir+json; charset=utf-8')->getContent();
    $bundle = json_decode((string) $json, true);
    $prov = collect($bundle['entry'])->pluck('resource')->firstWhere('resourceType', 'Provenance');
    $enc = collect($bundle['entry'])->pluck('resource')->firstWhere('resourceType', 'Encounter');
    expect($prov)->not->toBeNull()
        ->and($prov['target'][0]['reference'])->toBe('Encounter/'.$enc['id'])
        ->and($prov['signature'][0]['who']['display'])->toContain(F::CREFITO)
        ->and($prov['entity'][0]['what']['display'])->toBe('sha256:'.hash('sha256', (string) DB::table('fisio_records')->where('id', $record)->value('body')))
        // O Encounter continua sem nome de profissional (é o mesmo do "Baixar meu histórico").
        ->and(json_encode($enc))->not->toContain(F::CREFITO);

    $pdf = $this->get("/fisio/prontuario/{$this->p->id}/exportar.pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    expect(str_starts_with((string) $pdf->getContent(), '%PDF'))->toBeTrue()
        ->and(Auditoria::query()->where('business_id', $this->b98)->where('paciente_id', $this->p->id)->where('evento', 'download')->count())->toBe(2);
    // UC-FPO-02: o PDF legível sai destas linhas — a de autoria diz quem assinou (conselho) e o sha256.
    $autoria = collect(ProntuarioPortatil::linhas($bundle))->where('secao', 'Autoria e assinatura')
        ->first(fn (array $l) => str_contains($l['texto'], 'Encounter/'.$enc['id']));
    expect($autoria)->not->toBeNull()
        ->and($autoria['texto'])->toContain('assinado por')->toContain(F::CREFITO)
        ->toContain('sha256:'.hash('sha256', (string) DB::table('fisio_records')->where('id', $record)->value('body')));

    F::como($this, $this->u99);
    $this->get("/fisio/prontuario/{$this->p->id}/exportar.json")->assertNotFound();
});

it('E1-09 · UC-FPO-04 · UC-FPO-05 · importar FHIR ou PDF de outro sistema guarda o arquivo como chegou, com autor e assinatura, e baixa igual', function () {
    e1fNucleoLigado($this);
    Storage::fake('local');
    F::como($this, $this->u98);
    $bundle = ['resourceType' => 'Bundle', 'type' => 'collection', 'entry' => [
        ['resource' => ['resourceType' => 'Encounter', 'id' => 'enc-ext-1', 'status' => 'finished']],
        ['resource' => ['resourceType' => 'Provenance', 'id' => 'prov-ext-1', 'target' => [['reference' => 'Encounter/enc-ext-1']],
            'agent' => [['who' => ['display' => 'Dra. Fictícia · CRM-SC 00000']]],
            'signature' => [['type' => [['code' => '1.2.840.10065.1.12.1.1']], 'when' => '2026-11-30T10:00:00Z', 'who' => ['display' => 'Dra. Fictícia · CRM-SC 00000']]]]],
    ]];
    $texto = json_encode($bundle, JSON_UNESCAPED_UNICODE);
    $this->from("/fisio/prontuario/{$this->p->id}")->post("/fisio/prontuario/{$this->p->id}/importar", [
        'arquivo' => UploadedFile::fake()->createWithContent('prontuario-externo.json', (string) $texto),
    ])->assertSessionHasNoErrors();
    $pdfAssinado = "%PDF-1.7\n1 0 obj << /Type /Sig /Filter /Adobe.PPKLite /SubFilter /adbe.pkcs7.detached /ByteRange [0 10 20 30] >> endobj\n%%EOF";
    $this->from("/fisio/prontuario/{$this->p->id}")->post("/fisio/prontuario/{$this->p->id}/importar", [
        'arquivo' => UploadedFile::fake()->createWithContent('laudo-externo.pdf', $pdfAssinado),
    ])->assertSessionHasNoErrors();

    $imps = Importacao::query()->where('business_id', $this->b98)->where('paciente_id', $this->p->id)->orderBy('id')->get();
    expect($imps)->toHaveCount(2)
        ->and($imps[0]->formato)->toBe('fhir')
        ->and($imps[0]->sha256)->toBe(hash('sha256', (string) $texto))
        ->and($imps[0]->resumo['autores'])->toContain('Dra. Fictícia · CRM-SC 00000')
        ->and($imps[0]->resumo['assinaturas'][0]['quando'])->toBe('2026-11-30T10:00:00Z')
        ->and($imps[1]->formato)->toBe('pdf')
        ->and($imps[1]->resumo['assinado_digitalmente'])->toBeTrue();
    // Baixa exatamente o que entrou (mesmo sha256) — a assinatura do PDF fica intacta.
    $baixado = $this->get("/fisio/prontuario/{$this->p->id}/importados/{$imps[1]->id}")->assertOk()->getContent();
    expect(hash('sha256', (string) $baixado))->toBe(hash('sha256', $pdfAssinado))
        ->and(Auditoria::query()->where('evento', 'importacao')->where('paciente_id', $this->p->id)->count())->toBe(2);
    // Baixar o importado entra na trilha (np_auditoria), com o id e o sha256 do arquivo.
    $trilha = Auditoria::query()->where('business_id', $this->b98)->where('paciente_id', $this->p->id)->where('evento', 'download')->latest('id')->first();
    expect($trilha)->not->toBeNull()
        ->and($trilha->detalhes['origem'] ?? null)->toBe('importacao')
        ->and((int) ($trilha->detalhes['importacao_id'] ?? 0))->toBe((int) $imps[1]->id)
        ->and($trilha->detalhes['sha256'] ?? null)->toBe(hash('sha256', $pdfAssinado));

    // Arquivo que não é FHIR nem PDF: recusa com o que fazer. Só quem edita importa; a 99 não vê.
    $this->from("/fisio/prontuario/{$this->p->id}")->post("/fisio/prontuario/{$this->p->id}/importar", [
        'arquivo' => UploadedFile::fake()->createWithContent('x.json', '{"resourceType":"Patient"}'),
    ])->assertSessionHasErrors('arquivo');
    $leitor = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant());
    F::como($this, $leitor);
    $this->post("/fisio/prontuario/{$this->p->id}/importar", ['arquivo' => UploadedFile::fake()->createWithContent('y.pdf', $pdfAssinado)])->assertForbidden();
    F::como($this, $this->u99);
    $this->get("/fisio/prontuario/{$this->p->id}/importados/{$imps[0]->id}")->assertNotFound();
});

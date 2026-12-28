<?php

declare(strict_types=1);
// @covers-us US-FISIO-120
// Gestão da fisioterapia (UC-FGES-01..08): a agenda gasta o pacote, avisos, encerrar, passar consultas,
// prontuário cifrado e registro de abertura. Tudo nasce desligado e é fictício.

use App\Services\Funcoes\FuncoesDaEmpresa;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Entities\AppointmentType;
use Modules\Fisio\Entities\Record;
use Modules\Fisio\Services\Agenda\AgendaService;
use Modules\Fisio\Services\Pacotes\PacoteDaConsulta;
use Modules\Fisio\Services\Pacotes\SaldoDoPacote;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['fisio_appointments', 'fisio_package_ledger', 'empresa_funcoes'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    $this->b = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    F::pacote([$this->b, $this->b99]);
    F::como($this, $this->u);
    $this->p = F::paciente($this->b, $this->u->id);
    $this->saldo = app(SaldoDoPacote::class);
    $this->agenda = app(AgendaService::class);
    $this->tipo = AppointmentType::query()->create(['business_id' => $this->b, 'name' => 'Sessão', 'duration_min' => 50]);
    $this->ligar = fn (string $f, array $a = []) => app(FuncoesDaEmpresa::class)->definir($this->b, 'fisio', $f, true, $a);
    $this->marcar = fn (int $dias = 1, int $hora = 9, ?int $prof = null, ?int $pac = null): Appointment => $this->agenda->marcar($this->b, ['patient_id' => $pac ?? $this->p->id, 'professional_id' => $prof ?? $this->u->id, 'type_id' => $this->tipo->id, 'starts_at' => now()->addDays($dias)->setTime($hora, 0)]);
    $this->evolucao = fn () => Record::query()->create(['business_id' => $this->b, 'patient_id' => $this->p->id, 'kind' => 'evolucao', 'body' => ['conduta' => 'Texto Fixture'], 'signed_by' => $this->u->id, 'signed_crefito' => F::CREFITO, 'signed_at' => now()]);
    $this->pacote = fn (int $n = 10, ?string $validade = null) => $this->saldo->abrir($this->p, 'Pacote Fixture', $n, $validade, null, (int) $this->u->id);
});

it('UC-FGES-01 · atendimento realizado gasta uma sessão, uma vez só; desligado, não gasta', function () {
    $pk = ($this->pacote)();
    $this->agenda->mudarStatus(($this->marcar)(), 'realizado', ($this->evolucao)()->id);
    expect($this->saldo->saldo($pk))->toBe(10);
    ($this->ligar)('pacote_automatico');
    $a = ($this->marcar)(2);
    $this->agenda->mudarStatus($a, 'realizado', ($this->evolucao)()->id);
    app(PacoteDaConsulta::class)->aoMudar($a->fresh());
    expect($this->saldo->saldo($pk))->toBe(9);
});

it('UC-FGES-02 · falta e cancelamento seguem a regra da clínica; cancelar com aviso nunca gasta', function () {
    ($this->ligar)('pacote_automatico');
    $pk = ($this->pacote)();
    $this->agenda->mudarStatus(($this->marcar)(3), 'faltou');
    expect($this->saldo->saldo($pk))->toBe(10);
    ($this->ligar)('pacote_automatico', ['falta_gasta' => true, 'tardio_gasta' => true]);
    $this->agenda->mudarStatus(($this->marcar)(4), 'faltou');
    expect($this->saldo->saldo($pk))->toBe(9);
    $this->agenda->cancelar(($this->marcar)(20), 'paciente');
    expect($this->saldo->saldo($pk))->toBe(9);
    $tarde = ($this->marcar)(5);
    $this->agenda->cancelar($tarde, 'paciente', null, $tarde->starts_at->copy()->subMinutes(10));
    expect($this->saldo->saldo($pk))->toBe(8);
    $clinica = ($this->marcar)(6);
    $this->agenda->cancelar($clinica, 'clinica', null, $clinica->starts_at->copy()->subMinutes(10));
    expect($this->saldo->saldo($pk))->toBe(8);
});

it('UC-FGES-03 · pacote vencido ou zerado não fica negativo: gasta o próximo, ou nenhum', function () {
    ($this->ligar)('pacote_automatico');
    $velho = ($this->pacote)(5, now()->subDay()->toDateString());
    $novo = ($this->pacote)(1);
    foreach ([1, 2] as $d) {
        $this->agenda->mudarStatus(($this->marcar)($d), 'realizado', ($this->evolucao)()->id);
    }
    expect($this->saldo->saldo($velho))->toBe(5)->and($this->saldo->saldo($novo))->toBe(0);
});

it('UC-FGES-04 · aviso de pacote vencendo, vencido com sobra e acabando', function () {
    ($this->ligar)('aviso_pacote', ['dias' => 10, 'sessoes' => 1]);
    ($this->pacote)(8, now()->addDays(5)->toDateString());
    ($this->pacote)(3, now()->subDays(2)->toDateString());
    ($this->pacote)(1);
    ($this->pacote)(9, now()->addDays(60)->toDateString());
    $m = collect(app(PacoteDaConsulta::class)->avisos($this->b))->where('paciente_id', $this->p->id)->pluck('motivo')->values()->all();
    expect($m)->toBe(['venceu com 3 sessões sobrando', 'vence em '.now()->addDays(5)->format('d/m/Y'), 'resta 1 sessão']);
});

it('UC-FGES-05 · a clínica encerra o pacote: a sobra sai por lançamento inverso e a usada fica', function () {
    $pk = ($this->pacote)();
    $this->saldo->consumir($pk, (int) $this->u->id);
    $this->post("/fisio/gestao/pacotes/{$pk->id}/encerrar", ['motivo' => 'mudou de cidade'])->assertSessionHasNoErrors();
    $this->post("/fisio/gestao/pacotes/{$pk->id}/encerrar", ['motivo' => 'de novo'])->assertSessionHasNoErrors();
    expect($this->saldo->saldo($pk))->toBe(0)->and($this->saldo->usadas($pk))->toBe(1)->and($pk->fresh()->status)->toBe('encerrado')
        ->and(DB::table('fisio_package_ledger')->where('package_id', $pk->id)->where('ref', 'encerrado')->count())->toBe(1);
});

it('UC-FGES-06 · passar as consultas de quem faltou: passa o que cabe e devolve o que não coube', function () {
    $outro = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    $a = ($this->marcar)(2, 9);
    $b = ($this->marcar)(2, 11);
    $fora = ($this->marcar)(9, 9);
    ($this->marcar)(2, 11, (int) $outro->id, F::paciente($this->b, $this->u->id)->id);
    $dia = now()->addDays(2)->toDateString();
    $r = $this->post('/fisio/gestao/passar-consultas', ['de' => $this->u->id, 'para' => $outro->id, 'inicio' => $dia, 'fim' => $dia, 'motivo' => 'atestado']);
    $r->assertSessionHasNoErrors();
    expect((int) $a->fresh()->professional_id)->toBe((int) $outro->id)->and((int) $b->fresh()->professional_id)->toBe((int) $this->u->id)
        ->and((int) $fora->fresh()->professional_id)->toBe((int) $this->u->id)->and(session('fisio_textos.0.texto'))->toContain('11:00');
    expect(DB::table('activity_log')->where('log_name', 'fisio.agenda')->where('subject_id', $a->id)->count())->toBe(1);
});

it('UC-FGES-07 · com a cifra ligada o registro novo fica ilegível no banco e o antigo continua legível', function () {
    $antigo = ($this->evolucao)();
    ($this->ligar)('cifrar');
    $novo = ($this->evolucao)();
    $cru = fn ($r) => (string) DB::table('fisio_records')->where('id', $r->id)->value('body');
    expect($cru($antigo))->toContain('Fixture')->and($cru($novo))->not->toContain('Fixture')->toContain('_c')
        ->and($novo->fresh()->body)->toBe(['conduta' => 'Texto Fixture'])->and($antigo->fresh()->body)->toBe(['conduta' => 'Texto Fixture']);
});

it('UC-FGES-09 · com a cifra ligada, pré-anamnese, laudo biopsicossocial e documento emitido também ficam ilegíveis no banco', function () {
    ($this->ligar)('cifrar');
    $base = ['business_id' => $this->b, 'patient_id' => $this->p->id];
    foreach ([['fisio_pre_anamneses', 'body', \Modules\Fisio\Entities\PreAnamnese::class, ['channel' => 'portal']], ['fisio_laudos_bps', 'dados', \Modules\Fisio\Entities\LaudoBiopsicossocial::class, ['modelo' => 'ses_sc', 'created_by' => $this->u->id]],
        ['fisio_issued_documents', 'conteudo', \Modules\Fisio\Entities\DocumentoEmitido::class, ['kind' => 'declaracao', 'issued_by' => $this->u->id]]] as [$tabela, $coluna, $model, $o]) {
        $x = $model::withoutGlobalScopes()->create([$coluna => ['queixa' => 'Texto Fixture']] + $base + $o); // SUPERADMIN: fixture na empresa do teste.
        expect((string) DB::table($tabela)->where('id', $x->id)->value($coluna))->not->toContain('Fixture')->toContain('_c')
            ->and($model::withoutGlobalScopes()->find($x->id)->{$coluna})->toBe(['queixa' => 'Texto Fixture']); // SUPERADMIN: idem.
    }
    $cru = fn () => (string) DB::table('fisio_patients')->where('id', $this->p->id)->value('goals');
    DB::table('fisio_patients')->where('id', $this->p->id)->update(['goals' => json_encode(['Objetivo antigo'])]);
    expect($this->p->fresh()->goals)->toBe(['Objetivo antigo']); // o que já estava gravado segue legível
    $this->p->fresh()->update(['goals' => ['Objetivo Fixture']]);
    expect($cru())->not->toContain('Fixture')->toContain('_c')->and($this->p->fresh()->goals)->toBe(['Objetivo Fixture']);
});

it('UC-FGES-09 · com a cifra ligada, medicamento, comorbidade escrita, notas do programa e recados também ficam ilegíveis no banco', function () {
    $base = ['business_id' => $this->b, 'patient_id' => $this->p->id];
    $antigo = \Modules\Fisio\Entities\MedicamentoPaciente::query()->create(['name' => 'Remédio antigo', 'source' => 'manual', 'created_by' => $this->u->id] + $base);
    expect(DB::table('fisio_patient_medications')->where('id', $antigo->id)->value('name'))->toBe('Remédio antigo'); // desligada, grava como sempre
    ($this->ligar)('cifrar');

    $programa = \Modules\Fisio\Entities\Program::factory()->create($base + ['created_by' => $this->u->id, 'stop_instruction' => 'Pare Fixture', 'crisis_items' => ['Respirar Fixture']]);
    $exercicio = \Modules\Fisio\Entities\Exercise::factory()->create(['business_id' => $this->b]);
    // Sem empresa na sessão (portal, fila): quem diz se cifra é o registro.
    session()->forget('user.business_id');
    $feitos = [
        [$programa, ['stop_instruction' => 'Pare Fixture', 'crisis_items' => ['Respirar Fixture']]],
        [\Modules\Fisio\Entities\ProgramItem::withoutGlobalScopes()->create($i = ['notes' => 'Devagar Fixture', 'contraindication_justification' => 'Liberado Fixture', 'program_id' => $programa->id, 'exercise_id' => $exercicio->id, 'times_per_day' => 1, 'position' => 1]), $i], // SUPERADMIN: fixture na empresa do teste.
        [\Modules\Fisio\Entities\MedicamentoPaciente::withoutGlobalScopes()->create($i = ['name' => str_repeat('Fixture ', 15), 'dose' => 'Fixture 1', 'frequency' => str_repeat('Fixture ', 15), 'source' => 'manual', 'created_by' => $this->u->id] + $base), $i], // SUPERADMIN: idem.
        [\Modules\Fisio\Entities\PatientSocial::withoutGlobalScopes()->create($i = ['comorbidades_outras' => 'Fixture', 'comorbidades' => ['fixture']] + $base), $i], // SUPERADMIN: idem.
        [\Modules\Fisio\Entities\Checkin::withoutGlobalScopes()->create($i = ['note' => 'Dia Fixture', 'date' => now()->toDateString(), 'pain' => 3] + $base), ['note' => 'Dia Fixture']], // SUPERADMIN: idem.
    ];
    foreach ($feitos as [$x, $campos]) {
        $cru = (array) DB::table($x->getTable())->where('id', $x->id)->first();
        foreach ($campos as $campo => $valor) {
            if (str_contains(json_encode($valor), 'ixture')) {
                expect((string) $cru[$campo])->not->toContain('ixture')->and($x::withoutGlobalScopes()->find($x->id)->{$campo})->toBe($valor); // SUPERADMIN: idem.
            }
        }
    }
    // Salvar sem mudar não acusa mudança; mudar o antigo passa a cifrar só o que mudou.
    $m = $antigo->fresh();
    $m->fill(['dose' => '10 mg'])->save();
    $cru = DB::table('fisio_patient_medications')->where('id', $m->id)->first(['name', 'dose']);
    expect($cru->name)->toBe('Remédio antigo')->and($cru->dose)->not->toContain('10 mg')->and($m->fresh()->dose)->toBe('10 mg');
    $m = $m->fresh();
    $m->dose = '10 mg';
    expect($m->isDirty())->toBeFalse();
});

it('UC-FGES-09 · com a cifra ligada, o histórico do medicamento alterado também não guarda o texto aberto', function () {
    ($this->ligar)('cifrar');
    $s = app(\Modules\Fisio\Services\MedicamentosDoPaciente::class);
    $m = $s->incluir($this->p, ['nome' => 'Remédio Fixture', 'dose' => '75 mg'], $this->u);
    $s->alterar($m, ['dose' => '150 mg'], $this->u);
    $l = (string) DB::table('activity_log')->where('subject_id', $m->id)->where('description', 'fisio.medicamento.alterado')->value('properties');
    expect($l)->toContain('"campos":["dose"]')->not->toContain('150 mg')->not->toContain('75 mg')->and($m->fresh()->dose)->toBe('150 mg');
});

it('UC-FGES-10 · baixar o prontuário, abrir o preparo e gravar na ficha entram no relatório de acessos, uma linha cada', function () {
    $a = ($this->marcar)(2, 9);
    $this->get("/fisio/agenda/atendimentos/{$a->id}/preparo")->assertSuccessful();
    $this->get("/fisio/pacientes/{$this->p->id}/prontuario.pdf")->assertOk();
    $this->get('/fisio/pacientes/999999999')->assertNotFound();
    $l = collect(app(\Modules\Clinica\Services\PedidosDoTitular::class)->acessos($this->b, now(), now(), (int) $this->p->contact_id)->items());
    expect($l->pluck('acao')->sort()->values()->all())->toBe(['abriu o preparo da consulta', 'baixou a ficha (prontuario)'])->and($l->pluck('origem')->unique()->all())->toBe(['fisio']);
});

it('UC-FGES-10 · o que a mesma tela carrega depois conta na mesma abertura', function () {
    $url = "/fisio/pacientes/{$this->p->id}";
    $n = fn () => DB::table('clinica_acessos')->where('business_id', $this->b)->where('contact_id', $this->p->contact_id)->where('user_id', $this->u->id)->count();
    $pedaco = fn () => F::props($this, $this->u, $url, 'Fisio/Pacientes/Show', 'prontuario');
    $pedaco();
    expect($n())->toBe(1);
    $pedaco();
    $this->get($url)->assertOk();
    $pedaco();
    expect($n())->toBe(2);
    $this->travel(31)->minutes();
    $pedaco();
    expect($n())->toBe(3);
});

it('UC-FGES-10 · outra tela e arquivo baixado têm sempre a própria linha', function () {
    $a = ($this->marcar)(2, 9);
    $l = fn () => DB::table('clinica_acessos')->where('business_id', $this->b)->where('contact_id', $this->p->contact_id)->where('user_id', $this->u->id)->orderBy('id')->pluck('acao')->all();
    $this->get("/fisio/pacientes/{$this->p->id}")->assertOk();
    $h = ['X-Inertia-Partial-Data' => 'x'];
    $this->get("/fisio/agenda/atendimentos/{$a->id}/preparo", $h);
    $this->get("/fisio/pacientes/{$this->p->id}/prontuario.pdf", $h)->assertOk();
    $this->get("/fisio/pacientes/{$this->p->id}/prontuario.pdf", $h)->assertOk();
    expect($l())->toBe(['abriu a ficha', 'abriu o preparo da consulta', 'baixou a ficha (prontuario)', 'baixou a ficha (prontuario)']);
});

it('UC-FGES-08 · abrir a ficha fica registrado; quem só lê não liga função; a 99 não alcança', function () {
    $this->get("/fisio/pacientes/{$this->p->id}")->assertOk();
    expect(DB::table('clinica_acessos')->where('business_id', $this->b)->where('contact_id', $this->p->contact_id)->where('user_id', $this->u->id)->where('origem', 'fisio')->count())->toBe(1);
    $pk = ($this->pacote)();
    F::como($this, $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant()));
    $this->get('/fisio/gestao')->assertOk();
    $this->post('/fisio/gestao/funcoes/cifrar', ['ligada' => true])->assertForbidden();
    F::como($this, $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededSupportClientTenant()));
    $this->post("/fisio/gestao/pacotes/{$pk->id}/encerrar", ['motivo' => 'x'])->assertNotFound();
});

it('UC-FGES-11 · a sessão se conclui pela agenda quando a evolução do dia está assinada, e cada evolução fecha uma sessão só', function () {
    [$a, $b] = [($this->marcar)(0, 9), ($this->marcar)(0, 15)];
    $ir = fn (Appointment $x, string $s) => $this->post("/fisio/agenda/atendimentos/{$x->id}/status", ['status' => $s]);
    $ir($a, 'em_atendimento')->assertSessionHasNoErrors();
    $ir($a, 'realizado')->assertSessionHasErrors('record_id');
    $reg = ($this->evolucao)();
    $ir($a, 'realizado')->assertSessionHasNoErrors();
    expect($a->fresh()->status)->toBe('realizado')->and((int) $a->fresh()->record_id)->toBe((int) $reg->id);
    $ir($b, 'realizado')->assertSessionHasErrors('record_id');
    expect($b->fresh()->status)->toBe('agendado');
});

it('UC-FAG-06 · assinar a evolução conclui a única sessão aberta do dia; a avaliação também; com duas, nenhuma ou outro profissional, só assina', function () {
    Illuminate\Support\Facades\Http::fake();
    Illuminate\Support\Facades\Queue::fake();
    $titulos = DB::table('fin_titulos')->where('business_id', $this->b)->count();
    $assinar = fn (string $kind = 'evolucao', array $body = ['conduta' => 'Texto Fixture', 'resposta_paciente' => 'Texto Fixture']) => $this->post("/fisio/pacientes/{$this->p->id}/registros", ['kind' => $kind, 'body' => $body]);
    $chegou = fn (Appointment $x): Appointment => $this->agenda->mudarStatus($x, 'chegou');

    // Nenhuma começou: só assina.
    $a = ($this->marcar)(0, 9);
    $assinar()->assertSessionHasNoErrors()->assertSessionHas('success', 'Registro assinado.');
    expect($a->fresh()->status)->toBe('agendado');

    // Uma aberta: conclui, com o registro ligado.
    $chegou($a);
    $assinar()->assertSessionHasNoErrors()->assertSessionHas('success', 'Registro assinado e sessão das 09:00 concluída.');
    $ultimo = (int) Record::query()->where('patient_id', $this->p->id)->max('id');
    expect($a->fresh()->status)->toBe('realizado')->and((int) $a->fresh()->record_id)->toBe($ultimo);

    // Sessão de outro profissional não conclui; a avaliação inicial conclui como a evolução.
    $outro = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    $do = $chegou(($this->marcar)(0, 11, $outro->id));
    $assinar()->assertSessionHas('success', 'Registro assinado.');
    $ini = $chegou(($this->marcar)(0, 13));
    $assinar('avaliacao', array_fill_keys(['queixa_principal', 'historia_doenca', 'exame_fisico', 'diagnostico_cinesiologico', 'objetivos', 'plano_tratamento'], 'Texto Fixture'))->assertSessionHas('success', 'Registro assinado e sessão das 13:00 concluída.');
    expect($do->fresh()->status)->toBe('chegou')->and($ini->fresh()->status)->toBe('realizado');

    $b = $chegou(($this->marcar)(0, 14));
    // Duas abertas: não adivinha; o botão da agenda resolve depois.
    $c = $chegou(($this->marcar)(0, 16));
    $assinar()->assertSessionHas('success', 'Registro assinado. Há mais de uma sessão aberta hoje: conclua a certa na agenda.');
    expect($b->fresh()->status)->toBe('chegou')->and($c->fresh()->status)->toBe('chegou');
    $this->post("/fisio/agenda/atendimentos/{$c->id}/status", ['status' => 'realizado'])->assertSessionHasNoErrors();
    expect($c->fresh()->status)->toBe('realizado');

    // Concluir não envia mensagem nem cria cobrança.
    Illuminate\Support\Facades\Http::assertNothingSent();
    Illuminate\Support\Facades\Queue::assertNothingPushed();
    expect(DB::table('fin_titulos')->where('business_id', $this->b)->count())->toBe($titulos);
});

it('UC-FAG-06 · se a conclusão falhar, a assinatura também não vale', function () {
    $a = $this->agenda->mudarStatus(($this->marcar)(0, 9), 'chegou');
    Illuminate\Support\Facades\Event::listen(\Modules\Fisio\Events\ConsultaRealizada::class, fn () => throw new RuntimeException('falha fixture'));
    $antes = Record::query()->where('patient_id', $this->p->id)->count();
    $this->withoutExceptionHandling();
    expect(fn () => $this->post("/fisio/pacientes/{$this->p->id}/registros", ['kind' => 'evolucao', 'body' => ['conduta' => 'x', 'resposta_paciente' => 'x']]))->toThrow(RuntimeException::class);
    expect(Record::query()->where('patient_id', $this->p->id)->count())->toBe($antes)->and($a->fresh()->status)->toBe('chegou');
});

it('UC-FAG-06 · o botão aceita a evolução que o mesmo profissional assinou em outro dia, uma por sessão, nunca a de outra sessão', function () {
    $outro = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    $em = function (int $dia, int $hora = 9): Appointment {
        $a = $this->agenda->mudarStatus(($this->marcar)(0, $hora), 'em_atendimento');
        $a->forceFill(['starts_at' => now()->addDays($dia)->setTime($hora, 0), 'ends_at' => now()->addDays($dia)->setTime($hora, 50)])->save();

        return $a;
    };
    $assinado = fn (int $dia, ?int $quem = null) => Record::query()->create(['business_id' => $this->b, 'patient_id' => $this->p->id, 'kind' => 'evolucao', 'body' => ['conduta' => 'Texto Fixture'], 'signed_by' => $quem ?? $this->u->id, 'signed_crefito' => F::CREFITO, 'signed_at' => now()->addDays($dia)->setTime(8, 0)]);
    $concluir = fn (Appointment $a) => $this->post("/fisio/agenda/atendimentos/{$a->id}/status", ['status' => 'realizado']);

    $seg = $em(-5);
    // Anterior à sessão, ou assinada depois por outra pessoa: não serve.
    $assinado(-6);
    $assinado(-4, $outro->id);
    $concluir($seg)->assertSessionHasErrors('record_id');
    // Do mesmo profissional, mas num dia que tem outra sessão em aberto: é daquela.
    $qua = $em(-3);
    $daQuarta = $assinado(-3);
    $concluir($seg)->assertSessionHasErrors('record_id');
    // Assinada depois, em dia livre: conclui a de segunda.
    $depois = $assinado(-2);
    $concluir($seg)->assertSessionHasNoErrors();
    expect($seg->fresh()->status)->toBe('realizado')->and((int) $seg->fresh()->record_id)->toBe((int) $depois->id);
    $concluir($qua)->assertSessionHasNoErrors();
    expect((int) $qua->fresh()->record_id)->toBe((int) $daQuarta->id);
    // Já ligada a uma sessão: não conclui outra, nem pedida pelo número.
    $x = $em(-1, 15);
    $this->post("/fisio/agenda/atendimentos/{$x->id}/status", ['status' => 'realizado', 'record_id' => $depois->id])->assertSessionHasErrors('record_id');
    expect($x->fresh()->status)->toBe('em_atendimento');
});

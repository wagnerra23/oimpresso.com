<?php

declare(strict_types=1);
// @covers-us US-FISIO-085
// @covers-us US-FISIO-086
// @covers-us US-FISIO-087
// @covers-us US-FISIO-088
// @covers-us US-FISIO-089
// @covers-us US-FISIO-090
// Cobre UC-FDC-01..UC-FDC-17 (memory/requisitos/Fisio/_telas/documentos-da-clinica.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\Fisio\Contracts\CertificadoDaEmpresa;
use Modules\Fisio\Contracts\LinkDoPortal;
use Modules\Fisio\Entities\Appointment;
use Modules\Fisio\Entities\AppointmentType;
use Modules\Fisio\Entities\DocumentoEmitido;
use Modules\Fisio\Exceptions\DadoClinicoImutavelException;
use Modules\Fisio\Jobs\EnviarDocumentoWhatsappJob;
use Modules\Fisio\Services\Documentos\DocumentosDaClinica;
use Modules\Fisio\Services\ProntuarioExportacao;
use Modules\Fisio\Tests\Support\CertificadoFalso;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\Fisio\Tests\Support\LinkDoPortalFalso;
use Modules\Whatsapp\Jobs\SendWhatsappMessageJob;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Documentos que a clínica emite (lote G): o que vai para o papel sai do `conteudo` gravado na
 * emissão, então o teste lê o serviço e o HTML da view (sem decodificar o PDF) e prova a rota pelo
 * binário: content-type, 403/404/422 e a linha no activity_log sem PII. A assinatura é provada no
 * binário: /ByteRange e a CMS conferida pelo OpenSSL contra o certificado de teste.
 *
 * Tenant 98 contra 99 (ADR 0358). Sessões da agenda são estado inicial (fixture); a declaração sai
 * do código sob teste. ⚠️ SKIP em SQLite (LC-13).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['activity_log', 'fisio_appointments', 'fisio_issued_documents', 'fisio_document_templates', 'fisio_professional_certificates', 'whatsapp_business_phones'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededSupportClientTenant());
    F::pacote([$this->b98, $this->b99]);
    $this->p = F::paciente($this->b98, $this->u98->id);
    $this->outro = F::paciente($this->b98, $this->u98->id);
    $this->p99 = F::paciente($this->b99, $this->u99->id);
    app()->instance(CertificadoDaEmpresa::class, new class implements CertificadoDaEmpresa
    {
        public function carregar(int $businessId): ?array
        {
            return null;
        }
    });

    Carbon::setTestNow('2026-11-20 16:00:00');
    // SUPERADMIN: fixture de agenda nas duas empresas; o escopo é provado nos asserts.
    $tipo = AppointmentType::withoutGlobalScopes()->create(['business_id' => $this->b98, 'name' => 'Sessão', 'duration_min' => 50]);
    $at = function ($p, string $ini, string $status, ?string $chegou = null) use ($tipo) {
        $i = Carbon::parse($ini);

        return Appointment::withoutGlobalScopes()->create(['business_id' => $p->business_id, 'patient_id' => $p->id, 'professional_id' => $this->u98->id,
            'type_id' => $tipo->id, 'starts_at' => $i, 'ends_at' => $i->copy()->addMinutes(50), 'status' => $status,
            'arrived_at' => $chegou !== null ? Carbon::parse($chegou) : null]);
    };
    $this->s1 = $at($this->p, '2026-11-03 14:00:00', 'realizado', '2026-11-03 13:55:00');
    $this->s2 = $at($this->p, '2026-11-10 14:00:00', 'realizado');
    $this->faltou = $at($this->p, '2026-11-12 14:00:00', 'faltou');
    $this->futura = $at($this->p, '2026-11-25 14:00:00', 'agendado');
    $this->deOutro = $at($this->outro, '2026-11-04 10:00:00', 'realizado');
});

afterEach(fn () => Carbon::setTestNow());

function fdcEmitir($t, array $corpo, $paciente = null)
{
    F::como($t, $t->u98);

    return $t->postJson('/fisio/pacientes/'.($paciente ?? $t->p)->id.'/documentos-clinica', $corpo);
}

function fdcHtml(DocumentoEmitido $doc, ?string $titular = null): string
{
    return view('fisio::pdf.documento-clinica', app(DocumentosDaClinica::class)->paraPdf($doc, $titular))->render();
}

it('UC-FDC-01 · declaração de uma sessão: data, entrada (chegada) e saída; grava no prontuário e no log sem PII', function () {
    $r = fdcEmitir($this, ['tipo' => 'comparecimento', 'modo' => 'sessao', 'atendimento_id' => $this->s1->id])->assertCreated();
    $doc = DocumentoEmitido::query()->findOrFail($r->json('documento.id'));

    expect($doc->kind)->toBe('comparecimento')
        ->and((int) $doc->business_id)->toBe($this->b98)
        ->and($doc->conteudo['texto'])->toContain('em 03/11/2026, das 13:55 às 14:50')
        ->and($doc->hash)->toHaveLength(64);
    $html = fdcHtml($doc);
    expect($html)->toContain('Declaração de comparecimento')
        ->and($html)->toContain('Res. CFM 2.381/2024, art. 4º, III')
        ->and($html)->toContain('sem assinatura digital');

    $log = DB::table('activity_log')->where('log_name', 'fisio')->where('description', 'documento_emitido')->latest('id')->first();
    expect($log)->not->toBeNull();
    $props = json_decode((string) $log->properties, true);
    expect(array_keys($props))->toEqualCanonicalizing(['business_id', 'patient_id', 'documento_id', 'tipo', 'origem'])
        ->and((string) $log->properties)->not->toContain('13:55');

    $pdf = $this->get($r->json('pdf'))->assertOk();
    expect($pdf->headers->get('Content-Type'))->toBe('application/pdf')
        ->and(substr((string) $pdf->getContent(), 0, 5))->toBe('%PDF-');
});

it('UC-FDC-01 · sessão que faltou, futura ou de outro paciente não vira declaração (422) e nada é gravado', function () {
    foreach ([$this->faltou->id, $this->futura->id, $this->deOutro->id] as $id) {
        fdcEmitir($this, ['tipo' => 'comparecimento', 'modo' => 'sessao', 'atendimento_id' => $id])->assertStatus(422)->assertJsonValidationErrors('atendimento_id');
    }
    expect(DocumentoEmitido::query()->count())->toBe(0);
});

it('UC-FDC-02 · declaração do período lista só as sessões realizadas, em ordem de data; sem sessão ou mais de um ano: 422', function () {
    $r = fdcEmitir($this, ['tipo' => 'comparecimento', 'modo' => 'periodo', 'de' => '2026-11-01', 'ate' => '2026-11-20'])->assertCreated();
    $doc = DocumentoEmitido::query()->findOrFail($r->json('documento.id'));

    expect(array_column($doc->conteudo['sessoes'], 'dia'))->toBe(['03/11/2026', '10/11/2026'])
        ->and($doc->conteudo['texto'])->toContain('de 01/11/2026 a 20/11/2026, em 2 sessões');
    expect(fdcHtml($doc))->toContain('Sessões (2)');

    fdcEmitir($this, ['tipo' => 'comparecimento', 'modo' => 'periodo', 'de' => '2026-10-01', 'ate' => '2026-10-31'])->assertStatus(422)->assertJsonValidationErrors('de');
    fdcEmitir($this, ['tipo' => 'comparecimento', 'modo' => 'periodo', 'de' => '2025-01-01', 'ate' => '2026-11-20'])->assertStatus(422)->assertJsonValidationErrors('ate');
});

it('UC-FDC-03 · receituário com órtese, prótese, tecnologia assistiva, recurso, orientação e medicamento estruturado (via, dose, frequência, duração); CREFITO obrigatório; a configuração desliga o medicamento', function () {
    $med = ['categoria' => 'medicamento', 'descricao' => 'Dipirona 500 mg comprimido', 'via' => 'oral', 'dose' => '1 comprimido',
        'frequencia' => 'de 6 em 6 horas se dor', 'duracao' => '3 dias', 'quantidade' => '1 caixa', 'uso' => 'Tomar com água'];
    $itens = [['categoria' => 'ortese', 'descricao' => 'Órtese de punho em posição neutra', 'uso' => 'À noite'],
        ['categoria' => 'tecnologia_assistiva', 'descricao' => 'Bengala de um ponto'], $med];
    fdcEmitir($this, ['tipo' => 'receituario', 'itens' => $itens])->assertStatus(422)->assertJsonValidationErrors('crefito');
    // Medicamento sem via, dose, frequência ou duração não sai; via fora da lista também não.
    fdcEmitir($this, ['tipo' => 'receituario', 'crefito' => F::CREFITO, 'itens' => [['categoria' => 'medicamento', 'descricao' => 'Dipirona 500 mg']]])
        ->assertStatus(422)->assertJsonValidationErrors(['itens.0.via', 'itens.0.dose', 'itens.0.frequencia', 'itens.0.duracao']);
    fdcEmitir($this, ['tipo' => 'receituario', 'crefito' => F::CREFITO, 'itens' => [array_merge($med, ['via' => 'qualquer'])]])
        ->assertStatus(422)->assertJsonValidationErrors('itens.0.via');

    $r = fdcEmitir($this, ['tipo' => 'receituario', 'crefito' => F::CREFITO, 'itens' => $itens])->assertCreated();
    $doc = DocumentoEmitido::query()->findOrFail($r->json('documento.id'));
    // JSON do MySQL reordena as chaves: compara por par chave-valor.
    expect($doc->conteudo['itens'][2])->toEqual($med)
        ->and($doc->conteudo['itens'][1])->toEqual(['categoria' => 'tecnologia_assistiva', 'descricao' => 'Bengala de um ponto']);
    $html = fdcHtml($doc);
    expect($html)->toContain('Receituário fisioterapêutico')->and($html)->toContain('Órtese de punho em posição neutra')
        ->and($html)->toContain('Tecnologia assistiva')->and($html)->toContain('Medicamento')
        ->and($html)->toContain('Via oral · 1 comprimido · de 6 em 6 horas se dor · por 3 dias')
        ->and($html)->toContain('Quantidade: 1 caixa')->and($html)->toContain('Orientação: Tomar com água')->and($html)->toContain(F::CREFITO);

    // A ficha manda categorias e vias para a tela; desligado pela configuração, o medicamento some da tela e é recusado.
    $opcoes = F::props($this, $this->u98, "/fisio/pacientes/{$this->p->id}/documentos", 'Fisio/Pacientes/Show', 'documento_clinica_opcoes');
    expect($opcoes['categorias'])->toHaveKey('medicamento')->and($opcoes['vias'])->toHaveKey('oral');
    config(['fisio.receituario.medicamentos' => false]);
    fdcEmitir($this, ['tipo' => 'receituario', 'crefito' => F::CREFITO, 'itens' => [$med]])
        ->assertStatus(422)->assertJsonValidationErrors('itens.0.categoria');
});

it('UC-FDC-04 · atestado, solicitação de exames e encaminhamento saem com o texto do modelo, os campos e o CREFITO', function () {
    $a = fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO, 'observacao' => 'Compareceu às sessões de 03/11 e 10/11.'])->assertCreated();
    expect(fdcHtml(DocumentoEmitido::query()->findOrFail($a->json('documento.id'))))->toContain('está em tratamento fisioterapêutico')
        ->toContain('Compareceu às sessões de 03/11 e 10/11.');

    // Afastamento do ambiente de trabalho (Res. COFFITO 464/2016, art. 1º, "b"): dias e início, até 90 dias.
    fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO, 'afastamento_dias' => 91, 'afastamento_inicio' => '2026-11-21'])
        ->assertStatus(422)->assertJsonValidationErrors('afastamento_dias');
    $af = fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO, 'afastamento_dias' => 3, 'afastamento_inicio' => '2026-11-21'])->assertCreated();
    expect(fdcHtml(DocumentoEmitido::query()->findOrFail($af->json('documento.id'))))
        ->toContain('afastamento do ambiente de trabalho por <b>3 dias</b>, a partir de <b>21/11/2026</b>')->toContain('Res. COFFITO 464/2016');

    $e = fdcEmitir($this, ['tipo' => 'solicitacao_exames', 'crefito' => F::CREFITO, 'itens' => [['descricao' => 'Ultrassonografia do ombro direito']], 'observacao' => 'Dor ao elevar o braço'])->assertCreated();
    expect(fdcHtml(DocumentoEmitido::query()->findOrFail($e->json('documento.id'))))->toContain('Exames solicitados')->toContain('Ultrassonografia do ombro direito')->toContain('Indicação');

    fdcEmitir($this, ['tipo' => 'encaminhamento', 'crefito' => F::CREFITO])->assertStatus(422)->assertJsonValidationErrors(['destino', 'observacao']);
    $n = fdcEmitir($this, ['tipo' => 'encaminhamento', 'crefito' => F::CREFITO, 'destino' => 'Ortopedia', 'observacao' => 'Reavaliação'])->assertCreated();
    expect(fdcHtml(DocumentoEmitido::query()->findOrFail($n->json('documento.id'))))->toContain('Ortopedia')->toContain('Motivo');
});

it('UC-FDC-05 · modelo da clínica com variáveis vale na próxima emissão, não muda a emitida, e volta ao padrão', function () {
    $antes = fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO])->assertCreated();

    $this->putJson('/fisio/documentos-clinica/modelos/atestado', ['texto' => 'Atesto que {paciente} faz fisioterapia ({sessoes}). {desconhecida}'])
        ->assertOk()->assertJsonPath('modelo.ajustado', true);
    $depois = fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO])->assertCreated();

    $novo = DocumentoEmitido::query()->findOrFail($depois->json('documento.id'));
    expect($novo->conteudo['texto'])->toContain('faz fisioterapia (2 sessões realizadas)')->toContain('{desconhecida}');
    expect(DocumentoEmitido::query()->findOrFail($antes->json('documento.id'))->conteudo['texto'])->toContain('está em tratamento fisioterapêutico');

    $this->putJson('/fisio/documentos-clinica/modelos/atestado', ['texto' => null])->assertOk()->assertJsonPath('modelo.ajustado', false);
    $this->putJson('/fisio/documentos-clinica/modelos/inexistente', ['texto' => 'x'])->assertNotFound();
    // A 99 não enxerga o modelo da 98.
    expect(DB::table('fisio_document_templates')->where('business_id', $this->b99)->count())->toBe(0);
});

it('UC-FDC-06 · emissão não muda nem some; a reimpressão sai do mesmo conteúdo; o prontuário exportado lista os documentos', function () {
    $r = fdcEmitir($this, ['tipo' => 'comparecimento', 'modo' => 'sessao', 'atendimento_id' => $this->s2->id])->assertCreated();
    $doc = DocumentoEmitido::query()->findOrFail($r->json('documento.id'));

    expect(fn () => $doc->fill(['issued_crefito' => 'outro'])->save())->toThrow(DadoClinicoImutavelException::class);
    expect(fn () => $doc->delete())->toThrow(DadoClinicoImutavelException::class);

    $this->get("/fisio/documentos-clinica/{$doc->id}/pdf")->assertOk();
    $this->get("/fisio/documentos-clinica/{$doc->id}/pdf")->assertOk();
    expect(DB::table('activity_log')->where('description', 'documento_impresso')->count())->toBe(2);

    $p = app(ProntuarioExportacao::class)->montar($this->p->fresh(), $this->b98);
    expect(array_column($p['documentos_emitidos'], 'titulo'))->toBe(['Declaração de comparecimento'])
        ->and(view('fisio::pdf.prontuario', $p)->render())->toContain('Documentos emitidos (1)');
});

it('UC-FDC-07 · sem fisio.editar 403; a 99 recebe 404 no paciente e no documento da 98; bloqueado não emite [T0]', function () {
    $r = fdcEmitir($this, ['tipo' => 'comparecimento', 'modo' => 'sessao', 'atendimento_id' => $this->s1->id])->assertCreated();
    $id = (int) $r->json('documento.id');

    $leitor = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant());
    F::como($this, $leitor);
    $this->postJson("/fisio/pacientes/{$this->p->id}/documentos-clinica", ['tipo' => 'atestado', 'crefito' => F::CREFITO])->assertForbidden();
    $this->get("/fisio/documentos-clinica/{$id}/pdf")->assertOk(); // ler/reimprimir exige só fisio.access
    $this->postJson("/fisio/documentos-clinica/{$id}/enviar")->assertForbidden();

    F::como($this, $this->u99);
    $this->postJson("/fisio/pacientes/{$this->p->id}/documentos-clinica", ['tipo' => 'atestado', 'crefito' => F::CREFITO])->assertNotFound();
    $this->get("/fisio/documentos-clinica/{$id}/pdf")->assertNotFound();
    $this->postJson("/fisio/documentos-clinica/{$id}/enviar")->assertNotFound();

    // SUPERADMIN: fixture bloqueia o paciente da 98; o efeito é provado pela rota.
    DB::table('fisio_patients')->where('id', $this->p->id)->update(['blocked_at' => now()]);
    fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO])->assertStatus(422);
    expect(DocumentoEmitido::query()->withoutGlobalScopes()->count())->toBe(1); // SUPERADMIN: conta nas duas empresas
});

it('UC-FDC-08 · a folha do programa leva a folha de acompanhamento (dias × exercícios e a linha da dor); semanas=0 tira', function () {
    $prog = F::programa($this->p, [F::exercicio(null, 'Ponte glútea'), F::exercicio(null, 'Prancha')], $this->u98->id);
    $d = app(\Modules\Fisio\Services\FolhaPrograma::class)->montar($prog, $this->b98, 14);
    expect($d['acompanhamento'])->toHaveCount(14)->and($d['acompanhamento'][0])->toBe(['dia' => '20/11', 'semana' => 'sex']);

    $html = view('fisio::pdf.folha-programa', $d)->render();
    expect($html)->toContain('Meu acompanhamento')->toContain('Dor (0 a 10)')->toContain('1. Ponte glútea');
    expect(view('fisio::pdf.folha-programa', app(\Modules\Fisio\Services\FolhaPrograma::class)->montar($prog, $this->b98, 0))->render())->not->toContain('Meu acompanhamento');

    F::como($this, $this->u98);
    $this->get("/fisio/programas/{$prog->id}/folha.pdf?semanas=4")->assertOk();
    $this->get("/fisio/programas/{$prog->id}/folha.pdf?semanas=5")->assertStatus(302); // validação fora de JSON volta com erro
});

it('UC-FDC-09 · enviar pelo WhatsApp: fila com link e PIN separados e sem dizer o documento; 409 no mesmo dia; wa.me sem canal; sem consentimento 422', function () {
    $portal = new LinkDoPortalFalso();
    app()->instance(LinkDoPortal::class, $portal);
    $r = fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO])->assertCreated();
    $id = (int) $r->json('documento.id');

    $this->postJson("/fisio/documentos-clinica/{$id}/enviar")->assertStatus(422)->assertJson(['erro' => 'sem_consentimento_whatsapp']);
    F::consentir($this->p, 'whatsapp');

    // Sem número ativo no módulo Whatsapp: dois wa.me, o link primeiro.
    $m = $this->postJson("/fisio/documentos-clinica/{$id}/enviar")->assertOk()->assertJson(['modo' => 'manual']);
    expect(urldecode((string) $m->json('wa_me.link')))->toContain('deixou um documento para você')->not->toContain('Atestado');

    F::telefoneWhatsapp($this->b98);
    Bus::fake([EnviarDocumentoWhatsappJob::class]);
    $this->postJson("/fisio/documentos-clinica/{$id}/enviar")->assertStatus(202)->assertJson(['modo' => 'fila']);
    Bus::assertDispatched(EnviarDocumentoWhatsappJob::class, fn ($j) => $j->businessId === $this->b98 && $j->documentoId === $id);

    Bus::fake([SendWhatsappMessageJob::class]);
    (new EnviarDocumentoWhatsappJob($this->b98, $id))->handle();
    $enviados = [];
    Bus::assertDispatched(SendWhatsappMessageJob::class, function ($job) use (&$enviados) {
        $enviados[] = $job;

        return true;
    });
    expect($enviados)->toHaveCount(2)
        ->and($enviados[0]->payload['body'])->toContain('deixou um documento')->not->toContain('Atestado')->not->toContain(LinkDoPortalFalso::PIN)
        ->and($enviados[1]->payload['body'])->toContain(LinkDoPortalFalso::PIN);
    $this->postJson("/fisio/documentos-clinica/{$id}/enviar")->assertStatus(409)->assertJson(['erro' => 'ja_enviado_hoje']);
});

it('UC-FDC-10 · o paciente baixa pelo portal só o próprio documento, com PIN e teleatendimento', function () {
    $r = fdcEmitir($this, ['tipo' => 'comparecimento', 'modo' => 'sessao', 'atendimento_id' => $this->s1->id])->assertCreated();
    $id = (int) $r->json('documento.id');
    $deOutro = fdcEmitir($this, ['tipo' => 'comparecimento', 'modo' => 'sessao', 'atendimento_id' => $this->deOutro->id], $this->outro)->assertCreated();

    $g = F::emitirPortal($this->p);
    auth()->logout();
    $this->get("/fisio/p/{$g['token']}/documentos-clinica/{$id}/pdf")->assertForbidden(); // sem PIN
    $token = F::portalPronto($this, $this->p);

    $props = F::portalProps($this, $token);
    expect(array_column($props['documentos_clinica'], 'id'))->toBe([$id])
        ->and(array_keys($props['documentos_clinica'][0]))->toBe(['id', 'titulo', 'emitido_em']);
    $this->get("/fisio/p/{$token}/documentos-clinica/{$id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get("/fisio/p/{$token}/documentos-clinica/{$deOutro->json('documento.id')}/pdf")->assertNotFound();
});

it('UC-FDC-11 · com o A1 da empresa o PDF sai assinado (ByteRange cobre o arquivo, CMS confere); sem A1 o PDF diz que não tem assinatura', function () {
    $cert = new CertificadoFalso($this->b98);
    app()->instance(CertificadoDaEmpresa::class, $cert);
    $r = fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO])->assertCreated();
    $doc = DocumentoEmitido::query()->findOrFail($r->json('documento.id'));

    expect(fdcHtml($doc, CertificadoFalso::TITULAR))->toContain('Assinado digitalmente com certificado ICP-Brasil de '.CertificadoFalso::TITULAR);
    $bin = (string) $this->get("/fisio/documentos-clinica/{$doc->id}/pdf")->assertOk()->getContent();

    expect(preg_match('/\/ByteRange \[0 (\d+) (\d+) (\d+)\]/', $bin, $m))->toBe(1);
    [$ini, $fim, $resto] = [(int) $m[1], (int) $m[2], (int) $m[3]];
    expect($fim + $resto)->toBe(strlen($bin));
    // /Contents guarda a CMS em DER e completa a reserva com zeros: o tamanho real vem do cabeçalho DER.
    $raw = (string) hex2bin(substr($bin, $ini + 1, $fim - $ini - 2));
    $l = ord($raw[1]);
    $der = substr($raw, 0, $l & 0x80 ? 2 + ($l & 0x7F) + (int) hexdec(bin2hex(substr($raw, 2, $l & 0x7F))) : 2 + $l);
    $dir = sys_get_temp_dir();
    [$dados, $sig, $adulterado] = [tempnam($dir, 'fdc'), tempnam($dir, 'fdc'), tempnam($dir, 'fdc')];
    file_put_contents($dados, substr($bin, 0, $ini).substr($bin, $fim));
    $mexido = substr($bin, 0, $ini).substr($bin, $fim);
    $mexido[200] = $mexido[200] === 'X' ? 'Y' : 'X';
    file_put_contents($adulterado, $mexido);
    file_put_contents($sig, $der);
    $flags = OPENSSL_CMS_BINARY | OPENSSL_CMS_NOVERIFY | OPENSSL_CMS_DETACHED;
    $ok = openssl_cms_verify($dados, $flags, null, [], null, null, null, $sig, OPENSSL_ENCODING_DER);
    $okAdulterado = openssl_cms_verify($adulterado, $flags, null, [], null, null, null, $sig, OPENSSL_ENCODING_DER);
    array_map('unlink', [$dados, $sig, $adulterado]);
    $certInfo = openssl_x509_parse($cert->certPem);
    expect($ok)->toBeTrue()
        ->and($certInfo['subject']['CN'])->toBe(CertificadoFalso::TITULAR)
        ->and(str_contains($bin, '/SubFilter /ETSI.CAdES.detached'))->toBeTrue();
    // Controle negativo: o mesmo conteúdo com um byte trocado não confere.
    expect($okAdulterado)->toBeFalse();
    expect(json_decode((string) DB::table('activity_log')->where('description', 'documento_impresso')->latest('id')->value('properties'), true)['assinado'])->toBeTrue();

    // A 99 não tem A1: o mesmo fluxo sai sem assinatura e o texto diz isso.
    F::como($this, $this->u99);
    $s = $this->postJson("/fisio/pacientes/{$this->p99->id}/documentos-clinica", ['tipo' => 'atestado', 'crefito' => F::CREFITO])->assertCreated();
    $bin99 = (string) $this->get($s->json('pdf'))->assertOk()->getContent();
    expect(str_contains($bin99, '/ByteRange'))->toBeFalse();
});

it('UC-FDC-12 · campos do modelo (texto, data, escolha) são preenchidos na emissão; vazio, data ruim ou opção fora: 422 e nada gravado; modelo com escolha de uma opção não salva', function () {
    F::como($this, $this->u98);
    $this->putJson('/fisio/documentos-clinica/modelos/atestado', ['texto' => 'Atesto {paciente}. {{Turno|manhã}}'])
        ->assertStatus(422)->assertJsonValidationErrors('texto');
    $this->putJson('/fisio/documentos-clinica/modelos/atestado', ['texto' => 'Atesto que {paciente} faz fisioterapia no turno {{Turno|manhã;tarde}}, com retorno em {{Retorno|data}} ({{Local}}).'])
        ->assertOk()->assertJsonPath('modelo.campos.1', ['rotulo' => 'Retorno', 'tipo' => 'data', 'opcoes' => []]);

    $modelos = F::props($this, $this->u98, "/fisio/pacientes/{$this->p->id}/documentos", 'Fisio/Pacientes/Show', 'modelos_documento');
    $atestado = collect($modelos)->firstWhere('tipo', 'atestado');
    expect(array_column($atestado['campos'], 'rotulo'))->toBe(['Turno', 'Retorno', 'Local'])
        ->and($atestado['campos'][0]['opcoes'])->toBe(['manhã', 'tarde']);

    fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO])->assertStatus(422)->assertJsonValidationErrors(['campos.0', 'campos.1', 'campos.2']);
    fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO, 'campos' => ['noite', '2026-13-40', 'Sala 2']])
        ->assertStatus(422)->assertJsonValidationErrors(['campos.0', 'campos.1']);
    expect(DocumentoEmitido::query()->count())->toBe(0);

    $r = fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO, 'campos' => ['tarde', '2026-12-04', 'Sala {paciente} 2']])->assertCreated();
    expect(DocumentoEmitido::query()->findOrFail($r->json('documento.id'))->conteudo['texto'])
        ->toContain('no turno tarde, com retorno em 04/12/2026 (Sala paciente 2).');
});

it('UC-FDC-13 · o PDF leva QR e o endereço de conferência; a página pública mostra clínica, tipo, número e data, sem o paciente; código que não existe: 404', function () {
    $r = fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO, 'observacao' => 'TEXTO-QUE-NAO-SAI-NA-CONFERENCIA'])->assertCreated();
    $doc = DocumentoEmitido::query()->findOrFail($r->json('documento.id'));
    $url = route('fisio.documentos-clinica.conferir', $doc->hash);

    $html = fdcHtml($doc);
    expect($html)->toContain('Confira em '.$url)->toContain('alt="QR para conferir o documento"');

    auth()->logout();
    $pagina = (string) $this->get($url)->assertOk()->assertHeader('X-Robots-Tag', 'noindex')->getContent();
    expect($pagina)->toContain('Documento encontrado')->toContain('Atestado fisioterapêutico nº '.$doc->id)
        ->toContain(F::CREFITO)->toContain($doc->hash)
        ->not->toContain((string) $this->p->fresh()->contact?->name)->not->toContain('TEXTO-QUE-NAO-SAI-NA-CONFERENCIA');
    $this->get(route('fisio.documentos-clinica.conferir', str_repeat('0', 64)))->assertNotFound();
    $this->get('/fisio/conferir/nao-e-hash')->assertNotFound();
    $log = json_decode((string) DB::table('activity_log')->where('description', 'documento_conferido')->latest('id')->value('properties'), true);
    expect(array_keys($log))->toEqualCanonicalizing(['business_id', 'documento_id']);
});

it('UC-FDC-14 · o e-CPF guardado pelo fisioterapeuta assina o que ele emite (o CPF não vai para o papel); senha errada 422; outro usuário e outra empresa usam o A1 da empresa [T0]', function () {
    $empresa = new CertificadoFalso($this->b98);
    app()->instance(CertificadoDaEmpresa::class, $empresa);
    $pessoal = new CertificadoFalso($this->b98, 'MARIA FISIO TESTE:00000000191');
    F::como($this, $this->u98);

    $this->post('/fisio/meu-certificado', ['arquivo' => UploadedFile::fake()->createWithContent('meu.pfx', $pessoal->pfx), 'senha' => 'errada'], ['Accept' => 'application/json'])
        ->assertStatus(422)->assertJsonValidationErrors('arquivo');
    $this->post('/fisio/meu-certificado', ['arquivo' => UploadedFile::fake()->createWithContent('meu.pfx', $pessoal->pfx), 'senha' => 'senha-teste'], ['Accept' => 'application/json'])
        ->assertOk()->assertJsonPath('certificado.titular', 'MARIA FISIO TESTE');
    $linha = DB::table('fisio_professional_certificates')->where('user_id', $this->u98->id)->first();
    expect((int) $linha->business_id)->toBe($this->b98)->and((string) $linha->pfx)->not->toContain(base64_encode($pessoal->pfx))
        ->and((string) $linha->senha)->not->toBe('senha-teste');
    $props = json_decode((string) DB::table('activity_log')->where('description', 'certificado_profissional_salvo')->latest('id')->value('properties'), true);
    expect(array_keys($props))->toEqualCanonicalizing(['business_id', 'user_id']);
    expect(F::props($this, $this->u98, "/fisio/pacientes/{$this->p->id}/documentos", 'Fisio/Pacientes/Show', 'documento_clinica_opcoes')['meu_certificado']['titular'])->toBe('MARIA FISIO TESTE');

    $r = fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO])->assertCreated();
    $gerado = app(\Modules\Fisio\Services\Documentos\PdfDoDocumento::class)->gerar(DocumentoEmitido::query()->findOrFail($r->json('documento.id')));
    expect($gerado['assinado'])->toBeTrue();
    expect(fdcHtml(DocumentoEmitido::query()->findOrFail($r->json('documento.id')), app(\Modules\Fisio\Services\Documentos\AssinaturaPdf::class)->titular($this->b98, (int) $this->u98->id)))
        ->toContain('certificado ICP-Brasil de MARIA FISIO TESTE')->not->toContain('00000000191');

    // Outro fisioterapeuta da mesma empresa, sem e-CPF guardado: assina a empresa.
    $colega = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    expect(app(\Modules\Fisio\Services\Documentos\AssinaturaPdf::class)->titular($this->b98, (int) $colega->id))->toBe(CertificadoFalso::TITULAR);
    // O e-CPF da 98 não serve na 99.
    expect(app(\Modules\Fisio\Services\Documentos\CertificadosDosProfissionais::class)->carregar($this->b99, (int) $this->u98->id))->toBeNull();

    $this->delete('/fisio/meu-certificado', [], ['Accept' => 'application/json'])->assertOk();
    expect(DB::table('fisio_professional_certificates')->where('user_id', $this->u98->id)->count())->toBe(0)
        ->and(app(\Modules\Fisio\Services\Documentos\AssinaturaPdf::class)->titular($this->b98, (int) $this->u98->id))->toBe(CertificadoFalso::TITULAR);

    // Sem fisio.editar não guarda.
    F::como($this, $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant()));
    $this->post('/fisio/meu-certificado', ['arquivo' => UploadedFile::fake()->createWithContent('meu.pfx', $pessoal->pfx), 'senha' => 'senha-teste'], ['Accept' => 'application/json'])->assertForbidden();
});

it('UC-FDC-15 · acompanhante na declaração; atestado com sessão atendida e CID só com autorização; exame com código TUSS', function () {
    $c = fdcEmitir($this, ['tipo' => 'comparecimento', 'modo' => 'sessao', 'atendimento_id' => $this->s1->id, 'acompanhante' => 'Joana Teste'])->assertCreated();
    expect(fdcHtml(DocumentoEmitido::query()->findOrFail($c->json('documento.id'))))->toContain('Acompanhante durante o atendimento: <b>Joana Teste</b>');

    fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO, 'cid' => 'M54.5'])->assertStatus(422)->assertJsonValidationErrors('cid_autorizado');
    fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO, 'cid' => 'lombar', 'cid_autorizado' => true])->assertStatus(422)->assertJsonValidationErrors('cid');
    fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO, 'atendimento_id' => $this->faltou->id])->assertStatus(422)->assertJsonValidationErrors('atendimento_id');
    $a = fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO, 'cid' => 'm54.5', 'cid_autorizado' => true, 'atendimento_id' => $this->s1->id])->assertCreated();
    expect(fdcHtml(DocumentoEmitido::query()->findOrFail($a->json('documento.id'))))
        ->toContain('Atendimento em <b>03/11/2026</b>, das 13:55 às 14:50.')
        ->toContain('CID-10: <b>M54.5</b> — incluído com a autorização expressa do paciente');
    // Sem CID, o atestado não fala de CID.
    $sem = fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO])->assertCreated();
    expect(fdcHtml(DocumentoEmitido::query()->findOrFail($sem->json('documento.id'))))->not->toContain('CID-10');

    fdcEmitir($this, ['tipo' => 'solicitacao_exames', 'crefito' => F::CREFITO, 'itens' => [['descricao' => 'Ultrassom', 'codigo' => '123']]])
        ->assertStatus(422)->assertJsonValidationErrors('itens.0.codigo');
    $e = fdcEmitir($this, ['tipo' => 'solicitacao_exames', 'crefito' => F::CREFITO, 'itens' => [['descricao' => 'Ultrassonografia do ombro', 'codigo' => '40901114']]])->assertCreated();
    expect(fdcHtml(DocumentoEmitido::query()->findOrFail($e->json('documento.id'))))->toContain('TUSS 40901114');
});

it('UC-FDC-16 · modelos com nome: da clínica para todos, "só meu" só para quem criou; emitir com o modelo escolhido; modelo de outro tipo, de outro profissional ou de outra empresa não serve [T0]', function () {
    F::como($this, $this->u98);
    $this->postJson('/fisio/documentos-clinica/modelos/atestado/nomeados', ['nome' => '', 'texto' => ''])->assertStatus(422)->assertJsonValidationErrors(['nome', 'texto']);
    $clinica = $this->postJson('/fisio/documentos-clinica/modelos/atestado/nomeados', ['nome' => 'Retorno ao trabalho', 'texto' => 'Atesto que {paciente} pode voltar ao trabalho em {{Data|data}}.'])->assertCreated()->json('modelo');
    $meu = $this->postJson('/fisio/documentos-clinica/modelos/atestado/nomeados', ['nome' => 'Meu atestado', 'texto' => 'Atesto, de próprio punho, que {paciente} faz fisioterapia.', 'so_meu' => true])->assertCreated()->json('modelo');
    expect($meu['so_meu'])->toBeTrue()->and($clinica['campos'][0]['tipo'])->toBe('data');

    $r = fdcEmitir($this, ['tipo' => 'atestado', 'crefito' => F::CREFITO, 'modelo_id' => $clinica['id'], 'campos' => ['2026-12-10']])->assertCreated();
    expect(DocumentoEmitido::query()->findOrFail($r->json('documento.id'))->conteudo['texto'])->toContain('pode voltar ao trabalho em 10/12/2026.');
    fdcEmitir($this, ['tipo' => 'encaminhamento', 'crefito' => F::CREFITO, 'destino' => 'X', 'observacao' => 'Y', 'modelo_id' => $clinica['id']])
        ->assertStatus(422)->assertJsonValidationErrors('modelo_id');

    // Colega da mesma empresa vê o da clínica, não o "só meu"; não emite nem apaga com ele.
    $colega = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->seededTenant());
    $modelos = F::props($this, $colega, "/fisio/pacientes/{$this->p->id}/documentos", 'Fisio/Pacientes/Show', 'modelos_documento');
    expect(array_column(collect($modelos)->firstWhere('tipo', 'atestado')['extras'], 'nome'))->toBe(['Retorno ao trabalho']);
    F::como($this, $colega);
    $this->postJson("/fisio/pacientes/{$this->p->id}/documentos-clinica", ['tipo' => 'atestado', 'crefito' => F::CREFITO, 'modelo_id' => $meu['id']])
        ->assertStatus(422)->assertJsonValidationErrors('modelo_id');
    $this->deleteJson("/fisio/documentos-clinica/modelos-nomeados/{$meu['id']}")->assertNotFound();

    // A 99 não enxerga nem usa os da 98.
    F::como($this, $this->u99);
    $this->postJson("/fisio/pacientes/{$this->p99->id}/documentos-clinica", ['tipo' => 'atestado', 'crefito' => F::CREFITO, 'modelo_id' => $clinica['id'], 'campos' => ['2026-12-10']])
        ->assertStatus(422)->assertJsonValidationErrors('modelo_id');
    $this->putJson("/fisio/documentos-clinica/modelos/atestado/nomeados/{$clinica['id']}", ['nome' => 'X', 'texto' => 'Y'])->assertNotFound();

    F::como($this, $this->u98);
    $this->deleteJson("/fisio/documentos-clinica/modelos-nomeados/{$meu['id']}")->assertOk();
    // O principal da clínica continua um só e o modelo apagado não muda o documento emitido.
    expect(DB::table('fisio_document_templates')->where('business_id', $this->b98)->whereNull('nome')->count())->toBe(0)
        ->and(DocumentoEmitido::query()->findOrFail($r->json('documento.id'))->conteudo['texto'])->toContain('10/12/2026');
});

it('UC-FDC-17 · sugestões vêm do que a clínica já emitiu (destinos, itens, exames), sem paciente e sem outra empresa [T0]', function () {
    fdcEmitir($this, ['tipo' => 'encaminhamento', 'crefito' => F::CREFITO, 'destino' => 'Ortopedia — Dr. Teste', 'observacao' => 'Reavaliação'])->assertCreated();
    fdcEmitir($this, ['tipo' => 'receituario', 'crefito' => F::CREFITO, 'itens' => [['categoria' => 'ortese', 'descricao' => 'Órtese de punho']]])->assertCreated();
    fdcEmitir($this, ['tipo' => 'solicitacao_exames', 'crefito' => F::CREFITO, 'itens' => [['descricao' => 'Ressonância do joelho']]])->assertCreated();
    F::como($this, $this->u99);
    $this->postJson("/fisio/pacientes/{$this->p99->id}/documentos-clinica", ['tipo' => 'encaminhamento', 'crefito' => F::CREFITO, 'destino' => 'DESTINO-DA-99', 'observacao' => 'X'])->assertCreated();

    $sug = F::props($this, $this->u98, "/fisio/pacientes/{$this->p->id}/documentos", 'Fisio/Pacientes/Show', 'sugestoes_documento');
    expect($sug['destinos'])->toBe(['Ortopedia — Dr. Teste'])
        ->and($sug['receituario'])->toBe([['categoria' => 'ortese', 'descricao' => 'Órtese de punho']])
        ->and($sug['exames'])->toBe(['Ressonância do joelho'])
        ->and(json_encode($sug))->not->toContain((string) $this->p->fresh()->contact?->name);
});

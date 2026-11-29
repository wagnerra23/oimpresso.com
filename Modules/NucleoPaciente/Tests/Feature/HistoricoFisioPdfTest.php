<?php

declare(strict_types=1);
// @covers-us US-NP-010

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Fisio\Entities\DocumentoPaciente;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Http\Controllers\PortalHistoricoController;
use Modules\Fisio\Services\IdentidadeClinica;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;
use Modules\NucleoPaciente\Support\HistoricoLegivel;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-010 (ADR 0459 D4/D7, D10 PR 3): `Condition` só de fonte registrada por profissional (CID do laudo
 * biopsicossocial finalizado e vigente), `DocumentReference` de exames/receitas do prontuário e do laudo, com o
 * binário até o limite da config, e a cópia legível em PDF com os mesmos itens do JSON (UC-FPP-64).
 * Tenants 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13: leia as assertions).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['np_auditoria', 'fisio_patient_social', 'fisio_laudos_bps', 'fisio_patient_documents', 'arquivos', 'fisio_settings'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Storage::fake(config('arquivos.disk_default', 'local'));
    Carbon::setTestNow(Carbon::parse('2026-11-28T13:00:00Z'));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $GLOBALS['nppdf_pacotes'] = [$this->b98 => [F::PACOTE, Nucleo::PACOTE], $this->b99 => [F::PACOTE, Nucleo::PACOTE]];
    $util = Mockery::mock(ModuleUtil::class)->makePartial();
    $util->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $GLOBALS['nppdf_pacotes'][(int) $biz] ?? [], true));
    app()->instance(ModuleUtil::class, $util);

    $this->u98 = (int) $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant())->id;
    $u99 = (int) $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededSupportClientTenant())->id;
    $this->p = nppdfPaciente($this->b98, $this->u98, 'Paciente PDF NP');
    // Laudos: o antigo foi corrigido (sai), o vigente tem CID, o rascunho não é registro.
    $antigo = nppdfLaudo($this->p, $this->u98, 'M79.0', '2026-11-05 10:00:00');
    nppdfLaudo($this->p, $this->u98, 'M79.7', '2026-11-15 10:00:00', $antigo);
    nppdfLaudo($this->p, $this->u98, 'R52', null);
    // Documentos: só o do prontuário entra; pendente do portal e tirado da lista ficam fora.
    $this->conteudo = '%PDF-1.4 receita fixture '.str_repeat('x', 3000);
    nppdfDocumento($this->p, $this->u98, 'receita', 'prontuario', 'Receita da dra. Fixture', $this->conteudo);
    nppdfDocumento($this->p, null, 'exame_imagem', 'pendente', 'Envio pendente sigiloso', 'pendente');
    nppdfDocumento($this->p, $this->u98, 'exame_laboratorial', 'prontuario', 'Documento tirado sigiloso', 'tirado', true);

    $this->semLaudo = nppdfPaciente($this->b98, $this->u98, 'Paciente Sem Laudo');
    $this->p99 = nppdfPaciente($this->b99, $u99, 'Paciente PDF Da 99');
    nppdfLaudo($this->p99, $u99, 'G43.0', '2026-11-10 10:00:00');
});

afterEach(fn () => Carbon::setTestNow());

function nppdfPaciente(int $biz, int $userId, string $nome): Patient
{
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '48999990000',
        'dob' => '1980-05-01', 'contact_status' => 'active', 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);

    return F::paciente($biz, $userId, ['contact_id' => $contato]);
}

function nppdfLaudo(Patient $p, int $userId, string $cid, ?string $finalizado, ?int $corrige = null): int
{
    return (int) DB::table('fisio_laudos_bps')->insertGetId(['business_id' => $p->business_id, 'patient_id' => $p->id, 'modelo' => 'ses-sc-cipf-1.0',
        'dados' => json_encode(['identificacao' => ['cid' => $cid], 'local' => 'Tubarão', 'data' => '2026-11-15']), 'created_by' => $userId,
        'finalizado_por' => $finalizado ? $userId : null, 'finalizado_em' => $finalizado, 'amends_id' => $corrige, 'created_at' => now(), 'updated_at' => now()]);
}

function nppdfDocumento(Patient $p, ?int $userId, string $tipo, string $status, string $nota, string $conteudo, bool $tirado = false): void
{
    $id = (int) DB::table('fisio_patient_documents')->insertGetId(['business_id' => $p->business_id, 'patient_id' => $p->id, 'kind' => $tipo,
        'document_date' => '2026-11-10', 'note' => $nota, 'origin' => $userId ? 'clinica' : 'portal', 'status' => $status, 'created_by' => $userId,
        'removed_at' => $tirado ? now() : null, 'removed_by' => $tirado ? $userId : null, 'removed_reason' => $tirado ? 'duplicado' : null,
        'created_at' => now(), 'updated_at' => now()]);
    $caminho = "biz-{$p->business_id}/fisio-doc-{$id}.pdf";
    Storage::disk(config('arquivos.disk_default', 'local'))->put($caminho, $conteudo);
    DB::table('arquivos')->insert(['business_id' => $p->business_id, 'arquivable_type' => DocumentoPaciente::class, 'arquivable_id' => $id,
        'disk' => config('arquivos.disk_default', 'local'), 'storage_path' => $caminho, 'original_name' => 'nome-original-sigiloso.pdf',
        'mime_type' => 'application/pdf', 'size_bytes' => strlen($conteudo), 'md5' => md5($conteudo), 'encrypted' => 0, 'created_at' => now(), 'updated_at' => now()]);
}

/** @return list<array<string, mixed>> recursos do tipo, na ordem do Bundle */
function nppdfRecursos(array $bundle, string $tipo): array
{
    return array_values(array_filter(array_column($bundle['entry'], 'resource'), fn ($r) => $r['resourceType'] === $tipo));
}

function nppdfDownloads(int $biz, int $pacienteId, string $formato): int
{
    // SUPERADMIN: conferência nas duas empresas; o portal não tem sessão.
    return Auditoria::withoutGlobalScopes()->where('business_id', $biz)->where('paciente_id', $pacienteId)->where('evento', 'download')
        ->get()->filter(fn (Auditoria $a) => ($a->detalhes['formato'] ?? null) === $formato)->count();
}

it('US-NP-010 · Condition só do CID do laudo finalizado e vigente; sem laudo com CID, nenhuma Condition', function () {
    $bundle = json_decode($this->get('/fisio/p/'.F::portalPronto($this, $this->p).'/historico.json')->assertOk()->getContent(), true);
    $condicoes = nppdfRecursos($bundle, 'Condition');
    expect($condicoes)->toHaveCount(1)
        ->and($condicoes[0])->toEqual(['resourceType' => 'Condition', 'id' => 'diagnostico-laudo-20261115',
            'category' => [['text' => 'Registrado por profissional no laudo biopsicossocial']],
            'code' => ['coding' => [['system' => 'http://hl7.org/fhir/sid/icd-10', 'code' => 'M79.7']], 'text' => 'M79.7'],
            'subject' => ['reference' => 'Patient/paciente'], 'recordedDate' => '2026-11-15']);
    // Só os Condition: o Bundle inteiro carrega PDF em base64, onde qualquer sequência curta pode aparecer.
    $json = json_encode($condicoes);
    expect($json)->not->toContain('M79.0')->and($json)->not->toContain('R52')->and($json)->not->toContain('G43.0');

    // Nada inferido: paciente sem laudo não ganha Condition. Âncora positiva acima: o mesmo pedido, com laudo, traz uma.
    $vazio = json_decode($this->get('/fisio/p/'.F::portalPronto($this, $this->semLaudo).'/historico.json')->assertOk()->getContent(), true);
    expect(nppdfRecursos($vazio, 'Condition'))->toBe([])->and(nppdfRecursos($vazio, 'DocumentReference'))->toBe([]);
});

it('US-NP-010 · DocumentReference do exame/receita do prontuário e do laudo, com o binário até o limite', function () {
    $token = F::portalPronto($this, $this->p);
    $r = $this->get("/fisio/p/{$token}/historico.json")->assertOk();
    $docs = nppdfRecursos(json_decode($r->getContent(), true), 'DocumentReference');
    expect(array_column($docs, 'id'))->toBe(['documento-receita-20261110', 'laudo-biopsicossocial-20261115'])
        ->and($docs[0]['type'])->toBe(['text' => 'Receita'])
        ->and($docs[0]['description'])->toBe('Receita da dra. Fixture')
        ->and(base64_decode($docs[0]['content'][0]['attachment']['data']))->toBe($this->conteudo)
        ->and($docs[0]['content'][0]['attachment']['size'])->toBe(strlen($this->conteudo))
        ->and(substr(base64_decode($docs[1]['content'][0]['attachment']['data']), 0, 5))->toBe('%PDF-');
    expect($r->getContent())->not->toContain('Envio pendente sigiloso')->and($r->getContent())->not->toContain('Documento tirado sigiloso')
        ->and($r->getContent())->not->toContain('nome-original-sigiloso')->and($r->getContent())->not->toContain('biz-');

    // Acima do limite: o item continua, sem o binário, com o tamanho e o aviso.
    config(['nucleopaciente.documento_max_kb' => 1]);
    $grandes = nppdfRecursos(json_decode($this->get("/fisio/p/{$token}/historico.json")->assertOk()->getContent(), true), 'DocumentReference');
    expect($grandes)->toHaveCount(2)
        ->and($grandes[0]['content'][0]['attachment'])->not->toHaveKey('data')
        ->and($grandes[0]['content'][0]['attachment']['size'])->toBe(strlen($this->conteudo))
        ->and($grandes[0]['description'])->toContain('maior que o limite');
});

it('UC-FPP-64 · US-NP-010 · o PDF tem os mesmos itens do JSON (mesma fonte) e o download é auditado', function () {
    $token = F::portalPronto($this, $this->p);
    $bundle = json_decode($this->get("/fisio/p/{$token}/historico.json")->assertOk()->getContent(), true);
    $r = $this->get("/fisio/p/{$token}/historico.pdf")->assertOk();
    expect($r->headers->get('Content-Type'))->toContain('application/pdf')
        ->and($r->headers->get('Content-Disposition'))->toContain('attachment')
        ->and(substr((string) $r->getContent(), 0, 5))->toBe('%PDF-');

    // SUPERADMIN: leitura da auditoria da 98 sem sessão (o portal não tem sessão).
    $auditorias = Auditoria::withoutGlobalScopes()->where('business_id', $this->b98)->where('paciente_id', $this->p->id)->orderBy('id')->get();
    [$doJson, $doPdf] = [$auditorias[0]->detalhes, $auditorias[1]->detalhes];
    $itens = HistoricoLegivel::itens($bundle);
    expect($doPdf['formato'])->toBe('pdf_legivel')
        ->and($doPdf['tipos'])->toBe($doJson['tipos'])
        ->and($doPdf['recursos'])->toBe($doJson['recursos'])
        ->and($doPdf['recursos'])->toBe(count($itens))
        // As linhas que viraram PDF são exatamente as do Bundle que o JSON entregou.
        ->and($doPdf['itens_sha256'])->toBe(PortalHistoricoController::assinaturaItens($itens))
        ->and($doPdf['sha256'])->toBe(hash('sha256', $r->getContent()));
    expect(array_column($itens, 'secao'))->toBe(['Identificação', 'Diagnósticos registrados', 'Documentos', 'Documentos']);

    $html = view('fisio::pdf.historico', ['itens' => $itens, 'clinica' => app(IdentidadeClinica::class)->montar($this->b98), 'emitido_em' => 'agora'])->render();
    expect(substr_count($html, 'data-item'))->toBe(count($bundle['entry']));
    foreach ($itens as $item) {
        expect($html)->toContain(e($item['texto']));
    }
    expect($html)->toContain('CID M79.7')->and($html)->toContain('Receita')->and($html)->toContain('arquivo incluído no JSON');
});

it('UC-FPP-64 · US-NP-010 · PDF: sem PIN 403, pacote desligado 404 sem auditoria; o link da 99 só traz a 99', function () {
    $g = F::emitirPortal($this->p);
    $this->get("/fisio/p/{$g['token']}/historico.pdf")->assertForbidden();
    $token = F::portalPronto($this, $this->p);
    $this->get('/fisio/p/'.$token.'x/historico.pdf')->assertNotFound();
    $GLOBALS['nppdf_pacotes'][$this->b98] = [F::PACOTE];
    $this->get("/fisio/p/{$token}/historico.pdf")->assertNotFound();
    expect(nppdfDownloads($this->b98, $this->p->id, 'pdf_legivel'))->toBe(0);

    // Âncora positiva: o mesmo link com o pacote ligado baixa e audita.
    $GLOBALS['nppdf_pacotes'][$this->b98] = [F::PACOTE, Nucleo::PACOTE];
    $this->get("/fisio/p/{$token}/historico.pdf")->assertOk();
    expect(nppdfDownloads($this->b98, $this->p->id, 'pdf_legivel'))->toBe(1);

    $token99 = F::portalPronto($this, $this->p99);
    $bundle99 = json_decode($this->get("/fisio/p/{$token99}/historico.json")->assertOk()->getContent(), true);
    $condicoes99 = nppdfRecursos($bundle99, 'Condition');
    expect(array_column(array_column($condicoes99, 'code'), 'text'))->toBe(['G43.0'])
        ->and(nppdfRecursos($bundle99, 'DocumentReference'))->toHaveCount(1) // só o laudo da 99
        ->and(json_encode($bundle99))->not->toContain('M79.7')
        ->and(json_encode($bundle99))->not->toContain('Receita da dra. Fixture');
    $this->get("/fisio/p/{$token99}/historico.pdf")->assertOk();
    expect(nppdfDownloads($this->b99, $this->p99->id, 'pdf_legivel'))->toBe(1)
        ->and(nppdfDownloads($this->b98, $this->p->id, 'pdf_legivel'))->toBe(1);
});

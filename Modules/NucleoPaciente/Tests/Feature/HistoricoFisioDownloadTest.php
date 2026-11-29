<?php

declare(strict_types=1);
// @covers-us US-NP-002

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Fisio\Entities\Patient;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-002 (ADR 0459 D7/D10 PR 2): "Baixar meu histórico" no portal do Fisio, Bundle FHIR com
 * Patient + Observation. Tenants 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13: leia as assertions).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['np_auditoria', 'fisio_patient_social'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Carbon::setTestNow(Carbon::parse('2026-11-28T13:00:00Z'));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $GLOBALS['np_pacotes'] = [$this->b98 => [F::PACOTE, Nucleo::PACOTE], $this->b99 => [F::PACOTE, Nucleo::PACOTE]];
    $util = Mockery::mock(ModuleUtil::class)->makePartial();
    $util->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $GLOBALS['np_pacotes'][(int) $biz] ?? [], true));
    app()->instance(ModuleUtil::class, $util);

    $u98 = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant());
    $u99 = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededSupportClientTenant());
    $this->p = npPaciente($this->b98, $u98->id, 'Paciente Exemplo NP');
    F::checkin($this->p, null, '2026-11-20', [], 6);
    F::checkin($this->p, null, '2026-11-22', []); // sem dor informada: não vira Observation
    F::checkin($this->p, null, '2026-11-25', [], 4);
    F::checkin(npPaciente($this->b98, $u98->id, 'Outro Paciente 98'), null, '2026-11-21', [], 9);
    $this->p99 = npPaciente($this->b99, $u99->id, 'Paciente Da 99');
    F::checkin($this->p99, null, '2026-11-23', [], 2);
});

afterEach(fn () => Carbon::setTestNow());

function npPaciente(int $biz, int $userId, string $nome): Patient
{
    $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '48999990000',
        'dob' => '1980-05-01', 'contact_status' => 'active', 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()]);

    return F::paciente($biz, $userId, ['contact_id' => $contato]);
}

function npDownloads(int $biz, int $pacienteId): int
{
    // SUPERADMIN: verificação nas duas empresas; o portal não tem sessão.
    return Auditoria::withoutGlobalScopes()->where('business_id', $biz)->where('paciente_id', $pacienteId)->where('evento', 'download')->count();
}

it('US-NP-002 · o JSON é igual ao exemplo fixo, só tem o paciente do link e o download é auditado', function () {
    $token = F::portalPronto($this, $this->p);

    $r = $this->get("/fisio/p/{$token}/historico.json")->assertOk();
    expect($r->headers->get('Content-Type'))->toContain('application/fhir+json')
        ->and($r->headers->get('Content-Disposition'))->toContain('attachment');

    $esperado = json_decode((string) file_get_contents(__DIR__.'/../Fixtures/historico-fisio-exemplo.json'), true);
    expect(json_decode($r->getContent(), true))->toBe($esperado)
        ->and($r->getContent())->not->toContain('Outro Paciente 98')->not->toContain('Paciente Da 99');

    // SUPERADMIN: leitura da auditoria da 98 sem sessão (o portal não tem sessão).
    $a = Auditoria::withoutGlobalScopes()->where('business_id', $this->b98)->where('paciente_id', $this->p->id)->sole();
    expect($a->evento)->toBe('download')->and($a->ator)->toBe('paciente')
        ->and($a->detalhes)->toMatchArray(['tipos' => ['Patient', 'Observation'], 'recursos' => 3, 'sha256' => hash('sha256', $r->getContent())]);
});

it('US-NP-002 · outro link = vazio: link adulterado dá 404 sem auditoria; o link da 99 só traz o paciente da 99', function () {
    $token = F::portalPronto($this, $this->p);
    $this->get('/fisio/p/'.$token.'x/historico.json')->assertNotFound();
    expect(npDownloads($this->b98, $this->p->id))->toBe(0);

    $token99 = F::portalPronto($this, $this->p99);
    $r = $this->get("/fisio/p/{$token99}/historico.json")->assertOk();
    $bundle = json_decode($r->getContent(), true);
    expect(array_column(array_column($bundle['entry'], 'resource'), 'valueInteger'))->toBe([2])
        ->and($bundle['entry'][0]['resource']['name'][0]['text'])->toBe('Paciente Da 99')
        ->and(npDownloads($this->b99, $this->p99->id))->toBe(1)
        ->and(npDownloads($this->b98, $this->p->id))->toBe(0);
});

it('US-NP-002 · sem PIN aceito dá 403 e com o pacote do núcleo desligado dá 404, sem auditoria', function () {
    $g = F::emitirPortal($this->p);
    $this->get("/fisio/p/{$g['token']}/historico.json")->assertForbidden();

    $token = F::portalPronto($this, $this->p);
    $GLOBALS['np_pacotes'][$this->b98] = [F::PACOTE];
    $this->get("/fisio/p/{$token}/historico.json")->assertNotFound();
    expect(npDownloads($this->b98, $this->p->id))->toBe(0);

    // Âncora positiva: o mesmo link, com o pacote ligado, baixa (o 404 acima não passa por vácuo).
    $GLOBALS['np_pacotes'][$this->b98] = [F::PACOTE, Nucleo::PACOTE];
    $this->get("/fisio/p/{$token}/historico.json")->assertOk();
    expect(npDownloads($this->b98, $this->p->id))->toBe(1);
});

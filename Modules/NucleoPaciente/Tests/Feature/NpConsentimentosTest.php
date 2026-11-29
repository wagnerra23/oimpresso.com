<?php

declare(strict_types=1);
// @covers-us US-NP-005

use App\Utils\ModuleUtil;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Fisio\Http\Controllers\PortalEnvioController;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Consentimento;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;
use Modules\NucleoPaciente\Jobs\TransferenciaPorConsentimento;
use Modules\NucleoPaciente\Support\ConsentimentosEnvio;
use Modules\NucleoPaciente\Support\Convites;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-005 (ADR 0459 D2/D5/D10 PR 5): o paciente autoriza, no portal da origem, o envio para o
 * destino do convite. Nada é enviado aqui (o envio é a US-NP-007). Tenants 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite (trigger e FK exigem MySQL — LC-13: leia as assertions).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['np_auditoria', 'np_convites', 'np_consentimentos'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Queue::fake(); // aqui só a autorização; o job da US-NP-007 é provado em NpTransferenciaTest.
    Carbon::setTestNow(Carbon::parse('2026-11-29T12:00:00Z'));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $GLOBALS['np_cons_pacotes'] = [$this->b98 => [F::PACOTE, Nucleo::PACOTE], $this->b99 => [F::PACOTE, Nucleo::PACOTE]];
    $util = Mockery::mock(ModuleUtil::class)->makePartial();
    $util->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $GLOBALS['np_cons_pacotes'][(int) $biz] ?? [], true));
    app()->instance(ModuleUtil::class, $util);
    $this->u98 = $u98 = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant());
    $this->u99 = $u99 = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededSupportClientTenant());
    $this->p = F::paciente($this->b98, $u98->id);
    $this->p99 = F::paciente($this->b99, $u99->id);
    [, $this->codigo99] = app(Convites::class)->gerar($this->b99, $u99->id); // destino 99 convida
    [, $this->codigo98] = app(Convites::class)->gerar($this->b98, $u98->id);
});

afterEach(fn () => Carbon::setTestNow());

function npEscolha(string $codigo, array $extra = []): array
{
    return $extra + ['codigo' => $codigo, 'finalidade' => 'cuidado', 'tipos' => ['Observation'], 'validade' => 'uma_vez', 'aceito' => true];
}

function npConsentimentos(int $biz): \Illuminate\Support\Collection
{
    // SUPERADMIN: verificação nas duas empresas; o portal não tem sessão.
    return Consentimento::withoutGlobalScopes()->where('business_id', $biz)->get();
}

it('UC-FEH-01 · US-NP-005 · consentir com código válido grava na origem, com destino do convite, versão do texto e auditoria', function () {
    $token = F::portalPronto($this, $this->p);
    $this->postJson("/fisio/p/{$token}/envio", npEscolha(strtolower($this->codigo99), ['periodo_inicio' => '2026-01-01', 'business_destino_id' => $this->b98]))
        ->assertCreated()->assertJson(['ok' => true, 'enviado' => false]);

    $c = npConsentimentos($this->b98)->sole();
    expect((int) $c->paciente_id)->toBe((int) $this->p->id)
        ->and((int) $c->business_destino_id)->toBe($this->b99) // vem do código, nunca do formulário
        ->and($c->tipos)->toEqual(['Observation'])
        ->and($c->texto_versao)->toBe(config('nucleopaciente.consentimento_texto_versao'))
        ->and($c->texto_sha256)->toBe(hash('sha256', (string) config('nucleopaciente.consentimento_texto')));
    // SUPERADMIN: leitura da auditoria da origem sem sessão.
    $a = Auditoria::withoutGlobalScopes()->where('business_id', $this->b98)->where('evento', 'consentimento_dado')->sole();
    expect($a->ator)->toBe('paciente')->and((int) $a->referencia_id)->toBe((int) $c->id);
    // O convite não é gasto aqui: o uso único é do envio (US-NP-007), que vai para a fila só com ids.
    expect(app(Convites::class)->resolver($this->codigo99))->not->toBeNull();
    Queue::assertPushed(TransferenciaPorConsentimento::class, fn ($j) => $j->businessOrigemId === $this->b98 && $j->consentimentoId === (int) $c->id);

    $fhir = ConsentimentosEnvio::paraFhir($c);
    expect($fhir)->toMatchArray(['resourceType' => 'Consent', 'id' => $c->fhir_id, 'status' => 'active'])
        ->and($fhir['provision']['class'])->toEqual([
            ['system' => 'http://hl7.org/fhir/resource-types', 'code' => 'Patient'],
            ['system' => 'http://hl7.org/fhir/resource-types', 'code' => 'Observation'],
        ])
        ->and($fhir['provision']['dataPeriod'])->toEqual(['start' => '2026-01-01'])
        ->and(json_encode($fhir))->not->toContain('business_id');
});

it('UC-FEH-02 · US-NP-005 · código inválido, vencido, revogado ou da própria empresa: mesma mensagem e nada gravado', function () {
    $token = F::portalPronto($this, $this->p);
    Carbon::setTestNow(Carbon::parse('2026-11-21T12:00:00Z')); // gerado há 8 dias: venceu
    [$vencido, $codVencido] = app(Convites::class)->gerar($this->b99, null);
    Carbon::setTestNow(Carbon::parse('2026-11-29T12:00:00Z'));
    [$revogado, $codRevogado] = app(Convites::class)->gerar($this->b99, null);
    app(Convites::class)->revogar($revogado, (int) $this->u99->id);
    expect($vencido->vigente())->toBeFalse();

    foreach (['ZZZZZZZZ', $codVencido, $codRevogado, $this->codigo98] as $ruim) {
        $this->postJson("/fisio/p/{$token}/envio", npEscolha($ruim))->assertStatus(422)
            ->assertJsonPath('errors.codigo.0', PortalEnvioController::CODIGO_INVALIDO);
    }
    expect(npConsentimentos($this->b98))->toHaveCount(0);
    $this->postJson("/fisio/p/{$token}/envio", npEscolha($this->codigo99))->assertCreated();
    expect(npConsentimentos($this->b98))->toHaveCount(1);
});

it('UC-FEH-03 · US-NP-005 · cada paciente e empresa só a sua ponta (98 × 99)', function () {
    $this->postJson('/fisio/p/'.F::portalPronto($this, $this->p99).'/envio', npEscolha($this->codigo98))->assertCreated();

    expect((int) npConsentimentos($this->b99)->sole()->paciente_id)->toBe((int) $this->p99->id)
        ->and(npConsentimentos($this->b98))->toHaveCount(0);
    // Escopo global: na sessão da 98 a linha da 99 não aparece; na da 99, aparece (âncora).
    $this->actingAs($this->u98)->withSession(['user.business_id' => $this->b98]);
    session(['user.business_id' => $this->b98]);
    expect(Consentimento::query()->where('business_id', $this->b99)->count())->toBe(0);
    $this->actingAs($this->u99);
    session(['user.business_id' => $this->b99]);
    expect(Consentimento::query()->where('business_id', $this->b99)->count())->toBe(1);
});

it('UC-FEH-04 · US-NP-005 · sem PIN dá 403 e com o pacote do núcleo desligado dá 404, sem gravar', function () {
    $g = F::emitirPortal($this->p);
    $this->get("/fisio/p/{$g['token']}/envio")->assertForbidden();
    $this->postJson("/fisio/p/{$g['token']}/envio", npEscolha($this->codigo99))->assertForbidden();

    $token = F::portalPronto($this, $this->p);
    $GLOBALS['np_cons_pacotes'][$this->b98] = [F::PACOTE];
    $this->get("/fisio/p/{$token}/envio")->assertNotFound();
    $this->postJson("/fisio/p/{$token}/envio", npEscolha($this->codigo99))->assertNotFound();
    $this->get('/fisio/p/'.$token.'x/envio')->assertNotFound();
    expect(npConsentimentos($this->b98))->toHaveCount(0);

    $GLOBALS['np_cons_pacotes'][$this->b98] = [F::PACOTE, Nucleo::PACOTE]; // âncora positiva
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $this->get("/fisio/p/{$token}/envio", ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao])->assertOk();
    expect($r->json('component'))->toBe('Fisio/Public/EnvioHistorico')
        ->and($r->json('props.texto_versao'))->toBe(config('nucleopaciente.consentimento_texto_versao'));
    $this->postJson("/fisio/p/{$token}/envio", npEscolha($this->codigo99))->assertCreated();
});

it('UC-FEH-05 · US-NP-005 · consentimento é prova: não se apaga e só registra a revogação, uma vez', function () {
    $this->postJson('/fisio/p/'.F::portalPronto($this, $this->p).'/envio', npEscolha($this->codigo99))->assertCreated();
    $c = npConsentimentos($this->b98)->sole();

    expect(fn () => $c->delete())->toThrow(LogicException::class)
        ->and(fn () => $c->forceFill(['finalidade' => 'associacao'])->save())->toThrow(LogicException::class);
    expect(fn () => DB::table('np_consentimentos')->where('id', $c->id)->delete())->toThrow(QueryException::class)
        ->and(fn () => DB::table('np_consentimentos')->where('id', $c->id)->update(['tipos' => '[]']))->toThrow(QueryException::class);

    $c->refresh()->forceFill(['revoked_at' => Carbon::now()])->save();
    expect(ConsentimentosEnvio::paraFhir($c->refresh())['status'])->toBe('inactive')
        ->and(fn () => DB::table('np_consentimentos')->where('id', $c->id)->update(['revoked_at' => null]))->toThrow(QueryException::class);
});

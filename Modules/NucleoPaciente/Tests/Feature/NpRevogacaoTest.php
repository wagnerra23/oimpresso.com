<?php

declare(strict_types=1);
// @covers-us US-NP-009

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Fisio\Http\Controllers\PortalEnvioController;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Consentimento;
use Modules\NucleoPaciente\Entities\Recebimento;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;
use Modules\NucleoPaciente\Jobs\TransferenciaPorConsentimento;
use Modules\NucleoPaciente\Support\Convites;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-009 (ADR 0459 D6/D9 · UC-FEH-06..09): "quem recebeu meus dados" e revogar pelo portal.
 * Origem 98 (pacientes P e Q), destino 99, terceira 100. Cada negativo tem âncora positiva ao lado.
 * A fila de teste é `sync`: o POST do portal já roda o job da US-NP-007 e deixa o pacote pendente na 99.
 * ⚠️ SKIP em SQLite (trigger e FK exigem MySQL — LC-13: leia as assertions).
 */
const NP_REV_TABELAS = ['np_auditoria', 'np_convites', 'np_consentimentos', 'np_envios', 'np_recebimentos'];

beforeEach(function () {
    if ($motivo = F::motivoDeSkip([...NP_REV_TABELAS, 'fisio_patient_social', 'fisio_questionnaires'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Carbon::setTestNow(Carbon::parse('2026-11-29T12:00:00Z'));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->b100 = npRevTenant100();
    $pacotes = [F::PACOTE, Nucleo::PACOTE];
    $GLOBALS['np_rev_pacotes'] = [$this->b98 => $pacotes, $this->b99 => $pacotes, $this->b100 => $pacotes];
    $util = Mockery::mock(ModuleUtil::class)->makePartial();
    $util->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $GLOBALS['np_rev_pacotes'][(int) $biz] ?? [], true));
    app()->instance(ModuleUtil::class, $util);
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededSupportClientTenant());
    $this->p = F::paciente($this->b98, $this->u98->id);
    $this->q = F::paciente($this->b98, $this->u98->id);
    F::checkin($this->p, null, '2026-11-25', [], 4);
    F::checkin($this->q, null, '2026-11-25', [], 7);
    $this->tokenP = F::portalPronto($this, $this->p);
    $this->tokenQ = F::portalPronto($this, $this->q);
});

afterEach(fn () => Carbon::setTestNow());

/** Terceira empresa fictícia (ADR 0358), idempotente, no mesmo molde do NpTransferenciaTest. */
function npRevTenant100(): int
{
    if (DB::table('business')->where('id', 100)->exists()) {
        return 100;
    }
    $dono = (int) (DB::table('users')->where('username', 'np_owner_100')->value('id') ?? DB::table('users')->insertGetId([
        'first_name' => 'Terceira 100', 'username' => 'np_owner_100', 'password' => bcrypt('ci'), 'created_at' => now(), 'updated_at' => now(),
    ]));
    DB::table('business')->insert(['id' => 100, 'name' => 'Terceira 100', 'currency_id' => (int) (DB::table('currencies')->value('id') ?? 1),
        'owner_id' => $dono, 'stop_selling_before' => 0, 'weighing_scale_setting' => '', 'certificado' => '',
        'officeimpresso_numerodemaquinas' => 0, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('users')->where('id', $dono)->update(['business_id' => 100]);

    return 100;
}

/** Autoriza pelo portal com um código novo da 99 (o job roda na hora) e devolve o consentimento. */
function npRevAutorizar($t, string $token, array $extra = []): Consentimento
{
    [, $codigo] = app(Convites::class)->gerar($t->b99, (int) $t->u99->id);
    $t->postJson("/fisio/p/{$token}/envio", $extra + ['codigo' => $codigo, 'finalidade' => 'cuidado', 'tipos' => ['Observation'],
        'validade' => 'uma_vez', 'aceito' => true])->assertCreated();

    // SUPERADMIN: verificação sem sessão; o último consentimento da origem é o recém-gravado.
    return Consentimento::withoutGlobalScopes()->where('business_id', $t->b98)->orderByDesc('id')->firstOrFail();
}

/** Lê a prop adiada `autorizacoes` como o Inertia faz (recarga parcial). */
function npRevAutorizacoes($t, string $token): array
{
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());

    return (array) $t->get("/fisio/p/{$token}/envio", ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => (string) $versao, 'X-Inertia-Partial-Component' => 'Fisio/Public/EnvioHistorico',
        'X-Inertia-Partial-Data' => 'autorizacoes'])->assertOk()->json('props.autorizacoes');
}

function npRevRecebimentos(int $biz): \Illuminate\Support\Collection
{
    // SUPERADMIN: verificação nas duas empresas sem sessão.
    return Recebimento::withoutGlobalScopes()->where('business_id', $biz)->orderBy('id')->get();
}

it('UC-FEH-06 · US-NP-009 · o paciente vê só as próprias autorizações, com destino, tipos e situação no destino', function () {
    $cp = npRevAutorizar($this, $this->tokenP, ['periodo_inicio' => '2026-11-01']);
    npRevAutorizar($this, $this->tokenQ);

    $listaP = npRevAutorizacoes($this, $this->tokenP);
    expect($listaP)->toHaveCount(1) // âncora positiva: P vê a sua
        ->and($listaP[0]['id'])->toBe((int) $cp->id)
        ->and($listaP[0]['destino'])->toBe((string) DB::table('business')->where('id', $this->b99)->value('name'))
        ->and($listaP[0]['tipos'])->toEqual(['Observation'])
        ->and($listaP[0]['periodo_inicio'])->toBe('2026-11-01')
        ->and($listaP[0]['revogado_em'])->toBeNull()
        ->and($listaP[0]['envios'])->toHaveCount(1)
        ->and($listaP[0]['envios'][0]['situacao'])->toBe('pendente')
        ->and($listaP[0]['envios'][0]['tipos'])->toEqual(['Patient', 'Observation']);

    $listaQ = npRevAutorizacoes($this, $this->tokenQ);
    expect($listaQ)->toHaveCount(1)->and($listaQ[0]['id'])->not->toBe((int) $cp->id); // Q não vê a de P
});

it('UC-FEH-07 · US-NP-009 · revogar cancela o pendente na 99 e não toca o já aceito nem o de outro paciente', function () {
    $cp = npRevAutorizar($this, $this->tokenP, ['validade' => 'continuo', 'valido_ate' => '2026-12-31']);
    $aceito = npRevRecebimentos($this->b99)->sole();
    $aceito->forceFill(['situacao' => 'aceito', 'decidido_por' => $this->u99->id, 'decidido_em' => Carbon::now()])->save(); // como a US-NP-008 faria
    F::checkin($this->p, null, '2026-11-28', [], 5);
    (new TransferenciaPorConsentimento($this->b98, (int) $cp->id, PortalEnvioController::ADAPTADORES))->handle(app(Convites::class)); // 2º envio do contínuo
    npRevAutorizar($this, $this->tokenQ); // pacote de Q, pendente
    [$rAceito, $rPendente, $rQ] = npRevRecebimentos($this->b99)->all();
    expect($rPendente->situacao)->toBe('pendente')->and($rQ->situacao)->toBe('pendente');

    $this->postJson("/fisio/p/{$this->tokenP}/envio/{$cp->id}/revogar")->assertOk()
        ->assertJson(['ok' => true, 'cancelados' => 1, 'mantidos' => 1, 'ja_revogado' => false]);

    expect($rPendente->refresh()->situacao)->toBe('cancelado')
        ->and($rPendente->decidido_em)->not->toBeNull()
        ->and($rAceito->refresh()->situacao)->toBe('aceito') // o aceito fica com o destino
        ->and($rQ->refresh()->situacao)->toBe('pendente') // o de outro paciente não muda
        ->and($cp->refresh()->revoked_at)->not->toBeNull();
    // SUPERADMIN: auditoria da origem sem sessão.
    $aud = Auditoria::withoutGlobalScopes()->where('business_id', $this->b98)->where('evento', 'consentimento_revogado')->sole();
    expect((int) $aud->referencia_id)->toBe((int) $cp->id)->and((int) $aud->paciente_id)->toBe((int) $this->p->id)
        ->and($aud->detalhes)->toEqual(['pacotes_cancelados' => 1, 'pacotes_ja_decididos' => 1])
        ->and(Auditoria::withoutGlobalScopes()->where('business_id', $this->b99)->where('evento', 'consentimento_revogado')->count())->toBe(0);

    // Só os próximos: o job do contínuo não envia mais, e a lista mostra o estado novo.
    (new TransferenciaPorConsentimento($this->b98, (int) $cp->id, PortalEnvioController::ADAPTADORES))->handle(app(Convites::class));
    expect(npRevRecebimentos($this->b99))->toHaveCount(3)
        ->and(DB::table('np_recebimentos')->where('business_id', $this->b100)->count())->toBe(0);
    $lista = npRevAutorizacoes($this, $this->tokenP);
    expect($lista[0]['revogado_em'])->not->toBeNull()
        ->and(array_column($lista[0]['envios'], 'situacao'))->toEqual(['aceito', 'cancelado']);

    // Revogar de novo não grava outra vez.
    $this->postJson("/fisio/p/{$this->tokenP}/envio/{$cp->id}/revogar")->assertOk()->assertJson(['ja_revogado' => true]);
    expect(Auditoria::withoutGlobalScopes()->where('business_id', $this->b98)->where('evento', 'consentimento_revogado')->count())->toBe(1);
});

it('UC-FEH-08 · US-NP-009 · link de outro paciente não revoga', function () {
    $cp = npRevAutorizar($this, $this->tokenP);

    $this->postJson("/fisio/p/{$this->tokenQ}/envio/{$cp->id}/revogar")->assertNotFound();
    expect($cp->refresh()->revoked_at)->toBeNull()
        ->and(npRevRecebimentos($this->b99)->sole()->situacao)->toBe('pendente')
        // SUPERADMIN: auditoria da origem sem sessão.
        ->and(Auditoria::withoutGlobalScopes()->where('evento', 'consentimento_revogado')->count())->toBe(0);

    $this->postJson("/fisio/p/{$this->tokenP}/envio/{$cp->id}/revogar")->assertOk(); // âncora: o dono revoga
    expect($cp->refresh()->revoked_at)->not->toBeNull()->and(npRevRecebimentos($this->b99)->sole()->situacao)->toBe('cancelado');
});

it('UC-FEH-09 · US-NP-009 · sem PIN 403; link adulterado ou núcleo desligado 404, sem revogar', function () {
    $cp = npRevAutorizar($this, $this->tokenP);
    // Link sem PIN de um terceiro paciente (emitir de novo para P revogaria o link dele).
    $semPin = F::emitirPortal(F::paciente($this->b98, $this->u98->id))['token'];

    $this->postJson("/fisio/p/{$semPin}/envio/{$cp->id}/revogar")->assertForbidden();
    $this->postJson("/fisio/p/{$this->tokenP}x/envio/{$cp->id}/revogar")->assertNotFound();
    $GLOBALS['np_rev_pacotes'][$this->b98] = [F::PACOTE];
    $this->postJson("/fisio/p/{$this->tokenP}/envio/{$cp->id}/revogar")->assertNotFound();
    expect($cp->refresh()->revoked_at)->toBeNull()->and(npRevRecebimentos($this->b99)->sole()->situacao)->toBe('pendente');

    $GLOBALS['np_rev_pacotes'][$this->b98] = [F::PACOTE, Nucleo::PACOTE]; // âncora positiva
    $this->postJson("/fisio/p/{$this->tokenP}/envio/{$cp->id}/revogar")->assertOk()->assertJson(['cancelados' => 1]);
    expect($cp->refresh()->revoked_at)->not->toBeNull();
});

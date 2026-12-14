<?php

declare(strict_types=1);
// @covers-us US-NP-006

use App\Utils\ModuleUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Modules\Fisio\Tests\Support\FisioFixtures as F;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Consentimento;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;
use Modules\NucleoPaciente\Support\Convites;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-006 (ADR 0459 D6 · D10 PR 6): antes de autorizar o envio, o paciente lê que revogar vale
 * só para os próximos envios e que o já aceito fica com o destino, na guarda dele. O texto é o do
 * consentimento (a versão e o sha256 vão com a autorização), então o que o paciente leu é prova.
 * Origem 98, destino 99, terceira 100 (ADR 0358). O prazo por tipo de destino segue [a conferir]:
 * o teste exige que o texto NÃO cite número fixo de anos.
 * ⚠️ SKIP em SQLite (trigger e FK exigem MySQL — LC-13: leia as assertions).
 */
beforeEach(function () {
    if ($motivo = F::motivoDeSkip(['np_auditoria', 'np_convites', 'np_consentimentos'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Queue::fake(); // só a autorização; o envio é provado em NpTransferenciaTest.
    Carbon::setTestNow(Carbon::parse('2026-12-08T12:00:00Z'));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->b100 = npTxtTenant100();
    $pacotes = [F::PACOTE, Nucleo::PACOTE];
    $GLOBALS['np_txt_pacotes'] = [$this->b98 => $pacotes, $this->b99 => $pacotes, $this->b100 => $pacotes];
    $util = Mockery::mock(ModuleUtil::class)->makePartial();
    $util->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $GLOBALS['np_txt_pacotes'][(int) $biz] ?? [], true));
    app()->instance(ModuleUtil::class, $util);
    $u98 = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant());
    $u99 = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededSupportClientTenant());
    $this->p = F::paciente($this->b98, $u98->id);
    [, $this->codigo99] = app(Convites::class)->gerar($this->b99, $u99->id);
});

afterEach(fn () => Carbon::setTestNow());

/** Terceira empresa fictícia (ADR 0358), idempotente, no molde do NpRevogacaoTest. */
function npTxtTenant100(): int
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

it('UC-FEH-10 · US-NP-006 · antes de autorizar, o texto diz o limite da revogação e a guarda do destino; a versão vai com a autorização', function () {
    $token = F::portalPronto($this, $this->p);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $this->get("/fisio/p/{$token}/envio", ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => (string) $versao])->assertOk();

    $texto = (string) $r->json('props.texto');
    expect($r->json('component'))->toBe('Fisio/Public/EnvioHistorico')
        ->and($r->json('props.texto_versao'))->toBe('np-envio-v2');
    // D6, em palavras simples: só os próximos envios; o pendente cai; o aceito fica com o destino e na guarda dele.
    expect($texto)->toContain('Revogar vale para os próximos envios')
        ->and($texto)->toContain('cancela o que ainda não foi aceito')
        ->and($texto)->toContain('já aceitou passa a ser registro dela')
        ->and($texto)->toContain('guardar o prontuário')
        ->and($texto)->toContain('Revogar não apaga a cópia de todo lugar');
    // O prazo é o do destino, [a conferir]: nenhum número fixo de anos no texto.
    expect(preg_match('/\d+\s*anos?/u', $texto))->toBe(0);

    // A autorização guarda a versão e o sha256 exatamente do texto que a tela mostrou.
    $this->postJson("/fisio/p/{$token}/envio", [
        'codigo' => $this->codigo99, 'finalidade' => 'cuidado', 'tipos' => ['Observation'], 'validade' => 'uma_vez', 'aceito' => true,
    ])->assertCreated();
    // SUPERADMIN: conferência nas três empresas; o portal não tem sessão.
    $c = Consentimento::withoutGlobalScopes()->where('business_id', $this->b98)->sole();
    expect($c->texto_versao)->toBe('np-envio-v2')
        ->and($c->texto_sha256)->toBe(hash('sha256', $texto));

    // Tier 0: a autorização é só da 98; a 99 (destino) e a 100 (terceira) não ganham consentimento nem auditoria dele.
    foreach ([$this->b99, $this->b100] as $outra) {
        expect(Consentimento::withoutGlobalScopes()->where('business_id', $outra)->count())->toBe(0)
            ->and(Auditoria::withoutGlobalScopes()->where('business_id', $outra)->where('evento', 'consentimento_dado')->count())->toBe(0);
    }
    expect(Auditoria::withoutGlobalScopes()->where('business_id', $this->b98)->where('evento', 'consentimento_dado')->count())->toBe(1);
});

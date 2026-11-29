<?php

declare(strict_types=1);
// @covers-us US-NP-007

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
use Modules\NucleoPaciente\Entities\Envio;
use Modules\NucleoPaciente\Entities\Recebimento;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;
use Modules\NucleoPaciente\Jobs\TransferenciaPorConsentimento;
use Modules\NucleoPaciente\Support\Convites;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-007 (ADR 0459 D3/D9/D10 PR 7): o job TransferenciaPorConsentimento, único ponto que escreve
 * em duas empresas. Teste cross-tenant da D9: clínica A = 98 (paciente P), clínica B = 99 (destino do
 * convite), terceira = 100. Cada negativo tem âncora positiva ao lado. A fila de teste é `sync`, então
 * o POST do portal já roda o job; onde o teste precisa agir ANTES do job, usa Queue::fake e roda à mão.
 * ⚠️ SKIP em SQLite (trigger e FK exigem MySQL — LC-13: leia as assertions).
 */
const NP_TR_TABELAS = ['np_auditoria', 'np_convites', 'np_consentimentos', 'np_envios', 'np_recebimentos'];

beforeEach(function () {
    if ($motivo = F::motivoDeSkip([...NP_TR_TABELAS, 'fisio_patient_social', 'fisio_questionnaires'])) {
        $this->markTestSkipped($motivo);
    }
    F::configurar();
    Carbon::setTestNow(Carbon::parse('2026-11-29T12:00:00Z'));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->b100 = npTrTenant100();
    $pacotes = [F::PACOTE, Nucleo::PACOTE];
    $GLOBALS['np_tr_pacotes'] = [$this->b98 => $pacotes, $this->b99 => $pacotes, $this->b100 => $pacotes];
    $util = Mockery::mock(ModuleUtil::class)->makePartial();
    $util->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $GLOBALS['np_tr_pacotes'][(int) $biz] ?? [], true));
    app()->instance(ModuleUtil::class, $util);
    $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([F::PERM_ACESSO], $this->seededSupportClientTenant());
    $this->p = F::paciente($this->b98, $this->u98->id);
    F::checkin($this->p, null, '2026-11-20', [], 6);
    F::checkin($this->p, null, '2026-11-25', [], 4);
    DB::table('fisio_records')->insert(['business_id' => $this->b98, 'patient_id' => $this->p->id, 'kind' => 'avaliacao',
        'body' => json_encode(['texto' => 'Conduta sigilosa']), 'signed_by' => $this->u98->id, 'signed_at' => '2026-11-24 10:00:00',
        'created_at' => '2026-11-24 10:00:00']);
    [, $this->codigo99] = app(Convites::class)->gerar($this->b99, (int) $this->u99->id); // o destino 99 convida
});

afterEach(fn () => Carbon::setTestNow());

/** Terceira empresa fictícia (ADR 0358), idempotente, no mesmo molde do helper da 99. */
function npTrTenant100(): int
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

/** Linhas de cada tabela np_* de uma empresa. */
function npTrLinhas(int $biz): array
{
    $n = [];
    foreach (NP_TR_TABELAS as $t) {
        $n[$t] = DB::table($t)->where('business_id', $biz)->count();
    }

    return $n;
}

function npTrAutorizar($t, string $token, string $codigo, array $extra = []): Consentimento
{
    $t->postJson("/fisio/p/{$token}/envio", $extra + ['codigo' => $codigo, 'finalidade' => 'cuidado', 'tipos' => ['Observation'],
        'validade' => 'uma_vez', 'aceito' => true])->assertCreated();

    // SUPERADMIN: verificação sem sessão; o último consentimento da origem é o recém-gravado.
    return Consentimento::withoutGlobalScopes()->where('business_id', $t->b98)->orderByDesc('id')->firstOrFail();
}

function npTrRodar(int $origem, Consentimento $c): void
{
    (new TransferenciaPorConsentimento($origem, (int) $c->id, PortalEnvioController::ADAPTADORES))->handle(app(Convites::class));
}

function npTrRecebimentos(int $biz): \Illuminate\Support\Collection
{
    // SUPERADMIN: verificação nas duas empresas sem sessão.
    return Recebimento::withoutGlobalScopes()->where('business_id', $biz)->get();
}

it('US-NP-007 · D9 2/3/5: sem consentimento nada chega; com ele, 99 recebe só Patient + Observation do período, e a 100 segue zerada', function () {
    expect(npTrLinhas($this->b99)['np_recebimentos'])->toBe(0) // D9 2: sem consentimento, nada
        ->and(npTrRecebimentos($this->b100))->toHaveCount(0);

    // Destino injetado no formulário (100) é ignorado: o destino vem só do convite da 99.
    $c = npTrAutorizar($this, F::portalPronto($this, $this->p), $this->codigo99, ['periodo_inicio' => '2026-11-22', 'business_destino_id' => $this->b100]);

    $r = npTrRecebimentos($this->b99)->sole(); // âncora positiva: a 99 recebeu
    $bundle = json_decode($r->pacote, true);
    expect($r->situacao)->toBe('pendente')
        ->and((int) $r->business_origem_id)->toBe($this->b98)
        ->and($r->tipos)->toEqual(['Patient', 'Observation'])
        ->and(array_map(fn ($e) => $e['resource']['resourceType'], $bundle['entry']))->toEqual(['Patient', 'Observation']) // só a dor de 25/11
        ->and($r->pacote)->not->toContain('Conduta sigilosa')
        ->and($r->pacote)->not->toContain('business_id')
        ->and($r->sha256)->toBe(hash('sha256', $r->pacote));

    // SUPERADMIN: leitura da origem sem sessão.
    $e = Envio::withoutGlobalScopes()->where('business_id', $this->b98)->sole();
    expect($e->sha256)->toBe($r->sha256)->and($e->envio_uuid)->toBe($r->envio_uuid)
        ->and((int) $e->consentimento_id)->toBe((int) $c->id)->and((int) $e->business_destino_id)->toBe($this->b99)
        ->and(app(Convites::class)->resolver($this->codigo99))->toBeNull(); // uso único: gasto pelo envio
    // SUPERADMIN: auditoria das duas pontas sem sessão.
    $aud = fn (int $biz, string $ev) => Auditoria::withoutGlobalScopes()->where('business_id', $biz)->where('evento', $ev)->count();
    expect($aud($this->b98, 'envio'))->toBe(1)->and($aud($this->b99, 'recebimento'))->toBe(1)->and($aud($this->b99, 'convite_usado'))->toBe(1);

    // D9 5: a terceira empresa continua com 0 linhas em todas as tabelas np_*.
    expect(npTrLinhas($this->b100))->toEqual(array_fill_keys(NP_TR_TABELAS, 0));
});

it('US-NP-007 · D9 4: antes do aceite o pacote só existe na caixa do destino e cada empresa só vê a sua ponta', function () {
    npTrAutorizar($this, F::portalPronto($this, $this->p), $this->codigo99);

    $this->actingAs($this->u99);
    session(['user.business_id' => $this->b99]);
    $r = Recebimento::query()->where('business_id', $this->b99)->sole(); // âncora: a 99 vê o recebimento
    expect($r->paciente_id)->toBeNull()->and($r->decidido_em)->toBeNull()
        ->and($r->toArray())->not->toHaveKey('pacote') // conteúdo fora de serialização até o aceite (US-NP-008)
        ->and(Envio::query()->where('business_id', $this->b98)->count())->toBe(0)
        ->and(Recebimento::query()->count())->toBe(1);

    $this->actingAs($this->u98);
    session(['user.business_id' => $this->b98]);
    expect(Envio::query()->where('business_id', $this->b98)->count())->toBe(1) // âncora: a 98 vê o envio
        ->and(Recebimento::query()->where('business_id', $this->b99)->count())->toBe(0)
        ->and(Recebimento::query()->count())->toBe(0);
});

it('US-NP-007 · D9 6: revogado antes do job nada sai e a origem audita; o contínuo para de enviar depois da revogação', function () {
    Queue::fake();
    $token = F::portalPronto($this, $this->p);
    $a = npTrAutorizar($this, $token, $this->codigo99);
    $a->refresh()->forceFill(['revoked_at' => Carbon::now()])->save();
    npTrRodar($this->b98, $a);

    expect(npTrRecebimentos($this->b99))->toHaveCount(0)
        ->and(npTrLinhas($this->b98)['np_envios'])->toBe(0)
        ->and(app(Convites::class)->resolver($this->codigo99))->not->toBeNull(); // o convite não foi gasto
    // SUPERADMIN: auditoria da origem sem sessão.
    $bloq = fn () => Auditoria::withoutGlobalScopes()->where('business_id', $this->b98)->where('evento', 'envio_bloqueado')->get();
    expect($bloq()->sole()->detalhes)->toEqual(['motivo' => 'revogado'])->and((int) $bloq()->sole()->referencia_id)->toBe((int) $a->id);

    // Âncora positiva: o mesmo convite, com consentimento vigente, envia.
    $b = npTrAutorizar($this, $token, $this->codigo99, ['validade' => 'continuo', 'valido_ate' => '2026-12-31']);
    npTrRodar($this->b98, $b);
    expect(npTrRecebimentos($this->b99))->toHaveCount(1);

    // P revoga; dado novo na 98; o job não envia nada e a origem registra.
    $b->refresh()->forceFill(['revoked_at' => Carbon::now()])->save();
    F::checkin($this->p, null, '2026-11-28', [], 8);
    npTrRodar($this->b98, $b);
    expect(npTrRecebimentos($this->b99))->toHaveCount(1)
        ->and(npTrLinhas($this->b98)['np_envios'])->toBe(1)
        ->and($bloq())->toHaveCount(2);
});

it('US-NP-007 · origem errada não acha o consentimento e "uma vez" não reenvia', function () {
    Queue::fake();
    $c = npTrAutorizar($this, F::portalPronto($this, $this->p), $this->codigo99);

    npTrRodar($this->b99, $c); // consentimento da 98 pedido como se fosse da 99
    expect(npTrRecebimentos($this->b99))->toHaveCount(0)->and(npTrLinhas($this->b99)['np_envios'])->toBe(0)
        ->and(npTrLinhas($this->b98)['np_envios'])->toBe(0);

    npTrRodar($this->b98, $c); // âncora: a origem certa envia
    npTrRodar($this->b98, $c); // segunda vez: "uma vez" já foi
    expect(npTrRecebimentos($this->b99))->toHaveCount(1)->and(npTrLinhas($this->b98)['np_envios'])->toBe(1);
    // SUPERADMIN: auditoria da origem sem sessão.
    expect(Auditoria::withoutGlobalScopes()->where('business_id', $this->b98)->where('evento', 'envio_bloqueado')->sole()->detalhes)
        ->toEqual(['motivo' => 'ja_enviado']);
});

it('US-NP-007 · envio só de inclusão; recebimento guarda o conteúdo e só registra a decisão, uma vez', function () {
    npTrAutorizar($this, F::portalPronto($this, $this->p), $this->codigo99);
    // SUPERADMIN: verificação direta das duas pontas.
    $e = Envio::withoutGlobalScopes()->where('business_id', $this->b98)->sole();
    $r = npTrRecebimentos($this->b99)->sole();

    expect(fn () => $e->delete())->toThrow(LogicException::class)
        ->and(fn () => $e->forceFill(['situacao' => 'aceito'])->save())->toThrow(LogicException::class)
        ->and(fn () => DB::table('np_envios')->where('id', $e->id)->update(['sha256' => str_repeat('0', 64)]))->toThrow(QueryException::class)
        ->and(fn () => DB::table('np_envios')->where('id', $e->id)->delete())->toThrow(QueryException::class);

    expect(fn () => $r->delete())->toThrow(LogicException::class)
        ->and(fn () => $r->forceFill(['pacote' => '{}'])->save())->toThrow(LogicException::class)
        ->and(fn () => DB::table('np_recebimentos')->where('id', $r->id)->update(['pacote' => '{}', 'situacao' => 'recusado']))->toThrow(QueryException::class)
        ->and(fn () => DB::table('np_recebimentos')->where('id', $r->id)->delete())->toThrow(QueryException::class);

    $r->refresh()->forceFill(['situacao' => 'recusado', 'decidido_por' => $this->u99->id, 'decidido_em' => Carbon::now()])->save(); // âncora
    expect($r->refresh()->situacao)->toBe('recusado')
        ->and(fn () => DB::table('np_recebimentos')->where('id', $r->id)->update(['situacao' => 'aceito']))->toThrow(QueryException::class);
});

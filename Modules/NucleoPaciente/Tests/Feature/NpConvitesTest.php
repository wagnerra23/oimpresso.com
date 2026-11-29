<?php

declare(strict_types=1);
// @covers-us US-NP-004

use App\Utils\ModuleUtil;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NucleoPaciente\Entities\Auditoria;
use Modules\NucleoPaciente\Entities\Convite;
use Modules\NucleoPaciente\Http\Controllers\DataController as Nucleo;
use Modules\NucleoPaciente\Support\Convites;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * US-NP-004 (ADR 0459 D2/D10 PR 4): convite gerado pelo destino. Tenants 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite (trigger e FK exigem MySQL — LC-13: leia as assertions).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('np_convites')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/NucleoPaciente (ADR 0358).');
    }
    Carbon::setTestNow(Carbon::parse('2026-11-29T12:00:00Z'));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $GLOBALS['np_conv_pacotes'] = [$this->b98 => [Nucleo::PACOTE], $this->b99 => [Nucleo::PACOTE]];
    $util = Mockery::mock(ModuleUtil::class)->makePartial();
    $util->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $GLOBALS['np_conv_pacotes'][(int) $biz] ?? [], true));
    app()->instance(ModuleUtil::class, $util);
    $this->u98 = $this->usuarioComPermissoes([Nucleo::PERM_CONVITE], $this->seededTenant());
    $this->u99 = $this->usuarioComPermissoes([Nucleo::PERM_CONVITE], $this->seededSupportClientTenant());
});

afterEach(fn () => Carbon::setTestNow());

function npCriar($t, $user, int $biz): array
{
    return $t->actingAs($user)->withSession(['user.business_id' => $biz])->postJson('/nucleo-paciente/convites')->assertCreated()->json();
}

function npEventos(int $biz, int $conviteId): array
{
    // SUPERADMIN: verificação da auditoria da ponta dona do convite.
    return Auditoria::withoutGlobalScopes()->where('business_id', $biz)->where('referencia_tipo', 'np_convites')
        ->where('referencia_id', $conviteId)->orderBy('id')->pluck('evento')->all();
}

it('US-NP-004 · cria convite de 8 caracteres, vence em 7 dias, só o hash vai ao banco e a criação é auditada', function () {
    $r = npCriar($this, $this->u98, $this->b98);

    expect($r['codigo'])->toMatch('/^[2-9A-HJ-NP-Z]{8}$/');
    $linha = (array) DB::table('np_convites')->where('id', $r['id'])->first();
    expect((int) $linha['business_id'])->toBe($this->b98)
        ->and($linha['codigo_hash'])->toBe(Convites::hash($r['codigo']))
        ->and(Carbon::parse($linha['expires_at'])->equalTo(Carbon::now()->addDays(7)))->toBeTrue();
    foreach ($linha as $valor) {
        expect((string) $valor)->not->toContain($r['codigo']);
    }
    expect(npEventos($this->b98, $r['id']))->toBe(['convite_criado']);
});

it('US-NP-004 · o destino vem só do código; uso único; usado, adulterado, vencido e revogado dão o mesmo vazio', function () {
    $r = npCriar($this, $this->u98, $this->b98);
    $svc = app(Convites::class);

    // Âncora positiva: o código válido resolve para a 98 (formatação livre é aceita).
    expect($svc->resolver(strtolower(substr($r['codigo'], 0, 4).'-'.substr($r['codigo'], 4)))?->business_id)->toBe($this->b98);
    expect($svc->consumir($r['codigo']))->toBe($this->b98)
        ->and($svc->consumir($r['codigo']))->toBeNull()
        ->and($svc->resolver($r['codigo']))->toBeNull()
        ->and($svc->resolver(substr($r['codigo'], 0, 7).'2'))->toBeNull();
    expect(npEventos($this->b98, $r['id']))->toBe(['convite_criado', 'convite_usado']);

    $vencido = npCriar($this, $this->u98, $this->b98);
    $revogado = npCriar($this, $this->u98, $this->b98);
    $this->actingAs($this->u98)->withSession(['user.business_id' => $this->b98])
        ->postJson("/nucleo-paciente/convites/{$revogado['id']}/revogar")->assertOk();
    expect($svc->resolver($revogado['codigo']))->toBeNull()
        ->and($svc->consumir($revogado['codigo']))->toBeNull()
        ->and(npEventos($this->b98, $revogado['id']))->toBe(['convite_criado', 'convite_revogado']);

    expect($svc->resolver($vencido['codigo'])?->business_id)->toBe($this->b98); // ainda vigente
    Carbon::setTestNow(Carbon::now()->addDays(7)->addSecond());
    expect($svc->resolver($vencido['codigo']))->toBeNull()->and($svc->consumir($vencido['codigo']))->toBeNull();
});

it('US-NP-004 · revogar duas vezes ou depois de usado dá 409', function () {
    $r = npCriar($this, $this->u98, $this->b98);
    $url = "/nucleo-paciente/convites/{$r['id']}/revogar";
    $this->actingAs($this->u98)->withSession(['user.business_id' => $this->b98])->postJson($url)->assertOk();
    $this->actingAs($this->u98)->withSession(['user.business_id' => $this->b98])->postJson($url)->assertStatus(409);

    $usado = npCriar($this, $this->u98, $this->b98);
    app(Convites::class)->consumir($usado['codigo']);
    $this->actingAs($this->u98)->withSession(['user.business_id' => $this->b98])
        ->postJson("/nucleo-paciente/convites/{$usado['id']}/revogar")->assertStatus(409);
});

it('US-NP-004 · isolamento 98 × 99: a 99 não vê nem revoga convite da 98', function () {
    $c98 = npCriar($this, $this->u98, $this->b98);
    $c99 = npCriar($this, $this->u99, $this->b99);

    session(['user.business_id' => $this->b99]);
    $this->actingAs($this->u99);
    // Âncora positiva: a 99 vê o próprio convite.
    expect(Convite::query()->pluck('id')->all())->toContain($c99['id'])->not->toContain($c98['id']);
    $this->withSession(['user.business_id' => $this->b99])->postJson("/nucleo-paciente/convites/{$c98['id']}/revogar")->assertNotFound();
    expect(DB::table('np_convites')->where('id', $c98['id'])->value('revogado_em'))->toBeNull()
        ->and(app(Convites::class)->resolver($c98['codigo'])?->business_id)->toBe($this->b98);
});

it('US-NP-004 · sem login 302, pacote desligado 404, sem permissão 403', function () {
    $this->postJson('/nucleo-paciente/convites')->assertStatus(401);
    $this->post('/nucleo-paciente/convites')->assertRedirect('/login');

    $semPerm = $this->usuarioComPermissoes([Nucleo::PERMISSAO], $this->seededTenant());
    $this->actingAs($semPerm)->withSession(['user.business_id' => $this->b98])->postJson('/nucleo-paciente/convites')->assertForbidden();
    $c = npCriar($this, $this->u98, $this->b98);
    $this->actingAs($semPerm)->withSession(['user.business_id' => $this->b98])
        ->postJson("/nucleo-paciente/convites/{$c['id']}/revogar")->assertForbidden();

    $GLOBALS['np_conv_pacotes'][$this->b98] = [];
    $this->actingAs($this->u98)->withSession(['user.business_id' => $this->b98])->postJson('/nucleo-paciente/convites')->assertNotFound();
    expect(DB::table('np_convites')->where('business_id', $this->b98)->count())->toBe(1);
});

it('US-NP-004 · model e banco recusam apagar e trocar código; uso não se desfaz', function () {
    $r = npCriar($this, $this->u98, $this->b98);
    $c = Convite::withoutGlobalScopes()->findOrFail($r['id']); // SUPERADMIN: fixture sem sessão.

    expect(fn () => $c->delete())->toThrow(LogicException::class, 'não se apaga')
        ->and(fn () => $c->update(['codigo_hash' => str_repeat('a', 64)]))->toThrow(LogicException::class, 'uso ou revogação');
    expect(fn () => DB::table('np_convites')->where('id', $r['id'])->delete())->toThrow(QueryException::class, 'nao se apaga')
        ->and(fn () => DB::table('np_convites')->where('id', $r['id'])->update(['codigo_hash' => str_repeat('a', 64)]))->toThrow(QueryException::class, 'uso ou revogacao');

    app(Convites::class)->consumir($r['codigo']);
    expect(fn () => DB::table('np_convites')->where('id', $r['id'])->update(['usado_em' => null]))->toThrow(QueryException::class, 'uso ou revogacao')
        ->and(DB::table('np_convites')->where('id', $r['id'])->value('codigo_hash'))->toBe(Convites::hash($r['codigo']));
});

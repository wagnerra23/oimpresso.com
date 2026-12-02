<?php

declare(strict_types=1);
// @covers-us US-ASSOC-028

use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(DatabaseTransactions::class);

/**
 * PR C1 · C1-10 — superadmin abrindo dado de outra empresa gera registro de acesso visível no
 * painel (/suporte/log). Operadora = biz 1 (time de suporte, ADR 0309); alvo = tenant fictício 98.
 */
it('C1-10 superadmin abrindo dado de outra empresa gera registro de acesso visível no painel', function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('support_access_logs')) {
        $this->markTestSkipped('Exige MySQL (ADR 0358).');
    }
    $alvo = User::find((int) DB::table('business')->where('id', (int) $this->seededTenant()->id)->value('owner_id'));
    $super = User::where('business_id', 1)->orderBy('id')->firstOrFail();
    config(['constants.administrator_usernames' => $super->username]);
    $antes = DB::table('support_access_logs')->count();

    $this->actingAs($super);
    session(['user.business_id' => 1, 'user' => ['business_id' => 1, 'id' => $super->id]]);
    $this->get('/sign-in-as-user/'.$alvo->id.'?save_current=1')->assertRedirect();

    $log = DB::table('support_access_logs')->orderByDesc('id')->first();
    expect(DB::table('support_access_logs')->count())->toBe($antes + 1)
        ->and((int) $log->support_user_id)->toBe((int) $super->id)
        ->and((int) $log->business_id)->toBe((int) $alvo->business_id)
        ->and((int) $log->target_user_id)->toBe((int) $alvo->id)
        ->and($log->action)->toBe('acessou_como');

    // Visível no painel de acessos da plataforma.
    $this->withoutVite();
    $this->actingAs($super);
    session(['user.business_id' => 1, 'user' => ['business_id' => 1, 'id' => $super->id]]);
    $versao = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $r = $this->withHeaders([
        'X-Inertia' => 'true', 'X-Inertia-Version' => (string) $versao, 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Partial-Component' => 'Suporte/Log', 'X-Inertia-Partial-Data' => 'logs',
    ])->get('/suporte/log')->assertOk();
    $ids = collect($r->json('props.logs.data'))->pluck('id')->all();
    expect($ids)->toContain((int) $log->id);

    // A volta para a própria conta não gera registro.
    $antes = DB::table('support_access_logs')->count();
    $this->actingAs($alvo);
    session(['previous_user_id' => $super->id]);
    $this->get('/sign-in-as-user/'.$super->id);
    expect(DB::table('support_access_logs')->count())->toBe($antes);
});

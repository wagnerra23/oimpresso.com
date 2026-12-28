<?php

declare(strict_types=1);
// @covers-us US-ASSOC-033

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
    $this->get('/sign-in-as-user/'.$alvo->id.'?save_current=1&motivo=Chamado+de+teste')->assertRedirect();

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

it('C1-10 quem entrou como outro usuário só volta para a conta de origem; entrar como um terceiro é 403', function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Exige MySQL (ADR 0358).');
    }
    $a = User::find((int) DB::table('business')->where('id', (int) $this->seededTenant()->id)->value('owner_id'));
    $b = User::find((int) DB::table('business')->where('id', (int) $this->seededSupportClientTenant()->id)->value('owner_id'));
    $super = User::where('business_id', 1)->orderBy('id')->firstOrFail();
    config(['constants.administrator_usernames' => $super->username]);

    // já "dentro" de A, com a conta de origem guardada
    $this->actingAs($a);
    session(['previous_user_id' => $super->id, 'user.business_id' => (int) $a->business_id]);
    $this->get('/sign-in-as-user/'.$b->id)->assertForbidden();
    $this->assertAuthenticatedAs($a);

    // nem troca de associação pelo seletor do profissional (não aceita convite em nome dele)
    $this->post('/profissional/empresas/999999999/entrar')->assertForbidden();
    $this->assertAuthenticatedAs($a);

    // voltar para a própria conta funciona
    $this->get('/sign-in-as-user/'.$super->id)->assertRedirect();
    $this->assertAuthenticatedAs($super);
});

it('C1-10 superadmin entrando sem guardar a conta de origem fica registrado e não troca de associação', function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('support_access_logs')) {
        $this->markTestSkipped('Exige MySQL (ADR 0358).');
    }
    $alvo = User::find((int) DB::table('business')->where('id', (int) $this->seededTenant()->id)->value('owner_id'));
    $super = User::where('business_id', 1)->orderBy('id')->firstOrFail();
    config(['constants.administrator_usernames' => $super->username]);
    $antes = DB::table('support_access_logs')->count();

    $this->actingAs($super);
    session(['user.business_id' => 1, 'user' => ['business_id' => 1, 'id' => $super->id]]);
    $this->get('/sign-in-as-user/'.$alvo->id.'?motivo=Chamado+de+teste')->assertRedirect(); // sem save_current
    expect(DB::table('support_access_logs')->count())->toBe($antes + 1)
        ->and(session('acesso_plataforma_por'))->toBe((int) $super->id);

    // a sessão aberta pela plataforma não troca de associação nem aceita convite
    $this->post('/profissional/empresas/999999999/entrar')->assertForbidden();
    $this->assertAuthenticatedAs($alvo);
});

it('C1-10 superadmin com conta de origem guardada entrando em outra empresa também fica registrado', function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('support_access_logs')) {
        $this->markTestSkipped('Exige MySQL (ADR 0358).');
    }
    $alvo = User::find((int) DB::table('business')->where('id', (int) $this->seededTenant()->id)->value('owner_id'));
    $super = User::where('business_id', 1)->orderBy('id')->firstOrFail();
    config(['constants.administrator_usernames' => $super->username]);
    $antes = DB::table('support_access_logs')->count();

    // a sessão já tem previous_user_id (ex.: entrou em si mesmo com save_current)
    $this->actingAs($super);
    session(['previous_user_id' => $super->id, 'user.business_id' => 1, 'user' => ['business_id' => 1, 'id' => $super->id]]);
    $this->get('/sign-in-as-user/'.$alvo->id.'?save_current=1&motivo=Chamado+de+teste')->assertRedirect();

    expect(DB::table('support_access_logs')->count())->toBe($antes + 1)
        ->and(DB::table('support_access_logs')->orderByDesc('id')->value('target_user_id'))->toBe((int) $alvo->id);
});

it('C1-10 superadmin trocando a senha de usuário de outra empresa fica registrado (trocou_senha)', function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('support_access_logs')) {
        $this->markTestSkipped('Exige MySQL (ADR 0358).');
    }
    $alvo = User::find((int) DB::table('business')->where('id', (int) $this->seededTenant()->id)->value('owner_id'));
    $super = User::where('business_id', 1)->orderBy('id')->firstOrFail();
    config(['constants.administrator_usernames' => $super->username]);
    $antes = DB::table('support_access_logs')->count();

    $this->actingAs($super);
    session(['user.business_id' => 1, 'user' => ['business_id' => 1, 'id' => $super->id]]);
    $this->post('/superadmin/update-password', ['user_id' => $alvo->id, 'password' => \Illuminate\Support\Str::random(16)]);

    $log = DB::table('support_access_logs')->orderByDesc('id')->first();
    expect(DB::table('support_access_logs')->count())->toBe($antes + 1)
        ->and($log->action)->toBe('trocou_senha')
        ->and((int) $log->target_user_id)->toBe((int) $alvo->id)
        ->and((int) $log->business_id)->toBe((int) $alvo->business_id);
});

it('C1-10 superadmin trancando usuário, ativando/desativando e mexendo no plano de outra empresa fica registrado', function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('support_access_logs')) {
        $this->markTestSkipped('Exige MySQL (ADR 0358).');
    }
    $alvo = User::find((int) DB::table('business')->where('id', (int) $this->seededTenant()->id)->value('owner_id'));
    $super = User::where('business_id', 1)->orderBy('id')->firstOrFail();
    config(['constants.administrator_usernames' => $super->username]);
    $this->actingAs($super);
    session(['user.business_id' => 1, 'user' => ['business_id' => 1, 'id' => $super->id]]);
    $acao = fn () => DB::table('support_access_logs')->orderByDesc('id')->first();

    $antes = DB::table('support_access_logs')->count();
    $this->post('/superadmin/usuarios/'.$alvo->id.'/lock', ['reason' => 'fixture de teste']);
    expect(DB::table('support_access_logs')->count())->toBe($antes + 1)->and($acao()->action)->toBe('alterou_usuario');

    $this->post('/superadmin/usuarios/'.$alvo->id.'/unlock');
    expect($acao()->action)->toBe('alterou_usuario')->and(DB::table('support_access_logs')->count())->toBe($antes + 2);

    $this->post('/superadmin/'.$alvo->business_id.'/toggle-active/1');
    expect($acao()->action)->toBe('alterou_empresa')->and((int) $acao()->business_id)->toBe((int) $alvo->business_id);

    $this->delete('/superadmin/business/'.$alvo->business_id);
    if ((int) DB::table('business')->where('id', $alvo->business_id)->value('is_active') === 0) {
        // desativou de fato: registrou (se o canDestroy recusar, nada muda e nada se registra)
        expect($acao()->action)->toBe('alterou_empresa')->and(DB::table('support_access_logs')->count())->toBe($antes + 4);
    }

    // plano da empresa de uma associação mudado pela plataforma
    $ficha = DB::table('assoc_associacoes')->whereNotNull('empresa_id')->where('empresa_id', '<>', 1)->first(['id', 'business_id', 'empresa_id']);
    if ($ficha !== null) {
        app(\Modules\Associacoes\Services\EmpresaDaAssociacao::class)->sincronizarPlano((int) $ficha->business_id, (int) $ficha->id, 'premium');
        $linhas = DB::table('assoc_associacoes')->where('business_id', (int) $ficha->empresa_id)->count();
        if ($linhas > 0) {
            expect($acao()->action)->toBe('alterou_assinatura')->and((int) $acao()->business_id)->toBe((int) $ficha->empresa_id);
        }
    }
});

it('C1-10 aberto como usuário SEM login, o superadmin consegue voltar para a conta de origem (e só para ela)', function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Exige MySQL (ADR 0358).');
    }
    $a = User::find((int) DB::table('business')->where('id', (int) $this->seededTenant()->id)->value('owner_id'));
    $b = User::find((int) DB::table('business')->where('id', (int) $this->seededSupportClientTenant()->id)->value('owner_id'));
    $super = User::where('business_id', 1)->orderBy('id')->firstOrFail();
    config(['constants.administrator_usernames' => $super->username]);

    // Usuário sem login (allow_login = 0): o CheckUserLogin barra tudo fora de /home.
    $a->allow_login = 0;
    $a->save();
    $this->actingAs($a->fresh());
    session(['previous_user_id' => $super->id, 'user.business_id' => (int) $a->business_id]);

    // Terceiro segue barrado.
    $this->get('/sign-in-as-user/'.$b->id)->assertForbidden();
    $this->assertAuthenticatedAs($a);

    // A volta para a conta de origem passa.
    $this->get('/sign-in-as-user/'.$super->id)->assertRedirect();
    $this->assertAuthenticatedAs($super);
});

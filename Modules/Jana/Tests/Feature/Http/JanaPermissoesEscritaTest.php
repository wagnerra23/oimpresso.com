<?php

declare(strict_types=1);

use App\Business;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Escritas da Jana com a permissão certa (auditoria Jana 2026-12-22, lote L2, PR 2).
 *
 * - P4.3 · escritas da tela única exigem `jana.chat` (UC-JPERM-02: `jana.access` não dá chat).
 * - P4.2 · aprovar ação sugerida exige `jana.acoes.aprovar`, permissão própria.
 * - P4.4 · configurar alertas (desvio de meta) exige `jana.metas.manage` (UC-JPERM-03).
 * - P4.5 · o PATCH da conversa só aceita `status` ativa|arquivada (UC-JPERM-06 é o dono).
 *
 * Cada trava tem o seu anti-vácuo: com a permissão, a mesma requisição NÃO volta 403.
 * Sem isso, uma rota morta passaria pelo "deu 403" sem provar permissão nenhuma.
 *
 * O usuário é funcionário (sem papel): o `Gate::before` de Admin#{biz} passaria por tudo.
 * TENANT: 98 (ADR 0358). NUNCA biz=4, NUNCA biz=1.
 */
const JPESC_BIZ = 98;

function jpescPermissoes(User $user, array $perms): void
{
    $user->syncRoles([]);
    $user->syncPermissions($perms);
    $user->forgetCachedPermissions();
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
}

/** As 7 escritas da tela única, como a tela as chama. */
function jpescEscritasTelaUnica($t): array
{
    return [
        'nota' => $t->post(route('jana.unica.nota'))->status(),
        'descartar' => $t->post(route('jana.unica.rascunho.descartar', 999999999))->status(),
        'criar assunto' => $t->post(route('jana.unica.assuntos.criar'), ['nome' => 'x'])->status(),
        'apagar assunto' => $t->delete(route('jana.unica.assuntos.apagar', 999999999))->status(),
        'esquecer combinado' => $t->delete(route('jana.unica.assuntos.combinado.esquecer', [999999999, 0]))->status(),
        'mudou ao lado' => $t->post(route('jana.unica.mudou-ao-lado', 999999999))->status(),
        'desfazer ao lado' => $t->post(route('jana.unica.desfazer-ao-lado', 999999999))->status(),
    ];
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema UltimatePOS requer MySQL (ADR 0062).');
    }
    if (! Business::find(JPESC_BIZ)) {
        $this->markTestSkipped('business_id='.JPESC_BIZ.' ausente — rode o seed do pest-mysql-setup.');
    }
    $user = User::where('business_id', JPESC_BIZ)->first();
    if (! $user) {
        $this->markTestSkipped('Sem user em business_id='.JPESC_BIZ.'.');
    }

    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    foreach (['jana.access', 'jana.chat', 'jana.metas.manage', 'jana.acoes.aprovar'] as $p) {
        Permission::findOrCreate($p, 'web');
    }
    jpescPermissoes($user, ['jana.access']);
    $this->user = $user;

    $this->actingAs($user);
    session([
        'user.business_id' => JPESC_BIZ,
        'user.id' => $user->id,
        'business' => ['id' => JPESC_BIZ, 'name' => Business::find(JPESC_BIZ)->name],
    ]);
});

afterEach(function () {
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
});

it('UC-JPERM-02 · sem jana.chat, as escritas da tela única dão 403', function () {
    foreach (jpescEscritasTelaUnica($this) as $rota => $status) {
        expect($status)->toBe(403, "rota {$rota}");
    }
})->group('tier0');

it('UC-JPERM-02 · anti-vácuo: com jana.chat, nenhuma das escritas da tela única para em 403', function () {
    jpescPermissoes($this->user, ['jana.access', 'jana.chat']);

    foreach (jpescEscritasTelaUnica($this) as $rota => $status) {
        expect($status)->not->toBe(403, "rota {$rota}");
    }
})->group('tier0');

it('aprovar ação sugerida sem jana.acoes.aprovar dá 403 e não grava recibo; com ela, aprova', function () {
    jpescPermissoes($this->user, ['jana.access', 'jana.chat']);
    $recibos = fn () => DB::table('jana_acao_aprovacoes')
        ->where('business_id', JPESC_BIZ)->where('user_id', $this->user->id)->count();
    $antes = $recibos();

    $this->post('/ia/acoes/investigar-ticket/aprovar')->assertStatus(403);
    expect($recibos())->toBe($antes);

    jpescPermissoes($this->user, ['jana.access', 'jana.acoes.aprovar']);
    $this->post('/ia/acoes/investigar-ticket/aprovar')->assertRedirect();
    expect($recibos())->toBe($antes + 1);
})->group('tier0');

it('UC-JPERM-03 · configurar alertas sem jana.metas.manage dá 403; com ela, passa', function () {
    jpescPermissoes($this->user, ['jana.access', 'jana.chat']);
    $this->patch(route('jana.alertas.config.update'), ['enabled' => true])->assertStatus(403);

    jpescPermissoes($this->user, ['jana.access', 'jana.metas.manage']);
    $this->patch(route('jana.alertas.config.update'), ['enabled' => true])->assertRedirect(route('jana.alertas.config'));
})->group('tier0');

it('UC-JPERM-06 · o PATCH da própria conversa recusa status fora de ativa|arquivada e aceita arquivar', function () {
    jpescPermissoes($this->user, ['jana.access', 'jana.chat']);
    $minha = (int) DB::table('jana_conversas')->insertGetId([
        'business_id' => JPESC_BIZ,
        'user_id' => $this->user->id,
        'titulo' => 'conversa',
        'status' => 'ativa',
        'iniciada_em' => now(),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $this->patchJson(route('jana.conversas.update', $minha), ['status' => 'assunto'])->assertStatus(422);
    $this->patchJson(route('jana.conversas.update', $minha), ['status' => 'qualquer'])->assertStatus(422);
    expect(DB::table('jana_conversas')->where('id', $minha)->value('status'))->toBe('ativa');

    $this->patchJson(route('jana.conversas.update', $minha), ['status' => 'arquivada'])->assertStatus(200);
    expect(DB::table('jana_conversas')->where('id', $minha)->value('status'))->toBe('arquivada');
})->group('tier0');

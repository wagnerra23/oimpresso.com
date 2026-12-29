<?php
// @covers-us US-WA-302

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Http\Controllers\Admin\CaixaUnificadaController;
use Tests\Support\WithSeededTenant;

/**
 * `whatsapp.assign` e `whatsapp.metricas.view` apareciam na tela de papéis e nenhuma rota as
 * conferia: tirar a permissão do papel não mudava nada. Decisão [W] 2026-12-22: ligar as duas.
 *
 * Passa pela rota de verdade, com o middleware. Tenant 98 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('channel_user_access')) {
        $this->markTestSkipped('Requer MySQL com o schema omnichannel.');
    }
    $this->biz = $this->seededTenant();

    $this->entrar = function (array $permissoes) {
        $user = $this->usuarioComPermissoes($permissoes);
        $this->actingAs($user);
        session([
            'user' => ['id' => $user->id, 'business_id' => $this->biz->id, 'language' => 'pt'],
            'business' => $this->biz,
            'business.id' => $this->biz->id,
        ]);

        return $user;
    };
    // Conversa de um canal liberado para o usuário: o que varia no teste é só a permissão.
    $this->conversaDe = function (int $userId): int {
        $canal = Channel::query()->withoutGlobalScopes()->forceCreate([
            'business_id' => $this->biz->id, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Suporte',
            'type' => Channel::TYPE_WHATSAPP_BAILEYS, 'status' => 'active', 'channel_health' => 'healthy',
        ]);
        DB::table('channel_user_access')->insert([
            'business_id' => $this->biz->id, 'channel_id' => $canal->id, 'user_id' => $userId,
            'granted_by_user_id' => $userId, 'granted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return (int) DB::table('conversations')->insertGetId([
            'business_id' => $this->biz->id, 'channel_id' => $canal->id,
            'customer_external_id' => '+5547'.random_int(900000000, 999999999), 'contact_name' => 'Fulano',
            'status' => 'open', 'is_blocked' => false, 'last_message_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    };
    $this->responsavel = fn (int $id) => DB::table('conversations')->where('id', $id)->value('assigned_user_id');
});

it('US-WA-302 · atribuir conversa exige whatsapp.assign; atender sem ela continua funcionando', function () {
    $semPermissao = ($this->entrar)(['whatsapp.access', 'whatsapp.send']);
    $conversa = ($this->conversaDe)($semPermissao->id);

    $this->patch("/atendimento/inbox/{$conversa}/assign", ['assigned_user_id' => $semPermissao->id])->assertStatus(403);
    // "Atribuir a mim" grava o mesmo campo por outra rota.
    $this->patch("/atendimento/inbox/{$conversa}", ['assigned_to_me' => true, 'status' => 'awaiting_human'])->assertStatus(403);
    expect(($this->responsavel)($conversa))->toBeNull()
        ->and(DB::table('conversations')->where('id', $conversa)->value('status'))->toBe('open');

    $this->patch("/atendimento/inbox/{$conversa}", ['status' => 'awaiting_human'])->assertRedirect();
    expect(DB::table('conversations')->where('id', $conversa)->value('status'))->toBe('awaiting_human');

    $comPermissao = ($this->entrar)(['whatsapp.access', 'whatsapp.send', 'whatsapp.assign']);
    $outra = ($this->conversaDe)($comPermissao->id);
    $this->patch("/atendimento/inbox/{$outra}/assign", ['assigned_user_id' => $comPermissao->id])->assertRedirect();
    expect((int) ($this->responsavel)($outra))->toBe($comPermissao->id);
    $this->patch("/atendimento/inbox/{$outra}", ['assigned_to_me' => false])->assertRedirect();
    expect(($this->responsavel)($outra))->toBeNull();
});

it('US-WA-302 · a Caixa avisa a tela se o usuário pode atribuir', function (array $permissoes, bool $pode) {
    ($this->entrar)($permissoes);
    $req = Request::create('/atendimento/caixa-unificada');
    $req->headers->set('X-Inertia', 'true');
    $req->setLaravelSession(session()->driver());
    app()->instance('request', $req);

    $props = app()->call([app(CaixaUnificadaController::class), 'index'], ['request' => $req])
        ->toResponse($req)->getData(true)['props'];

    expect($props['canAssign'] ?? null)->toBe($pode);
})->with([
    'sem a permissão' => [['whatsapp.access', 'whatsapp.send'], false],
    'com a permissão' => [['whatsapp.access', 'whatsapp.send', 'whatsapp.assign'], true],
]);

it('UC-AMET-04 · métricas exigem whatsapp.metricas.view', function () {
    $this->withoutVite(); // a lane não compila o front; a rota e a tela são as de verdade
    ($this->entrar)(['whatsapp.access']);
    $this->get('/atendimento/metricas')->assertStatus(403);

    ($this->entrar)(['whatsapp.access', 'whatsapp.metricas.view']);
    $tela = $this->get('/atendimento/metricas')->assertOk();
    expect($tela->viewData('page')['component'])->toBe('Atendimento/Metricas/Index');
});

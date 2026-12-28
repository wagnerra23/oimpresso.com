<?php
// @covers-us US-WA-048

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\ClientFeedback;
use Modules\Whatsapp\Http\Controllers\Admin\ClientFeedbackController;
use Modules\Whatsapp\Services\Macros\MacroExecutor;
use Tests\Support\WithSeededTenant;

/**
 * Isolamento entre empresas (ADR 0093) em dois campos que gravavam id sem conferir o dono:
 * o atendente da ação `assign_user` da macro, e o contato e a mensagem do feedback.
 *
 * Tenant 98 contra 99 (ADR 0358). ⚠️ SKIP em SQLite (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('channel_user_access')) {
        $this->markTestSkipped('Requer MySQL com o schema omnichannel.');
    }
    $this->biz = $this->seededTenant();
    $this->outra = $this->seededSupportClientTenant();

    $this->canal = fn (int $biz, string $rotulo) => Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => $rotulo,
        'type' => Channel::TYPE_WHATSAPP_BAILEYS, 'status' => 'active', 'channel_health' => 'healthy',
        'display_identifier' => '+55 47 3'.random_int(100, 999).'-'.random_int(1000, 9999),
    ]);
    $this->conversa = fn (int $biz, int $canalId, ?string $telefone = null) => (int) DB::table('conversations')->insertGetId([
        'business_id' => $biz, 'channel_id' => $canalId,
        'customer_external_id' => $telefone ?? '+5547'.random_int(900000000, 999999999),
        'contact_name' => 'Fulano', 'status' => 'open', 'is_blocked' => false,
        'last_message_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->liberar = fn (int $canalId, int $userId) => DB::table('channel_user_access')->insert([
        'business_id' => $this->biz->id, 'channel_id' => $canalId, 'user_id' => $userId,
        'granted_by_user_id' => $userId, 'granted_at' => now(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->entrar = function (array $permissoes) {
        $user = $this->usuarioComPermissoes($permissoes);
        $this->actingAs($user);
        session(['user.business_id' => $this->biz->id, 'user.id' => $user->id, 'business.id' => $this->biz->id]);

        return $user;
    };
});

it('US-WA-048 · macro assign_user: atendente de outra empresa não é gravado; o da própria é', function () {
    Http::fake(['*' => Http::response(['status' => 'sent'], 200)]);
    $canal = ($this->canal)($this->biz->id, 'Suporte');
    $user = ($this->entrar)(['whatsapp.send']);
    $deFora = \App\User::factory()->create(['business_id' => $this->outra->id]);
    $daCasa = \App\User::factory()->create(['business_id' => $this->biz->id]);

    $aplicar = function (int $alvo) use ($canal, $user) {
        $conversa = ($this->conversa)($this->biz->id, $canal->id);
        $macro = (int) DB::table('macros')->insertGetId([
            'business_id' => $this->biz->id, 'label' => 'Passar', 'body' => 'Um momento.',
            'actions_json' => json_encode([['type' => 'assign_user', 'user_id' => $alvo]]),
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $r = app(MacroExecutor::class)->execute($this->biz->id, $macro, $conversa, $user->id);

        return [DB::table('conversations')->where('id', $conversa)->value('assigned_user_id'), $r['actions_applied']];
    };

    expect($aplicar($deFora->id))->toBe([null, []]);
    [$gravado, $acoes] = $aplicar($daCasa->id);
    expect((int) $gravado)->toBe($daCasa->id)
        ->and($acoes)->toBe(["assign=#{$daCasa->id}"]);
});

it('US-WA-048 · feedback: contato ou mensagem de outra empresa é recusado e nada é gravado; o da própria entra', function () {
    $user = ($this->entrar)(['whatsapp.access']);
    $contato = fn (int $biz) => (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente Teste', 'mobile' => '00000000000',
        'created_by' => $user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $mensagem = function (int $biz) {
        $conversa = ($this->conversa)($biz, ($this->canal)($biz, 'Suporte')->id);

        return (int) DB::table('messages')->insertGetId([
            'business_id' => $biz, 'conversation_id' => $conversa, 'direction' => 'inbound',
            'provider' => 'whatsapp_baileys', 'type' => 'text', 'body' => 'oi', 'status' => 'received',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    };
    $capturar = fn (array $dados) => app(ClientFeedbackController::class)->capture(tap(
        Request::create('/atendimento/feedback/capture', 'POST', $dados + ['literal' => 'reclamação '.Str::random(12), 'severity_nng' => 3]),
        fn ($r) => $r->setLaravelSession(session()->driver()),
    ));
    $total = fn () => ClientFeedback::query()->withoutGlobalScopes()->where('business_id', $this->biz->id)->count();
    $antes = $total();

    $r = $capturar(['contact_id' => $contato($this->outra->id), 'create_dev_task' => true]);
    expect($r->getStatusCode())->toBe(404)
        ->and($r->getData(true))->not->toHaveKey('dev_task');
    expect($capturar(['source_message_id' => $mensagem($this->outra->id)])->getStatusCode())->toBe(404)
        ->and($total())->toBe($antes);

    expect($capturar(['contact_id' => $contato($this->biz->id), 'source_message_id' => $mensagem($this->biz->id)])->getStatusCode())->toBe(201)
        ->and($total())->toBe($antes + 1);
});

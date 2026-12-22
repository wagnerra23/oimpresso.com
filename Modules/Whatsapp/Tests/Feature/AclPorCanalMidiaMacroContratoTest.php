<?php
// @covers-us US-WA-069

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Http\Controllers\Admin\InboxController;
use Modules\Whatsapp\Http\Controllers\Admin\MacrosController;
use Modules\Whatsapp\Jobs\SendMediaJob;
use Modules\Whatsapp\Services\Macros\MacroExecutor;
use Symfony\Component\HttpKernel\Exception\HttpException;
use Tests\Support\WithSeededTenant;

/**
 * Canal = fila (US-WA-069): quem não tem acesso ao canal não manda mídia nem aplica macro
 * na conversa dele. `send` e `sendInteractive` já recusavam; estes dois caminhos não.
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

function aclStatus(\Closure $acao): int
{
    try {
        $acao();
    } catch (HttpException $e) {
        return $e->getStatusCode();
    }

    return 200;
}

it('US-WA-069 · enviar mídia: sem acesso ao canal recusa e não grava nada; com acesso envia', function () {
    Storage::fake('public');
    Queue::fake([SendMediaJob::class]);
    $canal = ($this->canal)($this->biz->id, 'Financeiro');
    $conversa = ($this->conversa)($this->biz->id, $canal->id);
    $user = ($this->entrar)(['whatsapp.send']);
    $enviar = fn () => app(InboxController::class)->sendMedia(
        Request::create("/atendimento/inbox/{$conversa}/send-media", 'POST', ['caption' => 'segue'], [], [
            'file' => UploadedFile::fake()->create('boleto.pdf', 12, 'application/pdf'),
        ]),
        $conversa,
    );
    $gravadas = fn () => Message::query()->withoutGlobalScopes()->where('conversation_id', $conversa)->count();

    expect(aclStatus($enviar))->toBe(403)
        ->and($gravadas())->toBe(0);
    Queue::assertNotPushed(SendMediaJob::class);

    ($this->liberar)($canal->id, $user->id);
    expect(aclStatus($enviar))->toBe(200)
        ->and($gravadas())->toBe(1);
    Queue::assertPushed(SendMediaJob::class, 1);
});

it('US-WA-069 · aplicar macro: sem acesso ao canal recusa, não envia nem muda a conversa; com acesso aplica', function () {
    Http::fake(['*' => Http::response(['status' => 'sent', 'message_id' => 'm-'.Str::random(8)], 200)]);
    $canal = ($this->canal)($this->biz->id, 'Financeiro');
    $conversa = ($this->conversa)($this->biz->id, $canal->id);
    $macro = (int) DB::table('macros')->insertGetId([
        'business_id' => $this->biz->id, 'label' => 'Encerrar', 'body' => 'Obrigado!',
        'actions_json' => json_encode([['type' => 'set_status', 'status' => 'resolved']]),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $user = ($this->entrar)(['whatsapp.send']);
    $aplicar = fn () => app(MacrosController::class)->apply(
        Request::create("/atendimento/inbox/conversations/{$conversa}/apply-macro/{$macro}", 'POST'),
        $conversa, $macro, app(MacroExecutor::class),
    );
    $status = fn () => DB::table('conversations')->where('id', $conversa)->value('status');

    expect(aclStatus($aplicar))->toBe(403)
        ->and($status())->toBe('open')
        ->and(DB::table('messages')->where('conversation_id', $conversa)->count())->toBe(0);
    Http::assertNothingSent();

    ($this->liberar)($canal->id, $user->id);
    expect(aclStatus($aplicar))->toBe(200)
        ->and($status())->toBe('resolved')
        ->and(DB::table('messages')->where('conversation_id', $conversa)->count())->toBe(1);
});

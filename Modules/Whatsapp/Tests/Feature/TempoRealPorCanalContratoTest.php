<?php
// @covers-us US-WA-069

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Conversation;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Events\OmnichannelMessageReceived;
use Modules\Whatsapp\Http\Controllers\Admin\CaixaUnificadaController;
use Modules\Whatsapp\Jobs\ProcessIncomingWebhookJob;
use Modules\Whatsapp\Listeners\PublishOmnichannelToCentrifugo;
use Modules\Whatsapp\Services\Canais\MensagemRecebida;
use Modules\Whatsapp\Services\Canais\RecebimentoNoCanal;
use Modules\Whatsapp\Services\Atendimento\Avisos;
use Modules\Whatsapp\Services\Centrifugo\CentrifugoPublisher;
use Modules\Whatsapp\Services\Centrifugo\CentrifugoTokenIssuer;
use Tests\Support\WithSeededTenant;

/**
 * Tempo real separado por canal (US-WA-069): o aviso de mensagem leva o corpo dela, então só
 * recebe quem tem acesso ao canal. O token lista os canais do usuário, e quem publica usa o
 * canal da conversa, nunca um canal único da empresa.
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
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'channel_health' => 'healthy',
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

function trCanal(int $biz, int $canalId): string
{
    return "omnichannel:business:{$biz}:channel:{$canalId}";
}

function trPessoa(int $biz, int $userId): string
{
    return "omnichannel:business:{$biz}:user:{$userId}";
}

it('US-WA-069 · o token da Caixa lista só os canais liberados; quem vê todos recebe os da empresa e nunca os de outra', function () {
    config(['whatsapp.centrifugo.token_hmac_secret' => 'segredo-de-teste']);
    $meu = ($this->canal)($this->biz->id, 'Suporte');
    $alheio = ($this->canal)($this->biz->id, 'Financeiro');
    $deFora = ($this->canal)($this->outra->id, 'Outra empresa');
    $canaisDoToken = function () {
        $resposta = app(CaixaUnificadaController::class)->index(Request::create('/atendimento/caixa-unificada'), app(CentrifugoTokenIssuer::class));
        $config = (fn () => value($this->props['centrifugoConfig']))->call($resposta);

        return $config === null ? null : app(CentrifugoTokenIssuer::class)->verify($config['token'])['channels'];
    };

    $user = ($this->entrar)(['whatsapp.access']);
    expect($canaisDoToken())->toBeNull(); // sem canal liberado não há o que escutar

    ($this->liberar)($meu->id, $user->id);
    expect($canaisDoToken())->toBe([trCanal($this->biz->id, $meu->id), trPessoa($this->biz->id, $user->id)]);

    DB::table('channel_user_access')->where('user_id', $user->id)->update(['revoked_at' => now()]);
    expect($canaisDoToken())->toBeNull();

    ($this->entrar)(['whatsapp.access', 'whatsapp.view-all-phones']);
    $todos = collect($canaisDoToken());
    expect($todos)->toContain(trCanal($this->biz->id, $meu->id))
        ->and($todos)->toContain(trCanal($this->biz->id, $alheio->id))
        ->and($todos)->not->toContain(trCanal($this->biz->id, $deFora->id))
        ->and($todos)->not->toContain(trCanal($this->outra->id, $deFora->id))
        ->and($todos)->not->toContain("omnichannel:business:{$this->biz->id}");
});

it('US-WA-069 · os três caminhos que avisam mensagem publicam no canal da conversa, não no da empresa', function () {
    $avisos = [];
    $this->mock(CentrifugoPublisher::class, function ($m) use (&$avisos) {
        $m->shouldReceive('publish')->andReturnUsing(function (string $canal, array $dados) use (&$avisos) {
            if (in_array($dados['type'] ?? null, ['message.received', 'message.sent'], true)) {
                $avisos[] = $canal;
            }

            return true;
        });
    });
    $canal = ($this->canal)($this->biz->id, 'Financeiro');
    $esperado = trCanal($this->biz->id, $canal->id);

    // 1. listener do evento omnichannel
    $conversa = Conversation::query()->withoutGlobalScopes()->findOrFail(($this->conversa)($this->biz->id, $canal->id));
    $mensagem = Message::withoutEvents(fn () => Message::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $this->biz->id, 'conversation_id' => $conversa->id, 'direction' => 'inbound',
        'provider' => $canal->type, 'type' => 'text', 'body' => 'segredo', 'status' => 'received',
    ]));
    app(PublishOmnichannelToCentrifugo::class)->handle(new OmnichannelMessageReceived($mensagem));
    expect(array_unique($avisos))->toBe([$esperado]);

    // 2. recebimento de Instagram, Messenger e e-mail
    $avisos = [];
    $instagram = ($this->canal)($this->biz->id, 'Instagram');
    $instagram->forceFill(['type' => Channel::TYPE_INSTAGRAM])->save();
    app(RecebimentoNoCanal::class)->receber($instagram, new MensagemRecebida(
        remetenteExterno: 'cliente-'.Str::random(6), idNoProvedor: 'mid-'.Str::random(8), texto: 'segredo', tipo: 'text',
    ));
    expect($avisos)->not->toBeEmpty()->and(array_values(array_unique($avisos)))->toBe([trCanal($this->biz->id, $instagram->id)]);

    // 3. webhook do whatsmeow
    $avisos = [];
    (new ProcessIncomingWebhookJob($this->biz->id, 'whatsmeow', [
        'type' => 'Message', 'instanceName' => $canal->whatsmeowUserName(), 'provider' => 'whatsmeow',
        'event' => [
            'Info' => [
                'ID' => 'TR-'.Str::uuid(), 'Chat' => '5547999990001@s.whatsapp.net', 'Sender' => '5547999990001@s.whatsapp.net',
                'IsFromMe' => false, 'PushName' => 'Fulano', 'Timestamp' => now()->toIso8601String(), 'Type' => 'text',
            ],
            'Message' => ['conversation' => 'segredo'],
        ],
    ]))->handle();
    expect($avisos)->not->toBeEmpty()->and(array_values(array_unique($avisos)))->toBe([$esperado]);
});

it('US-WA-069 · aviso da equipe sai só no canal de quem é avisado, que é o que o token dele lista', function () {
    config(['whatsapp.centrifugo.token_hmac_secret' => 'segredo-de-teste']);
    if (! Schema::hasTable('whatsapp_avisos')) {
        $this->markTestSkipped('Requer a tabela de avisos (US-WA-335).');
    }
    $canal = ($this->canal)($this->biz->id, 'Suporte');
    $conversa = ($this->conversa)($this->biz->id, $canal->id);
    $colega = $this->usuarioComPermissoes(['whatsapp.access']);
    $user = ($this->entrar)(['whatsapp.access']);
    ($this->liberar)($canal->id, $user->id);

    $publicados = [];
    $this->mock(CentrifugoPublisher::class, function ($m) use (&$publicados) {
        $m->shouldReceive('publish')->andReturnUsing(function (string $nome, array $dados) use (&$publicados) {
            $publicados[$nome] = $dados;

            return true;
        });
    });
    app(Avisos::class)->avisar((int) $this->biz->id, [$user->id], Avisos::CITADO, 'Chamaram você', $conversa);

    expect(array_keys($publicados))->toBe([trPessoa($this->biz->id, $user->id)])
        ->and($publicados[trPessoa($this->biz->id, $user->id)]['type'])->toBe('aviso');

    $resposta = app(CaixaUnificadaController::class)->index(Request::create('/atendimento/caixa-unificada'), app(CentrifugoTokenIssuer::class));
    $config = (fn () => value($this->props['centrifugoConfig']))->call($resposta);
    $doToken = app(CentrifugoTokenIssuer::class)->verify($config['token'])['channels'];
    expect(in_array(trPessoa($this->biz->id, $user->id), $doToken, true))->toBeTrue()
        ->and(in_array(trPessoa($this->biz->id, $colega->id), $doToken, true))->toBeFalse();
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Services\Drivers\WhatsmeowDriver;

uses(Tests\TestCase::class);

/**
 * O daemon só é reconhecido pelo segredo `?wh=` na URL do webhook
 * (VerifyWhatsmeowSignature). Incidente 2026-12-10: o resubscribe reenviou a URL
 * salva no canal, que não tem o segredo, e o app passou a recusar todos os envios.
 * Trust L0: nunca chama o daemon real (Http::fake).
 */
beforeEach(function () {
    config([
        'whatsapp.whatsmeow.daemon_url' => 'https://whatsapp-whatsmeow.oimpresso.com',
        'whatsapp.whatsmeow.api_key' => 'admin_token_fake_32_hex',
        'whatsapp.whatsmeow.request_timeout' => 5,
        'whatsapp.whatsmeow.webhook_url_secret' => 'segredo-de-teste',
        'app.url' => 'https://oimpresso.com',
    ]);
});

function segredoCanal(array $config): Channel
{
    $channel = new Channel([
        'id' => 1,
        'business_id' => 98,
        'channel_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW,
        'status' => 'active',
        'config_json' => $config,
    ]);
    $channel->exists = true;

    return $channel;
}

function urlEnviadaAoWebhook(): ?string
{
    $url = null;
    Http::assertSent(function ($request) use (&$url) {
        if (str_ends_with($request->url(), '/webhook')) {
            $url = $request->data()['webhookurl'] ?? null;
        }

        return true;
    });

    return $url;
}

it('resubscribe reenvia a URL salva COM o segredo', function () {
    Http::fake(['*/webhook' => Http::response(['code' => 200, 'success' => true], 200)]);

    app(WhatsmeowDriver::class)->resubscribeEvents(segredoCanal([
        'whatsmeow_user_token' => 'user_token_xyz',
        'whatsmeow_webhook_url' => 'https://oimpresso.com/api/whatsapp/webhook/whatsmeow/biz-uuid',
    ]));

    expect(urlEnviadaAoWebhook())->toBe('https://oimpresso.com/api/whatsapp/webhook/whatsmeow/biz-uuid?wh=segredo-de-teste');
});

it('resubscribe não duplica o segredo se a URL salva já tiver um (troca pelo atual)', function () {
    Http::fake(['*/webhook' => Http::response(['code' => 200, 'success' => true], 200)]);

    app(WhatsmeowDriver::class)->resubscribeEvents(segredoCanal([
        'whatsmeow_user_token' => 'user_token_xyz',
        'whatsmeow_webhook_url' => 'https://oimpresso.com/api/whatsapp/webhook/whatsmeow/biz-uuid?wh=antigo',
    ]));

    expect(urlEnviadaAoWebhook())->toBe('https://oimpresso.com/api/whatsapp/webhook/whatsmeow/biz-uuid?wh=segredo-de-teste');
});

it('sem segredo configurado a URL vai igual', function () {
    config(['whatsapp.whatsmeow.webhook_url_secret' => null]);
    Http::fake(['*/webhook' => Http::response(['code' => 200, 'success' => true], 200)]);

    app(WhatsmeowDriver::class)->resubscribeEvents(segredoCanal([
        'whatsmeow_user_token' => 'user_token_xyz',
        'whatsmeow_webhook_url' => 'https://oimpresso.com/api/whatsapp/webhook/whatsmeow/biz-uuid',
    ]));

    expect(urlEnviadaAoWebhook())->toBe('https://oimpresso.com/api/whatsapp/webhook/whatsmeow/biz-uuid');
});

it('provisionSession cria o usuário no daemon com o segredo, e devolve a URL sem ele para salvar', function () {
    Http::fake(['*/admin/users' => Http::response(['code' => 200, 'success' => true], 200)]);

    $r = app(WhatsmeowDriver::class)->provisionSession(segredoCanal([]), 'biz-uuid');

    Http::assertSent(fn ($request) => str_ends_with($request->url(), '/admin/users')
        && ($request->data()['webhook'] ?? null) === 'https://oimpresso.com/api/whatsapp/webhook/whatsmeow/biz-uuid?wh=segredo-de-teste');
    expect($r['webhook'])->toBe('https://oimpresso.com/api/whatsapp/webhook/whatsmeow/biz-uuid');
});

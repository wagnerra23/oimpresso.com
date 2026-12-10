<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Http\Controllers\Api\WhatsmeowWebhookController;
use Modules\Whatsapp\Jobs\PersistWhatsmeowHistorySyncJob;
use Modules\Whatsapp\Services\Centrifugo\CentrifugoPublisher;
use Modules\Whatsapp\Services\Drivers\WhatsmeowDriver;
use Modules\Whatsapp\Services\Webhook\WhatsmeowHistorySync;
use Tests\Support\WithSeededTenant;

/**
 * HistorySync do whatsmeow — histórico que o celular reenvia ao (re)parear.
 *
 * Incidente 2026-12-10: canal de suporte biz=1 deslogado de 04/11 a 10/12; ao reparear,
 * ~17 mil msgs chegaram por HistorySync, que o oimpresso não assinava — ficaram só no
 * daemon WuzAPI. Aqui: assina o evento, converte pro formato do `Message` ao vivo e grava
 * em modo histórico (sem não-lida, sem realtime, sem regredir a última mensagem).
 *
 * Partes sem DB rodam em qualquer driver. A gravação usa o tenant 98 (ADR 0358) e pula
 * em SQLite (LC-13: leia as assertions, skip sai verde).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

function hsWebMsg(string $id, int $epoch, bool $fromMe, array $message, ?string $pushName = 'Cliente Teste'): array
{
    return ['message' => [
        'key' => ['remoteJID' => '5548999990001@s.whatsapp.net', 'fromMe' => $fromMe, 'ID' => $id],
        'message' => $message,
        'messageTimestamp' => $epoch,
        'pushName' => $pushName,
    ]];
}

function hsPayload(array $conversas): array
{
    return ['type' => 'HistorySync', 'event' => ['Data' => ['syncType' => 2, 'conversations' => $conversas]]];
}

it('converte WebMessageInfo pro formato do evento Message ao vivo', function () {
    $eventos = WhatsmeowHistorySync::paraEventos(hsPayload([[
        'ID' => '5548999990001@s.whatsapp.net',
        'messages' => [
            hsWebMsg('HS-1', 1762000000, false, ['conversation' => 'oi, tudo bem?']),
            hsWebMsg('HS-2', 1762000100, true, ['extendedTextMessage' => ['text' => 'tudo sim']], 'Operador'),
        ],
    ]]));

    expect($eventos)->toHaveCount(2);
    expect($eventos[0]['Info'])->toMatchArray([
        'Chat' => '5548999990001@s.whatsapp.net', 'IsFromMe' => false, 'ID' => 'HS-1',
        'Timestamp' => 1762000000, 'PushName' => 'Cliente Teste',
    ]);
    expect($eventos[0]['Message'])->toBe(['conversation' => 'oi, tudo bem?']);
    expect($eventos[1]['Info']['IsFromMe'])->toBeTrue();
    expect($eventos[1]['Info']['Sender'])->toBe('');
});

it('usa o pnJID da conversa como telefone quando o chat vem em @lid', function () {
    $eventos = WhatsmeowHistorySync::paraEventos(hsPayload([[
        'ID' => '123456789@lid', 'pnJID' => '5548999990002@s.whatsapp.net',
        'messages' => [hsWebMsg('HS-LID', 1762000000, false, ['conversation' => 'oi'])],
    ]]));

    expect($eventos[0]['Info']['Chat'])->toBe('123456789@lid');
    expect($eventos[0]['Info']['SenderAlt'])->toBe('5548999990002@s.whatsapp.net');
});

it('descarta grupo, status, lista de transmissão, aviso de protocolo e mensagem sem id', function () {
    $eventos = WhatsmeowHistorySync::paraEventos(hsPayload([
        ['ID' => '120363000000@g.us', 'messages' => [hsWebMsg('G-1', 1, false, ['conversation' => 'grupo'])]],
        ['ID' => 'status@broadcast', 'messages' => [hsWebMsg('S-1', 1, false, ['conversation' => 'story'])]],
        ['ID' => '999@newsletter', 'messages' => [hsWebMsg('N-1', 1, false, ['conversation' => 'canal'])]],
        ['ID' => '5548999990001@s.whatsapp.net', 'messages' => [
            hsWebMsg('P-1', 1, false, ['protocolMessage' => ['type' => 0], 'messageContextInfo' => []]),
            hsWebMsg('', 1, false, ['conversation' => 'sem id']),
            hsWebMsg('OK-1', 1, false, ['conversation' => 'vale']),
        ]],
    ]));

    expect(array_column(array_column($eventos, 'Info'), 'ID'))->toBe(['OK-1']);
});

it('assina HistorySync no daemon ao provisionar, conectar e re-assinar', function () {
    config([
        'whatsapp.whatsmeow.daemon_url' => 'https://whatsapp-whatsmeow.oimpresso.com',
        'whatsapp.whatsmeow.api_key' => 'admin_token_fake_32_hex',
        'whatsapp.whatsmeow.request_timeout' => 5,
        'app.url' => 'https://oimpresso.com',
    ]);
    Http::fake([
        '*/admin/users' => Http::response(['code' => 200, 'success' => true], 200),
        '*/session/status' => Http::response(['data' => ['connected' => false, 'loggedIn' => false]], 200),
        '*/session/connect' => Http::response(['code' => 200, 'success' => true], 200),
        '*/session/qr' => Http::response(['data' => ['QRCode' => 'data:image/png;base64,AAAA']], 200),
    ]);
    $canal = new Channel([
        'id' => 1, 'business_id' => 98, 'channel_uuid' => 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee',
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'setup',
        'config_json' => ['whatsmeow_user_token' => 'user_token_xyz'],
    ]);
    $canal->exists = true;

    app(WhatsmeowDriver::class)->provisionSession($canal, 'biz-uuid-1234');
    app(WhatsmeowDriver::class)->connect($canal);

    foreach (['/admin/users', '/session/connect'] as $rota) {
        Http::assertSent(fn ($r) => str_contains($r->url(), $rota) && str_contains($r->body(), 'HistorySync'));
    }
});

describe('gravação no tenant 98', function () {
    beforeEach(function () {
        if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('conversations', 'customer_external_id')) {
            $this->markTestSkipped('Requer MySQL com channels/conversations/messages (LC-13).');
        }
        $this->biz = $this->seededTenant();
        $this->canal = Channel::query()->withoutGlobalScopes()->forceCreate([
            'business_id' => $this->biz->id, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Suporte teste',
            'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'channel_health' => 'healthy',
        ]);
        $this->instancia = $this->canal->whatsmeowUserName();
        $this->chat = '5548999990'.random_int(100, 999).'@s.whatsapp.net';
        $this->ultima = Carbon::parse('2026-12-10 10:00:00');
        $this->conversa = (int) DB::table('conversations')->insertGetId([
            'business_id' => $this->biz->id, 'channel_id' => $this->canal->id, 'customer_external_id' => $this->chat,
            'phone_e164' => '+5548999990000', 'contact_name' => 'Cliente Teste', 'status' => 'open', 'unread_count' => 2,
            'last_message_at' => $this->ultima, 'last_message_preview' => 'a mais recente', 'last_message_direction' => 'inbound',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->evento = fn (string $id, Carbon $quando, bool $fromMe = false, string $texto = 'antiga') => [
            'Info' => ['Chat' => $this->chat, 'Sender' => '', 'SenderAlt' => $this->chat, 'IsFromMe' => $fromMe,
                'ID' => $id, 'Timestamp' => $quando->timestamp, 'PushName' => null, 'Type' => 'text'],
            'Message' => ['conversation' => $texto],
        ];
        $this->rodar = fn (array $eventos) => (new PersistWhatsmeowHistorySyncJob(
            (int) $this->biz->id, (int) $this->canal->id, $this->instancia, $eventos,
        ))->handle();
        $this->msgs = fn () => DB::table('messages')->where('business_id', $this->biz->id)
            ->where('conversation_id', $this->conversa)->orderBy('id')->get();
        $this->mock(CentrifugoPublisher::class)->shouldNotReceive('publish');
    });

    it('grava a mensagem antiga com a data original, sem mexer na conversa nem na não-lida', function () {
        $id = 'HS-OLD-'.Str::random(8);
        ($this->rodar)([($this->evento)($id, Carbon::parse('2026-11-05 09:00:00'))]);

        $msg = ($this->msgs)()->firstWhere('provider_message_id', $id);
        expect($msg)->not->toBeNull();
        expect($msg->direction)->toBe('inbound');
        expect(Carbon::parse($msg->created_at)->lt($this->ultima))->toBeTrue();
        expect(json_decode($msg->payload, true)['is_history_sync'] ?? null)->toBeTrue();

        $conv = DB::table('conversations')->find($this->conversa);
        expect((int) $conv->unread_count)->toBe(2);
        expect($conv->last_message_preview)->toBe('a mais recente');
        expect(Carbon::parse($conv->last_message_at)->equalTo($this->ultima))->toBeTrue();
    });

    it('mensagem do histórico mais nova que a última avança a conversa, mas não soma não-lida', function () {
        $id = 'HS-NEW-'.Str::random(8);
        ($this->rodar)([($this->evento)($id, Carbon::parse('2026-12-11 12:00:00'), false, 'a do histórico')]);

        $conv = DB::table('conversations')->find($this->conversa);
        expect($conv->last_message_preview)->toBe('a do histórico');
        expect(Carbon::parse($conv->last_message_at)->gt($this->ultima))->toBeTrue();
        expect((int) $conv->unread_count)->toBe(2);
    });

    it('conversa que só existe no histórico nasce resolvida e sem não-lida', function () {
        $chatNovo = '5548988880'.random_int(100, 999).'@s.whatsapp.net';
        $evento = ($this->evento)('HS-NOVA-'.Str::random(8), Carbon::parse('2026-11-07 15:00:00'));
        $evento['Info']['Chat'] = $evento['Info']['SenderAlt'] = $chatNovo;
        ($this->rodar)([$evento]);

        $conv = DB::table('conversations')->where('business_id', $this->biz->id)
            ->where('channel_id', $this->canal->id)->where('customer_external_id', $chatNovo)->first();
        expect($conv)->not->toBeNull();
        expect((int) $conv->unread_count)->toBe(0);
        expect($conv->status)->toBe('resolved');
    });

    it('no tempo real a conversa nova segue nascendo aberta', function () {
        $chatNovo = '5548977770'.random_int(100, 999).'@s.whatsapp.net';
        $evento = ($this->evento)('LIVE-'.Str::random(8), Carbon::parse('2026-12-10 11:00:00'));
        $evento['Info']['Chat'] = $evento['Info']['SenderAlt'] = $chatNovo;
        $this->mock(CentrifugoPublisher::class)->shouldReceive('publish'); // tempo real publica
        (new \Modules\Whatsapp\Jobs\ProcessIncomingWebhookJob((int) $this->biz->id, 'whatsmeow',
            ['instanceName' => $this->instancia, 'event' => $evento, 'provider' => 'whatsmeow']))->handle();

        $conv = DB::table('conversations')->where('business_id', $this->biz->id)
            ->where('channel_id', $this->canal->id)->where('customer_external_id', $chatNovo)->first();
        expect($conv->status)->toBe('open');
        expect((int) $conv->unread_count)->toBe(1);
    });

    it('conversa que já existe não muda de status com o histórico', function () {
        ($this->rodar)([($this->evento)('HS-ST-'.Str::random(8), Carbon::parse('2026-12-11 12:00:00'))]);

        expect(DB::table('conversations')->find($this->conversa)->status)->toBe('open');
    });

    it('rodar o mesmo lote de novo não duplica (re-pareamento reenvia tudo)', function () {
        $lote = [
            ($this->evento)('HS-DUP-A-'.Str::random(6), Carbon::parse('2026-11-06 08:00:00')),
            ($this->evento)('HS-DUP-B-'.Str::random(6), Carbon::parse('2026-11-06 08:05:00'), true, 'resposta'),
        ];
        ($this->rodar)($lote);
        ($this->rodar)($lote);

        expect(($this->msgs)())->toHaveCount(2);
        expect(($this->msgs)()->pluck('direction')->all())->toBe(['inbound', 'outbound']);
    });

    it('webhook HistorySync enfileira em pedaços de 200 e responde 202', function () {
        Bus::fake([PersistWhatsmeowHistorySyncJob::class]);
        $mensagens = [];
        for ($i = 0; $i < 450; $i++) {
            $mensagens[] = hsWebMsg("HS-BULK-{$i}", 1762000000 + $i, false, ['conversation' => "m{$i}"]);
        }
        $request = Request::create('/api/whatsapp/webhook/whatsmeow/x', 'POST', [
            'instanceName' => $this->instancia,
            'jsonData' => json_encode(hsPayload([['ID' => $this->chat, 'messages' => $mensagens]])),
        ]);
        $request->attributes->set('whatsapp.business_id', (int) $this->biz->id);
        $request->attributes->set('whatsapp.channel', $this->canal);

        $resp = app(WhatsmeowWebhookController::class)->handle($request);

        expect($resp->getStatusCode())->toBe(202);
        Bus::assertDispatchedTimes(PersistWhatsmeowHistorySyncJob::class, 3);
        Bus::assertDispatched(PersistWhatsmeowHistorySyncJob::class,
            fn ($job) => $job->businessId === (int) $this->biz->id && $job->channelId === (int) $this->canal->id && count($job->eventos) === 200);
    });
});

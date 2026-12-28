<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Entities\WhatsappBusinessPhone;
use Modules\Whatsapp\Jobs\ProcessIncomingWebhookJob;
use Modules\Whatsapp\Services\Drivers\WhatsmeowDriver;
use Modules\Whatsapp\Services\Inbox\EnvioDeTextoNoCanal;
use Tests\Support\WithSeededTenant;

/**
 * "Entregue" e "lido" no whatsmeow (auditoria Whatsapp, lote 3 · [W] 2026-12-28).
 *
 *  1. o recibo (`ReadReceipt`) traz `MessageIDs` + `state`, não `Info.ID`;
 *  2. o driver não inventa Id quando a resposta vem sem ele;
 *  3. quando o destino também é canal do sistema, o mesmo Id existe nas duas pontas e as duas gravam.
 *
 * Empresas 98 e 99 (ADR 0358). Daemon falso, nada sai. ⚠️ SKIP em SQLite (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

const ENTLID_DAEMON = 'https://daemon-falso-recibo.test';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer MySQL com o schema real.');
    }
    try {
        $this->biz = $this->seededTenant();
        $this->outra = $this->seededSupportClientTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    config(['whatsapp.whatsmeow.daemon_url' => ENTLID_DAEMON]);

    $this->pedidos = [];
    $this->idDoDaemon = null; // null = o daemon responde sem Id
    Http::fake(function ($request) {
        if (! str_starts_with($request->url(), ENTLID_DAEMON)) {
            return Http::response([]);
        }
        $this->pedidos[] = $request->data();

        return Http::response(['code' => 200, 'success' => true,
            'data' => ['Details' => 'Sent'] + ($this->idDoDaemon ? ['Id' => $this->idDoDaemon] : [])]);
    });

    $canal = fn (int $biz) => Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Canal teste',
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'channel_health' => 'healthy',
        'config_json' => ['whatsmeow_user_token' => 'token-falso'], 'display_identifier' => '+55 48 3333-'.random_int(1000, 9999),
    ]);
    $this->canal98 = $canal($this->biz->id);
    $this->canal99 = $canal($this->outra->id);

    $this->conversa = fn (Channel $c) => (int) DB::table('conversations')->insertGetId([
        'business_id' => $c->business_id, 'channel_id' => $c->id, 'customer_external_id' => '+5548'.random_int(900000000, 999999999),
        'contact_name' => 'Fulano', 'status' => 'open', 'is_blocked' => false, 'last_message_at' => now(),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->mensagem = fn (Channel $c, ?string $id, string $status = 'sent', string $direcao = 'outbound') => Message::query()->withoutGlobalScopes()->create([
        'business_id' => $c->business_id, 'conversation_id' => ($this->conversa)($c), 'direction' => $direcao,
        'provider' => $c->type, 'provider_message_id' => $id, 'type' => 'text', 'status' => $status, 'body' => 'Oi',
    ]);
    $this->status = fn (Message $m) => DB::table('messages')->where('id', $m->id)->value('status');

    $this->webhook = fn (Channel $c, array $payload) => (new ProcessIncomingWebhookJob((int) $c->business_id, 'whatsmeow',
        $payload + ['instanceName' => $c->whatsmeowUserName(), 'provider' => 'whatsmeow']))->handle();
    $this->recibo = fn (Channel $c, array $ids, string $state, bool $meu = false) => ($this->webhook)($c, [
        'type' => 'ReadReceipt', 'state' => $state,
        'event' => ['Chat' => '5548988887777@s.whatsapp.net', 'Sender' => '5548988887777@s.whatsapp.net', 'IsFromMe' => $meu, 'IsGroup' => false,
            'MessageIDs' => $ids, 'Timestamp' => now()->toIso8601String(), 'Type' => $state === 'Read' ? 'read' : ''],
    ]);
    $this->chega = fn (Channel $c, string $id, bool $meu = false) => ($this->webhook)($c, [
        'type' => 'Message',
        'event' => ['Info' => ['ID' => $id, 'Chat' => '5547977776666@s.whatsapp.net', 'Sender' => '5547977776666@s.whatsapp.net', 'IsFromMe' => $meu,
            'PushName' => 'Fulano', 'Timestamp' => now()->toIso8601String(), 'Type' => 'text'], 'Message' => ['conversation' => 'Oi']],
    ]);
    $this->naEmpresa = fn (Channel $c, string $id) => DB::table('messages')->where('business_id', $c->business_id)
        ->where('provider_message_id', 'like', '%'.$id)->get(['direction', 'status', 'provider_message_id']);
    $this->novoId = fn () => 'WM'.Str::upper(Str::random(20));
});

it('recibo marca entregue e depois lida, e entregue atrasado não desfaz lida', function () {
    [$a, $b] = [($this->mensagem)($this->canal98, $ia = ($this->novoId)()), ($this->mensagem)($this->canal98, $ib = ($this->novoId)())];

    ($this->recibo)($this->canal98, [$ia, $ib], 'Delivered');
    expect([($this->status)($a), ($this->status)($b)])->toBe(['delivered', 'delivered']);

    ($this->recibo)($this->canal98, [$ia], 'Read');
    ($this->recibo)($this->canal98, [$ia, $ib], 'Delivered');
    expect([($this->status)($a), ($this->status)($b)])->toBe(['read', 'delivered']);
});

it('recibo também vale para o envio automático', function () {
    $conversa = (int) DB::table('whatsapp_conversations')->insertGetId([
        'business_id' => $this->biz->id, 'customer_phone' => '+5548'.random_int(900000000, 999999999), 'status' => 'open',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $aviso = (int) DB::table('whatsapp_messages')->insertGetId([
        'business_id' => $this->biz->id, 'conversation_id' => $conversa, 'direction' => 'outbound', 'provider' => 'whatsmeow',
        'provider_message_id' => $id = ($this->novoId)(), 'type' => 'text', 'body' => 'Seu pedido está pronto.', 'status' => 'sent',
        'created_at' => now(),
    ]);

    ($this->recibo)($this->canal98, [$id], 'Read');

    expect(DB::table('whatsapp_messages')->where('id', $aviso)->value('status'))->toBe('read');
});

it('recibo de outra empresa, dos aparelhos da própria empresa ou de envio que falhou não muda nada', function () {
    $m = ($this->mensagem)($this->canal98, $id = ($this->novoId)());
    $falhou = ($this->mensagem)($this->canal98, $idFalho = ($this->novoId)(), 'failed');
    $recebida = ($this->mensagem)($this->canal98, $idRecebida = ($this->novoId)(), 'received', 'inbound');

    ($this->recibo)($this->canal99, [$id], 'Read');
    ($this->recibo)($this->canal98, [$id], 'ReadSelf');
    ($this->recibo)($this->canal98, [$id], 'Delivered', meu: true);
    expect(($this->status)($m))->toBe('sent');

    ($this->recibo)($this->canal98, [$id, $idFalho, $idRecebida], 'Read'); // controle: o mesmo recibo, do canal certo, funciona
    expect([($this->status)($m), ($this->status)($falhou), ($this->status)($recebida)])->toBe(['read', 'failed', 'received']);
});

it('o driver devolve o Id enviado quando a resposta vem sem Id', function (string $tipo) {
    $fone = (new WhatsappBusinessPhone)->forceFill(['business_id' => $this->biz->id, 'driver' => 'whatsmeow', 'whatsmeow_user_token' => 'token-falso']);
    $driver = app(WhatsmeowDriver::class);

    $r = $tipo === 'texto' ? $driver->sendFreeform($fone, '48988887777', 'Oi')
        : $driver->sendMedia($fone, '48988887777', 'https://exemplo.test/a.pdf', 'document');

    expect($r->success)->toBeTrue()
        ->and($this->pedidos)->toHaveCount(1)
        ->and($r->providerMessageId)->toBe($this->pedidos[0]['Id'])->not->toBeEmpty();
})->with(['texto', 'mídia']);

it('destino que também é canal do sistema recebe a mensagem, uma vez só', function () {
    $enviada = ($this->mensagem)($this->canal98, $id = ($this->novoId)());

    ($this->chega)($this->canal99, $id);
    ($this->chega)($this->canal99, $id); // reentrega do webhook

    $recebidas = ($this->naEmpresa)($this->canal99, $id);
    expect($recebidas)->toHaveCount(1)
        ->and($recebidas[0]->direction)->toBe('inbound')
        ->and($recebidas[0]->status)->toBe('received');

    ($this->recibo)($this->canal98, [$id], 'Read');
    expect(($this->status)($enviada))->toBe('read')
        ->and(($this->naEmpresa)($this->canal99, $id)[0]->status)->toBe('received');
});

it('se o destino grava primeiro, quem enviou guarda o Id do mesmo jeito e recebe o lido', function () {
    $this->idDoDaemon = ($this->novoId)();
    ($this->chega)($this->canal99, $this->idDoDaemon);
    $m = ($this->mensagem)($this->canal98, null, 'queued');

    app(EnvioDeTextoNoCanal::class)->despachar($m, $m->conversation()->withoutGlobalScopes()->firstOrFail(), $this->canal98, 'Oi');
    ($this->chega)($this->canal98, $this->idDoDaemon, meu: true); // eco do próprio envio
    ($this->recibo)($this->canal98, [$this->idDoDaemon], 'Read');

    $doRemetente = ($this->naEmpresa)($this->canal98, $this->idDoDaemon);
    expect($doRemetente)->toHaveCount(1)
        ->and($doRemetente[0]->status)->toBe('read')
        ->and(($this->naEmpresa)($this->canal99, $this->idDoDaemon))->toHaveCount(1);
});

it('eco do próprio envio continua sem duplicar', function () {
    ($this->mensagem)($this->canal98, $id = ($this->novoId)());

    ($this->chega)($this->canal98, $id, meu: true);

    expect(($this->naEmpresa)($this->canal98, $id))->toHaveCount(1);
});

it('ao marcar como lida, o WhatsApp recebe o Id original, sem o prefixo do canal', function () {
    $ok = app(WhatsmeowDriver::class)->markRead($this->canal99, '5547977776666@s.whatsapp.net',
        ["whatsapp_whatsmeow:{$this->canal99->id}:WMABC", 'WMDEF']);

    expect($ok)->toBeTrue()->and($this->pedidos[0]['Id'])->toBe(['WMABC', 'WMDEF']);
});

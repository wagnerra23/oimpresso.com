<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Jobs\SendMediaJob;
use Modules\Whatsapp\Services\Inbox\EnvioDeTextoNoCanal;
use Tests\Support\WithSeededTenant;

/**
 * O Id que o WuzAPI devolve no envio fica gravado na mensagem (auditoria Whatsapp, lote 3).
 *
 * Formato conferido em asternic/wuzapi: `Respond()` em handlers.go sempre envelopa em
 * {code, data: {Details, Id, Timestamp}, success}, com `data` minúsculo. API.md mostra o mesmo.
 *
 * Tenant 98 (ADR 0358). Daemon falso. ⚠️ SKIP em SQLite (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

const RESPENV_DAEMON = 'https://daemon-falso-resposta.test';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Requer MySQL com o schema real.');
    }
    try {
        $this->biz = $this->seededTenant();
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    config(['whatsapp.whatsmeow.daemon_url' => RESPENV_DAEMON]);

    $this->canal = Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $this->biz->id, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Canal teste',
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'channel_health' => 'healthy',
        'config_json' => ['whatsmeow_user_token' => 'token-falso'], 'display_identifier' => '+55 48 3333-'.random_int(1000, 9999),
    ]);
    $this->conversa = (int) DB::table('conversations')->insertGetId([
        'business_id' => $this->biz->id, 'channel_id' => $this->canal->id, 'customer_external_id' => '+5548988887777',
        'contact_name' => 'Fulano', 'status' => 'open', 'is_blocked' => false, 'last_message_at' => now(),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    // Responde com o que $this->dados montar a partir do Id recebido; guarda os Ids recebidos.
    $this->ids = [];
    $this->dados = fn (string $id) => ['Details' => 'Sent', 'Id' => $id, 'Timestamp' => 1650469748];
    Http::fake(function ($request) {
        if (! str_starts_with($request->url(), RESPENV_DAEMON)) {
            return Http::response([]);
        }
        $this->ids[] = $id = (string) $request->data()['Id'];

        return Http::response(['code' => 200, 'data' => ($this->dados)($id), 'success' => true]);
    });

    $this->enviar = function (string $tipo): object {
        $midia = $tipo === 'mídia';
        $m = Message::query()->withoutGlobalScopes()->create([
            'business_id' => $this->biz->id, 'conversation_id' => $this->conversa, 'direction' => 'outbound',
            'provider' => $this->canal->type, 'type' => $midia ? 'image' : 'text', 'status' => 'queued', 'body' => 'Oi',
            'media_url' => $midia ? 'whatsapp/teste/a.jpg' : null, 'media_mime' => $midia ? 'image/jpeg' : null,
        ]);
        if ($midia) {
            (new SendMediaJob($this->biz->id, (int) $m->id))->handle();
        } else {
            $conversa = $m->conversation()->withoutGlobalScopes()->firstOrFail();
            app(EnvioDeTextoNoCanal::class)->despachar($m, $conversa, $this->canal, 'Oi');
        }

        return DB::table('messages')->where('id', $m->id)->first();
    };
});

it('grava o Id que veio no envelope do WuzAPI', function (string $tipo) {
    $this->dados = fn () => ['Details' => 'Sent', 'Id' => $this->doDaemon = 'DAEMON'.Str::upper(Str::random(20))];

    $m = ($this->enviar)($tipo);

    expect($this->ids)->toHaveCount(1)
        ->and($m->provider_message_id)->toBe($this->doDaemon)
        ->and($m->status)->toBe('sent');
})->with(['texto', 'mídia']);

it('sem Id na resposta, grava o Id que foi enviado', function (string $tipo) {
    $this->dados = fn () => ['Details' => 'Sent'];

    $m = ($this->enviar)($tipo);

    expect($m->provider_message_id)->toBe($this->ids[0])->not->toBeEmpty()
        ->and($m->status)->toBe('sent');
})->with(['texto', 'mídia']);

it('Id já gravado em outra mensagem não derruba nem repete um envio que saiu', function (string $tipo) {
    $repetido = 'DAEMON'.Str::upper(Str::random(20));
    DB::table('messages')->insert([
        'business_id' => $this->biz->id, 'conversation_id' => $this->conversa, 'direction' => 'outbound',
        'provider' => $this->canal->type, 'provider_message_id' => $repetido, 'type' => 'text', 'body' => 'eco',
        'status' => 'sent', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->dados = fn () => ['Details' => 'Sent', 'Id' => $repetido];

    $m = ($this->enviar)($tipo); // exceção aqui faria a fila mandar a mídia de novo

    expect($m->status)->toBe('sent')
        ->and($m->failed_reason)->toBeNull()
        ->and($m->provider_message_id)->toBe("whatsapp_whatsmeow:{$this->canal->id}:{$repetido}")
        ->and($this->ids)->toHaveCount(1);
})->with(['texto', 'mídia']);

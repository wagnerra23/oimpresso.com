<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\Message;
use Modules\Whatsapp\Entities\WhatsappBusinessPhone;
use Modules\Whatsapp\Jobs\SendMediaJob;
use Modules\Whatsapp\Jobs\SendWhatsappMessageJob;
use Modules\Whatsapp\Services\Drivers\WhatsmeowDriver;
use Tests\Support\WithSeededTenant;

/**
 * Id estável por mensagem no envio pelo whatsmeow (auditoria Whatsapp, lote 3, item 3).
 *
 * Se o daemon envia e a resposta se perde (timeout), a fila tenta de novo. Com um Id novo por
 * tentativa o WhatsApp trata como outra mensagem e o cliente recebe duas vezes.
 *
 * O job passa por serialize/unserialize entre as tentativas, como na fila `database`.
 * Tenant 98 (ADR 0358). Daemon falso. ⚠️ SKIP em SQLite (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

const IDEST_DAEMON = 'https://daemon-falso-id.test';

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
    config(['whatsapp.whatsmeow.daemon_url' => IDEST_DAEMON]);

    // 1ª chamada ao daemon: a resposta se perde. Daí em diante responde com o Id recebido.
    $this->ids = [];
    Http::fake(function ($request) {
        if (! str_starts_with($request->url(), IDEST_DAEMON)) {
            return Http::response([]);
        }
        $this->ids[] = $request->data()['Id'] ?? null;
        if (count($this->ids) === 1) {
            throw new \Illuminate\Http\Client\ConnectionException('cURL error 28: Operation timed out');
        }

        return Http::response(['data' => ['Details' => 'Sent', 'Id' => $request->data()['Id'] ?? 'SEM-ID']]);
    });

    // O número já carrega o token, como o config hidratado pelo chamador (fora do escopo deste teste).
    $this->fone = WhatsappBusinessPhone::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $this->biz->id, 'phone_uuid' => (string) Str::uuid(), 'label' => 'Comercial',
        'driver' => 'whatsmeow', 'fallback_driver' => 'meta_cloud', 'driver_health' => 'healthy',
    ]);
    WhatsappBusinessPhone::retrieved(fn ($m) => $m->setAttribute('whatsmeow_user_token', 'token-falso'));

    $this->tentar = function (string $payload): bool {
        try {
            unserialize($payload)->handle();

            return true;
        } catch (\Throwable) {
            return false;
        }
    };
});

afterEach(fn () => WhatsappBusinessPhone::flushEventListeners());

it('a segunda tentativa do mesmo envio leva o mesmo Id', function (string $kind, array $payload) {
    $job = serialize(new SendWhatsappMessageJob($this->biz->id, (int) $this->fone->id, '48988887777', $kind, $payload));

    expect(($this->tentar)($job))->toBeFalse()
        ->and(($this->tentar)($job))->toBeTrue();
    expect($this->ids)->toHaveCount(2)
        ->and($this->ids[0])->toBeString()->not->toBeEmpty()
        ->and($this->ids[1])->toBe($this->ids[0]);
})->with([
    'texto' => ['freeform', ['body' => 'Seu pedido está pronto.']],
    'mídia' => ['media', ['url' => 'https://exemplo.test/a.pdf', 'type' => 'document']],
]);

it('reexecutar um envio que já saiu não manda de novo', function () {
    $job = serialize(new SendWhatsappMessageJob($this->biz->id, (int) $this->fone->id, '48988887777', 'freeform', ['body' => 'Oi']));
    ($this->tentar)($job);

    expect(($this->tentar)($job))->toBeTrue()
        ->and(($this->tentar)($job))->toBeTrue()
        ->and($this->ids)->toHaveCount(2);
});

it('dois envios diferentes levam Ids diferentes', function () {
    foreach (['Primeira', 'Segunda'] as $texto) {
        ($this->tentar)(serialize(new SendWhatsappMessageJob($this->biz->id, (int) $this->fone->id, '48988887777', 'freeform', ['body' => $texto])));
    }

    expect($this->ids)->toHaveCount(2)
        ->and($this->ids[1])->not->toBe($this->ids[0]);
});

it('mídia da Caixa Unificada: o retry leva o mesmo Id e outra mensagem leva outro', function () {
    $canal = Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $this->biz->id, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Canal teste',
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => 'active', 'channel_health' => 'healthy',
        'config_json' => ['whatsmeow_user_token' => 'token-falso'], 'display_identifier' => '+55 48 3333-'.random_int(1000, 9999),
    ]);
    $conversa = (int) DB::table('conversations')->insertGetId([
        'business_id' => $this->biz->id, 'channel_id' => $canal->id, 'customer_external_id' => '+5548988887777',
        'contact_name' => 'Fulano', 'status' => 'open', 'is_blocked' => false, 'last_message_at' => now(),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $nova = fn () => (int) Message::query()->withoutGlobalScopes()->create([
        'business_id' => $this->biz->id, 'conversation_id' => $conversa, 'direction' => 'outbound', 'provider' => $canal->type,
        'type' => 'image', 'status' => 'queued', 'media_url' => 'whatsapp/teste/a.jpg', 'media_mime' => 'image/jpeg',
    ])->id;

    $job = serialize(new SendMediaJob($this->biz->id, $nova()));
    expect(($this->tentar)($job))->toBeFalse()
        ->and(($this->tentar)($job))->toBeTrue();
    ($this->tentar)(serialize(new SendMediaJob($this->biz->id, $nova())));

    expect($this->ids)->toHaveCount(3)
        ->and($this->ids[0])->toBeString()->not->toBeEmpty()
        ->and($this->ids[1])->toBe($this->ids[0])
        ->and($this->ids[2])->not->toBe($this->ids[0]);
});

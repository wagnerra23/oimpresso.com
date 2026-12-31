<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Modules\Whatsapp\Entities\Channel;
use Modules\Whatsapp\Entities\WhatsappBusinessPhone;
use Modules\Whatsapp\Jobs\SendWhatsappMessageJob;
use Tests\Support\WithSeededTenant;

/**
 * SendWhatsappMessageJob por um número whatsmeow (auditoria Whatsapp, lote 3, item 1).
 *
 * O job entrega um WhatsappBusinessPhone ao driver, e o token do daemon mora em
 * `channels.config_json`. O driver precisa achar o canal DA MESMA EMPRESA com o MESMO número,
 * e recusar o envio quando houver dúvida: sair pelo número errado é pior que falhar.
 *
 * Tenant 98 contra 99 (ADR 0358). Daemon falso. ⚠️ SKIP em SQLite (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

const TOKEN_DAEMON = 'https://daemon-falso-token.test';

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
    config(['whatsapp.whatsmeow.daemon_url' => TOKEN_DAEMON]);
    Http::fake([
        TOKEN_DAEMON.'/*' => fn () => Http::response(['data' => ['Details' => 'Sent', 'Id' => 'WAM'.Str::upper(Str::random(12))]]),
        '*' => Http::response([]),
    ]);

    $this->canal = fn (int $biz, string $numero, string $token, string $status = 'active') => Channel::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $biz, 'channel_uuid' => (string) Str::uuid(), 'label' => 'Canal teste',
        'type' => Channel::TYPE_WHATSAPP_WHATSMEOW, 'status' => $status, 'channel_health' => 'healthy',
        'config_json' => ['whatsmeow_user_token' => $token], 'display_identifier' => $numero,
    ]);
    $this->telefone = fn (?string $numero) => WhatsappBusinessPhone::query()->withoutGlobalScopes()->forceCreate([
        'business_id' => $this->biz->id, 'phone_uuid' => (string) Str::uuid(), 'label' => 'Comercial',
        'driver' => 'whatsmeow', 'fallback_driver' => 'meta_cloud', 'driver_health' => 'healthy', 'display_phone' => $numero,
    ]);
    $this->enviar = fn (WhatsappBusinessPhone $fone) => (new SendWhatsappMessageJob(
        $this->biz->id, (int) $fone->id, '48988887777', 'freeform', ['body' => 'Seu pedido está pronto.'],
    ))->handle();
    $this->tokensUsados = fn () => Http::recorded()
        ->filter(fn ($par) => str_starts_with($par[0]->url(), TOKEN_DAEMON))
        ->map(fn ($par) => $par[0]->header('Token')[0] ?? null)->values()->all();
});

it('envia com o token do canal de mesmo número, mesmo com o nono dígito e a pontuação diferentes', function () {
    ($this->canal)($this->biz->id, '+55 47 3333-1111', 'token-outro-numero');
    ($this->canal)($this->biz->id, '554899990000', 'token-certo');

    ($this->enviar)(($this->telefone)('+55 (48) 99999-0000'));

    expect(($this->tokensUsados)())->toBe(['token-certo']);
    expect(DB::table('whatsapp_messages')->where('business_id', $this->biz->id)->orderByDesc('id')->value('status'))->toBe('sent');
});

it('número ainda sem display_phone usa o único canal da empresa', function () {
    ($this->canal)($this->biz->id, '+55 48 99999-0000', 'token-unico');

    ($this->enviar)(($this->telefone)(null));

    expect(($this->tokensUsados)())->toBe(['token-unico']);
});

it('Tier 0 · nunca usa o canal de outra empresa, nem com o mesmo número', function () {
    ($this->canal)($this->outra->id, '+55 48 99999-0000', 'token-da-outra-empresa');

    expect(fn () => ($this->enviar)(($this->telefone)('+55 48 99999-0000')))
        ->toThrow(RuntimeException::class, 'whatsmeow_no_user_token');
    expect(($this->tokensUsados)())->toBe([]);
});

it('na dúvida não envia: dois canais sem número no telefone, número que não bate ou canal inativo', function () {
    ($this->canal)($this->biz->id, '+55 48 99999-0000', 'token-a');
    ($this->canal)($this->biz->id, '+55 47 3333-1111', 'token-b');
    ($this->canal)($this->biz->id, '+55 41 98888-2222', 'token-inativo', 'inactive');

    foreach ([null, '+55 11 97777-6666', '+55 41 98888-2222'] as $numero) {
        expect(fn () => ($this->enviar)(($this->telefone)($numero)))
            ->toThrow(RuntimeException::class, 'whatsmeow_no_user_token');
    }
    expect(($this->tokensUsados)())->toBe([]);
});

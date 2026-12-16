<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateway\Jobs\ConferirCobrancaDoAvisoJob;
use Modules\PaymentGateway\Models\GatewayWebhookEvent;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Tests\Support\WithSeededTenant;

/**
 * Aviso do C6 (Bolepix v2) — sem assinatura, tratado só como gatilho.
 *
 * A doc oficial (webhook-api v1.0.12) diz que o aviso não traz assinatura, cabeçalho de
 * autenticação nem segredo. Aqui: o client_id do aviso escolhe a credencial, o token da URL
 * (gerado pelo `paymentgateway:c6:register-webhook`) confere a origem, e o aviso de pago só
 * manda o sistema perguntar ao banco — o valor nunca vem do corpo do aviso.
 *
 * Tenant 98 (ADR 0358); adversário 99. Nunca biz=4, nunca biz=1.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('gateway_webhook_events')) {
        $this->markTestSkipped('Schema MySQL ausente — roda na lane do PaymentGateway.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->outra = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }

    $this->cred = fn (int $biz, string $ambiente, array $config) => PaymentGatewayCredential::withoutGlobalScopes()->create([
        'business_id' => $biz, 'gateway_key' => 'c6', 'ambiente' => $ambiente, 'ativo' => true,
        'nome_display' => "C6 {$ambiente}", 'config_json' => $config,
    ]);

    $this->avisar = fn (int $biz, array $payload, string $query = '') => $this->call(
        method: 'POST',
        uri: "/paymentgateway/webhooks/c6/{$biz}" . $query,
        server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
        content: json_encode($payload, JSON_THROW_ON_ERROR),
    );

    $this->pago = fn (string $clientId, string $ref = 'REFC6TESTE0000000000000001') => [
        'external_id' => '01KP9CS9RW5EDMMG30ZVE7AASC',
        'date_time'   => '2027-01-12T13:00:00Z',
        'status'      => 'PAID',
        'client_id'   => $clientId,
        'service'     => 'BANK_SLIP_PIX',
        'information' => json_encode(['id' => '01KP9CS9RW5EDMMG30ZVE7AASC', 'external_reference_id' => $ref, 'amount' => 999999.99]),
    ];
});

it('aviso de pago com client_id e token certos é guardado e manda conferir no banco', function () {
    Queue::fake();
    $cred = ($this->cred)($this->biz, 'sandbox', ['client_id' => 'cid-98', 'webhook_token' => 'tok-98']);
    $cob = DB::table('cobrancas')->insertGetId([
        'business_id' => $this->biz, 'payment_gateway_credential_id' => $cred->id, 'gateway_external_id' => 'REFC6TESTE0000000000000001', 'tipo' => 'boleto',
        'status' => 'emitida', 'valor_centavos' => 20000, 'vencimento' => '2027-01-10', 'payer_name' => 'Pagador C6',
        'origem_type' => 'avulsa', 'idempotency_key' => 'c6-aviso-' . uniqid('', true),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    ($this->avisar)($this->biz, ($this->pago)('cid-98'), '?token=tok-98')->assertOk()->assertJson(['ok' => true]);

    $ev = GatewayWebhookEvent::withoutGlobalScopes()->where('business_id', $this->biz)->where('gateway_key', 'c6')->sole();
    expect($ev->cobranca_id)->toBe($cob)
        ->and($ev->evento)->toBe('PAID')
        ->and($ev->gateway_event_id)->toBe('01KP9CS9RW5EDMMG30ZVE7AASC|paid');
    // O valor do aviso (999999.99) não é lido: a baixa espera a consulta ao banco.
    expect(DB::table('cobrancas')->where('id', $cob)->value('status'))->toBe('emitida');
    Queue::assertPushed(ConferirCobrancaDoAvisoJob::class, 1);
});

it('client_id que não é o da credencial é recusado e nada é gravado', function () {
    ($this->cred)($this->biz, 'sandbox', ['client_id' => 'cid-98']);

    ($this->avisar)($this->biz, ($this->pago)('cid-de-outro'))->assertStatus(401);

    expect(GatewayWebhookEvent::withoutGlobalScopes()->where('business_id', $this->biz)->count())->toBe(0);
});

it('credencial com token exige o token da URL', function () {
    ($this->cred)($this->biz, 'sandbox', ['client_id' => 'cid-98', 'webhook_token' => 'tok-98']);

    ($this->avisar)($this->biz, ($this->pago)('cid-98'))->assertStatus(401);
    ($this->avisar)($this->biz, ($this->pago)('cid-98'), '?token=errado')->assertStatus(401);

    expect(GatewayWebhookEvent::withoutGlobalScopes()->where('business_id', $this->biz)->count())->toBe(0);
});

it('com sandbox e produção ativos, vale a credencial do client_id do aviso', function () {
    $sandbox = ($this->cred)($this->biz, 'sandbox', ['client_id' => 'cid-sandbox']);
    ($this->cred)($this->biz, 'production', ['client_id' => 'cid-producao']);

    ($this->avisar)($this->biz, ($this->pago)('cid-sandbox'))->assertOk();

    expect(GatewayWebhookEvent::withoutGlobalScopes()->where('business_id', $this->biz)->sole()->payment_gateway_credential_id)
        ->toBe($sandbox->id);
});

it('[T0] o client_id da empresa 99 não abre a URL da empresa 98', function () {
    ($this->cred)($this->biz, 'sandbox', ['client_id' => 'cid-98']);
    ($this->cred)($this->outra, 'sandbox', ['client_id' => 'cid-99']);

    ($this->avisar)($this->biz, ($this->pago)('cid-99'))->assertStatus(401);

    expect(GatewayWebhookEvent::withoutGlobalScopes()->whereIn('business_id', [$this->biz, $this->outra])->count())->toBe(0);
});

it('o comando cadastra a URL com token no C6 e só grava o token se o C6 aceitar', function () {
    config(['app.url' => 'https://oimpresso.test']);
    $cred = ($this->cred)($this->biz, 'sandbox', ['client_id' => 'cid-98', 'client_secret' => 's']);
    Http::fake([
        '*/v1/auth/'     => Http::response(['access_token' => 'tk', 'expires_in' => 600], 200),
        '*/v1/webhooks/' => Http::sequence()->push(['error' => 'x'], 400)->push(['service' => 'BANK_SLIP_PIX'], 200),
    ]);

    $this->artisan('paymentgateway:c6:register-webhook', ['--credential' => $cred->id])->assertFailed();
    expect($cred->fresh()->config_json)->not->toHaveKey('webhook_token');

    $this->artisan('paymentgateway:c6:register-webhook', ['--credential' => $cred->id])->assertSuccessful();
    $token = (string) ($cred->fresh()->config_json['webhook_token'] ?? '');
    expect(strlen($token))->toBe(48);

    Http::assertSent(fn (HttpRequest $r) => $r->method() === 'POST'
        && str_ends_with($r->url(), '/v1/webhooks/')
        && $r['service'] === 'BANK_SLIP_PIX'
        && $r['url'] === "https://oimpresso.test/paymentgateway/webhooks/c6/{$this->biz}?token={$token}");
});

it('o comando recusa endereço sem https e não chama o C6', function () {
    config(['app.url' => 'http://localhost']);
    $cred = ($this->cred)($this->biz, 'sandbox', ['client_id' => 'cid-98']);
    Http::fake();

    $this->artisan('paymentgateway:c6:register-webhook', ['--credential' => $cred->id])->assertFailed();

    Http::assertNothingSent();
    expect($cred->fresh()->config_json)->not->toHaveKey('webhook_token');
});

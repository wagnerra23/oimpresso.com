<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Exceptions\DriverNotSupportedException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\InvalidPayerException;
use Modules\PaymentGateway\Jobs\ConferirCobrancaDoAvisoJob;
use Modules\PaymentGateway\Models\GatewayWebhookEvent;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\CoraDriver;
use Modules\PaymentGateway\Services\PaymentGatewayService;
use Tests\Support\WithSeededTenant;

/**
 * CoraDriver contra a documentação oficial da Integração Direta (developers.cora.com.br, lida em
 * 2026-12-15): token em /token só com client_id + mTLS, boleto em /v2/invoices, aviso sem corpo.
 *
 * Valor (regra mestre — dupla prova): a Cora trabalha em CENTAVOS inteiros. (a) Emissão de 20000
 * centavos sai como `services[0].amount: 20000` no corpo enviado — nenhuma conversão para reais.
 * (b) A consulta de um boleto pago lê `total_paid: 20350` (com multa e juros) como 20350 centavos,
 * não o valor original.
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

    $this->credCora = fn (int $biz, string $ambiente = 'sandbox', array $config = ['client_id' => 'int-cora-98']) => PaymentGatewayCredential::withoutGlobalScopes()->create([
        'business_id' => $biz, 'gateway_key' => 'cora', 'ambiente' => $ambiente, 'ativo' => true,
        'nome_display' => "Cora {$ambiente}", 'config_json' => $config,
    ]);
    $this->cred = ($this->credCora)($this->biz);

    $this->auth = ['*/token' => Http::response(['access_token' => 'cora-jwt', 'expires_in' => 86400, 'token_type' => 'Bearer'], 200)];

    $this->avisar = fn (int $biz, string $query, string $tipo = 'invoice.PAID', string $inv = 'inv_teste98') => $this->call(
        method: 'POST',
        uri: "/paymentgateway/webhooks/cora/{$biz}" . $query,
        server: [
            'HTTP_USER_AGENT'          => 'Cora-Webhook',
            'HTTP_WEBHOOK_EVENT_ID'    => 'evt_' . uniqid(),
            'HTTP_WEBHOOK_EVENT_TYPE'  => $tipo,
            'HTTP_WEBHOOK_RESOURCE_ID' => $inv,
        ],
    );
});

function coraInput(array $extra = []): EmitirCobrancaInput
{
    return new EmitirCobrancaInput(...array_merge([
        'businessId'     => 98,
        'contactId'      => 300,
        'valorCentavos'  => 20000,
        'vencimento'     => new DateTimeImmutable('2027-01-10'),
        'descricao'      => 'Mensalidade Cora',
        'idempotencyKey' => 'sale:cora-001',
        'multa'          => ['percentual' => 2],
        'juros'          => ['percentual' => 1],
        'meta'           => ['payer_cpf_cnpj' => '529.982.247-25', 'payer_name' => 'Maria Teste', 'payer_email' => 'maria@exemplo.test'],
    ], $extra));
}

it('o serviço resolve a chave cora para o CoraDriver', function () {
    expect(app(PaymentGatewayService::class)->driverForKey('cora'))->toBeInstanceOf(CoraDriver::class);
});

it('emitirBoleto: token só com client_id, valor em centavos inteiros e Idempotency-Key estável', function () {
    Http::fake($this->auth + [
        '*/v2/invoices' => Http::response([
            'id' => 'inv_abc123', 'status' => 'OPEN', 'total_amount' => 20000,
            'payment_options' => ['bank_slip' => [
                'barcode' => '40391000000000200000000000000000000000000000', 'digitable' => '40390000000000000000000000000000000000000000000',
                'our_number' => '32158370012584580', 'url' => 'https://exemplo.test/boleto.pdf',
            ]],
            'pix' => ['emv' => '00020101021226830014br.gov.bcb.pix'],
        ], 200),
    ]);

    $r = (new CoraDriver())->emitirBoleto(coraInput(), $this->cred);

    expect($r->gatewayExternalId)->toBe('inv_abc123')
        ->and($r->linhaDigitavel)->toStartWith('4039')
        ->and($r->codigoBarras)->toHaveLength(44)
        ->and($r->pixEmv)->toStartWith('000201')
        ->and($r->nossoNumero)->toBe('32158370012584580');

    Http::assertSent(fn (Request $req) => str_ends_with($req->url(), '/token')
        && str_starts_with($req->url(), 'https://matls-clients.api.stage.cora.com.br')
        && $req['grant_type'] === 'client_credentials' && $req['client_id'] === 'int-cora-98'
        && ! isset($req['client_secret']));

    Http::assertSent(function (Request $req) {
        if (! str_ends_with($req->url(), '/v2/invoices')) {
            return false;
        }
        $body = $req->data();

        // Caminho (a) da dupla prova: 20000 centavos saem como 20000, inteiro.
        return $body['services'][0]['amount'] === 20000
            && $body['customer']['document'] === ['identity' => '52998224725', 'type' => 'CPF']
            && $body['payment_terms'] === ['due_date' => '2027-01-10', 'fine' => ['rate' => 2.0], 'interest' => ['rate' => 1.0]]
            && $body['payment_forms'] === ['BANK_SLIP', 'PIX']
            && $req->header('Idempotency-Key')[0] === CoraDriver::idempotencyKey('sale:cora-001')
            && $req->header('Authorization')[0] === 'Bearer cora-jwt';
    });
    expect(CoraDriver::idempotencyKey('sale:cora-001'))
        ->toMatch('/^[0-9a-f]{8}-[0-9a-f]{4}-5[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/')
        ->not->toBe(CoraDriver::idempotencyKey('sale:cora-002'));
});

it('produção usa o host de produção da Integração Direta', function () {
    $prod = ($this->credCora)($this->biz, 'production');
    Http::fake($this->auth + ['*/v2/invoices/*' => Http::response(['id' => 'inv_x', 'status' => 'OPEN'], 200)]);

    (new CoraDriver())->consultar((object) ['gateway_external_id' => 'inv_x'], $prod);

    Http::assertSent(fn (Request $req) => $req->url() === 'https://matls-clients.api.cora.com.br/v2/invoices/inv_x');
});

it('boleto abaixo de R$ 5,00 e desconto de pontualidade são recusados antes de chamar a Cora', function () {
    Http::fake($this->auth);

    expect(fn () => (new CoraDriver())->emitirBoleto(coraInput(['valorCentavos' => 499]), $this->cred))
        ->toThrow(InvalidPayerException::class);
    expect(fn () => (new CoraDriver())->emitirBoleto(coraInput(['desconto' => ['valor_centavos' => 1000]]), $this->cred))
        ->toThrow(DriverNotSupportedException::class);

    Http::assertNotSent(fn (Request $req) => str_contains($req->url(), '/v2/invoices'));
});

it('consultar PAID lê o total pago em centavos, a data e a forma do pagamento', function () {
    Http::fake($this->auth + ['*/v2/invoices/inv_pago' => Http::response([
        'id' => 'inv_pago', 'status' => 'PAID', 'total_amount' => 20000, 'total_paid' => 20350,
        'occurrence_date' => '2027-01-12',
        'payments' => [['status' => 'SUCCESS', 'method' => 'PIX', 'total_paid' => 20350, 'finalized_at' => '2027-01-12T13:33:02Z']],
    ], 200)]);

    $s = (new CoraDriver())->consultar((object) ['gateway_external_id' => 'inv_pago'], $this->cred);

    // Caminho (b) da dupla prova: o pago (com multa/juros) é o que conta, não os 20000 originais.
    expect($s->status)->toBe('paga')
        ->and($s->valorPagoCentavos)->toBe(20350)
        ->and($s->pagaEm?->format('Y-m-d'))->toBe('2027-01-12')
        ->and($s->formaPagamento)->toBe('pix');
});

it('consultar: OPEN, LATE e IN_PAYMENT seguem em aberto; CANCELLED vira cancelada', function (string $cora, string $nosso) {
    Http::fake($this->auth + ['*/v2/invoices/*' => Http::response(['id' => 'inv_s', 'status' => $cora], 200)]);

    expect((new CoraDriver())->consultar((object) ['gateway_external_id' => 'inv_s'], $this->cred)->status)->toBe($nosso);
})->with([['OPEN', 'emitida'], ['LATE', 'emitida'], ['IN_PAYMENT', 'emitida'], ['CANCELLED', 'cancelada'], ['DRAFT', 'pending']]);

it('cancelar faz DELETE e traduz o PAY-0005 de boleto pago', function () {
    Http::fake($this->auth + [
        '*/v2/invoices/inv_ok'   => Http::response(null, 204),
        '*/v2/invoices/inv_pago' => Http::response(['code' => 'PAY-0005', 'message' => "The payment can't be cancelled"], 422),
    ]);

    (new CoraDriver())->cancelar((object) ['gateway_external_id' => 'inv_ok'], $this->cred, 'teste');
    Http::assertSent(fn (Request $req) => $req->method() === 'DELETE' && str_ends_with($req->url(), '/v2/invoices/inv_ok'));

    expect(fn () => (new CoraDriver())->cancelar((object) ['gateway_external_id' => 'inv_pago'], $this->cred, 'teste'))
        ->toThrow(GatewayUnavailableException::class, 'não cancela boleto pago');
});

it('credencial de outro gateway ou sem client_id é recusada', function () {
    $semId = ($this->credCora)($this->biz, 'sandbox', ['outro' => 'x']);

    expect(fn () => (new CoraDriver())->consultar((object) ['gateway_external_id' => 'inv_x'], $semId))
        ->toThrow(CredentialMisconfiguredException::class, 'client_id');
});

it('aviso de pago com o token certo é guardado e manda conferir no banco, sem ler valor do aviso', function () {
    Queue::fake();
    $cred = ($this->credCora)($this->biz, 'sandbox', ['client_id' => 'int-cora-98', 'webhook_token' => 'tok-98']);
    $cob = DB::table('cobrancas')->insertGetId([
        'business_id' => $this->biz, 'payment_gateway_credential_id' => $cred->id, 'gateway_external_id' => 'inv_teste98', 'tipo' => 'boleto',
        'status' => 'emitida', 'valor_centavos' => 20000, 'vencimento' => '2027-01-10', 'payer_name' => 'Pagador Cora',
        'origem_type' => 'avulsa', 'idempotency_key' => 'cora-aviso-' . uniqid('', true),
        'created_at' => now(), 'updated_at' => now(),
    ]);

    ($this->avisar)($this->biz, '?token=tok-98')->assertOk();

    $ev = GatewayWebhookEvent::withoutGlobalScopes()->where('business_id', $this->biz)->where('gateway_key', 'cora')->sole();
    expect($ev->cobranca_id)->toBe($cob)
        ->and($ev->evento)->toBe('invoice.PAID')
        ->and($ev->gateway_event_id)->toStartWith('evt_')
        // O token é segredo da credencial: não fica no payload gravado.
        ->and(json_encode($ev->payload))->not->toContain('tok-98');
    expect(DB::table('cobrancas')->where('id', $cob)->value('status'))->toBe('emitida');
    Queue::assertPushed(ConferirCobrancaDoAvisoJob::class, 1);
});

it('aviso sem token, com token errado ou com credencial sem token cadastrado é recusado', function () {
    ($this->credCora)($this->biz, 'sandbox', ['client_id' => 'int-cora-98', 'webhook_token' => 'tok-98']);

    ($this->avisar)($this->biz, '')->assertStatus(401);
    ($this->avisar)($this->biz, '?token=errado')->assertStatus(401);

    // A credencial do beforeEach não tem webhook_token: sozinha, não aceita aviso nenhum.
    DB::table('payment_gateway_credentials')->where('business_id', $this->biz)->where('gateway_key', 'cora')
        ->where('id', '!=', $this->cred->id)->update(['ativo' => false]);
    ($this->avisar)($this->biz, '?token=')->assertStatus(401);

    expect(GatewayWebhookEvent::withoutGlobalScopes()->where('business_id', $this->biz)->count())->toBe(0);
});

it('[T0] o token da empresa 99 não abre a URL da empresa 98', function () {
    ($this->credCora)($this->outra, 'sandbox', ['client_id' => 'int-cora-99', 'webhook_token' => 'tok-99']);
    ($this->credCora)($this->biz, 'sandbox', ['client_id' => 'int-cora-98', 'webhook_token' => 'tok-98']);

    ($this->avisar)($this->biz, '?token=tok-99')->assertStatus(401);

    expect(GatewayWebhookEvent::withoutGlobalScopes()->whereIn('business_id', [$this->biz, $this->outra])->count())->toBe(0);
});

it('o comando cadastra o aviso na Cora e só então guarda o token', function () {
    config(['app.url' => 'https://erp.exemplo.test']);
    Http::fake($this->auth + ['*/endpoints' => Http::response(['id' => 'end_1'], 200)]);

    $this->artisan('paymentgateway:cora:register-webhook', ['--credential' => $this->cred->id])->assertSuccessful();

    $token = PaymentGatewayCredential::withoutGlobalScopes()->find($this->cred->id)->config_json['webhook_token'] ?? '';
    expect($token)->toHaveLength(48);
    Http::assertSent(fn (Request $req) => str_ends_with($req->url(), '/endpoints')
        && $req['url'] === "https://erp.exemplo.test/paymentgateway/webhooks/cora/{$this->biz}?token={$token}"
        && $req['resource'] === 'invoice'
        && $req->hasHeader('Idempotency-Key'));
});

it('o comando não grava token quando a Cora recusa o cadastro', function () {
    config(['app.url' => 'https://erp.exemplo.test']);
    Http::fake($this->auth + ['*/endpoints' => Http::response(['code' => 'invalid'], 422)]);

    $this->artisan('paymentgateway:cora:register-webhook', ['--credential' => $this->cred->id])->assertFailed();

    expect(PaymentGatewayCredential::withoutGlobalScopes()->find($this->cred->id)->config_json)->not->toHaveKey('webhook_token');
});

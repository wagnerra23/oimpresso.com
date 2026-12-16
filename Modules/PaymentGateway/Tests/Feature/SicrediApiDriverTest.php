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
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Exceptions\InvalidPayerException;
use Modules\PaymentGateway\Jobs\ConferirCobrancaDoAvisoJob;
use Modules\PaymentGateway\Models\GatewayWebhookEvent;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\SicrediApiDriver;
use Modules\PaymentGateway\Services\PaymentGatewayService;
use Tests\Support\WithSeededTenant;

/**
 * SicrediApiDriver contra o "Manual API da Cobrança" oficial v4.0 (24/06/2026): token em
 * /auth/openapi/token com x-api-key + context, homologação com prefixo /sb, valores em REAIS.
 *
 * Valor (regra mestre — dupla prova): (a) emissão de 12345 centavos sai como `valor: 123.45` no
 * corpo enviado (e o desconto de 1000 centavos como 10.00); (b) a consulta de um boleto liquidado
 * lê `dadosLiquidacao.valor: 127.59` (com multa e juros) como 12759 centavos.
 *
 * Credenciais de homologação = as publicadas no próprio manual (username 123456789 = beneficiário
 * 12345 + cooperativa 6789, código de acesso "teste123"). Tenant 98 (ADR 0358); adversário 99.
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

    $this->config = [
        'x_api_key' => 'sb-chave-98', 'codigo_acesso' => 'teste123',
        'cooperativa' => '6789', 'posto' => '03', 'codigo_beneficiario' => '12345',
    ];
    $this->credSicredi = fn (int $biz, string $ambiente = 'sandbox', array $extra = []) => PaymentGatewayCredential::withoutGlobalScopes()->create([
        'business_id' => $biz, 'gateway_key' => 'sicredi_api', 'ambiente' => $ambiente, 'ativo' => true,
        'nome_display' => "Sicredi {$ambiente}", 'config_json' => $extra + $this->config,
    ]);
    $this->cred = ($this->credSicredi)($this->biz);

    $this->auth = ['*/auth/openapi/token' => Http::response(['access_token' => 'sicredi-jwt', 'token_type' => 'Bearer', 'expires_in' => 300], 200)];

    $this->aviso = fn (string $nn = '241000017') => [
        'agencia' => '6789', 'posto' => '03', 'beneficiario' => '12345', 'nossoNumero' => $nn,
        'dataEvento' => [2027, 1, 12, 11, 40, 39, 24000000], 'movimento' => 'LIQUIDACAO_PIX',
        'valorLiquidacao' => '127.59', 'valorDesconto' => '0', 'valorJuros' => '2.14', 'valorMulta' => '2.00',
        'valorAbatimento' => '0', 'carteira' => 'CARTEIRA SIMPLES', 'dataPrevisaoPagamento' => [2027, 1, 12],
        'idEventoWebhook' => 'N' . uniqid() . 'LIQUIDACAO_PIX',
    ];
});

function sicrediInput(array $extra = []): EmitirCobrancaInput
{
    return new EmitirCobrancaInput(...array_merge([
        'businessId'     => 98,
        'contactId'      => 300,
        'valorCentavos'  => 12345,
        'vencimento'     => new DateTimeImmutable('2027-01-10'),
        'descricao'      => 'Mensalidade Sicredi',
        'idempotencyKey' => 'sale:sicredi-001',
        'multa'          => ['percentual' => 2],
        'juros'          => ['percentual' => 1],
        'desconto'       => ['valor_centavos' => 1000, 'data_limite' => '2027-01-05'],
        'meta'           => ['payer_cpf_cnpj' => '529.982.247-25', 'payer_name' => 'Maria Teste', 'payer_email' => 'maria@exemplo.test'], // pii-allowlist — CPF fictício de teste (dígito verificador válido, gerado)
    ], $extra));
}

it('o serviço resolve a chave sicredi_api para o SicrediApiDriver', function () {
    expect(app(PaymentGatewayService::class)->driverForKey('sicredi_api'))->toBeInstanceOf(SicrediApiDriver::class);
});

it('emitirBoleto em homologação: token do manual, valor em reais e boleto híbrido', function () {
    Http::fake($this->auth + [
        '*/sb/cobranca/boleto/v1/boletos' => Http::response([
            'txid' => 'a1b2c3', 'qrCode' => '00020101021226930014br.gov.bcb.pix',
            'linhaDigitavel' => '74891123450000000000000000000000000000000012345', 'codigoBarras' => '74891000000000123450000000000000000000000000',
            'cooperativa' => '6789', 'posto' => '03', 'nossoNumero' => '241000017',
        ], 201),
    ]);

    $r = (new SicrediApiDriver())->emitirBoleto(sicrediInput(), $this->cred);

    expect($r->gatewayExternalId)->toBe('241000017')
        ->and($r->nossoNumero)->toBe('241000017')
        ->and($r->linhaDigitavel)->toHaveLength(47)
        ->and($r->codigoBarras)->toHaveLength(44)
        ->and($r->pixEmv)->toStartWith('000201');

    Http::assertSent(fn (Request $req) => $req->url() === 'https://api-parceiro.sicredi.com.br/sb/auth/openapi/token'
        && $req->header('x-api-key')[0] === 'sb-chave-98' && $req->header('context')[0] === 'COBRANCA'
        && $req['grant_type'] === 'password' && $req['username'] === '123456789'
        && $req['password'] === 'teste123' && $req['scope'] === 'cobranca');

    Http::assertSent(function (Request $req) {
        if ($req->url() !== 'https://api-parceiro.sicredi.com.br/sb/cobranca/boleto/v1/boletos') {
            return false;
        }
        $b = $req->data();

        // Caminho (a) da dupla prova: 12345 centavos → 123.45 reais; desconto 1000 → 10.00.
        return $b['valor'] === 123.45
            && str_contains($req->body(), '"valor":123.45')
            && $b['valorDesconto1'] === 10.0 && $b['tipoDesconto'] === 'VALOR' && $b['dataDesconto1'] === '2027-01-05'
            && $b['tipoCobranca'] === 'HIBRIDO' && $b['codigoBeneficiario'] === '12345'
            && $b['pagador'] === ['tipoPessoa' => 'PESSOA_FISICA', 'documento' => '52998224725', 'nome' => 'Maria Teste', 'email' => 'maria@exemplo.test']
            && $b['dataVencimento'] === '2027-01-10'
            && $b['tipoMulta'] === 'PERCENTUAL' && $b['multa'] === 2.0
            && $b['tipoJuros'] === 'PERCENTUAL' && $b['tipoJurosPercentual'] === 'MENSAL' && $b['juros'] === 1.0
            && $b['seuNumero'] === SicrediApiDriver::seuNumero('sale:sicredi-001')
            && $req->header('cooperativa')[0] === '6789' && $req->header('posto')[0] === '03'
            && $req->header('x-api-key')[0] === 'sb-chave-98' && $req->header('Authorization')[0] === 'Bearer sicredi-jwt';
    });
    expect(SicrediApiDriver::seuNumero('sale:sicredi-001'))->toHaveLength(10)
        ->not->toBe(SicrediApiDriver::seuNumero('sale:sicredi-002'));
});

it('produção chama os paths sem o prefixo /sb', function () {
    $prod = ($this->credSicredi)($this->biz, 'production');
    Http::fake($this->auth + ['*/cobranca/boleto/v1/boletos*' => Http::response(['situacao' => 'EM CARTEIRA'], 200)]);

    (new SicrediApiDriver())->consultar((object) ['gateway_external_id' => '241000017'], $prod);

    Http::assertSent(fn (Request $req) => $req->url() === 'https://api-parceiro.sicredi.com.br/auth/openapi/token');
    Http::assertSent(fn (Request $req) => $req->url() === 'https://api-parceiro.sicredi.com.br/cobranca/boleto/v1/boletos?codigoBeneficiario=12345&nossoNumero=241000017');
});

it('consultar liquidado lê o valor pago em reais como centavos, a data e a forma', function () {
    Http::fake($this->auth + ['*/sb/cobranca/boleto/v1/boletos*' => Http::response([
        'nossoNumero' => '241000017', 'valorNominal' => 123.45, 'situacao' => 'LIQUIDADO PIX',
        'dadosLiquidacao' => ['data' => '2027-01-12T11:40:39.024Z', 'valor' => 127.59, 'multa' => 2.0, 'juros' => 2.14, 'desconto' => 0, 'abatimento' => 0],
    ], 200)]);

    $s = (new SicrediApiDriver())->consultar((object) ['gateway_external_id' => '241000017'], $this->cred);

    // Caminho (b) da dupla prova: o pago (com multa e juros) é o que conta, não os 123.45 nominais.
    expect($s->status)->toBe('paga')
        ->and($s->valorPagoCentavos)->toBe(12759)
        ->and($s->pagaEm?->format('Y-m-d'))->toBe('2027-01-12')
        ->and($s->formaPagamento)->toBe('pix');
});

it('consultar traduz a situação nas duas grafias do manual', function (string $sicredi, string $nosso) {
    Http::fake($this->auth + ['*/sb/cobranca/boleto/v1/boletos*' => Http::response(['situacao' => $sicredi], 200)]);

    expect((new SicrediApiDriver())->consultar((object) ['gateway_external_id' => '241000017'], $this->cred)->status)->toBe($nosso);
})->with([
    ['EM CARTEIRA', 'emitida'], ['EM_CARTEIRA_PIX', 'emitida'], ['VENCIDO', 'vencida'], ['PROTESTADO', 'emitida'],
    ['BAIXADO POR SOLICITACAO', 'cancelada'], ['BAIXADO_SOLICITACAO', 'cancelada'], ['REJEITADO', 'erro'],
]);

it('cancelar pede a baixa por PATCH com corpo vazio e devolve a recusa do Sicredi', function () {
    Http::fake($this->auth + [
        '*/boletos/241000017/baixa' => Http::response(['statusComando' => 'MOVIMENTO_ENVIADO', 'tipoMensagem' => 'BAIXA'], 202),
        '*/boletos/241000099/baixa' => Http::response(['message' => 'Operação não permitida: título já liquidado'], 422),
    ]);

    (new SicrediApiDriver())->cancelar((object) ['gateway_external_id' => '241000017'], $this->cred, 'teste');
    Http::assertSent(fn (Request $req) => $req->method() === 'PATCH'
        && $req->url() === 'https://api-parceiro.sicredi.com.br/sb/cobranca/boleto/v1/boletos/241000017/baixa'
        && $req->body() === '{}'
        && $req->header('codigoBeneficiario')[0] === '12345' && $req->header('cooperativa')[0] === '6789');

    expect(fn () => (new SicrediApiDriver())->cancelar((object) ['gateway_external_id' => '241000099'], $this->cred, 'teste'))
        ->toThrow(GatewayUnavailableException::class, 'já liquidado');
});

it('pagador sem CPF/CNPJ e desconto maior que o boleto são recusados antes de chamar o Sicredi', function () {
    Http::fake($this->auth);

    expect(fn () => (new SicrediApiDriver())->emitirBoleto(sicrediInput(['meta' => ['payer_name' => 'Sem Doc']]), $this->cred))
        ->toThrow(InvalidPayerException::class, 'CPF ou CNPJ');
    expect(fn () => (new SicrediApiDriver())->emitirBoleto(sicrediInput(['desconto' => ['valor_centavos' => 12345]]), $this->cred))
        ->toThrow(InvalidPayerException::class, 'desconto');

    Http::assertNotSent(fn (Request $req) => str_contains($req->url(), '/boletos'));
});

it('credencial incompleta ou com cooperativa/posto/beneficiário fora do formato é recusada', function () {
    tap($this->cred)->update(['config_json' => ['x_api_key' => 'x', 'cooperativa' => '6789']]);
    expect(fn () => (new SicrediApiDriver())->consultar((object) ['gateway_external_id' => '241000017'], $this->cred))
        ->toThrow(CredentialMisconfiguredException::class, 'codigo_acesso');

    tap($this->cred)->update(['config_json' => ['posto' => '3'] + $this->config]);
    expect(fn () => (new SicrediApiDriver())->consultar((object) ['gateway_external_id' => '241000017'], $this->cred))
        ->toThrow(CredentialMisconfiguredException::class, 'posto 2');
});

it('aviso de liquidação com o token certo é guardado e manda conferir no banco, sem ler valor do aviso', function () {
    Queue::fake();
    tap($this->cred)->update(['config_json' => $this->config + ['webhook_token' => 'tok-98']]);
    $cob = DB::table('cobrancas')->insertGetId([
        'business_id' => $this->biz, 'payment_gateway_credential_id' => $this->cred->id, 'gateway_external_id' => '241000017', 'tipo' => 'boleto',
        'status' => 'emitida', 'valor_centavos' => 12345, 'vencimento' => '2027-01-10', 'payer_name' => 'Pagador Sicredi',
        'origem_type' => 'avulsa', 'idempotency_key' => 'sicredi-aviso-' . uniqid('', true),
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $aviso = ($this->aviso)();

    $this->postJson("/paymentgateway/webhooks/sicredi-api/{$this->biz}?token=tok-98", $aviso)->assertOk();

    $ev = GatewayWebhookEvent::withoutGlobalScopes()->where('business_id', $this->biz)->where('gateway_key', 'sicredi_api')->sole();
    expect($ev->cobranca_id)->toBe($cob)
        ->and($ev->evento)->toBe('LIQUIDACAO_PIX')
        ->and($ev->gateway_event_id)->toBe($aviso['idEventoWebhook'])
        ->and(json_encode($ev->payload))->not->toContain('tok-98');
    // O valor do aviso não baixa nada: quem baixa é a conferência no banco.
    expect(DB::table('cobrancas')->where('id', $cob)->value('status'))->toBe('emitida');
    Queue::assertPushed(ConferirCobrancaDoAvisoJob::class, 1);
});

it('aviso sem token, com token errado ou com credencial sem token cadastrado é recusado', function () {
    $this->postJson("/paymentgateway/webhooks/sicredi-api/{$this->biz}?token=qualquer", ($this->aviso)())->assertStatus(401);

    tap($this->cred)->update(['config_json' => $this->config + ['webhook_token' => 'tok-98']]);
    $this->postJson("/paymentgateway/webhooks/sicredi-api/{$this->biz}", ($this->aviso)())->assertStatus(401);
    $this->postJson("/paymentgateway/webhooks/sicredi-api/{$this->biz}?token=errado", ($this->aviso)())->assertStatus(401);

    expect(GatewayWebhookEvent::withoutGlobalScopes()->where('business_id', $this->biz)->count())->toBe(0);
});

it('[T0] o token da empresa 99 não abre a URL da empresa 98', function () {
    ($this->credSicredi)($this->outra, 'sandbox', ['webhook_token' => 'tok-99']);
    tap($this->cred)->update(['config_json' => $this->config + ['webhook_token' => 'tok-98']]);

    $this->postJson("/paymentgateway/webhooks/sicredi-api/{$this->biz}?token=tok-99", ($this->aviso)())->assertStatus(401);

    expect(GatewayWebhookEvent::withoutGlobalScopes()->whereIn('business_id', [$this->biz, $this->outra])->count())->toBe(0);
});

it('o comando cria o contrato de aviso em produção e só então guarda o token', function () {
    config(['app.url' => 'https://erp.exemplo.test']);
    $prod = ($this->credSicredi)($this->biz, 'production');
    Http::fake($this->auth + ['*/webhook/contrato/' => Http::response(['idContrato' => 'C1'], 201)]);

    $this->artisan('paymentgateway:sicredi:register-webhook', ['--credential' => $prod->id])->assertSuccessful();

    $token = PaymentGatewayCredential::withoutGlobalScopes()->find($prod->id)->config_json['webhook_token'] ?? '';
    expect($token)->toHaveLength(48);
    Http::assertSent(fn (Request $req) => $req->method() === 'POST'
        && $req->url() === 'https://api-parceiro.sicredi.com.br/cobranca/boleto/v1/webhook/contrato/'
        && $req['url'] === "https://erp.exemplo.test/paymentgateway/webhooks/sicredi-api/{$this->biz}?token={$token}"
        && $req['eventos'] === ['LIQUIDACAO'] && $req['codBeneficiario'] === '12345'
        && $req['urlStatus'] === 'ATIVO' && $req['contratoStatus'] === 'ATIVO');
});

it('com contrato já existente o comando troca a URL dele', function () {
    config(['app.url' => 'https://erp.exemplo.test']);
    $prod = ($this->credSicredi)($this->biz, 'production');
    Http::fake($this->auth + [
        '*/webhook/contrato/'      => Http::response(['message' => 'Contrato já existente.'], 422),
        '*/webhook/contratos/*'    => Http::response([['idContrato' => 'C77', 'url' => 'https://antigo.test']], 200),
        '*/webhook/contrato/C77'   => Http::response(['idContrato' => 'C77'], 200),
    ]);

    $this->artisan('paymentgateway:sicredi:register-webhook', ['--credential' => $prod->id])->assertSuccessful();

    Http::assertSent(fn (Request $req) => $req->method() === 'PUT' && str_ends_with($req->url(), '/webhook/contrato/C77')
        && str_contains((string) $req['url'], '/paymentgateway/webhooks/sicredi-api/'));
});

it('em homologação o comando não cadastra nada (o manual só tem contrato em produção)', function () {
    config(['app.url' => 'https://erp.exemplo.test']);
    Http::fake($this->auth);

    $this->artisan('paymentgateway:sicredi:register-webhook', ['--credential' => $this->cred->id])->assertFailed();

    expect(PaymentGatewayCredential::withoutGlobalScopes()->find($this->cred->id)->config_json)->not->toHaveKey('webhook_token');
    Http::assertNotSent(fn (Request $req) => str_contains($req->url(), '/webhook/'));
});

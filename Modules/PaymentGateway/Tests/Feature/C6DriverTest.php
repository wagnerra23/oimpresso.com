<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Exceptions\DriverNotSupportedException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\C6Driver;
use Tests\Support\WithSeededTenant;

/**
 * C6Driver contra o contrato das especificações OpenAPI oficiais do C6 (portal
 * developers.c6bank.com.br, baixadas em 2026-12-15): auth em /v1/auth/ e Bolepix em /v2/bank_slips.
 *
 * Valor (regra mestre — dupla prova): emissão de 20000 centavos sai como `amount: 200.0` no corpo
 * enviado (caminho a) e a consulta de um boleto pago lê os 203,50 da LISTA de pagamentos do banco —
 * 20350 centavos, não o valor original (caminho b).
 *
 * Tenant 98 (ADR 0358). Nunca biz=4, nunca biz=1.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    $this->biz = (int) $this->seededTenant()->id;
    session(['business.id' => $this->biz]);
    $this->cred = PaymentGatewayCredential::query()->create([
        'business_id'  => $this->biz,
        'gateway_key'  => 'c6',
        'ambiente'     => 'sandbox',
        'ativo'        => true,
        'nome_display' => 'C6 sandbox',
        'config_json'  => ['client_id' => 'c6-client-id', 'client_secret' => 'c6-secret'],
    ]);
});

function c6Input(array $extra = []): EmitirCobrancaInput
{
    return new EmitirCobrancaInput(...array_merge([
        'businessId'     => 98,
        'contactId'      => 300,
        'valorCentavos'  => 20000,
        'vencimento'     => new DateTimeImmutable('2027-01-10'),
        'descricao'      => 'Mensalidade C6',
        'idempotencyKey' => 'sale:c6-001',
        'meta'           => [
            'payer_cpf_cnpj' => '529.982.247-25', 'payer_name' => 'Maria Teste', // pii-allowlist — CPF fictício de teste (dígito verificador válido, gerado)
            'payer_address'  => 'Rua A, 10', 'payer_district' => 'Centro',
            'payer_city'     => 'Tubarão', 'payer_uf' => 'sc', 'payer_cep' => '88701-000',
        ],
    ], $extra));
}

function c6Auth(): array
{
    return ['*/v1/auth/' => Http::response(['access_token' => 'c6-token', 'expires_in' => 600], 200)];
}

it('emitirBoleto envia o contrato do Bolepix v2 e lê linha digitável, código de barras e Pix', function () {
    Http::fake(c6Auth() + [
        '*/v2/bank_slips' => Http::response([
            'id'                    => '01HVSBSTN8CCTCTEQT6MC7TD4B',
            'external_reference_id' => C6Driver::referenciaDaChave('sale:c6-001'),
            'amount'                => 200.0,
            'due_date'              => '2027-01-10',
            'payment_method'        => [
                'bank_slip' => ['bar_code' => '33695969000000200000000003048720009224128213', 'digitable_line' => '33690.00009 03048.720001 92241.282133 5 96900000020000', 'our_number' => '0000003048'],
                'pix'       => ['qr_code' => '00020126580014BR.GOV.BCB.PIX', 'image_content' => str_repeat('A', 5000)],
            ],
        ], 201),
    ]);

    $r = (new C6Driver())->emitirBoleto(c6Input(), $this->cred);

    expect($r->gatewayExternalId)->toBe(C6Driver::referenciaDaChave('sale:c6-001'))
        ->and($r->linhaDigitavel)->toStartWith('33690')
        ->and($r->codigoBarras)->toHaveLength(44)
        ->and($r->nossoNumero)->toBe('0000003048')
        ->and($r->pixEmv)->toStartWith('000201')
        ->and($r->payloadGateway['payment_method']['pix'])->not->toHaveKey('image_content');

    Http::assertSent(function (Request $req) {
        if (! str_ends_with($req->url(), '/v2/bank_slips') || $req->method() !== 'POST') {
            return false;
        }
        $b = $req->data();

        return str_starts_with($req->url(), 'https://baas-api-sandbox.c6bank.info/')
            && $req->hasHeader('Authorization', 'Bearer c6-token')
            && $req->hasHeader('partner-software-name', 'oimpresso')
            && $b['amount'] === 200.0
            && $b['due_date'] === '2027-01-10'
            && preg_match('/^[A-Z0-9]{26}$/', $b['external_reference_id']) === 1
            && $b['payment_method']['bank_slip']['billing_scheme'] === '21'
            && $b['payer']['tax_id'] === '52998224725'
            && $b['payer']['address']['zip_code'] === '88701000'
            && $b['payer']['address']['state'] === 'SC'
            && ! isset($b['payment_method']['pix']);
    });
});

it('UC-COBJ-08 · reenvio recusado com 422 devolve o boleto que já existe no C6', function () {
    $ref = C6Driver::referenciaDaChave('sale:c6-001');
    Http::fake(c6Auth() + [
        '*/v2/bank_slips'         => Http::response(['status' => 422, 'detail' => 'Collection already has a payment method of a different type'], 422),
        "*/v2/bank_slips/{$ref}" => Http::response([
            'external_reference_id' => $ref, 'status' => 'CREATED', 'amount' => 200, 'due_date' => '2027-01-10',
            'payment_method'        => ['bank_slip' => ['bar_code' => '33695969000000200000000003048720009224128213', 'digitable_line' => '33690.00009 03048.720001 92241.282133 5 96900000020000', 'our_number' => '0000003048']],
        ], 200),
    ]);

    $r = (new C6Driver())->emitirBoleto(c6Input(), $this->cred);

    expect($r->gatewayExternalId)->toBe($ref)
        ->and($r->nossoNumero)->toBe('0000003048')
        ->and($r->linhaDigitavel)->toStartWith('33690');
});

function c6NoBanco(string $ref, array $extra = []): array
{
    return array_merge([
        'external_reference_id' => $ref, 'status' => 'CREATED', 'amount' => 200, 'due_date' => '2027-01-10',
        'payer'                 => ['tax_id' => '52998224725'], // pii-allowlist — CPF fictício de teste
        'payment_method'        => ['bank_slip' => ['bar_code' => '33695969000000200000000003048720009224128213', 'digitable_line' => '33690.00009 03048.720001 92241.282133 5 96900000020000', 'our_number' => '0000003048']],
    ], $extra);
}

it('UC-COBJ-08 · 422 com outro boleto no C6, ou sem conseguir conferir, não conta como recusa', function (array $noBanco, int $http) {
    $ref = C6Driver::referenciaDaChave('sale:c6-001');
    Http::fake(c6Auth() + [
        '*/v2/bank_slips'         => Http::response(['status' => 422], 422),
        "*/v2/bank_slips/{$ref}" => Http::response(c6NoBanco($ref, $noBanco), $http),
    ]);

    try {
        (new C6Driver())->emitirBoleto(c6Input(), $this->cred);
        $this->fail('Devia lançar');
    } catch (GatewayUnavailableException $e) {
        expect($e->recusado())->toBeFalse();
    }
})->with([
    'valor diferente'      => [['amount' => 200.01], 200],
    'vencimento diferente' => [['due_date' => '2027-01-11'], 200],
    'outro pagador'        => [['payer' => ['tax_id' => '11144477735']], 200], // pii-allowlist — CPF fictício de teste
    'já pago'              => [['status' => 'PAID'], 200],
    'consulta fora do ar'  => [[], 503],
]);

it('UC-COBJ-08 · 422 sem boleto no C6 é recusa de verdade', function (array $noBanco, int $http) {
    $ref = C6Driver::referenciaDaChave('sale:c6-001');
    Http::fake(c6Auth() + [
        '*/v2/bank_slips'         => Http::response(['status' => 422], 422),
        "*/v2/bank_slips/{$ref}" => Http::response(c6NoBanco($ref, $noBanco), $http),
    ]);

    try {
        (new C6Driver())->emitirBoleto(c6Input(), $this->cred);
        $this->fail('Devia lançar');
    } catch (GatewayUnavailableException $e) {
        expect($e->recusado())->toBeTrue();
    }
})->with([
    'não chegou ao banco'                  => [[], 404],
    'registro vazio que a recusa deixa lá' => [['payment_method' => []], 200],
]);

it('UC-COBJ-08 · localizarBoleto acha a emissão sem resposta pela nossa referência', function () {
    $ref = C6Driver::referenciaDaChave('sale:c6-001');
    $cobranca = (new Cobranca())->forceFill(['idempotency_key' => 'sale:c6-001', 'payer_cpf_cnpj' => '52998224725']); // pii-allowlist — CPF fictício de teste
    Http::fake(c6Auth() + ["*/v2/bank_slips/{$ref}" => Http::sequence()
        ->push(c6NoBanco($ref), 200)
        ->push(c6NoBanco($ref, ['payment_method' => []]), 200)
        ->push(['status' => 404], 404)
        ->push(c6NoBanco($ref, ['payer' => ['tax_id' => '11144477735']]), 200)]); // pii-allowlist — CPF fictício de teste
    $d = new C6Driver();

    $achado = $d->localizarBoleto($cobranca, $this->cred);
    expect($achado)->toHaveCount(1)
        ->and($achado[0]['codigo'])->toBe($ref)
        ->and($achado[0]['status'])->toBe('emitida')
        ->and($achado[0]['valor_centavos'])->toBe(20000)
        ->and($achado[0]['dados']['nosso_numero'])->toBe('0000003048')
        ->and($d->localizarBoleto($cobranca, $this->cred)[0]['status'])->toBe('erro')
        ->and($d->localizarBoleto($cobranca, $this->cred))->toBe([])
        ->and(fn () => $d->localizarBoleto($cobranca, $this->cred))->toThrow(GatewayUnavailableException::class);
});
it('a referência é determinística: a mesma emissão reenviada leva o mesmo external_reference_id', function () {
    $a = C6Driver::referenciaDaChave('sale:c6-001');
    expect($a)->toBe(C6Driver::referenciaDaChave('sale:c6-001'))
        ->and($a)->not->toBe(C6Driver::referenciaDaChave('sale:c6-002'))
        ->and(preg_match('/^[A-Z0-9]{26}$/', $a))->toBe(1);
});

it('com chave Pix EVP na credencial, o boleto sai com Pix; em produção a carteira é 15', function () {
    $this->cred->update(['ambiente' => 'production', 'config_json' => ['client_id' => 'x', 'client_secret' => 'y', 'pix_chave_evp' => '123e4567-e89b-12d3-a456-426614174000']]);
    Http::fake(c6Auth() + ['*/v2/bank_slips' => Http::response(['external_reference_id' => 'X', 'payment_method' => []], 201)]);

    (new C6Driver())->emitirBoleto(c6Input(), $this->cred->fresh());

    Http::assertSent(fn (Request $req) => str_ends_with($req->url(), '/v2/bank_slips')
        && str_starts_with($req->url(), 'https://baas-api.c6bank.info/')
        && $req->data()['payment_method']['bank_slip']['billing_scheme'] === '15'
        && $req->data()['payment_method']['pix'] === ['key' => '123e4567-e89b-12d3-a456-426614174000', 'type' => 'EVP']);
});

it('juros e multa da carteira vão em percentual; desconto fixo é recusado em vez de mudar o valor', function () {
    Http::fake(c6Auth() + ['*/v2/bank_slips' => Http::response(['external_reference_id' => 'X'], 201)]);

    (new C6Driver())->emitirBoleto(c6Input(['juros' => ['percentual' => 1], 'multa' => ['percentual' => 2]]), $this->cred);
    Http::assertSent(fn (Request $req) => str_ends_with($req->url(), '/v2/bank_slips')
        && $req->data()['fees'] === [
            'interest_type' => 'MONTHLY_PERCENTAGE', 'interest_value' => 1.0, 'interest_deadline' => 1,
            'fine_type' => 'PERCENTAGE', 'fine_value' => 2.0, 'fine_deadline' => 1,
        ]);

    expect(fn () => (new C6Driver())->emitirBoleto(c6Input(['desconto' => ['valor_centavos' => 500]]), $this->cred))
        ->toThrow(DriverNotSupportedException::class);
});

it('consultar: CREATED e WAITING_CONFIRMATION seguem em aberto; CANCELED vira cancelada', function (string $c6, string $nosso) {
    Http::fake(c6Auth() + ['*/v2/bank_slips/REF1' => Http::response(['status' => $c6, 'due_date' => '2027-01-10'], 200)]);

    $st = (new C6Driver())->consultar((object) ['gateway_external_id' => 'REF1'], $this->cred);

    expect($st->status)->toBe($nosso)->and($st->valorPagoCentavos)->toBeNull();
})->with([
    ['CREATED', 'emitida'],
    ['WAITING_CONFIRMATION', 'emitida'],
    ['CANCELED', 'cancelada'],
]);

it('consultar PAID lê valor, data e forma da lista de pagamentos do banco', function () {
    Http::fake(c6Auth() + [
        '*/v2/bank_slips/REF1' => Http::response(['status' => 'PAID', 'due_date' => '2027-01-10', 'amount' => 200.0], 200),
        '*/v2/bank_slips?*'    => Http::response(['content' => [[
            'external_reference_id' => 'REF1',
            'payments'              => [['amount' => '203.50', 'payment_date' => '2027-01-12', 'payment_type' => 'PIX', 'external_payment_id' => '01KVG41MYPFJRCJE4AVK9NCFQ1']],
        ]]], 200),
    ]);

    $st = (new C6Driver())->consultar((object) ['gateway_external_id' => 'REF1'], $this->cred);

    expect($st->status)->toBe('paga')
        ->and($st->valorPagoCentavos)->toBe(20350)
        ->and($st->pagaEm?->format('Y-m-d'))->toBe('2027-01-12')
        ->and($st->formaPagamento)->toBe('pix');
    Http::assertSent(fn (Request $req) => str_contains($req->url(), 'external_reference_id=REF1')
        && str_contains($req->url(), 'due_date_from=2027-01-10')
        && str_contains($req->url(), 'due_date_to=2027-01-10'));
});

it('UC-COB-34 cancelar faz PUT em /cancel sem corpo, que o C6 recusa', function () {
    Http::fake(c6Auth() + ['*/v2/bank_slips/REF1/cancel' => Http::response(null, 204)]);

    (new C6Driver())->cancelar((object) ['gateway_external_id' => 'REF1'], $this->cred, 'teste');

    Http::assertSent(fn (Request $req) => $req->method() === 'PUT' && str_ends_with($req->url(), '/v2/bank_slips/REF1/cancel') && $req->body() === '');
});

it('processWebhook acha a cobrança pelo external_reference_id dentro de information', function () {
    $d = new C6Driver();
    $r = $d->processWebhook([
        'external_id' => '01KP9CS9RW5EDMMG30ZVE7AASC', 'status' => 'PAID', 'service' => 'BANK_SLIP_PIX',
        'information' => json_encode(['id' => '01KP9CS9RW5EDMMG30ZVE7AASC', 'external_reference_id' => 'KZUJ0GAT7YI4CUOP3NY651STLW']),
    ], $this->cred);

    expect($r->gateway_external_id)->toBe('KZUJ0GAT7YI4CUOP3NY651STLW')
        ->and($d->processWebhook(['status' => 'PAID'], $this->cred))->toBeNull();
});

it('Pix avulso, Pix Automático, cartão e estorno não estão ligados', function () {
    $d = new C6Driver();
    expect($d->supports('boleto'))->toBeTrue()->and($d->supports('pix_cob'))->toBeFalse();
    expect(fn () => $d->emitirPix(c6Input(), $this->cred, 'cob'))->toThrow(DriverNotSupportedException::class);
    expect(fn () => $d->emitirPixAutomatico(c6Input(), $this->cred))->toThrow(DriverNotSupportedException::class);
    expect(fn () => $d->refund((object) ['gateway_external_id' => 'x'], $this->cred, null, 'm'))->toThrow(DriverNotSupportedException::class);
});

it('healthCheck autentica em /v1/auth/ com client_credentials', function () {
    Http::fake(c6Auth());
    expect((new C6Driver())->healthCheck($this->cred)->ok)->toBeTrue();
    Http::assertSent(fn (Request $req) => str_ends_with($req->url(), '/v1/auth/')
        && $req['grant_type'] === 'client_credentials' && $req['client_id'] === 'c6-client-id');
});

it('healthCheck acusa queda quando o C6 recusa o token', function () {
    // Teste próprio: um segundo Http::fake no mesmo teste não substitui o primeiro stub.
    Http::fake(['*/v1/auth/' => Http::response(['error' => 'bad'], 401)]);
    expect((new C6Driver())->healthCheck($this->cred)->ok)->toBeFalse();
});

it('certificado fora da pasta da credencial é recusado', function () {
    $fora = tempnam(sys_get_temp_dir(), 'c6crt');
    file_put_contents($fora, '-----BEGIN CERTIFICATE-----');
    $this->cred->update(['config_json' => ['client_id' => 'x', 'client_secret' => 'y', 'certificado_crt' => $fora]]);
    Http::fake(c6Auth());

    $h = (new C6Driver())->healthCheck($this->cred->fresh());

    expect($h->ok)->toBeFalse()->and($h->errorMessage)->toContain('fora da pasta');
    @unlink($fora);
});

it('credencial de outro gateway é recusada', function () {
    $bad = PaymentGatewayCredential::query()->create([
        'business_id' => $this->biz, 'gateway_key' => 'inter',
        'ambiente' => 'sandbox', 'ativo' => true, 'config_json' => ['client_id' => 'x'],
    ]);
    expect(fn () => (new C6Driver())->healthCheck($bad))->toThrow(CredentialMisconfiguredException::class);
});

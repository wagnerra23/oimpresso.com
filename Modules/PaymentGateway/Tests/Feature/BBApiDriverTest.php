<?php

// @covers-us US-PG-014 — boleto do Banco do Brasil pela API Cobrança v2 (registro, consulta, baixa).

declare(strict_types=1);

use Eduardokum\LaravelBoleto\Boleto\Banco\Bb as BbBoleto;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\CredentialMisconfiguredException;
use Modules\PaymentGateway\Exceptions\DriverNotSupportedException;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\BBApiDriver;

uses(Tests\TestCase::class);

/**
 * US-PG-014 — driver do Banco do Brasil pela API Cobrança v2.
 *
 * O BB é simulado (Http::fake) com o formato que o ACBr do Delphi da Sabor Brasil lê em
 * produção. Credencial em memória (sem gravar): o teste não depende de schema e roda igual
 * nas lanes sqlite e MySQL. Tenant fictício 98, adversário 99 (ADR 0358).
 *
 * Regra mestre de valor: o payload do registro é conferido contra o boleto que a lib CNAB monta
 * com o MESMO input (outro código, `CnabBoletoAdapter::buildBoletoData`) — dois caminhos.
 */
function bbApiCred(int $businessId = 98, string $ambiente = 'sandbox', array $config = []): PaymentGatewayCredential
{
    $cred = new PaymentGatewayCredential();
    $cred->forceFill([
        'business_id' => $businessId,
        'gateway_key' => 'bb_api',
        'ambiente'    => $ambiente,
        'ativo'       => true,
        'config_json' => array_merge([
            'client_id'         => 'cliente-teste',
            'client_secret'     => 'segredo-teste',
            'app_key'           => 'appkey-teste',
            'convenio'          => '1234567',
            'carteira'          => '17',
            'variacao_carteira' => '35',
            'agencia'           => '1234',
            'conta'             => '12345678',
            'cedente_nome'      => 'Empresa Teste',
            'cedente_documento' => '11222333000181',
        ], $config),
    ]);

    return $cred;
}

function bbApiInput(int $businessId = 98): EmitirCobrancaInput
{
    return new EmitirCobrancaInput(
        businessId: $businessId,
        contactId: 10,
        valorCentavos: 123456,
        vencimento: new DateTimeImmutable('2026-12-28'),
        descricao: 'Parcela 1/3 pedido 55',
        idempotencyKey: 'titulo-777-p1',
        multa: ['percentual' => 2.0],
        juros: ['percentual' => 1.0],
        desconto: ['valor_centavos' => 1000, 'data_limite' => '2026-12-20'],
        meta: [
            'payer_cpf_cnpj' => '529.982.247-25', // pii-allowlist (CPF sintético de teste)
            'payer_name'     => 'Pagador Teste',
            'payer_address'  => 'Rua A 10',
            'payer_cep'      => '88000-000',
            'payer_city'     => 'Florianopolis',
            'payer_district' => 'Centro',
            'payer_uf'       => 'SC',
        ],
    );
}

beforeEach(function () {
    Cache::flush();
    Storage::fake('local');
});

it('identifica-se como bb_api e só emite boleto', function () {
    $d = app(BBApiDriver::class);

    expect($d->key())->toBe('bb_api')
        ->and($d->supports('boleto'))->toBeTrue()
        ->and($d->supports('pix_cob'))->toBeFalse()
        ->and($d->supports('card'))->toBeFalse();
});

it('recusa credencial sem app_key', function () {
    app(BBApiDriver::class)->emitirBoleto(bbApiInput(), bbApiCred(config: ['app_key' => '']));
})->throws(CredentialMisconfiguredException::class, 'app key');

it('recusa convênio que não tem 7 dígitos', function () {
    app(BBApiDriver::class)->emitirBoleto(bbApiInput(), bbApiCred(config: ['convenio' => '123456']));
})->throws(CredentialMisconfiguredException::class, '7 dígitos');

it('UC-COB-05 · registra o boleto com valor, juros, multa e desconto iguais aos do boleto da lib CNAB', function () {
    Http::fake([
        'oauth.hm.bb.com.br/*' => Http::response(['access_token' => 'tok-98', 'expires_in' => 600]),
        'api.hm.bb.com.br/*'   => Http::response([
            'numero'              => '00012345670000000001',
            'linhaDigitavel'      => '00190000090123456700000000117178800000123456',
            'codigoBarraNumerico' => '',
        ], 201),
    ]);

    $result = app(BBApiDriver::class)->emitirBoleto(bbApiInput(), bbApiCred());

    $registro = Http::recorded(fn (Request $r) => str_contains($r->url(), '/boletos'))->first()[0];
    $p = $registro->data();

    // Caminho 1: o que vai ao BB.
    expect($registro->url())->toStartWith('https://api.hm.bb.com.br/cobrancas/v2/boletos?gw-dev-app-key=appkey-teste')
        ->and($registro->header('Authorization')[0])->toBe('Bearer tok-98')
        ->and($p['valorOriginal'])->toBe(1234.56)
        ->and($p['dataVencimento'])->toBe('28.12.2026')
        ->and($p['jurosMora'])->toBe(['tipo' => 2, 'porcentagem' => 1.0])
        ->and($p['multa'])->toBe(['tipo' => 2, 'data' => '29.12.2026', 'porcentagem' => 2.0])
        ->and($p['desconto'])->toBe(['tipo' => 1, 'dataExpiracao' => '20.12.2026', 'valor' => 10.0])
        ->and($p['numeroConvenio'])->toBe(1234567)
        ->and($p['numeroCarteira'])->toBe(17)
        ->and($p['numeroVariacaoCarteira'])->toBe(35)
        ->and($p['numeroTituloCliente'])->toMatch('/^0001234567\d{10}$/')
        ->and($p['pagador']['tipoInscricao'])->toBe(1)
        ->and($p['pagador']['numeroInscricao'])->toBe('52998224725');

    // Caminho 2: a lib CNAB monta o boleto com o mesmo input pela fundação.
    $sequencial = (int) substr($p['numeroTituloCliente'], -10);
    $montar = (new ReflectionClass(BBApiDriver::class))->getMethod('buildBoletoData');
    $lib = new BbBoleto($montar->invoke(app(BBApiDriver::class), bbApiInput(), bbApiCred()->config_json, $sequencial));

    expect((float) $lib->getValor())->toBe($p['valorOriginal'])
        ->and((float) $lib->getJuros())->toBe($p['jurosMora']['porcentagem'])
        ->and((float) $lib->getMulta())->toBe($p['multa']['porcentagem'])
        ->and((float) $lib->getDesconto())->toBe($p['desconto']['valor'])
        ->and($lib->getDataDesconto()->format('d.m.Y'))->toBe($p['desconto']['dataExpiracao'])
        ->and('000' . $lib->getNossoNumero())->toBe($p['numeroTituloCliente']);

    expect($result->gatewayExternalId)->toBe('00012345670000000001')
        ->and($result->linhaDigitavel)->toBe('00190000090123456700000000117178800000123456')
        ->and($result->payloadGateway['boleto_pdf_path'])->toBeString();
    Storage::disk('local')->assertExists($result->payloadGateway['boleto_pdf_path']);
});

it('não gera o PDF quando o código de barras do banco diverge do calculado', function () {
    Http::fake([
        'oauth.hm.bb.com.br/*' => Http::response(['access_token' => 'tok', 'expires_in' => 600]),
        'api.hm.bb.com.br/*'   => Http::response(['numero' => '1', 'codigoBarraNumerico' => str_repeat('0', 44)], 201),
    ]);

    $result = app(BBApiDriver::class)->emitirBoleto(bbApiInput(), bbApiCred());

    expect($result->payloadGateway)->not->toHaveKey('boleto_pdf_path')
        ->and($result->payloadGateway['boleto_pdf_erro'])->toContain('diferente do calculado');
});

it('sem desconto, juros e multa o payload não leva esses blocos', function () {
    Http::fake([
        'oauth.hm.bb.com.br/*' => Http::response(['access_token' => 'tok', 'expires_in' => 600]),
        'api.hm.bb.com.br/*'   => Http::response(['numero' => '1'], 201),
    ]);
    $i = bbApiInput();
    $semExtras = new EmitirCobrancaInput(
        businessId: 98, contactId: 10, valorCentavos: 5000, vencimento: $i->vencimento,
        descricao: 'x', idempotencyKey: 'k1', meta: $i->meta,
    );

    app(BBApiDriver::class)->emitirBoleto($semExtras, bbApiCred());
    $p = Http::recorded(fn (Request $r) => str_contains($r->url(), '/boletos'))->first()[0]->data();

    expect($p['valorOriginal'])->toBe(50.0)
        ->and($p)->not->toHaveKeys(['jurosMora', 'multa', 'desconto']);
});

it('erro do BB vira GatewayUnavailableException', function () {
    Http::fake([
        'oauth.hm.bb.com.br/*' => Http::response(['access_token' => 'tok', 'expires_in' => 600]),
        'api.hm.bb.com.br/*'   => Http::response(['erros' => [['mensagem' => 'convenio invalido']]], 400),
    ]);

    app(BBApiDriver::class)->emitirBoleto(bbApiInput(), bbApiCred());
})->throws(GatewayUnavailableException::class, 'convenio invalido');

it('produção usa os hosts sem .hm e a app key na query', function () {
    Http::fake([
        'oauth.bb.com.br/*' => Http::response(['access_token' => 'tok', 'expires_in' => 600]),
        'api.bb.com.br/*'   => Http::response(['numero' => '1'], 201),
    ]);

    app(BBApiDriver::class)->emitirBoleto(bbApiInput(), bbApiCred(ambiente: 'production'));

    Http::assertSent(fn (Request $r) => $r->url() === 'https://oauth.bb.com.br/oauth/token'
        && $r['scope'] === 'cobrancas.boletos-info cobrancas.boletos-requisicao'
        && $r->hasHeader('Authorization', 'Basic ' . base64_encode('cliente-teste:segredo-teste')));
    Http::assertSent(fn (Request $r) => str_starts_with($r->url(), 'https://api.bb.com.br/cobrancas/v2/boletos?gw-dev-app-key=appkey-teste'));
});

it('consulta liquidado devolve paga, data e valor pago em centavos', function () {
    Http::fake([
        'oauth.hm.bb.com.br/*' => Http::response(['access_token' => 'tok', 'expires_in' => 600]),
        'api.hm.bb.com.br/*'   => Http::response([
            'codigoEstadoTituloCobranca' => 6,
            'dataRecebimentoTitulo'      => '27.12.2026',
            'valorPagoSacado'            => 1234.29,
        ]),
    ]);

    $s = app(BBApiDriver::class)->consultar((object) ['gateway_external_id' => '00012345670000000001'], bbApiCred());

    expect($s->status)->toBe('paga')
        ->and($s->valorPagoCentavos)->toBe(123429)
        ->and($s->pagaEm?->format('Y-m-d'))->toBe('2026-12-27');
    Http::assertSent(fn (Request $r) => str_contains($r->url(), '/boletos/00012345670000000001?gw-dev-app-key=appkey-teste&numeroConvenio=1234567'));
});

it('consulta em aberto e baixado não informam pagamento', function (int $codigo, string $status) {
    Http::fake([
        'oauth.hm.bb.com.br/*' => Http::response(['access_token' => 'tok', 'expires_in' => 600]),
        'api.hm.bb.com.br/*'   => Http::response(['codigoEstadoTituloCobranca' => $codigo, 'valorPagoSacado' => 0]),
    ]);

    $s = app(BBApiDriver::class)->consultar((object) ['gateway_external_id' => '9'], bbApiCred());

    expect($s->status)->toBe($status)
        ->and($s->valorPagoCentavos)->toBeNull()
        ->and($s->pagaEm)->toBeNull();
})->with([[1, 'emitida'], [7, 'cancelada'], [18, 'pending']]);

it('baixa do boleto chama /baixar com o convênio', function () {
    Http::fake([
        'oauth.hm.bb.com.br/*' => Http::response(['access_token' => 'tok', 'expires_in' => 600]),
        'api.hm.bb.com.br/*'   => Http::response([]),
    ]);

    app(BBApiDriver::class)->cancelar((object) ['gateway_external_id' => '00012345670000000001'], bbApiCred(), 'cliente desistiu');

    Http::assertSent(fn (Request $r) => $r->method() === 'POST'
        && str_contains($r->url(), '/boletos/00012345670000000001/baixar?gw-dev-app-key=appkey-teste')
        && $r['numeroConvenio'] === 1234567);
});

it('saúde: token obtido é ok, token recusado é down', function () {
    Http::fake(['oauth.hm.bb.com.br/*' => Http::sequence()
        ->push(['access_token' => 'tok', 'expires_in' => 600])
        ->push(['error' => 'invalid_client'], 401)]);

    $d = app(BBApiDriver::class);

    expect($d->healthCheck(bbApiCred())->ok)->toBeTrue()
        ->and($d->healthCheck(bbApiCred())->ok)->toBeFalse();
});

it('webhook do BB não está ligado', function () {
    app(BBApiDriver::class)->processWebhook([], bbApiCred());
})->throws(DriverNotSupportedException::class);

it('multi-tenant: o token de uma empresa nunca é usado pela outra (98 × 99)', function () {
    Http::fake([
        'oauth.hm.bb.com.br/*' => Http::sequence()
            ->push(['access_token' => 't98', 'expires_in' => 600])
            ->push(['access_token' => 't99', 'expires_in' => 600]),
        'api.hm.bb.com.br/*' => Http::response(['numero' => '1'], 201),
    ]);
    $d = app(BBApiDriver::class);

    $d->emitirBoleto(bbApiInput(98), bbApiCred(98));
    $d->emitirBoleto(bbApiInput(99), bbApiCred(99));
    $d->emitirBoleto(bbApiInput(98), bbApiCred(98));

    $bearers = Http::recorded(fn (Request $r) => str_contains($r->url(), '/boletos'))
        ->map(fn (array $par) => $par[0]->header('Authorization')[0])
        ->values()
        ->all();

    expect($bearers)->toBe(['Bearer t98', 'Bearer t99', 'Bearer t98']);
    Http::assertSentCount(5); // 2 tokens (um por empresa, o 2º da 98 vem do cache) + 3 registros
});

<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Exceptions\InvalidPayerException;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Cnab\Drivers\BBCnabDriver;
use Modules\PaymentGateway\Services\Drivers\AsaasDriver;
use Modules\PaymentGateway\Services\PagadorDoBoleto;
use Modules\PaymentGateway\Services\PaymentGatewayService;

uses(Tests\TestCase::class);

/**
 * UC-COB-19 — o boleto registrado no banco leva o pagador do cadastro do cliente, nunca um
 * inventado (auditoria de usabilidade do Financeiro, 2026-12-11, item V2).
 *
 * Antes: sem endereço no `meta`, o CnabBoletoAdapter (e Inter, Sicoob API, BB API) gravava
 * documento zerado, "Não informado" e São Paulo/SP no boleto. Agora o PagadorDoBoleto completa
 * pelo `contacts` da MESMA empresa e, se ainda faltar, a emissão para antes de gravar a cobrança.
 *
 * Tenant 98 contra 99 (ADR 0358); dados fictícios; tudo numa transação desfeita.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Usa o schema MySQL semeado (contacts/cobrancas).');
    }

    $this->bizId = (int) $this->seededTenant()->id;
    $this->outroBiz = 99;
    $this->userId = (int) (DB::table('users')->where('business_id', $this->bizId)->value('id') ?? 0);
    if ($this->userId === 0) {
        $this->markTestSkipped('Sem usuário no tenant de teste.');
    }

    DB::beginTransaction();
    session(['business.id' => $this->bizId, 'user.business_id' => $this->bizId]);
    Storage::fake('local');
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function pagContato(int $biz, int $userId, array $campos = []): int
{
    return (int) DB::table('contacts')->insertGetId(array_merge([
        'business_id' => $biz,
        'type' => 'customer',
        'name' => 'ZZ Pagador '.uniqid(),
        'mobile' => '0',
        'created_by' => $userId,
        'created_at' => now(),
        'updated_at' => now(),
    ], $campos));
}

function pagEnderecoCompleto(): array
{
    return [
        'tax_number' => '00.000.000/0001-91', // pii-allowlist — fixture
        'address_line_1' => 'Rua Ficticia',
        'numero' => '12',
        'neighborhood' => 'Centro',
        'zip_code' => '88000-000',
        'city' => 'Cidade Ficticia',
        'state' => 'sc',
    ];
}

function pagInput(int $biz, int $contactId, array $meta = []): EmitirCobrancaInput
{
    return new EmitirCobrancaInput(
        businessId: $biz,
        contactId: $contactId,
        valorCentavos: 12345,
        vencimento: new DateTimeImmutable('+10 days'),
        descricao: 'Teste pagador',
        idempotencyKey: 'zz-pag-'.uniqid(),
        meta: array_merge(['payer_name' => 'Digitado na tela'], $meta),
    );
}

function pagCredencialBb(int $biz): PaymentGatewayCredential
{
    return PaymentGatewayCredential::query()->create([
        'business_id' => $biz, 'gateway_key' => 'bb_cnab', 'ambiente' => 'sandbox', 'ativo' => true,
        'nome_display' => 'ZZ pagador bb_cnab',
        'config_json' => [
            'agencia' => '1234', 'conta' => '12345678', 'convenio' => '1234567', 'carteira' => '17',
            'variacao_carteira' => '019', 'cedente_nome' => 'Empresa Ficticia',
            'cedente_documento' => '00000000000191', // pii-allowlist — fixture
            'cedente_endereco' => 'Rua Ficticia, 1', 'cedente_cep' => '88000000', 'cedente_uf' => 'SC', 'cedente_cidade' => 'Cidade',
        ],
    ]);
}

it('UC-COB-19 · completa CPF/CNPJ e endereço pelo cadastro do cliente, sem trocar o que veio da tela', function () {
    $contato = pagContato($this->bizId, $this->userId, pagEnderecoCompleto());

    $meta = PagadorDoBoleto::completar(pagInput($this->bizId, $contato))->meta;

    expect($meta['payer_name'])->toBe('Digitado na tela')
        ->and($meta['payer_cpf_cnpj'])->toBe('00000000000191') // pii-allowlist — fixture
        ->and($meta['payer_address'])->toBe('Rua Ficticia, 12')
        ->and($meta['payer_district'])->toBe('Centro')
        ->and($meta['payer_cep'])->toBe('88000000')
        ->and($meta['payer_city'])->toBe('Cidade Ficticia')
        ->and($meta['payer_uf'])->toBe('SC');

    // Passa na conferência do driver que registra o pagador no banco.
    PagadorDoBoleto::exigir(PagadorDoBoleto::completar(pagInput($this->bizId, $contato)), new BBCnabDriver());
});

it('UC-COB-19 · Tier 0: cadastro de cliente de OUTRA empresa não preenche nada', function () {
    $alheio = pagContato($this->outroBiz, $this->userId, pagEnderecoCompleto());

    $meta = PagadorDoBoleto::completar(pagInput($this->bizId, $alheio))->meta;

    expect($meta)->not->toHaveKey('payer_cpf_cnpj')
        ->and($meta)->not->toHaveKey('payer_address');
    expect(fn () => PagadorDoBoleto::exigir(PagadorDoBoleto::completar(pagInput($this->bizId, $alheio)), new BBCnabDriver()))
        ->toThrow(InvalidPayerException::class);
});

it('UC-COB-19 · sem CPF/CNPJ e endereço o boleto não sai, nenhuma cobrança é gravada, e a mensagem diz o que completar', function () {
    $semCadastro = pagContato($this->bizId, $this->userId);
    $cred = pagCredencialBb($this->bizId);
    $antes = Cobranca::query()->withoutGlobalScopes()->where('business_id', $this->bizId)->count(); // SUPERADMIN: contagem do tenant de teste

    $erro = null;
    try {
        (new PaymentGatewayService())->comCredencial($cred)->emitirBoleto(pagInput($this->bizId, $semCadastro));
    } catch (InvalidPayerException $e) {
        $erro = $e->getMessage();
    }

    expect($erro)->toBe('Para emitir o boleto, complete no cadastro do cliente: CPF ou CNPJ, endereço, CEP, cidade, UF.');
    expect(Cobranca::query()->withoutGlobalScopes()->where('business_id', $this->bizId)->count())->toBe($antes); // SUPERADMIN: contagem do tenant de teste
});

it('UC-COB-19 · documento todo igual (00000000000) não conta como CPF', function () {
    $contato = pagContato($this->bizId, $this->userId, array_merge(pagEnderecoCompleto(), ['tax_number' => null]));

    expect(fn () => PagadorDoBoleto::exigir(
        PagadorDoBoleto::completar(pagInput($this->bizId, $contato, ['payer_cpf_cnpj' => '000.000.000-00'])), // pii-allowlist — fixture
        new BBCnabDriver(),
    ))->toThrow(InvalidPayerException::class, 'CPF ou CNPJ');
});

it('UC-COB-19 · driver que não registra endereço (Asaas) segue sem esta conferência', function () {
    $semCadastro = pagContato($this->bizId, $this->userId);

    PagadorDoBoleto::exigir(PagadorDoBoleto::completar(pagInput($this->bizId, $semCadastro)), app(AsaasDriver::class));

    expect(true)->toBeTrue();
});

it('UC-COB-19 · com cadastro completo o boleto BB sai com o pagador real na cobrança', function () {
    $contato = pagContato($this->bizId, $this->userId, pagEnderecoCompleto());
    $cred = pagCredencialBb($this->bizId);

    $res = (new PaymentGatewayService())->comCredencial($cred)->emitirBoleto(pagInput($this->bizId, $contato));

    $cob = Cobranca::query()->withoutGlobalScopes()->find($res->cobrancaId); // SUPERADMIN: leitura do tenant de teste
    expect((int) $cob->business_id)->toBe($this->bizId)
        ->and($cob->payer_cpf_cnpj)->toBe('00000000000191'); // pii-allowlist — fixture
});

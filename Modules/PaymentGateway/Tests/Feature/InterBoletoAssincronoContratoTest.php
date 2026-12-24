<?php
// @covers-us US-RECURRINGBILLING-003

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Events\CobrancaEmitida;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\PaymentGatewayService;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * O boleto da mensalidade pelo Inter — UC-RBFAT-24..26 e 31
 * (resources/js/Pages/RecurringBilling/Faturas/Index.casos.md).
 *
 * A API Cobrança v3 é assíncrona: o POST devolve só `codigoSolicitacao` (36 posições); linha, Pix e
 * nosso número vêm do GET. O banco daqui é o `Http::fake`, com esse formato.
 *
 * VALOR (regra mestre), dois caminhos: boleto de 149,90 (14.990 centavos) pago com juros por 151,40.
 * (a) a cobrança grava 15.140; (b) o `CobrancaPaga` leva os mesmos 15.140 = 151 × 100 + 40.
 *
 * Tenant 98 × 99 (ADR 0358). ⚠️ SKIP em SQLite: leia assertions (LC-13).
 */
const INTER_CODIGO = '183e982a-34e5-4bc0-9643-def5432a1b2c';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Usa o schema MySQL semeado (cobrancas/payment_gateway_credentials).');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    session(['business.id' => $this->b98, 'user.business_id' => $this->b98]);
    Sleep::fake();
    Event::fake([CobrancaPaga::class, CobrancaEmitida::class]);
    config(['fiscal.boleto_fatura_recorrente_business_ids' => []]);

    $this->credencial = function (int $biz): PaymentGatewayCredential {
        DB::table('payment_gateway_credentials')->where('business_id', $biz)->where('gateway_key', 'inter')->update(['ativo' => false]);

        return PaymentGatewayCredential::withoutGlobalScopes()->updateOrCreate(
            ['business_id' => $biz, 'gateway_key' => 'inter', 'ambiente' => 'sandbox'],
            ['ativo' => true, 'nome_display' => 'ZZ inter v3', 'config_json' => ['client_id' => 'fake', 'client_secret' => 'fake']],
        );
    };

    $this->boleto = fn (PaymentGatewayCredential $cred, string $codigo, array $extra = []): Cobranca => Cobranca::withoutGlobalScopes()->findOrFail(
        DB::table('cobrancas')->insertGetId(array_merge([
            'business_id' => $cred->business_id, 'payment_gateway_credential_id' => $cred->id, 'gateway_external_id' => $codigo,
            'tipo' => 'boleto', 'status' => 'emitida', 'valor_centavos' => 14990, 'vencimento' => '2027-01-10',
            'descricao' => 'ZZ mensalidade', 'origem_type' => 'invoice', 'origem_id' => 990001,
            'idempotency_key' => uniqid('zz-inter-', true), 'created_at' => now(), 'updated_at' => now(),
        ], $extra))
    );

    // O banco: responde o detalhe por código; o que não está na lista ainda está em processamento.
    $this->consultas = new ArrayObject();
    $this->noBanco = function (array $detalhes): void {
        $consultas = $this->consultas;
        Http::fake(function (HttpRequest $req) use ($detalhes, $consultas) {
            $url = $req->url();
            if (str_contains($url, '/oauth/')) {
                return Http::response(['access_token' => 'fake', 'expires_in' => 3600], 200);
            }
            if ($req->method() === 'POST') {
                return Http::response(['codigoSolicitacao' => INTER_CODIGO], 200);
            }
            if (str_contains($url, 'situacao=RECEBIDO')) {
                return Http::response(['totalPaginas' => 1, 'cobrancas' => array_values($detalhes)], 200);
            }
            $codigo = basename((string) parse_url($url, PHP_URL_PATH));
            $consultas->append($codigo);

            return Http::response($detalhes[$codigo] ?? ['cobranca' => ['codigoSolicitacao' => $codigo, 'situacao' => 'EM_PROCESSAMENTO']], 200);
        });
    };
    $this->detalhe = fn (string $codigo, string $situacao, array $cobranca = []): array => [
        'cobranca' => array_merge(['codigoSolicitacao' => $codigo, 'seuNumero' => 'rbinvoice-990', 'situacao' => $situacao,
            'valorNominal' => '149.90', 'dataSituacao' => '2027-01-08', 'pagador' => ['nome' => 'Pagador Ficticio']], $cobranca),
        'boleto' => ['nossoNumero' => '90000000001', 'codigoBarras' => '07791000000000149900001', 'linhaDigitavel' => '07790001161234567890'],
        'pix' => ['txid' => 'zztxid', 'pixCopiaECola' => '00020126-pix-ficticio'],
    ];
    $this->emitir = fn (PaymentGatewayCredential $cred) => (new PaymentGatewayService())->comCredencial($cred)->emitirBoleto(new EmitirCobrancaInput(
        businessId: $this->b98,
        contactId: (int) DB::table('contacts')->insertGetId(['business_id' => $this->b98, 'type' => 'customer', 'name' => 'ZZ inter v3',
            'mobile' => '0', 'created_by' => (int) DB::table('business')->where('id', $this->b98)->value('owner_id'), 'created_at' => now(), 'updated_at' => now()]),
        valorCentavos: 14990, vencimento: new DateTimeImmutable('+5 days'), descricao: 'Fatura ZZ', idempotencyKey: uniqid('zz-v3-', true),
        meta: ['payer_name' => 'Pagador Ficticio', 'payer_cpf_cnpj' => '00000000191', // pii-allowlist — fixture
            'payer_address' => 'Rua Ficticia, 2', 'payer_cep' => '88000000', 'payer_uf' => 'SC', 'payer_city' => 'Cidade'],
    ));
});

it('UC-RBFAT-24 a emissão espera o banco e já grava linha, Pix e nosso número', function () {
    $cred = ($this->credencial)($this->b98);
    ($this->noBanco)([INTER_CODIGO => ($this->detalhe)(INTER_CODIGO, 'A_RECEBER')]);

    $cob = Cobranca::withoutGlobalScopes()->findOrFail((($this->emitir)($cred))->cobrancaId);

    expect($cob->status)->toBe('emitida')
        ->and($cob->gateway_external_id)->toBe(INTER_CODIGO)
        ->and($cob->linha_digitavel)->toBe('07790001161234567890')
        ->and($cob->pix_emv)->toBe('00020126-pix-ficticio')
        ->and($cob->nosso_numero)->toBe('90000000001');
});

it('UC-RBFAT-24 banco ainda processando ou sem resposta: a emissão vale, sem dado inventado, e a conferência completa depois', function () {
    $cred = ($this->credencial)($this->b98);
    ($this->noBanco)([]);

    $cob = Cobranca::withoutGlobalScopes()->findOrFail((($this->emitir)($cred))->cobrancaId);
    expect($cob->status)->toBe('emitida')
        ->and($cob->gateway_external_id)->toBe(INTER_CODIGO)
        ->and($cob->linha_digitavel)->toBeNull()
        ->and($cob->nosso_numero)->toBeNull()
        ->and(count($this->consultas))->toBe(3);

    Http::swap(new \Illuminate\Http\Client\Factory());
    ($this->noBanco)([INTER_CODIGO => ($this->detalhe)(INTER_CODIGO, 'A_RECEBER')]);
    expect(Artisan::call('paymentgateway:inter-conferir-boletos', ['--business' => (string) $this->b98, '--dry-run' => true]))->toBe(0)
        ->and($cob->fresh()->linha_digitavel)->toBeNull();
    expect(Artisan::call('paymentgateway:inter-conferir-boletos', ['--business' => (string) $this->b98]))->toBe(0);

    expect($cob->fresh()->linha_digitavel)->toBe('07790001161234567890')
        ->and($cob->fresh()->pix_emv)->toBe('00020126-pix-ficticio')
        ->and($cob->fresh()->status)->toBe('emitida');
    Event::assertNotDispatched(CobrancaPaga::class);
});

it('UC-RBFAT-25 [V0] boleto pago no banco vira pago uma vez, com o valor e a data do banco; cancelado no banco sai de circulação', function () {
    $cred = ($this->credencial)($this->b98);
    $pago = ($this->boleto)($cred, 'zz-pago', ['status' => 'vencida']);
    $aberto = ($this->boleto)($cred, 'zz-aberto', ['linha_digitavel' => 'linha-que-ja-tinha']);
    $expirado = ($this->boleto)($cred, 'zz-expirado');
    $naoSaiu = ($this->boleto)($cred, 'zz-falha');
    ($this->noBanco)([
        'zz-pago' => ($this->detalhe)('zz-pago', 'RECEBIDO', ['valorTotalRecebido' => '151.40']),
        'zz-aberto' => ($this->detalhe)('zz-aberto', 'A_RECEBER'),
        'zz-expirado' => ($this->detalhe)('zz-expirado', 'EXPIRADO'),
        'zz-falha' => ($this->detalhe)('zz-falha', 'FALHA_EMISSAO'),
    ]);

    Artisan::call('paymentgateway:inter-conferir-boletos', ['--business' => (string) $this->b98]);
    Artisan::call('paymentgateway:inter-conferir-boletos', ['--business' => (string) $this->b98]);

    expect($pago->fresh()->status)->toBe('paga')
        ->and((int) $pago->fresh()->valor_pago_centavos)->toBe(151 * 100 + 40)
        ->and($pago->fresh()->paga_em->format('Y-m-d'))->toBe('2027-01-08')
        ->and($pago->fresh()->forma_pagamento)->toBe('boleto')
        ->and($aberto->fresh()->status)->toBe('emitida')
        ->and($aberto->fresh()->paga_em)->toBeNull()
        ->and($aberto->fresh()->linha_digitavel)->toBe('linha-que-ja-tinha')
        ->and($expirado->fresh()->status)->toBe('cancelada')
        ->and($naoSaiu->fresh()->status)->toBe('erro');
    Event::assertDispatchedTimes(CobrancaPaga::class, 1);
    Event::assertDispatched(CobrancaPaga::class, fn (CobrancaPaga $e) => $e->cobrancaId === (int) $pago->id && $e->valorPagoCentavos === 15140);
});

it('UC-RBFAT-25 [T0] sem empresa na lista não consulta o banco, e só confere a empresa ligada', function () {
    $meu = ($this->boleto)(($this->credencial)($this->b98), 'zz-meu');
    $vizinho = ($this->boleto)(($this->credencial)($this->b99), 'zz-vizinho');
    ($this->noBanco)([
        'zz-meu' => ($this->detalhe)('zz-meu', 'RECEBIDO', ['valorTotalRecebido' => '149.90']),
        'zz-vizinho' => ($this->detalhe)('zz-vizinho', 'RECEBIDO', ['valorTotalRecebido' => '149.90']),
    ]);

    expect(Artisan::call('paymentgateway:inter-conferir-boletos'))->toBe(0)
        ->and(count($this->consultas))->toBe(0);

    config(['fiscal.boleto_fatura_recorrente_business_ids' => [$this->b98]]);
    Artisan::call('paymentgateway:inter-conferir-boletos');

    expect($meu->fresh()->status)->toBe('paga')
        ->and($vizinho->fresh()->status)->toBe('emitida');
});

it('UC-RBFAT-26 [V0] duas empresas na mesma conta do Inter: o boleto que o oimpresso emitiu por uma não vira receita da outra', function () {
    ($this->credencial)($this->b98);
    ($this->boleto)(($this->credencial)($this->b99), 'zz-da-99');
    ($this->noBanco)([
        ($this->detalhe)('zz-da-99', 'RECEBIDO', ['valorTotalRecebido' => '149.90']),
        ($this->detalhe)('zz-do-legado', 'RECEBIDO', ['valorTotalRecebido' => '149.90']),
    ]);

    expect(Artisan::call('paymentgateway:inter-importar-recebimentos', ['--business' => (string) $this->b98, '--days' => 15]))->toBe(0);

    $importados = fn (string $ref) => DB::table('fin_titulos')->where('business_id', $this->b98)->where('metadata->inter_ref', $ref)->count();
    expect($importados('zz-da-99'))->toBe(0)
        ->and($importados('zz-do-legado'))->toBe(1);
});

it('UC-RBFAT-31 [V0] o aviso do Inter acha a cobrança pelo código da solicitação; pelo nosso número só quando é uma; nunca a de outra empresa', function () {
    $cred = ($this->credencial)($this->b98);
    $cred99 = ($this->credencial)($this->b99);
    $nova = ($this->boleto)($cred, INTER_CODIGO, ['nosso_numero' => '90000000001']);
    $antiga = ($this->boleto)($cred, '90000000002');
    ($this->boleto)($cred, 'zz-rep-1', ['nosso_numero' => '90000000003']);
    ($this->boleto)($cred, 'zz-rep-2', ['nosso_numero' => '90000000003']);
    $resolver = app(\Modules\PaymentGateway\Services\Webhook\CobrancaWebhookResolver::class);
    $acha = fn (array $aviso, int $biz, $c) => $resolver->resolve($biz, 'inter', $aviso, $c)?->id;

    // A v3 manda uma lista.
    $aviso = [['codigoSolicitacao' => INTER_CODIGO, 'nossoNumero' => '90000000001', 'situacao' => 'RECEBIDO']];
    expect($acha($aviso, $this->b98, $cred))->toBe($nova->id)
        ->and($acha(['codigoSolicitacao' => 'zz-desconhecido', 'nossoNumero' => '90000000002'], $this->b98, $cred))->toBe($antiga->id)
        ->and($acha(['nossoNumero' => '90000000001'], $this->b98, $cred))->toBe($nova->id)
        ->and($acha(['nossoNumero' => '90000000003'], $this->b98, $cred))->toBeNull()
        ->and($acha($aviso, $this->b99, $cred99))->toBeNull();
});

it('UC-RBFAT-31 sem chave, a conferência automática não roda; com a de todas, entra quem tem boleto do Inter em aberto', function () {
    $cred = ($this->credencial)($this->b98);
    ($this->credencial)($this->b99); // credencial sem boleto em aberto
    DB::table('cobrancas')->where('business_id', $this->b99)->update(['status' => 'cancelada']);
    ($this->boleto)($cred, 'zz-aberto-todas', ['origem_type' => 'sale']);
    $empresas = fn () => \Modules\PaymentGateway\Console\Commands\InterConferirBoletosCommand::empresas();

    expect(config('paymentgateway.inter_conferir_todas'))->toBeFalse()
        ->and($empresas())->toBe([]);
    config(['paymentgateway.inter_conferir_todas' => true]);
    expect($empresas())->toContain($this->b98)->not->toContain($this->b99);
});

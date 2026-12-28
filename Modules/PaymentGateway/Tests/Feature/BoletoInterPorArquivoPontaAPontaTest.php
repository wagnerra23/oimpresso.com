<?php
// @covers-us US-PG-016

declare(strict_types=1);

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Events\CobrancaEmitida;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Events\RetornoCnabAplicado;
use Modules\PaymentGateway\Exceptions\GatewayUnavailableException;
use Modules\PaymentGateway\Http\Controllers\Settings\InterRemessaController;
use Modules\PaymentGateway\Jobs\CnabRetornoProcessor;
use Modules\PaymentGateway\Models\CnabRetornoUpload;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Cnab\CnabRetornoLeitura;
use Modules\PaymentGateway\Services\Cnab\Inter\InterLoteRemessa;
use Modules\PaymentGateway\Services\Cnab\Inter\InterPassoDoDia;
use Modules\PaymentGateway\Services\Cnab\RetornoDoDia;
use Modules\PaymentGateway\Services\PaymentGatewayService;

uses(Tests\TestCase::class);

/**
 * Boleto do Inter por arquivo (CNAB 400, carteira 112), de ponta a ponta — [W] 2026-12-24.
 * Contrato: Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/CnabRetorno.casos.md (UC-PGCNAB-13..20, 22 e 24).
 *
 * As posições vêm do manual do banco (CNAB 400 Inter, versão 2.2, 26/08/2024): remessa 4.1, 4.2 e 4.5, retorno 5.1 e
 * 5.2, código de barras 7. O retorno do teste devolve o que a própria remessa mandou, como o banco faz. Nenhum banco
 * é chamado. Valores e pessoas fictícios. Tenant 98, vizinho 99 (ADR 0358), transação desfeita.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Usa o schema MySQL semeado (cobrancas).');
    }
    DB::beginTransaction();
    $this->bizA = (int) $this->seededTenant()->id;
    $this->bizB = (int) $this->seededSupportClientTenant()->id;
    session(['business.id' => $this->bizA, 'user.business_id' => $this->bizA]);
    Storage::fake('local');
    Carbon::setTestNow('2031-03-01 10:00:00');
    Event::fake([CobrancaEmitida::class, CobrancaPaga::class, RetornoCnabAplicado::class]);

    $this->cred = ipaCredencial($this->bizA);
});

afterEach(function () {
    Carbon::setTestNow();
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
});

function ipaCredencial(int $biz, array $config = []): PaymentGatewayCredential
{
    return PaymentGatewayCredential::withoutGlobalScopes()->create([
        'business_id' => $biz, 'gateway_key' => 'inter_cnab', 'ambiente' => 'production', 'ativo' => true,
        'nome_display' => 'ZZ Inter por arquivo',
        'config_json' => $config + ['conta' => '1234567', 'conta_dv' => '8', 'cedente_nome' => 'Empresa Fictícia',
            'cedente_documento' => '00000000000191'], // pii-allowlist — fixture
    ]);
}

function ipaEmitir(PaymentGatewayCredential $cred, int $centavos = 31245, string $venc = '2031-03-10', array $extra = []): Cobranca
{
    $id = (new PaymentGatewayService())->comCredencial($cred)->emitirBoleto(new EmitirCobrancaInput(
        businessId: (int) $cred->business_id, contactId: 0, valorCentavos: $centavos,
        vencimento: new DateTimeImmutable($venc), descricao: 'Mensalidade março', idempotencyKey: 'zz-ipa-'.uniqid('', true),
        origemType: 'avulsa', origemId: null, multa: $extra['multa'] ?? [], juros: $extra['juros'] ?? [],
        meta: [
            'payer_name' => 'Padaria São João', 'payer_cpf_cnpj' => '00000000191', // pii-allowlist — fixture
            'payer_address' => 'Rua Fictícia, 2', 'payer_cep' => '88000-000', 'payer_uf' => 'SC', 'payer_city' => 'Cidade',
        ],
    ))->cobrancaId;

    return Cobranca::withoutGlobalScopes()->findOrFail($id);
}

/** @return list<string> linhas do arquivo de envio */
function ipaLinhas(array $lote): array
{
    return explode("\r\n", rtrim(Storage::disk('local')->get($lote['path'])));
}

/** Posições do manual, a partir de 1. */
function ipaCampo(string $linha, int $de, int $ate): string
{
    return substr($linha, $de - 1, $ate - $de + 1);
}

function ipaMonta(array $campos): string
{
    $l = str_repeat(' ', 400);
    foreach ($campos as $de => $v) {
        $l = substr_replace($l, $v, $de - 1, strlen($v));
    }

    return $l;
}

/**
 * O que o banco devolve de uma linha da remessa.
 *
 * @param  array{nosso?: string, pago?: int, motivo?: string, operacao?: string, valor?: string}  $x
 */
function ipaVolta(string $enviada, string $ocorrencia, array $x = []): string
{
    $nosso = $x['nosso'] ?? '00000000000';

    return ipaMonta([
        1 => '1', 2 => '02', 4 => '00000000000191', 18 => '000', 21 => '1120001', 28 => ipaCampo($enviada, 28, 37),
        38 => ipaCampo($enviada, 38, 62), 63 => '00000000', 71 => $nosso, 87 => '112', 90 => $ocorrencia, 92 => '020331',
        98 => ipaCampo($enviada, 111, 120), 108 => $nosso, 119 => ipaCampo($enviada, 121, 126),
        125 => $x['valor'] ?? ipaCampo($enviada, 127, 139), 138 => '077', 141 => '0001', 145 => '01',
        160 => str_pad((string) ($x['pago'] ?? 0), 13, '0', STR_PAD_LEFT), 173 => isset($x['pago']) ? '030331' : '000000',
        241 => $x['motivo'] ?? '', 381 => $x['operacao'] ?? '0000001234567',
    ]);
}

/** @param  list<string>  $linhas */
function ipaLer(PaymentGatewayCredential $cred, array $linhas, string $gravadoEm = '010331'): CnabRetornoUpload
{
    $path = "cnab-retornos/biz-{$cred->business_id}/cred-{$cred->id}/".uniqid().'.ret';
    Storage::disk('local')->put($path, implode("\r\n", [
        ipaMonta([1 => '02RETORNO01COBRANCA', 47 => 'EMPRESA FICTICIA', 77 => '077INTER', 95 => $gravadoEm, 395 => '000001']),
        ...$linhas,
        ipaMonta([1 => '9201077', 18 => '00000001', 58 => str_repeat('0', 17), 87 => '00000', 116 => str_repeat('0', 17), 395 => '000099']),
    ])."\r\n");
    $upload = CnabRetornoUpload::withoutGlobalScopes()->create(['business_id' => $cred->business_id, 'payment_gateway_credential_id' => $cred->id,
        'arquivo_path' => $path, 'arquivo_nome_original' => 'CI400.RET', 'arquivo_tamanho_bytes' => 1]);
    (new CnabRetornoProcessor(credentialId: (int) $cred->id, arquivoRetornoPath: $path, uploadId: (int) $upload->id))->handle();

    return $upload->fresh();
}

it('UC-PGCNAB-13 · o boleto do Inter por arquivo nasce sem linha digitável e o lote sai num arquivo só, no layout do manual', function () {
    $a = ipaEmitir($this->cred, 31245, '2031-03-10', ['multa' => ['percentual' => 2.0], 'juros' => ['percentual' => 1.0]]);
    $b = ipaEmitir($this->cred, 45000);
    expect($a->status)->toBe('emitida')->and($a->linha_digitavel)->toBeNull()->and($a->nosso_numero)->toBeNull();

    $lote = app(InterLoteRemessa::class)->gerar($this->cred);
    expect($lote['nome'])->toBe('CI400_001_0000001.REM')
        ->and([$lote['boletos'], $lote['baixas'], $lote['total_centavos']])->toBe([2, 0, 76245]);

    $linhas = ipaLinhas($lote);
    expect($linhas)->toHaveCount(4);
    foreach ($linhas as $i => $l) {
        expect(strlen($l))->toBe(400)->and(ipaCampo($l, 395, 400))->toBe(str_pad((string) ($i + 1), 6, '0', STR_PAD_LEFT));
        expect($l)->toMatch('/^[\x20-\x7E]+$/')->and($l)->toBe(strtoupper($l));
    }
    expect(ipaCampo($linhas[0], 1, 26))->toBe('01REMESSA01COBRANCA       ')
        ->and(ipaCampo($linhas[0], 77, 79))->toBe('077')
        ->and(ipaCampo($linhas[0], 95, 100))->toBe('010331')
        ->and(ipaCampo($linhas[0], 101, 110))->toBe(str_repeat(' ', 10))
        ->and(ipaCampo($linhas[0], 111, 117))->toBe('0000001');

    $l = $linhas[1];
    expect(ipaCampo($l, 21, 37))->toBe('11200010012345678')           // carteira, agência, conta e dígito
        ->and(ipaCampo($l, 38, 62))->toBe($a->gateway_external_id)     // controle, volta igual no retorno
        ->and(ipaCampo($l, 66, 89))->toBe('2'.str_repeat('0', 13).'0200'.'110331')
        ->and(ipaCampo($l, 90, 100))->toBe(str_repeat('0', 11))        // carteira 112: o banco dá o nosso número
        ->and(ipaCampo($l, 109, 110))->toBe('01')
        ->and(trim(ipaCampo($l, 111, 120)))->toBe('OI'.$a->id)
        ->and(ipaCampo($l, 121, 126))->toBe('100331')
        ->and(ipaCampo($l, 127, 139))->toBe('0000000031245')           // 312,45
        ->and(ipaCampo($l, 140, 141))->toBe('60')
        ->and(ipaCampo($l, 148, 156))->toBe('01N      ')               // data de emissão em branco
        ->and(ipaCampo($l, 160, 183))->toBe('2'.str_repeat('0', 13).'0100'.'110331')
        ->and(ipaCampo($l, 221, 236))->toBe('0100000000000191')
        ->and(trim(ipaCampo($l, 237, 276)))->toBe('PADARIA SAO JOAO')
        ->and(ipaCampo($l, 315, 324))->toBe('SC88000000');
    expect(ipaCampo($linhas[3], 1, 7))->toBe('9000002');               // quantidade de boletos

    // Cada boleto vai num arquivo só; o próximo leva só o que é novo, com o número seguinte.
    expect(app(InterLoteRemessa::class)->gerar($this->cred))->toBeNull();
    ipaEmitir($this->cred);
    expect(app(InterLoteRemessa::class)->gerar($this->cred))->toMatchArray(['nome' => 'CI400_001_0000002.REM', 'boletos' => 1]);
    expect($b->fresh()->payload_gateway['arquivo_numero'])->toBe(1);
});

it('UC-PGCNAB-14 · o retorno de entrada grava nosso número, linha digitável e PDF, e só aí avisa que há boleto para mandar', function () {
    $c = ipaEmitir($this->cred);
    $enviada = ipaLinhas(app(InterLoteRemessa::class)->gerar($this->cred))[1];
    Event::assertDispatchedTimes(CobrancaEmitida::class, 1); // o da emissão, que o envio ao cliente ignora sem linha

    $volta = ipaVolta($enviada, '02', ['nosso' => '00712345678']);
    $u = ipaLer($this->cred, [$volta]);
    expect($u->errosArray())->toBe([])->and($u->qtd_registrada)->toBe(1);

    $c->refresh();
    $barras = (string) $c->codigo_barras;
    // Manual, item 7: banco, moeda, dígito, fator, valor e campo livre (agência, carteira, operação, nosso número).
    expect($c->status)->toBe('emitida')->and($c->nosso_numero)->toBe('00712345678')
        ->and(strlen($barras))->toBe(44)
        ->and(substr($barras, 0, 4))->toBe('0779')
        ->and(substr($barras, 5, 4))->toBe((string) (1000 + (int) (new DateTimeImmutable('2025-02-22'))->diff(new DateTimeImmutable('2031-03-10'))->days))
        ->and(substr($barras, 9, 10))->toBe('0000031245')
        ->and(substr($barras, 19))->toBe('0001'.'112'.'1234567'.'00712345678');
    $soma = 0;
    foreach (array_reverse(str_split(substr($barras, 0, 4).substr($barras, 5))) as $i => $d) {
        $soma += (int) $d * (2 + $i % 8);
    }
    $resto = $soma % 11;
    expect((int) $barras[4])->toBe(in_array($resto, [0, 1, 10], true) ? 1 : 11 - $resto);
    expect(preg_replace('/\D/', '', (string) $c->linha_digitavel))->toHaveLength(47)
        ->and(substr((string) preg_replace('/\D/', '', (string) $c->linha_digitavel), -14))->toBe(substr($barras, 5, 14));
    expect($c->payload_gateway)->not->toHaveKey('boleto_pdf_erro');
    expect(substr((string) Storage::disk('local')->get($c->payload_gateway['boleto_pdf_path']), 0, 4))->toBe('%PDF');
    Event::assertDispatchedTimes(CobrancaEmitida::class, 2);
    Event::assertDispatched(RetornoCnabAplicado::class, fn ($e) => $e->businessId === $this->bizA && $e->credentialId === (int) $this->cred->id);

    // O banco repete o boleto em aberto no arquivo seguinte: nada muda e nada sai de novo.
    ipaLer($this->cred, [$volta]);
    Event::assertDispatchedTimes(CobrancaEmitida::class, 2);
});

it('UC-PGCNAB-15 · `💰` o retorno de pagamento dá a baixa pelo valor do arquivo, mesmo sem a entrada ter sido lida', function () {
    $lida = ipaEmitir($this->cred);
    $direta = ipaEmitir($this->cred, 45000);
    [, $l1, $l2] = ipaLinhas(app(InterLoteRemessa::class)->gerar($this->cred));
    ipaLer($this->cred, [ipaVolta($l1, '02', ['nosso' => '00712345678'])]);

    $u = ipaLer($this->cred, [
        ipaVolta($l1, '06', ['nosso' => '00712345678', 'pago' => 31245]),
        ipaVolta($l2, '06', ['nosso' => '00712345686', 'pago' => 45000]),
    ]);

    expect($u->qtd_paga)->toBe(2)->and($u->errosArray())->toBe([]);
    foreach ([[$lida, 31245], [$direta, 45000]] as [$c, $pago]) {
        $c->refresh();
        expect($c->status)->toBe('paga')->and($c->valor_pago_centavos)->toBe($pago)->and($c->paga_em->toDateString())->toBe('2031-03-03');
        Event::assertDispatched(CobrancaPaga::class, fn (CobrancaPaga $e) => $e->cobrancaId === (int) $c->id);
    }
    Event::assertDispatchedTimes(CobrancaPaga::class, 2);
    expect($direta->nosso_numero)->toBe('00712345686');
});

it('UC-PGCNAB-16 · recusa do banco, valor trocado ou operação faltando: nenhum vira boleto pagável, e o motivo aparece', function () {
    $recusado = ipaEmitir($this->cred);
    $trocado = ipaEmitir($this->cred, 45000);
    $semOperacao = ipaEmitir($this->cred, 50000);
    [, $l1, $l2, $l3] = ipaLinhas(app(InterLoteRemessa::class)->gerar($this->cred));
    $linhas = [
        ipaVolta($l1, '03', ['motivo' => 'CEP DO PAGADOR INVALIDO']),
        ipaVolta($l2, '02', ['nosso' => '00712345678', 'valor' => '0000000045001']),
        ipaVolta($l3, '02', ['nosso' => '00712345686', 'operacao' => str_repeat(' ', 14)]),
    ];

    $path = 'cnab-retornos/previa.ret';
    Storage::disk('local')->put($path, implode("\r\n", [ipaMonta([1 => '02RETORNO01COBRANCA', 77 => '077INTER', 95 => '010331']), $linhas[0], ipaMonta([1 => '9201077', 18 => '00000001', 116 => str_repeat('0', 17)])])."\r\n");
    $previa = (new CnabRetornoLeitura())->previa($this->cred, $path);
    expect($previa['totais']['recusada'])->toBe(1)->and($previa['linhas'][0]['erro'])->toContain('CEP DO PAGADOR INVALIDO');
    expect($recusado->fresh()->status)->toBe('emitida'); // a prévia não grava

    $erros = implode("\n", ipaLer($this->cred, $linhas)->errosArray());
    expect($erros)->toContain('CEP DO PAGADOR INVALIDO')->toContain('outro valor ou vencimento')->toContain('número da operação');
    expect($recusado->fresh()->status)->toBe('erro')
        ->and($recusado->fresh()->payload_gateway['recusa']['motivo'])->toContain('CEP DO PAGADOR INVALIDO')
        ->and($trocado->fresh()->linha_digitavel)->toBeNull()
        ->and($semOperacao->fresh()->linha_digitavel)->toBeNull();
    Event::assertDispatchedTimes(CobrancaEmitida::class, 3); // só os das três emissões
});

it('UC-PGCNAB-17 · cancelar tira da fila, espera o retorno ou pede a baixa no próximo arquivo', function () {
    $gateway = fn () => (new PaymentGatewayService())->comCredencial($this->cred);
    $naFila = ipaEmitir($this->cred);
    $gateway()->cancelar($naFila, 'desistiu');
    expect($naFila->fresh()->status)->toBe('cancelada')->and(app(InterLoteRemessa::class)->gerar($this->cred))->toBeNull();

    $c = ipaEmitir($this->cred);
    $enviada = ipaLinhas(app(InterLoteRemessa::class)->gerar($this->cred))[1];
    expect(fn () => $gateway()->cancelar($c->fresh(), 'cedo demais'))->toThrow(GatewayUnavailableException::class);
    expect($c->fresh()->status)->toBe('emitida');

    ipaLer($this->cred, [ipaVolta($enviada, '02', ['nosso' => '00712345678'])]);
    $gateway()->cancelar($c->fresh(), 'valor errado');
    $lote = app(InterLoteRemessa::class)->gerar($this->cred);
    expect([$lote['boletos'], $lote['baixas']])->toBe([0, 1]);
    expect(ipaCampo(ipaLinhas($lote)[1], 90, 100))->toBe('00712345678')->and(ipaCampo(ipaLinhas($lote)[1], 109, 110))->toBe('07');

    // Cancelado aqui e ainda aberto no arquivo do banco: não volta a valer.
    ipaLer($this->cred, [ipaVolta($enviada, '02', ['nosso' => '00712345678'])]);
    expect($c->fresh()->status)->toBe('cancelada');
});

it('UC-PGCNAB-18 · boleto que venceu antes de ir ao banco não entra no arquivo e volta para a fila de emissão', function () {
    $c = ipaEmitir($this->cred, 31245, '2031-03-05');
    Carbon::setTestNow('2031-03-06 09:00:00');

    expect(app(InterLoteRemessa::class)->aguardando($this->cred))->toMatchArray(['boletos' => 0, 'vencidos' => 1]);
    expect(app(InterLoteRemessa::class)->gerar($this->cred))->toBeNull();
    expect($c->fresh()->status)->toBe('erro')->and($c->fresh()->payload_gateway['recusa']['motivo'])->toContain('vencimento passou');
});

it('[T0] UC-PGCNAB-19 · lote, download e retorno são só da própria empresa', function () {
    $credB = ipaCredencial($this->bizB);
    session(['business.id' => $this->bizB, 'user.business_id' => $this->bizB]);
    $daB = ipaEmitir($credB, 99900);
    session(['business.id' => $this->bizA, 'user.business_id' => $this->bizA]);
    $daA = ipaEmitir($this->cred);

    $lote = app(InterLoteRemessa::class)->gerar($this->cred);
    expect([$lote['boletos'], $lote['total_centavos']])->toBe([1, 31245]);
    expect($daB->fresh()->payload_gateway['arquivo_situacao'])->toBe('a_enviar');

    $loteB = app(InterLoteRemessa::class)->gerar($credB);
    ipaLer($this->cred, [ipaVolta(ipaLinhas($loteB)[1], '06', ['nosso' => '00712345678', 'pago' => 99900])]);
    expect($daB->fresh()->status)->toBe('emitida')->and($daA->fresh()->status)->toBe('emitida');

    $pedir = function (int $biz, PaymentGatewayCredential $cred, string $nome) {
        $r = Illuminate\Http\Request::create('/x');
        $r->setLaravelSession(app('session.store'));
        session(['business.id' => $biz, 'user.business_id' => $biz]);

        return app(InterRemessaController::class)->baixar($r, (int) $cred->id, $nome);
    };
    expect($pedir($this->bizA, $this->cred, $lote['nome'])->getStatusCode())->toBe(200);
    expect(fn () => $pedir($this->bizA, $credB, $loteB['nome']))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);
    expect(fn () => $pedir($this->bizA, $this->cred, 'CI400_001_0000099.REM'))->toThrow(Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
});

it('UC-PGCNAB-20 · o retorno do dia só conta com arquivo gravado pelo banco hoje e lido até o fim', function () {
    $hoje = Carbon::parse('2031-03-01');
    $lido = fn () => app(RetornoDoDia::class)->lido($this->bizA, (int) $this->cred->id, $hoje);
    expect($lido())->toBeFalse();

    ipaLer($this->cred, [], '280231'); // arquivo de ontem, enviado hoje
    expect($lido())->toBeFalse();

    ipaLer($this->cred, [], '010331');
    expect($lido())->toBeTrue()
        ->and(app(RetornoDoDia::class)->lido($this->bizB, (int) $this->cred->id, $hoje))->toBeFalse()
        ->and(app(RetornoDoDia::class)->lido($this->bizA, (int) $this->cred->id, $hoje->copy()->addDay()))->toBeFalse();
});

it('UC-PGCNAB-22 · o passo do dia acompanha o boleto: enviar, confirmar, pagamentos, em dia', function () {
    $passo = fn () => app(InterPassoDoDia::class)->resumo($this->cred);
    expect($passo())->toMatchArray(['passo' => 'vazio', 'falta_retorno' => false, 'ultimo_retorno' => null]);

    ipaEmitir($this->cred);
    ipaEmitir($this->cred, 45000);
    expect($passo())->toMatchArray(['passo' => 'enviar', 'falta_retorno' => false])
        ->and($passo()['enviar'])->toMatchArray(['boletos' => 2, 'total_centavos' => 76245]);

    [, $l1, $l2] = ipaLinhas(app(InterLoteRemessa::class)->gerar($this->cred));
    expect($passo())->toMatchArray(['passo' => 'confirmar', 'confirmar' => ['boletos' => 2, 'total_centavos' => 76245]]);

    ipaLer($this->cred, [ipaVolta($l1, '02', ['nosso' => '00712345678']), ipaVolta($l2, '02', ['nosso' => '00712345686'])]);
    expect($passo())->toMatchArray(['passo' => 'em_dia', 'retorno_de_hoje' => true, 'falta_retorno' => false,
        'confirmar' => ['boletos' => 0, 'total_centavos' => 0], 'pagamentos' => ['boletos' => 2, 'total_centavos' => 76245]]);

    // No dia seguinte falta o retorno, até alguém trazer o gravado naquele dia.
    Carbon::setTestNow('2031-03-02 08:00:00');
    expect($passo())->toMatchArray(['passo' => 'pagamentos', 'falta_retorno' => true]);
    ipaLer($this->cred, [ipaVolta($l1, '06', ['nosso' => '00712345678', 'pago' => 31245])], '020331');
    expect($passo())->toMatchArray(['passo' => 'em_dia', 'falta_retorno' => false, 'pagamentos' => ['boletos' => 1, 'total_centavos' => 45000]])
        ->and($passo()['ultimo_retorno'])->toMatchArray(['qtd_paga' => 1]);
});

it('UC-PGCNAB-22 · o recusado pede correção até ter outro boleto valendo, e o vencido na fila aparece', function () {
    $passo = fn () => app(InterPassoDoDia::class)->resumo($this->cred);
    $c = ipaEmitir($this->cred);
    $c->update(['origem_type' => 'fin_titulo', 'origem_id' => 990011]);
    $enviada = ipaLinhas(app(InterLoteRemessa::class)->gerar($this->cred))[1];
    ipaLer($this->cred, [ipaVolta($enviada, '03', ['motivo' => 'CEP DO PAGADOR INVALIDO'])]);

    expect($passo()['passo'])->toBe('corrigir')->and($passo()['recusados'])->toMatchArray(['total' => 1, 'total_centavos' => 31245])
        ->and($passo()['recusados']['itens'][0])->toMatchArray(['cobranca_id' => (int) $c->id, 'cliente' => 'Padaria São João'])
        ->and($passo()['recusados']['itens'][0]['motivo'])->toContain('CEP DO PAGADOR INVALIDO');

    // Outro boleto da mesma dívida já vale: o recusado sai da lista.
    ipaEmitir($this->cred)->update(['origem_type' => 'fin_titulo', 'origem_id' => 990011]);
    expect($passo()['recusados']['total'])->toBe(0)->and($passo()['passo'])->toBe('enviar');

    Carbon::setTestNow('2031-03-11 09:00:00');
    expect($passo()['passo'])->toBe('enviar')->and($passo()['enviar'])->toMatchArray(['boletos' => 0, 'vencidos' => 1]);
});

it('[T0] UC-PGCNAB-22 · o passo do dia conta só a conta e a empresa da credencial', function () {
    $credB = ipaCredencial($this->bizB);
    session(['business.id' => $this->bizB, 'user.business_id' => $this->bizB]);
    $daB = ipaEmitir($credB, 99900);
    session(['business.id' => $this->bizA, 'user.business_id' => $this->bizA]);
    // Linha da empresa vizinha apontando, por engano, para a conta desta: a empresa também filtra.
    DB::table('cobrancas')->where('id', $daB->id)->update(['payment_gateway_credential_id' => $this->cred->id]);

    expect(app(InterPassoDoDia::class)->resumo($this->cred))->toMatchArray(['passo' => 'vazio'])
        ->and(app(InterPassoDoDia::class)->resumo($this->cred)['enviar']['boletos'])->toBe(0);
});

it('UC-PGCNAB-24 · a prévia do Inter traz o valor e o cadastro do recusado, sem gravar', function () {
    $c = ipaEmitir($this->cred);
    $contato = (int) DB::table('contacts')->where('business_id', $this->bizA)->value('id');
    $c->update(['contact_id' => $contato ?: null]);
    $enviada = ipaLinhas(app(InterLoteRemessa::class)->gerar($this->cred))[1];
    $path = 'cnab-retornos/previa-24.ret';
    Storage::disk('local')->put($path, implode("\r\n", [ipaMonta([1 => '02RETORNO01COBRANCA', 77 => '077INTER', 95 => '010331']),
        ipaVolta($enviada, '03', ['motivo' => 'CEP DO PAGADOR INVALIDO']), ipaMonta([1 => '9201077', 18 => '00000001', 116 => str_repeat('0', 17)])])."\r\n");

    $leitura = (new CnabRetornoLeitura())->previa($this->cred, $path);
    expect($leitura['linhas'][0]['valor_cobranca_centavos'])->toBeNull();
    $previa = app(InterPassoDoDia::class)->completarPrevia($this->cred, $leitura);
    expect($previa['linhas'][0])->toMatchArray(['acao' => 'recusada', 'valor_cobranca_centavos' => 31245, 'contato_id' => $contato ?: null])
        ->and($previa['totais'])->toBe($leitura['totais']);
    expect($c->fresh()->status)->toBe('emitida');
});

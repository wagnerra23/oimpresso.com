<?php

declare(strict_types=1);

use App\Contracts\Cobranca\FalhaCobranca;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Http\Controllers\ConciliacaoController;
use Modules\Financeiro\Models\Titulo;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Jobs\ConferirCobrancaDoAvisoJob;
use Modules\PaymentGateway\Models\GatewayWebhookEvent;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\CobrancaDoAppGateway;
use Modules\PaymentGateway\Services\Drivers\C6Driver;
use Modules\PaymentGateway\Services\PaymentGatewayService;
use Modules\RecurringBilling\Jobs\SyncBankStatementsJob;
use Tests\Support\WithSeededTenant;

/**
 * UC-COBJ-01..06 — a jornada inteira do boleto pela API do C6, da Cora e do Sicredi, do jeito que
 * acontece de verdade: o título gera o boleto, o cliente paga com atraso, o banco avisa, o sistema
 * confere no banco, o título é baixado e, no dia seguinte, o extrato traz o dinheiro para a
 * Conciliação. Cada banco responde no formato do próprio manual (os mesmos já provados nos testes
 * de cada driver); nada é chamado de verdade.
 *
 * Valor (regra mestre — dupla prova, números feitos à mão): título de 200,00 (20000 centavos),
 * pago com juros e multa: o banco diz que recebeu 203,50.
 *   (a) a cobrança grava 20350 centavos e a baixa do título é principal 200,00 + juros 3,50;
 *   (b) a linha do extrato que a Conciliação lê é +203,50 — o mesmo dinheiro, por outro caminho
 *       (a API de extrato), igual ao recebido da baixa (200,00 + 3,50 − 0,00).
 *
 * Tenant 98 (ADR 0358); nunca biz=4, nunca biz=1.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    foreach (['gateway_webhook_events', 'fin_extrato_lancamentos', 'fin_titulo_baixas', 'cobrancas'] as $t) {
        if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema MySQL ausente ({$t}) — roda na lane do PaymentGateway.");
        }
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }
    session(['business.id' => $this->biz]);
    // A 98 não é a dona do SaaS: o pago baixa o título que gerou o boleto.
    config(['app.saas_owner_business_id' => 1, 'financeiro.link_pagamento.enabled' => false]);
    $this->user = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant());

    // O que o banco "sabe" no momento: o fake lê daqui, o teste muda no meio da jornada.
    $this->banco = (object) ['situacao' => 'aberto', 'fora' => false, 'ext' => null];
});

/**
 * Tudo o que muda de um banco para o outro: credencial, respostas da API e o formato do aviso.
 *
 * @return array{key: string, codigo: string, config: array, emitido: callable, rotas: callable, avisar: callable}
 */
function jornadaBanco(string $banco): array
{
    $pagoEm = '2027-01-12';

    return match ($banco) {
        'c6' => [
            'key'    => 'c6',
            'codigo' => '336',
            'config' => ['client_id' => 'cid-jb', 'client_secret' => 's', 'webhook_token' => 'tok-jb'],
            'rotas'  => function (Request $r, object $b) use ($pagoEm) {
                $u = $r->url();
                if (str_contains($u, '/v1/auth/')) {
                    return Http::response(['access_token' => 'c6-tk', 'expires_in' => 600], 200);
                }
                if (str_contains($u, '/v1/statement/')) {
                    return Http::response(['entries' => [[
                        'reference' => 'jb-c6-' . $b->ext, 'created_at' => $pagoEm . 'T10:00:00', 'entry_date' => $pagoEm,
                        'amount' => '203.50', 'title' => 'Boleto recebido', 'description' => 'Liquidação de boleto',
                        'operation_type' => 'INCOMING', 'transaction_type' => 'CREDIT_BANK_SLIP_RECEIVED',
                    ]]], 200);
                }
                if ($r->method() === 'POST' && str_ends_with($u, '/v2/bank_slips')) {
                    return Http::response([
                        'id' => '01HVSBSTN8CCTCTEQT6MC7TD4B', 'external_reference_id' => $r['external_reference_id'],
                        'amount' => 200.0, 'due_date' => '2027-01-10',
                        'payment_method' => ['bank_slip' => [
                            'bar_code' => '33695969000000200000000003048720009224128213',
                            'digitable_line' => '33690.00009 03048.720001 92241.282133 5 96900000020000', 'our_number' => '0000003048',
                        ]],
                    ], 201);
                }
                if ($r->method() === 'PUT' && str_ends_with($u, '/cancel')) {
                    return Http::response(null, 204);
                }
                if ($b->fora) {
                    return Http::response(['message' => 'Service Unavailable'], 503);
                }
                if (str_contains($u, '/v2/bank_slips?')) {
                    return Http::response(['content' => [[
                        'external_reference_id' => $b->ext,
                        'payments' => [['amount' => '203.50', 'payment_date' => $pagoEm, 'payment_type' => 'BANK_SLIP', 'external_payment_id' => '01KVG41MYPFJRCJE4AVK9NCFQ1']],
                    ]]], 200);
                }
                if (str_contains($u, '/v2/bank_slips/')) {
                    return Http::response(['status' => $b->situacao === 'pago' ? 'PAID' : 'CREATED', 'due_date' => '2027-01-10', 'amount' => 200.0], 200);
                }

                return Http::response(['erro' => 'rota não simulada: ' . $u], 418);
            },
            'avisar' => fn ($t, int $biz, string $ext, string $evento) => $t->call(
                method: 'POST',
                uri: "/paymentgateway/webhooks/c6/{$biz}?token=tok-jb",
                server: ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'],
                content: json_encode([
                    'external_id' => $evento, 'date_time' => $pagoEm . 'T13:00:00Z', 'status' => 'PAID',
                    'client_id' => 'cid-jb', 'service' => 'BANK_SLIP_PIX',
                    'information' => json_encode(['id' => $evento, 'external_reference_id' => $ext, 'amount' => 999999.99]),
                ], JSON_THROW_ON_ERROR),
            ),
        ],
        'cora' => [
            'key'    => 'cora',
            'codigo' => '403',
            'config' => ['client_id' => 'int-cora-jb', 'webhook_token' => 'tok-jb'],
            'rotas'  => function (Request $r, object $b) use ($pagoEm) {
                $u = $r->url();
                if (str_ends_with($u, '/token')) {
                    return Http::response(['access_token' => 'cora-jwt', 'expires_in' => 86400, 'token_type' => 'Bearer'], 200);
                }
                if (str_contains($u, '/bank-statement/statement')) {
                    return Http::response(['start' => ['date' => '', 'balance' => 0], 'header' => [], 'end' => ['date' => '', 'balance' => 0], 'entries' => [[
                        'id' => 'ent_jb_' . $b->ext, 'type' => 'CREDIT', 'amount' => 20350, 'createdAt' => $pagoEm . 'T13:00:00+00',
                        'transaction' => ['id' => 'trx_jb_' . $b->ext, 'type' => 'BANK_SLIP', 'description' => 'Boleto recebido'],
                    ]]], 200);
                }
                if ($r->method() === 'POST' && str_ends_with($u, '/v2/invoices')) {
                    return Http::response([
                        'id' => 'inv_jb_' . substr(md5($r->header('Idempotency-Key')[0] ?? ''), 0, 10), 'status' => 'OPEN', 'total_amount' => 20000,
                        'payment_options' => ['bank_slip' => [
                            'barcode' => '40391000000000200000000000000000000000000000', 'digitable' => '40390000000000000000000000000000000000000000000',
                            'our_number' => '32158370012584580', 'url' => 'https://exemplo.test/boleto.pdf',
                        ]],
                    ], 200);
                }
                if ($r->method() === 'DELETE') {
                    return Http::response(null, 204);
                }
                if ($b->fora) {
                    return Http::response(['message' => 'Service Unavailable'], 503);
                }
                if (str_contains($u, '/v2/invoices/')) {
                    return Http::response($b->situacao === 'pago'
                        ? ['id' => $b->ext, 'status' => 'PAID', 'total_amount' => 20000, 'total_paid' => 20350, 'occurrence_date' => $pagoEm,
                            'payments' => [['status' => 'SUCCESS', 'method' => 'BANK_SLIP', 'total_paid' => 20350, 'finalized_at' => $pagoEm . 'T13:33:02Z']]]
                        : ['id' => $b->ext, 'status' => 'OPEN', 'total_amount' => 20000], 200);
                }

                return Http::response(['erro' => 'rota não simulada: ' . $u], 418);
            },
            'avisar' => fn ($t, int $biz, string $ext, string $evento) => $t->call(
                method: 'POST',
                uri: "/paymentgateway/webhooks/cora/{$biz}?token=tok-jb",
                server: [
                    'HTTP_USER_AGENT' => 'Cora-Webhook', 'HTTP_WEBHOOK_EVENT_ID' => $evento,
                    'HTTP_WEBHOOK_EVENT_TYPE' => 'invoice.PAID', 'HTTP_WEBHOOK_RESOURCE_ID' => $ext,
                ],
            ),
        ],
        'sicredi_api' => [
            'key'    => 'sicredi_api',
            'codigo' => '748',
            'config' => [
                'x_api_key' => 'chave-jb', 'codigo_acesso' => 'teste123', 'cooperativa' => '6789', 'posto' => '03',
                'codigo_beneficiario' => '12345', 'webhook_token' => 'tok-jb',
            ],
            'rotas'  => function (Request $r, object $b) use ($pagoEm) {
                $u = $r->url();
                if (str_contains($u, '/auth/openapi/token')) {
                    return Http::response(['access_token' => 'sicredi-jwt', 'token_type' => 'Bearer', 'expires_in' => 300], 200);
                }
                if (str_contains($u, '/boletos/liquidados/dia')) {
                    return Http::response(['hasNext' => false, 'items' => [[
                        'nossoNumero' => $b->ext, 'seuNumero' => 'JB1', 'dataPagamento' => $pagoEm,
                        'valor' => 200.00, 'valorLiquidado' => 203.50, 'jurosLiquido' => 3.50, 'tipoLiquidacao' => 'COMPE',
                    ]]], 200);
                }
                if ($r->method() === 'PATCH' && str_ends_with($u, '/baixa')) {
                    return Http::response(null, 202);
                }
                if ($r->method() === 'POST' && str_ends_with($u, '/cobranca/boleto/v1/boletos')) {
                    return Http::response([
                        'txid' => 'jb1', 'linhaDigitavel' => '74891123450000000000000000000000000000000020000',
                        'codigoBarras' => '74891000000000200000000000000000000000000000',
                        'cooperativa' => '6789', 'posto' => '03', 'nossoNumero' => '241' . substr((string) crc32($r['seuNumero'] ?? ''), 0, 6),
                    ], 201);
                }
                if ($b->fora) {
                    return Http::response(['message' => 'Service Unavailable'], 503);
                }
                if (str_contains($u, '/cobranca/boleto/v1/boletos')) {
                    return Http::response($b->situacao === 'pago'
                        ? ['nossoNumero' => $b->ext, 'valorNominal' => 200.00, 'situacao' => 'LIQUIDADO COMPE',
                            'dadosLiquidacao' => ['data' => $pagoEm . 'T11:40:39.024Z', 'valor' => 203.50, 'multa' => 2.0, 'juros' => 1.5, 'desconto' => 0, 'abatimento' => 0]]
                        : ['nossoNumero' => $b->ext, 'valorNominal' => 200.00, 'situacao' => 'EM CARTEIRA'], 200);
                }

                return Http::response(['erro' => 'rota não simulada: ' . $u], 418);
            },
            'avisar' => fn ($t, int $biz, string $ext, string $evento) => $t->postJson(
                "/paymentgateway/webhooks/sicredi-api/{$biz}?token=tok-jb",
                [
                    'agencia' => '6789', 'posto' => '03', 'beneficiario' => '12345', 'nossoNumero' => $ext,
                    'dataEvento' => [2027, 1, 12, 11, 40, 39, 24000000], 'movimento' => 'LIQUIDACAO_COMPE',
                    'valorLiquidacao' => '203.50', 'valorDesconto' => '0', 'valorJuros' => '1.50', 'valorMulta' => '2.00',
                    'valorAbatimento' => '0', 'carteira' => 'CARTEIRA SIMPLES', 'dataPrevisaoPagamento' => [2027, 1, 12],
                    'idEventoWebhook' => $evento,
                ],
            ),
        ],
    };
}

/** Prepara conta + credencial de produção + título de 200,00 e emite o boleto pelo serviço de verdade. */
function jornadaEmitir(object $t, string $banco): array
{
    $def = jornadaBanco($banco);
    Http::fake(fn (Request $r) => ($def['rotas'])($r, $t->banco));

    $accountId = (int) DB::table('accounts')->insertGetId([
        'business_id' => $t->biz, 'name' => 'PEST-JB-' . $banco . '-' . uniqid(), 'account_number' => $def['codigo'],
        'created_by' => $t->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $cred = PaymentGatewayCredential::withoutGlobalScopes()->create([
        'business_id' => $t->biz, 'gateway_key' => $def['key'], 'ambiente' => 'production', 'ativo' => true,
        'nome_display' => "Jornada {$banco}", 'conta_bancaria_id' => $accountId, 'config_json' => $def['config'],
    ]);
    $conta = (int) DB::table('fin_contas_bancarias')->insertGetId([
        'business_id' => $t->biz, 'account_id' => $accountId, 'banco_codigo' => $def['codigo'],
        'agencia' => '0001', 'carteira' => '1',
        'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — CNPJ fixture de teste (nao-PII real)
        'beneficiario_razao_social' => 'Teste jornada', 'payment_gateway_credential_id' => $cred->id,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $titulo = Titulo::create([
        'business_id' => $t->biz, 'numero' => 'JB-' . bin2hex(random_bytes(3)), 'tipo' => 'receber',
        'status' => 'aberto', 'cliente_descricao' => 'Cliente jornada', 'valor_total' => 200.0, 'valor_aberto' => 200.0,
        'moeda' => 'BRL', 'emissao' => '2027-01-01', 'vencimento' => '2027-01-10',
        'competencia_mes' => '2027-01', 'origem' => 'manual', 'created_by' => $t->user->id,
    ]);

    $chave = 'fin_titulo:' . $titulo->id;
    $emitir = fn () => app(PaymentGatewayService::class)->comCredencial($cred)->emitirBoleto(new EmitirCobrancaInput(
        businessId: $t->biz,
        contactId: 0,
        valorCentavos: 20000,
        vencimento: new DateTimeImmutable('2027-01-10'),
        descricao: 'Título ' . $titulo->numero,
        idempotencyKey: $chave,
        origemType: 'fin_titulo',
        origemId: (int) $titulo->id,
        multa: ['percentual' => 2],
        juros: ['percentual' => 1],
        meta: [
            'payer_cpf_cnpj' => '529.982.247-25', 'payer_name' => 'Maria Teste', 'payer_email' => 'maria@exemplo.test', // pii-allowlist — CPF fictício de teste (dígito verificador válido, gerado)
            'payer_address' => 'Rua A, 10', 'payer_district' => 'Centro', 'payer_city' => 'Tubarão', 'payer_uf' => 'SC', 'payer_cep' => '88701-000',
        ],
    ));
    $r = $emitir();
    $t->banco->ext = $r->gatewayExternalId;

    return ['def' => $def, 'cred' => $cred, 'conta' => $conta, 'titulo' => $titulo, 'cobranca' => (int) $r->cobrancaId, 'emitir' => $emitir];
}

/** O banco avisa (HTTP de verdade na rota) e a conferência que o aviso dispara roda, como a fila rodaria. */
function jornadaAvisar(object $t, array $j, string $evento): void
{
    Queue::fake();
    ($j['def']['avisar'])($t, $t->biz, $t->banco->ext, $evento)->assertOk();
    foreach (Queue::pushed(ConferirCobrancaDoAvisoJob::class) as $job) {
        $job->handle(app(CobrancaDoAppGateway::class));
    }
}

function jornadaValorNaConciliacao(int $linhaId): float
{
    $linha = DB::table('fin_extrato_lancamentos')->where('id', $linhaId)->first();
    $ref = new ReflectionMethod(ConciliacaoController::class, 'normalizeApi');
    $ref->setAccessible(true);

    return (float) $ref->invoke(new ConciliacaoController(), $linha)['valor'];
}

$bancos = ['C6' => 'c6', 'Cora' => 'cora', 'Sicredi' => 'sicredi_api'];

it('UC-COBJ-01 · boleto do título pago com juros: o aviso baixa o título com o valor do banco e o extrato traz o mesmo dinheiro para a Conciliação', function (string $banco) {
    $j = jornadaEmitir($this, $banco);

    $cob = DB::table('cobrancas')->where('id', $j['cobranca'])->first();
    expect($cob->status)->toBe('emitida')
        ->and($cob->gateway_external_id)->toBe($this->banco->ext)
        ->and($cob->linha_digitavel)->not->toBeEmpty()
        ->and((int) $cob->payment_gateway_credential_id)->toBe((int) $j['cred']->id);

    // O cliente pagou no dia 12 com multa e juros; o banco avisa.
    $this->banco->situacao = 'pago';
    jornadaAvisar($this, $j, 'evt-jb-' . uniqid());

    // (a) a cobrança tem o que o BANCO disse, não os 200,00 do título.
    $cob = DB::table('cobrancas')->where('id', $j['cobranca'])->first();
    expect($cob->status)->toBe('paga')
        ->and((int) $cob->valor_pago_centavos)->toBe(20350)
        ->and(substr((string) $cob->paga_em, 0, 10))->toBe('2027-01-12');

    $baixas = DB::table('fin_titulo_baixas')->where('titulo_id', $j['titulo']->id)->get();
    $titulo = DB::table('fin_titulos')->where('id', $j['titulo']->id)->first();
    expect($baixas)->toHaveCount(1)
        ->and(number_format((float) $baixas[0]->valor_baixa, 2, '.', ''))->toBe('200.00')
        ->and(number_format((float) $baixas[0]->juros, 2, '.', ''))->toBe('3.50')
        ->and((int) $baixas[0]->conta_bancaria_id)->toBe($j['conta'])
        ->and($titulo->status)->toBe('quitado')
        ->and(number_format((float) $titulo->valor_aberto, 2, '.', ''))->toBe('0.00');

    // (b) no dia seguinte o extrato do banco traz o dinheiro: a Conciliação vê +203,50,
    // o mesmo que a baixa recebeu (200,00 + 3,50 − 0,00). Re-sync não duplica.
    (new SyncBankStatementsJob($j['conta']))->handle();
    (new SyncBankStatementsJob($j['conta']))->handle();
    $linhas = DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $j['conta'])->get();
    $recebido = (float) $baixas[0]->valor_baixa + (float) $baixas[0]->juros - (float) $baixas[0]->desconto;
    expect($linhas)->toHaveCount(1)
        ->and($linhas[0]->tipo)->toBe('C')
        ->and($linhas[0]->data)->toBe('2027-01-12')
        ->and(jornadaValorNaConciliacao((int) $linhas[0]->id))->toBe(203.50)
        ->and(round($recebido, 2))->toBe(203.50);
})->with($bancos);

it('UC-COBJ-02 · o banco reenvia o mesmo aviso: uma baixa só, e o título não recebe o dinheiro duas vezes', function (string $banco) {
    $j = jornadaEmitir($this, $banco);
    $this->banco->situacao = 'pago';
    $evento = 'evt-jb-rep-' . uniqid();

    jornadaAvisar($this, $j, $evento);
    jornadaAvisar($this, $j, $evento);

    expect(GatewayWebhookEvent::withoutGlobalScopes()->where('business_id', $this->biz)->where('cobranca_id', $j['cobranca'])->count())->toBe(1)
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $j['titulo']->id)->count())->toBe(1)
        ->and(DB::table('cobrancas')->where('id', $j['cobranca'])->value('valor_pago_centavos'))->toBe(20350);
})->with($bancos);

it('UC-COBJ-03 · aviso que chega antes de o banco confirmar o pagamento não baixa nada', function (string $banco) {
    $j = jornadaEmitir($this, $banco);
    // O aviso chegou (ou alguém forjou um), mas a consulta ao banco ainda diz "em aberto".
    jornadaAvisar($this, $j, 'evt-jb-cedo-' . uniqid());

    $aviso = GatewayWebhookEvent::withoutGlobalScopes()->where('business_id', $this->biz)->where('cobranca_id', $j['cobranca'])->sole();
    expect(DB::table('cobrancas')->where('id', $j['cobranca'])->value('status'))->toBe('emitida')
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $j['titulo']->id)->count())->toBe(0)
        ->and(DB::table('fin_titulos')->where('id', $j['titulo']->id)->value('status'))->toBe('aberto')
        ->and($aviso->processed_at)->not->toBeNull()
        ->and($aviso->error_message)->toBe('banco_diz_emitida');
})->with($bancos);

it('UC-COBJ-04 · banco fora do ar na conferência: nada muda, o aviso fica pendente e a nova tentativa dá a baixa', function (string $banco) {
    $j = jornadaEmitir($this, $banco);
    $this->banco->situacao = 'pago';
    $this->banco->fora = true;

    Queue::fake();
    ($j['def']['avisar'])($this, $this->biz, $this->banco->ext, 'evt-jb-fora-' . uniqid())->assertOk();
    $job = Queue::pushed(ConferirCobrancaDoAvisoJob::class)->first();
    expect($job)->not->toBeNull();

    expect(fn () => $job->handle(app(CobrancaDoAppGateway::class)))->toThrow(FalhaCobranca::class, 'O banco não respondeu');
    $aviso = GatewayWebhookEvent::withoutGlobalScopes()->where('business_id', $this->biz)->where('cobranca_id', $j['cobranca'])->sole();
    expect($aviso->processed_at)->toBeNull()
        ->and(DB::table('cobrancas')->where('id', $j['cobranca'])->value('status'))->toBe('emitida')
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $j['titulo']->id)->count())->toBe(0);

    // O banco voltou: a fila tenta de novo.
    $this->banco->fora = false;
    $job->handle(app(CobrancaDoAppGateway::class));

    expect(DB::table('cobrancas')->where('id', $j['cobranca'])->value('status'))->toBe('paga')
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $j['titulo']->id)->count())->toBe(1)
        ->and($aviso->fresh()->processed_at)->not->toBeNull();
})->with($bancos);

it('UC-COBJ-05 · gerar o boleto duas vezes (duplo clique) devolve o mesmo boleto e o banco recebe uma emissão só', function (string $banco) {
    $j = jornadaEmitir($this, $banco);

    $de_novo = ($j['emitir'])();

    expect((int) $de_novo->cobrancaId)->toBe($j['cobranca'])
        ->and($de_novo->gatewayExternalId)->toBe($this->banco->ext)
        ->and(DB::table('cobrancas')->where('business_id', $this->biz)->where('origem_type', 'fin_titulo')->where('origem_id', $j['titulo']->id)->count())->toBe(1);
    $emissoes = collect(Http::recorded())->filter(fn ($par) => $par[0]->method() === 'POST'
        && preg_match('#/(v2/bank_slips|v2/invoices|cobranca/boleto/v1/boletos)$#', $par[0]->url()) === 1);
    expect($emissoes)->toHaveCount(1);
})->with($bancos);

it('UC-COBJ-06 · cancelar o boleto em aberto pede a baixa ao banco, a cobrança fica cancelada e o título segue em aberto', function (string $banco) {
    $j = jornadaEmitir($this, $banco);

    app(CobrancaDoAppGateway::class)->cancelar($this->biz, $j['cobranca'], 'Cliente vai pagar em dinheiro', (int) $this->user->id);

    expect(DB::table('cobrancas')->where('id', $j['cobranca'])->value('status'))->toBe('cancelada')
        ->and(DB::table('fin_titulos')->where('id', $j['titulo']->id)->value('status'))->toBe('aberto');
    Http::assertSent(fn (Request $r) => match ($banco) {
        'c6'          => $r->method() === 'PUT' && str_ends_with($r->url(), "/v2/bank_slips/{$this->banco->ext}/cancel"),
        'cora'        => $r->method() === 'DELETE' && str_ends_with($r->url(), "/v2/invoices/{$this->banco->ext}"),
        'sicredi_api' => $r->method() === 'PATCH' && str_ends_with($r->url(), "/cobranca/boleto/v1/boletos/{$this->banco->ext}/baixa"),
    });

    // O cliente pagou mesmo assim e o banco confirma: o título não é baixado, e o dinheiro vira
    // uma pendência só, para o financeiro decidir (UC-COB-22, decisão [W] 2026-12-23).
    $this->banco->situacao = 'pago';
    jornadaAvisar($this, $j, 'evt-jb-canc-' . uniqid());
    $pendencias = DB::table('fin_pagamentos_sem_destino')->where('cobranca_id', $j['cobranca'])->get();
    expect(DB::table('cobrancas')->where('id', $j['cobranca'])->value('status'))->toBe('paga')
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $j['titulo']->id)->count())->toBe(0)
        ->and(DB::table('fin_titulos')->where('id', $j['titulo']->id)->value('status'))->toBe('aberto')
        ->and($pendencias)->toHaveCount(1)
        ->and($pendencias[0]->motivo)->toBe('cobranca_cancelada')
        ->and((int) $pendencias[0]->business_id)->toBe((int) $this->biz);
})->with($bancos);

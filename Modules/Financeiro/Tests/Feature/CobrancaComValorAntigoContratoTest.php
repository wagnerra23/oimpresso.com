<?php
// @covers-us US-FIN-088

declare(strict_types=1);

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Laravel\Passport\Passport;
use Modules\Financeiro\Listeners\OnCobrancaPagaCreateFinanceiroTitulo;
use Modules\Financeiro\Services\LinkDePagamentoDoTitulo;
use Modules\Financeiro\Services\MeioDePagarDoTitulo;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Listeners\LancarPagamentoDaCobrancaNaVenda;
use Tests\Support\WithSeededTenant;

/**
 * UC-FBT-18..20 — o boleto ou Pix que continua no banco com o valor de antes.
 * Contrato: resources/js/Pages/Financeiro/Unificado/Index.casos.md.
 *
 * Números feitos à mão (dívida de 1.000,00 com cobrança de 1.000,00; 400,00 já recebidos; faltam 600,00):
 *   banco paga 1.000,00 → baixa 600,00 · juros 0,00 · sobra 400,00 em "Pagamentos sem destino"
 *   banco paga 1.020,00 → baixa 600,00 · juros 20,00 · sobra 400,00 (os 20,00 passam do valor do boleto)
 *   recebido no fim: 400,00 + 600,00 = 1.000,00, a venda inteira, uma vez só.
 *
 * Tenant 98; o adversário é o 99. Nenhum banco é chamado: a emissão é um dublê que só grava a linha.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    foreach (['fin_titulo_baixas', 'fin_titulos', 'cobrancas', 'fin_pagamentos_sem_destino', 'app_idempotencia'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}) — roda na lane MySQL.");
        }
    }
    if (! file_exists(storage_path('oauth-public.key'))) {
        \Illuminate\Support\Facades\Artisan::call('passport:keys', ['--force' => true]);
    }
    config(['app.saas_owner_business_id' => 1, 'paymentgateway.lancar_pagamento_na_venda' => true]);
    $this->biz = (int) $this->seededTenant()->id;
    $this->outro = (int) $this->seededSupportClientTenant()->id;
    $this->user = $this->usuarioComPermissoes(['financeiro.access', 'financeiro.dashboard.view', 'financeiro.lancamentos.create',
        'financeiro.contas_receber.baixar', 'direct_sell.view', 'access_all_locations'], $this->seededTenant());
    $mu = Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturn(true);
    app()->instance(\App\Utils\ModuleUtil::class, $mu);

    $agora = ['created_at' => now(), 'updated_at' => now()];
    $this->cred = (int) DB::table('payment_gateway_credentials')->insertGetId(['business_id' => $this->biz, 'gateway_key' => 'bb_api',
        'ambiente' => 'sandbox', 'ativo' => true, 'nome_display' => 'BB teste', 'config_json' => '{}'] + $agora);
    $this->account = (int) DB::table('accounts')->insertGetId(['business_id' => $this->biz, 'name' => 'Conta teste', 'account_number' => '881',
        'created_by' => $this->user->id] + $agora);
    $this->conta = (int) DB::table('fin_contas_bancarias')->insertGetId(['business_id' => $this->biz, 'account_id' => $this->account,
        'banco_codigo' => '001', 'agencia' => '0001', 'carteira' => '17', 'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
        'beneficiario_razao_social' => 'Teste', 'ativo_para_boleto' => true, 'payment_gateway_credential_id' => $this->cred] + $agora);
});

function cvaTitulo($t, int $centavos, array $extra = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId($extra + [
        'business_id' => $t->biz, 'numero' => 'CVA-'.Str::upper(Str::random(8)), 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_descricao' => 'Cliente CVA', 'valor_total' => $centavos / 100, 'valor_aberto' => $centavos / 100, 'moeda' => 'BRL',
        'emissao' => now()->toDateString(), 'vencimento' => now()->addDays(5)->toDateString(), 'competencia_mes' => now()->format('Y-m'),
        'origem' => 'manual', 'metadata' => '{"descricao":"Fachada"}', 'created_by' => $t->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

/** @return array{0: int, 1: int} venda e o título dela */
function cvaVenda($t, int $centavos): array
{
    $venda = (int) DB::table('transactions')->insertGetId([
        'business_id' => $t->biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due', 'invoice_no' => 'CVA'.random_int(10000, 99999),
        'contact_id' => DB::table('contacts')->where('business_id', $t->biz)->value('id'), 'transaction_date' => now(),
        'location_id' => DB::table('business_locations')->where('business_id', $t->biz)->value('id'),
        'final_total' => $centavos / 100, 'created_by' => $t->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return [$venda, cvaTitulo($t, $centavos, ['origem' => 'venda', 'origem_id' => $venda])];
}

function cvaCobranca($t, string $tipo, int $origemId, int $centavos, array $extra = []): int
{
    return (int) DB::table('cobrancas')->insertGetId($extra + [
        'business_id' => $t->biz, 'payment_gateway_credential_id' => $t->cred, 'gateway_external_id' => 'ext-'.uniqid(), 'tipo' => 'boleto',
        'status' => 'emitida', 'valor_centavos' => $centavos, 'vencimento' => now()->addDays(5)->toDateString(), 'payer_name' => 'Cliente CVA',
        'origem_type' => $tipo, 'origem_id' => $origemId, 'linha_digitavel' => "00190-{$centavos}", 'pix_emv' => "PIX-{$centavos}",
        'idempotency_key' => 'idem-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function cvaReceberParte($t, string $onde, int $titulo, string $valor)
{
    if ($onde === 'celular') {
        Passport::actingAs($t->user, [], 'api');

        return $t->postJson("/api/app/financeiro/lancamentos/{$titulo}/baixar", ['pago_em' => now()->toDateString(), 'valor_pago' => (float) $valor,
            'vencimento_restante' => now()->addDays(20)->toDateString()], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
    }

    return cvaTela($t)->post("/financeiro/unificado/{$titulo}/baixar", ['conta_bancaria_id' => $t->conta, 'meio_pagamento' => 'pix', 'valor_baixa' => $valor])
        ->assertSessionHas('success');
}

function cvaTela($t)
{
    return $t->actingAs($t->user)->withSession(['user.business_id' => $t->biz, 'user.id' => $t->user->id, 'business.id' => $t->biz])
        ->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
}

function cvaBancoPaga($t, int $cobranca, int $centavos, string $tipo, int $origem): void
{
    DB::table('cobrancas')->where('id', $cobranca)->update(['status' => 'paga', 'valor_pago_centavos' => $centavos, 'paga_em' => now(), 'forma_pagamento' => 'boleto']);
    $evento = new CobrancaPaga(cobrancaId: $cobranca, businessId: $t->biz, valorPagoCentavos: $centavos, pagaEm: new DateTimeImmutable(),
        formaPagamento: 'boleto', occurredAt: new DateTimeImmutable(), payerCpfCnpj: null, origemType: $tipo, origemId: $origem);
    session()->flush(); // o aviso do banco chega sem ninguém na tela
    app(LancarPagamentoDaCobrancaNaVenda::class)->handle($evento);
    app(OnCobrancaPagaCreateFinanceiroTitulo::class)->handle($evento);
}

/** O dinheiro da dívida em centavos, somado no banco: título e os que saíram dele. */
function cvaRetrato($t, int $titulo): array
{
    $ids = [$titulo];
    for ($n = 0; $n < 5; $n++) {
        $ids = array_values(array_unique([...$ids, ...DB::table('fin_titulos')->whereIn('titulo_pai_id', $ids)->pluck('id')->all()]));
    }
    $c = fn ($v) => (int) round(((float) $v) * 100);

    return [
        'aberto' => $c(DB::table('fin_titulos')->whereIn('id', $ids)->whereIn('status', ['aberto', 'parcial'])->sum('valor_aberto')),
        'recebido' => $c(DB::table('fin_titulo_baixas')->whereIn('titulo_id', $ids)->sum('valor_baixa')),
        'juros' => $c(DB::table('fin_titulo_baixas')->whereIn('titulo_id', $ids)->sum('juros')),
    ];
}

function cvaSobra(int $cobranca): array
{
    return DB::table('fin_pagamentos_sem_destino')->where('cobranca_id', $cobranca)->get()
        ->map(fn ($p) => [$p->motivo, (int) round($p->valor_pago * 100), (int) round($p->valor_restante * 100), $p->status])->all();
}

function cvaMeio($t, int $titulo): ?array
{
    return app(MeioDePagarDoTitulo::class)->de($t->biz, DB::table('fin_titulos')->where('id', $titulo)->first());
}

/** O título que ficou com o que falta: no computador é o próprio; no celular, o novo. */
function cvaRestante(int $titulo): int
{
    return (int) (DB::table('fin_titulos')->where('titulo_pai_id', $titulo)->where('status', 'aberto')->value('id') ?? $titulo);
}

function cvaGateway($t): void
{
    $gw = Mockery::mock(PaymentGatewayContract::class);
    $gw->shouldReceive('for')->andReturnSelf();
    $gw->shouldReceive('emitirBoleto')->andReturnUsing(function ($i) use ($t) {
        $id = cvaCobranca($t, $i->origemType, $i->origemId, $i->valorCentavos, ['idempotency_key' => $i->idempotencyKey, 'linha_digitavel' => "NOVO-{$i->valorCentavos}"]);

        return new CobrancaEmitidaResult(cobrancaId: $id, gatewayExternalId: "g{$id}", tipo: 'boleto', emitidaEm: new DateTimeImmutable(),
            linhaDigitavel: "NOVO-{$i->valorCentavos}");
    });
    app()->instance(PaymentGatewayContract::class, $gw);
}

// ── UC-FBT-18 · boleto cheio pago depois de uma parte recebida ──────────────

it('UC-FBT-18 · parte recebida e o banco paga o boleto do título inteiro: baixa o que falta e a sobra fica para devolver', function (string $onde, int $pago, int $juros) {
    [$venda, $titulo] = cvaVenda($this, 100000);
    $cob = cvaCobranca($this, 'fin_titulo', $titulo, 100000);
    cvaReceberParte($this, $onde, $titulo, '400.00');
    expect(cvaRetrato($this, $titulo))->toBe(['aberto' => 60000, 'recebido' => 40000, 'juros' => 0]);

    cvaBancoPaga($this, $cob, $pago, 'fin_titulo', $titulo);
    cvaBancoPaga($this, $cob, $pago, 'fin_titulo', $titulo); // o banco avisa duas vezes

    expect(cvaRetrato($this, $titulo))->toBe(['aberto' => 0, 'recebido' => 100000, 'juros' => $juros])
        ->and(cvaSobra($cob))->toBe([['pago_a_mais', $pago, 40000, 'pendente']])
        ->and(DB::table('transactions')->where('id', $venda)->value('payment_status'))->toBe('paid')
        ->and((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBeLessThanOrEqual(1000.0);
})->with([['celular', 100000, 0], ['celular', 102000, 2000], ['computador', 100000, 0], ['computador', 102000, 2000]]);

it('UC-FBT-18 · o mesmo com o boleto gerado pela venda: entra só o que falta', function (string $onde) {
    [$venda, $titulo] = cvaVenda($this, 100000);
    $cob = cvaCobranca($this, 'sale', $venda, 100000);
    cvaReceberParte($this, $onde, $titulo, '400.00');

    cvaBancoPaga($this, $cob, 100000, 'sale', $venda);
    cvaBancoPaga($this, $cob, 100000, 'sale', $venda);

    expect(cvaRetrato($this, $titulo))->toBe(['aberto' => 0, 'recebido' => 100000, 'juros' => 0])
        ->and(cvaSobra($cob))->toBe([['pago_a_mais', 100000, 40000, 'pendente']])
        ->and((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBe(600.0)
        ->and(DB::table('transactions')->where('id', $venda)->value('payment_status'))->toBe('paid');
})->with(['celular', 'computador']);

it('UC-FBT-18 · controle: sem parte recebida, o boleto da venda entra inteiro e nada sobra', function () {
    [$venda, $titulo] = cvaVenda($this, 100000);
    $cob = cvaCobranca($this, 'sale', $venda, 100000);
    cvaBancoPaga($this, $cob, 100000, 'sale', $venda);

    expect((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBe(1000.0)
        ->and(cvaSobra($cob))->toBe([]);
});

it('UC-FBT-18 · devolução e parte recebida abatem juntas: o banco paga 1.000,00, entram 400,00 e sobram 600,00', function (string $onde) {
    [$venda, $titulo] = cvaVenda($this, 100000);
    $cob = cvaCobranca($this, 'sale', $venda, 100000);
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $titulo, 'valor_baixa' => 200, 'data_baixa' => now()->toDateString(),
        'meio_pagamento' => 'compensacao', 'idempotency_key' => (string) Str::uuid(), 'created_by' => $this->user->id, 'created_at' => now()]);
    DB::table('fin_titulos')->where('id', $titulo)->update(['valor_aberto' => 800, 'status' => 'parcial']);
    cvaReceberParte($this, $onde, $titulo, '400.00');
    cvaBancoPaga($this, $cob, 100000, 'sale', $venda);

    expect(cvaRetrato($this, $titulo))->toBe(['aberto' => 0, 'recebido' => 100000, 'juros' => 0])
        ->and(cvaSobra($cob))->toBe([['pago_a_mais', 100000, 60000, 'pendente']]);
})->with(['celular', 'computador']);

it('UC-FBT-18 · parte paga na própria venda: não lança (pode já estar registrado), mas o dinheiro fica à vista', function () {
    [$venda] = cvaVenda($this, 100000);
    $cob = cvaCobranca($this, 'sale', $venda, 100000);
    DB::table('transaction_payments')->insert(['business_id' => $this->biz, 'transaction_id' => $venda, 'amount' => 400, 'is_return' => 0, 'method' => 'cash',
        'paid_on' => now(), 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    cvaBancoPaga($this, $cob, 100000, 'sale', $venda);
    cvaBancoPaga($this, $cob, 100000, 'sale', $venda);

    expect((float) DB::table('transaction_payments')->where('transaction_id', $venda)->sum('amount'))->toBe(400.0)
        ->and(DB::table('fin_pagamentos_sem_destino')->where('cobranca_id', $cob)->get(['valor_pago', 'valor_restante', 'status'])->map(fn ($p) => [(float) $p->valor_pago, $p->valor_restante, $p->status])->all())
        ->toBe([[1000.0, null, 'pendente']]);
});

it('UC-FBT-18 · boleto do próprio restante, pago: a venda fica paga', function () {
    [$venda, $titulo] = cvaVenda($this, 100000);
    cvaReceberParte($this, 'celular', $titulo, '400.00');
    $resto = cvaRestante($titulo);
    $cob = cvaCobranca($this, 'fin_titulo', $resto, 60000);
    cvaBancoPaga($this, $cob, 60000, 'fin_titulo', $resto);

    expect(cvaRetrato($this, $titulo))->toBe(['aberto' => 0, 'recebido' => 100000, 'juros' => 0])
        ->and(cvaSobra($cob))->toBe([])
        ->and(DB::table('transactions')->where('id', $venda)->value('payment_status'))->toBe('paid');
});

it('UC-FBT-18 · mensalidade antiga, sem a chave de origem, também só aceita o valor inteiro', function () {
    $titulo = cvaTitulo($this, 100000, ['origem' => 'recurring', 'origem_id' => 990000 + random_int(1, 8999)]);
    cvaTela($this)->post("/financeiro/unificado/{$titulo}/baixar", ['conta_bancaria_id' => $this->conta, 'valor_baixa' => '400.00']);
    expect(session('error'))->toContain('só aceita o valor inteiro')
        ->and(cvaRetrato($this, $titulo))->toBe(['aberto' => 100000, 'recebido' => 0, 'juros' => 0]);
});

it('UC-FBT-18 · o valor do título caiu depois do boleto: a diferença não vira juros', function () {
    $titulo = cvaTitulo($this, 80000);
    $cob = cvaCobranca($this, 'fin_titulo', $titulo, 100000);
    cvaBancoPaga($this, $cob, 100000, 'fin_titulo', $titulo);

    expect(cvaRetrato($this, $titulo))->toBe(['aberto' => 0, 'recebido' => 80000, 'juros' => 0])
        ->and(cvaSobra($cob))->toBe([['pago_a_mais', 100000, 20000, 'pendente']]);
});

it('UC-FBT-18 · o restante também já foi recebido: o boleto inteiro fica para devolver', function () {
    [, $titulo] = cvaVenda($this, 100000);
    $cob = cvaCobranca($this, 'fin_titulo', $titulo, 100000);
    cvaReceberParte($this, 'celular', $titulo, '400.00');
    cvaReceberParte($this, 'celular', cvaRestante($titulo), '600.00');
    cvaBancoPaga($this, $cob, 100000, 'fin_titulo', $titulo);

    expect(cvaRetrato($this, $titulo))->toBe(['aberto' => 0, 'recebido' => 100000, 'juros' => 0])
        ->and(DB::table('fin_pagamentos_sem_destino')->where('cobranca_id', $cob)->value('motivo'))->toBe('titulo_quitado');
});

// ── UC-FBT-19 · uma dívida, uma cobrança ────────────────────────────────────

it('UC-FBT-19 · a venda cobrada pelo título, ou pelo restante dele, não ganha outra cobrança', function (bool $emPartes) {
    [$venda, $titulo] = cvaVenda($this, 100000);
    $emPartes && cvaReceberParte($this, 'celular', $titulo, '400.00');
    $alvo = cvaRestante($titulo);
    $cob = cvaCobranca($this, 'fin_titulo', $alvo, $emPartes ? 60000 : 100000);
    $gw = Mockery::mock(\App\Contracts\Cobranca\CobrancaDoApp::class);
    $gw->shouldNotReceive('emitir');
    app()->instance(\App\Contracts\Cobranca\CobrancaDoApp::class, $gw);

    Passport::actingAs($this->user, [], 'api');
    $this->postJson('/api/app/pagamentos', ['referencia' => ['tipo' => 'pedido', 'id' => $venda], 'metodo' => 'pix', 'vencimento_dias' => 3])
        ->assertStatus(409)->assertJsonPath('erro', 'ja_existe')->assertJsonPath('item.id', $cob);

    // Cancelada, deixa de impedir; a de outra empresa nunca impediu.
    DB::table('cobrancas')->where('id', $cob)->update(['status' => 'cancelada']);
    cvaCobranca($this, 'fin_titulo', $alvo, 100000, ['business_id' => $this->outro]);
    expect(app(PagamentoDaVendaPeloFinanceiro::class)->cobrancaPeloTitulo($this->biz, $venda))->toBeNull();
})->with(['título inteiro' => false, 'restante' => true]);

it('UC-FBT-19 · no computador, a venda cobrada pelo título responde 409 e nada é emitido', function () {
    [$venda, $titulo] = cvaVenda($this, 100000);
    $cob = cvaCobranca($this, 'fin_titulo', $titulo, 100000);
    $gw = Mockery::mock(PaymentGatewayContract::class);
    $gw->shouldNotReceive('emitirBoleto');
    app()->instance(PaymentGatewayContract::class, $gw);

    cvaTela($this)->postJson("/sells/{$venda}/emitir-cobranca", ['tipo' => 'boleto', 'vencimento' => now()->addDays(3)->toDateString()])
        ->assertStatus(409)->assertJsonPath('cobranca_id', $cob);
});

it('UC-FBT-19 · a dívida já cobrada pela venda, ou pelo link do cliente, não ganha boleto pelo título', function (string $origem) {
    cvaGateway($this);
    [$venda, $titulo] = cvaVenda($this, 100000);
    cvaCobranca($this, $origem, $origem === 'sale' ? $venda : $titulo, 100000);
    cvaTela($this)->post("/financeiro/unificado/{$titulo}/boleto")->assertSessionHas('success', 'Boleto já emitido: 00190-100000');
    expect(DB::table('cobrancas')->where('business_id', $this->biz)->where('payer_name', 'Cliente CVA')->count())->toBe(1);
})->with(['sale', 'fin_titulo']);

it('UC-FBT-19 · boleto pago que esperou por falta de conta bancária impede cobrar a venda de novo', function () {
    [$venda, $titulo] = cvaVenda($this, 100000);
    $cob = cvaCobranca($this, 'fin_titulo', $titulo, 100000, ['status' => 'paga']);
    $svc = app(PagamentoDaVendaPeloFinanceiro::class);
    expect($svc->cobrancaPeloTitulo($this->biz, $venda))->toBeNull();
    DB::table('fin_pagamentos_sem_destino')->insert(['business_id' => $this->biz, 'cobranca_id' => $cob, 'titulo_id' => $titulo, 'motivo' => 'sem_conta',
        'valor_pago' => 1000, 'paga_em' => now()->toDateString(), 'status' => 'pendente', 'created_at' => now(), 'updated_at' => now()]);
    expect($svc->cobrancaPeloTitulo($this->biz, $venda))->toBe($cob);
});

it('UC-FBT-19 · o restante só ganha boleto depois de cancelar o antigo, e o novo sai pelo que falta', function (string $onde) {
    cvaGateway($this);
    $titulo = cvaTitulo($this, 100000);
    cvaTela($this)->post("/financeiro/unificado/{$titulo}/boleto")->assertSessionHas('success', 'Boleto gerado: NOVO-100000');
    $antiga = (int) DB::table('cobrancas')->where('origem_type', 'fin_titulo')->where('origem_id', $titulo)->value('id');
    cvaReceberParte($this, $onde, $titulo, '400.00');
    $resto = cvaRestante($titulo);

    cvaTela($this)->post("/financeiro/unificado/{$resto}/boleto");
    expect(session('error'))->toContain('R$ 1.000,00')->toContain('Cancele')
        ->and(DB::table('cobrancas')->where('business_id', $this->biz)->where('payer_name', 'Cliente CVA')->count())->toBe(1);

    DB::table('cobrancas')->where('id', $antiga)->update(['status' => 'cancelada']);
    cvaTela($this)->post("/financeiro/unificado/{$resto}/boleto")->assertSessionHas('success', 'Boleto gerado: NOVO-60000');
    // O segundo clique mostra o que existe; não emite outro.
    cvaTela($this)->post("/financeiro/unificado/{$resto}/boleto")->assertSessionHas('success', 'Boleto já emitido: NOVO-60000');
    expect(DB::table('cobrancas')->where('business_id', $this->biz)->where('status', 'emitida')->where('payer_name', 'Cliente CVA')->pluck('valor_centavos')->all())->toBe([60000]);
})->with(['celular', 'computador']);

// ── UC-FBT-20 · o cliente nunca recebe Pix ou boleto com valor antigo ───────

it('UC-FBT-20 · mudou o valor no celular: o Pix antigo some, e o histórico diz por quê', function () {
    $papel = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Admin#'.$this->biz, 'business_id' => $this->biz, 'guard_name' => 'web']);
    $this->user->assignRole($papel); // o dono muda o valor na hora
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    Passport::actingAs($dono = \App\User::findOrFail($this->user->id), [], 'api');
    $cod = '7'.random_int(1000, 9999).'.1';
    $plano = (int) DB::table('fin_planos_conta')->insertGetId(['business_id' => $this->biz, 'codigo' => $cod, 'nome' => 'CVA', 'tipo' => 'receita',
        'nivel' => 2, 'natureza' => 'credito', 'aceita_lancamento' => true, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
    $titulo = cvaTitulo($this, 100000, ['plano_conta_id' => $plano]);
    cvaCobranca($this, 'fin_titulo', $titulo, 100000);
    $this->getJson("/api/app/financeiro/lancamentos/{$titulo}")->assertOk()->assertJsonPath('meio_de_pagar.pix_copia_cola', 'PIX-100000');

    $r = $this->patchJson("/api/app/financeiro/lancamentos/{$titulo}", ['descricao' => 'Fachada', 'valor' => 800, 'vencimento' => now()->addDays(5)->toDateString(),
        'emissao' => now()->toDateString(), 'competencia' => now()->format('Y-m'), 'plano_codigo' => $cod], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
    expect($r->json('meio_de_pagar'))->toBeNull()
        ->and(collect($r->json('historico'))->pluck('texto')->implode(' | '))->toContain('A cobrança de R$ 1.000,00 já emitida continua aberta');

    cvaCobranca($this, 'fin_titulo', $titulo, 80000); // a nova, com o valor certo, é a que vale
    $this->getJson("/api/app/financeiro/lancamentos/{$titulo}")->assertJsonPath('meio_de_pagar.pix_copia_cola', 'PIX-80000');
});

it('UC-FBT-20 · depois de receber uma parte, nem o restante nem a venda oferecem a cobrança antiga', function (string $onde, string $origem) {
    [$venda, $titulo] = cvaVenda($this, 100000);
    cvaCobranca($this, $origem, $origem === 'sale' ? $venda : $titulo, 100000);
    expect(cvaMeio($this, $titulo)['pix_copia_cola'])->toBe('PIX-100000');

    cvaReceberParte($this, $onde, $titulo, '400.00');
    expect(cvaMeio($this, $titulo))->toBeNull()->and(cvaMeio($this, cvaRestante($titulo)))->toBeNull();
})->with(['celular', 'computador'])->with(['sale', 'fin_titulo']);

it('UC-FBT-20 · o boleto com valor antigo não vai anexado no e-mail da nota', function () {
    [$venda, $titulo] = cvaVenda($this, 100000);
    $cob = cvaCobranca($this, 'sale', $venda, 100000);
    $anexos = fn () => array_column(app(\Modules\PaymentGateway\Services\BoletosDaVendaParaAnexo::class)->daVenda($this->biz, $venda), 'cobranca_id');
    expect($anexos())->toBe([$cob]);
    cvaReceberParte($this, 'celular', $titulo, '400.00');
    expect($anexos())->toBe([]);
});

it('UC-FBT-20 · controle: parcelas da venda seguem com a cobrança da venda inteira e com a própria', function () {
    [$venda, $p1] = cvaVenda($this, 40000);
    DB::table('fin_titulos')->where('id', $p1)->update(['parcela_total' => 2]);
    $p2 = cvaTitulo($this, 60000, ['origem' => 'venda', 'origem_id' => $venda, 'parcela_numero' => 2, 'parcela_total' => 2, 'titulo_pai_id' => $p1]);
    cvaCobranca($this, 'sale', $venda, 100000);
    expect(cvaMeio($this, $p1)['pix_copia_cola'])->toBe('PIX-100000')->and(cvaMeio($this, $p2)['pix_copia_cola'])->toBe('PIX-100000');

    cvaCobranca($this, 'fin_titulo', $p2, 60000);
    expect(cvaMeio($this, $p2)['pix_copia_cola'])->toBe('PIX-60000')->and(cvaMeio($this, $p1)['pix_copia_cola'])->toBe('PIX-100000');
});

it('UC-FBT-20 · mensalidade: a cobrança líquida da fatura continua valendo', function () {
    $fatura = 990000 + random_int(1, 8999);
    $titulo = cvaTitulo($this, 100000, ['origem' => 'recurring', 'origem_id' => $fatura]);
    cvaCobranca($this, 'invoice', $fatura, 98500);
    expect(cvaMeio($this, $titulo)['pix_copia_cola'])->toBe('PIX-98500');
});

it('UC-FBT-20 · o link do cliente não mostra nem gera cobrança enquanto a antiga estiver aberta', function () {
    config(['financeiro.link_pagamento.enabled' => true]);
    cvaGateway($this);
    $titulo = cvaTitulo($this, 100000);
    cvaCobranca($this, 'fin_titulo', $titulo, 100000);
    $token = app(LinkDePagamentoDoTitulo::class)->gerar($this->biz, $titulo, $this->user->id)['token'];
    DB::table('fin_titulos')->where('id', $titulo)->update(['valor_total' => 800, 'valor_aberto' => 800]);

    expect(app(LinkDePagamentoDoTitulo::class)->paraCliente($token)['meio'])->toBeNull()
        ->and(fn () => app(LinkDePagamentoDoTitulo::class)->pagar($token, 'boleto'))->toThrow(DomainException::class, 'valor antigo');

    // Cancelada a antiga, o link gera a certa; e gera de novo se essa também for cancelada.
    foreach ([1, 2] as $vez) {
        DB::table('cobrancas')->where('origem_type', 'fin_titulo')->where('origem_id', $titulo)->update(['status' => 'cancelada']);
        expect(app(LinkDePagamentoDoTitulo::class)->pagar($token, 'boleto')['linha_digitavel'])->toBe('NOVO-80000');
    }
});

it('UC-FBT-20 · a Visão Unificada troca "Copiar boleto" por "Gerar boleto" quando o guardado não vale mais', function () {
    $svc = app(\Modules\Financeiro\Services\BoletoPdfDosTitulos::class);
    $this->actingAs($this->user)->withSession(['user.business_id' => $this->biz]);
    $com = function (int $aberto, string $status) {
        $id = cvaTitulo($this, $aberto);
        $c = cvaCobranca($this, 'fin_titulo', $id, 100000, ['status' => $status]);
        DB::table('fin_titulos')->where('id', $id)->update(['metadata' => json_encode(['boleto' => ['cobranca_id' => $c, 'linha_digitavel' => 'X']])]);

        return \Modules\Financeiro\Models\Titulo::withoutGlobalScopes()->findOrFail($id);
    };
    [$certo, $mudou, $cancelado] = [$com(100000, 'emitida'), $com(80000, 'emitida'), $com(100000, 'cancelada')];
    session(['user.business_id' => $this->biz]);
    expect(array_keys($svc->foraDeUso($this->biz, [$certo, $mudou, $cancelado])))->toBe([(int) $mudou->id, (int) $cancelado->id]);
});

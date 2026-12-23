<?php

declare(strict_types=1);

/*
 * Contrato — sync diário do extrato Inter PJ (SDD §5.3 F9 · CU-RB-13).
 * Idempotência (2× as mesmas transações não duplicam lançamento) + Tier 0.
 *
 * @covers-us US-RB-046
 */

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\RecurringBilling\Jobs\SyncBankStatementsJob;

uses(Tests\TestCase::class);

/**
 * US-RB-046 · SyncBankStatementsJob — sync extrato Inter idempotente.
 *
 * Mesmo pattern de `AsaasWebhookIdempotencyTest`: schema mínimo criado
 * manualmente (migrations UltimatePOS legadas não rodam em SQLite).
 */
const SYNC_EXTRATO_CRT = "-----BEGIN CERTIFICATE-----\nfake extrato job\n-----END CERTIFICATE-----\n";
const SYNC_EXTRATO_KEY = "-----BEGIN PRIVATE KEY-----\nfake extrato job\n-----END PRIVATE KEY-----\n";

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        test()->markTestSkipped('era-sqlite: schema sintético manual incompatível com MySQL persistente — quarentena Onda 2 SDD floor; burn-down converte depois.');
    }

    Cache::flush();

    foreach (['fin_extrato_lancamentos', 'fin_contas_bancarias', 'payment_gateway_credentials', 'business'] as $tbl) {
        Schema::dropIfExists($tbl);
    }

    Schema::create('business', function ($t) {
        $t->id();
        $t->string('name')->nullable();
        $t->timestamps();
    });

    // Desde a onda 4 (2026-11-24) o extrato lê a credencial do PaymentGateway ligada à conta.
    Schema::create('payment_gateway_credentials', function ($t) {
        $t->id();
        $t->unsignedInteger('business_id')->index();
        $t->string('gateway_key', 30);
        $t->string('ambiente', 20)->default('production');
        $t->boolean('ativo')->default(true);
        $t->string('nome_display')->nullable();
        $t->longText('config_json')->nullable();
        $t->unsignedInteger('conta_bancaria_id')->nullable();
        $t->timestamps();
    });

    Schema::create('fin_contas_bancarias', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id')->index();
        $t->unsignedInteger('account_id')->nullable();
        $t->char('banco_codigo', 3)->nullable();
        $t->boolean('ativo_para_boleto')->default(true);
        $t->unsignedBigInteger('payment_gateway_credential_id')->nullable();
        $t->decimal('saldo_cached', 15, 2)->nullable();
        $t->timestamp('saldo_atualizado_em')->nullable();
        $t->timestamps();
        $t->softDeletes();
    });

    Schema::create('fin_extrato_lancamentos', function ($t) {
        $t->bigIncrements('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('conta_bancaria_id');
        $t->date('data');
        $t->decimal('valor', 15, 2);
        $t->char('tipo', 1);
        $t->string('descricao', 500);
        $t->string('contraparte_documento', 20)->nullable();
        $t->string('contraparte_nome', 255)->nullable();
        $t->string('idempotency_key', 100);
        $t->json('raw_payload');
        $t->timestamps();
        $t->unique(['conta_bancaria_id', 'idempotency_key'], 'fin_extrato_idem_unique');
    });
});

afterEach(function () {
    // business/payment_gateway_credentials/fin_* são reais-migradas; o afterEach roda mesmo em
    // teste pulado (PHPUnit 12: tearDown gated só por hasMetRequirements), então dropá-las
    // no MySQL persistente corromperia testes irmãos do módulo. DDL só em sqlite.
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (['fin_extrato_lancamentos', 'fin_contas_bancarias', 'payment_gateway_credentials', 'business'] as $tbl) {
            Schema::dropIfExists($tbl);
        }
    }
    // A suíte roda em paralelo e divide o /tmp: cada arquivo de teste apaga só os PEM que ele mesmo gravou.
    @unlink(sys_get_temp_dir().'/inter_crt_'.md5(SYNC_EXTRATO_CRT).'.pem');
    @unlink(sys_get_temp_dir().'/inter_key_'.md5(SYNC_EXTRATO_KEY).'.pem');
});

function fakeInterCredential(int $businessId, ?int $accountId = null): int
{
    if (! DB::table('business')->where('id', $businessId)->exists()) {
        DB::table('business')->insert(['id' => $businessId, 'name' => "Biz {$businessId}"]);
    }
    $accountId ??= 500 + DB::table('fin_contas_bancarias')->count() + 1;

    // Credencial Inter do PaymentGateway ligada à conta por account_id (config cifrado inteiro).
    DB::table('payment_gateway_credentials')->insert([
        'business_id'       => $businessId,
        'gateway_key'       => 'inter',
        'ambiente'          => 'production',
        'ativo'             => true,
        'conta_bancaria_id' => $accountId,
        'config_json'       => Crypt::encryptString(json_encode([
            'client_id'           => 'cid',
            'client_secret'       => 'csec',
            'certificado_crt_b64' => base64_encode(SYNC_EXTRATO_CRT),
            'certificado_key_b64' => base64_encode(SYNC_EXTRATO_KEY),
            'conta_corrente'      => '12345678',
        ])),
        'created_at'        => now(),
        'updated_at'        => now(),
    ]);

    return DB::table('fin_contas_bancarias')->insertGetId([
        'business_id'       => $businessId,
        'account_id'        => $accountId,
        'banco_codigo'      => '077',
        'ativo_para_boleto' => true,
        'created_at'        => now(),
        'updated_at'        => now(),
    ]);
}

function fakeInterExtrato(array $transacoes): void
{
    Http::fake([
        '*/oauth/v2/token'               => Http::response(['access_token' => 'tk']),
        '*/banking/v2/extrato/completo*' => Http::response([
            'ultimaPagina' => true,
            'transacoes'   => $transacoes,
        ]),
    ]);
}

it('sincroniza lançamentos novos pra conta Inter', function () {
    $contaId = fakeInterCredential(businessId: 1);
    fakeInterExtrato([
        ['idTransacao' => 'tx-001', 'dataInclusao' => '2026-05-07', 'tipoOperacao' => 'C', 'valor' => '100.00', 'titulo' => 'PIX', 'descricao' => 'in'],
        ['idTransacao' => 'tx-002', 'dataInclusao' => '2026-05-07', 'tipoOperacao' => 'D', 'valor' => '50.00',  'titulo' => 'BOLETO', 'descricao' => 'out'],
    ]);

    (new SyncBankStatementsJob())->handle();

    expect(DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $contaId)->count())->toBe(2);
});

it('idempotência: rodar 2× com mesmas transações grava 2 registros (não 4)', function () {
    $contaId = fakeInterCredential(businessId: 1);
    fakeInterExtrato([
        ['idTransacao' => 'tx-001', 'dataInclusao' => '2026-05-07', 'tipoOperacao' => 'C', 'valor' => '100.00', 'titulo' => 'PIX', 'descricao' => 'in'],
        ['idTransacao' => 'tx-002', 'dataInclusao' => '2026-05-07', 'tipoOperacao' => 'D', 'valor' => '50.00',  'titulo' => 'BOLETO', 'descricao' => 'out'],
    ]);

    (new SyncBankStatementsJob())->handle();
    (new SyncBankStatementsJob())->handle();

    expect(DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $contaId)->count())->toBe(2);
});

it('multi-tenant: lançamento de business 1 não vaza pra business 2', function () {
    $contaA = fakeInterCredential(businessId: 1);
    $contaB = fakeInterCredential(businessId: 2);

    fakeInterExtrato([
        ['idTransacao' => 'tx-001', 'dataInclusao' => '2026-05-07', 'tipoOperacao' => 'C', 'valor' => '100', 'titulo' => 'PIX', 'descricao' => 'a'],
    ]);

    (new SyncBankStatementsJob())->handle();

    $rowsA = DB::table('fin_extrato_lancamentos')->where('business_id', 1)->where('conta_bancaria_id', $contaA)->count();
    $rowsB = DB::table('fin_extrato_lancamentos')->where('business_id', 2)->where('conta_bancaria_id', $contaB)->count();

    expect($rowsA)->toBe(1)
        ->and($rowsB)->toBe(1);

    // Cross-check: row do business 1 não veio com business_id 2
    $vazou = DB::table('fin_extrato_lancamentos')
        ->where('business_id', 2)
        ->where('conta_bancaria_id', $contaA)
        ->count();
    expect($vazou)->toBe(0);
});

it('multi-tenant: o bypass do scope é EXPLÍCITO — varre todos os tenants mesmo COM sessão ativa', function () {
    $contaA = fakeInterCredential(businessId: 1);
    $contaB = fakeInterCredential(businessId: 2);

    fakeInterExtrato([
        ['idTransacao' => 'tx-001', 'dataInclusao' => '2026-05-07', 'tipoOperacao' => 'C', 'valor' => '100', 'titulo' => 'PIX', 'descricao' => 'a'],
    ]);

    // Em produção este job roda em fila, SEM sessão — e aí o `BusinessScopeImpl`
    // sai cedo e nenhum filtro é aplicado. Isso torna "cross-tenant deliberado"
    // indistinguível de "esqueceram de filtrar".
    //
    // Com sessão ativa de biz=1, o scope PASSA a aplicar `where business_id = 1`.
    // Sem o `withoutGlobalScope(BusinessScopeImpl::class)` explícito no job, a
    // conta B ficaria sem sincronizar EM SILÊNCIO. Este assert é o que distingue
    // as duas coisas — e é o que morde se alguém remover o bypass explícito.
    session(['user.business_id' => 1]);

    (new SyncBankStatementsJob())->handle();

    expect(DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $contaA)->count())->toBe(1)
        ->and(DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $contaB)->count())->toBe(1);

    // E o isolamento do RESULTADO continua: a linha da conta B grava o
    // business_id dela (2), não o da sessão (1) — o auto-fill do trait não
    // sequestra o payload explícito de `syncConta`.
    expect(DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $contaB)->value('business_id'))->toBe(2);
});

it('skip conta sem credencial Inter (e.g. asaas, c6)', function () {
    DB::table('business')->insert(['id' => 1, 'name' => 'Biz']);

    DB::table('payment_gateway_credentials')->insert([
        'business_id'       => 1,
        'gateway_key'       => 'asaas',
        'ativo'             => true,
        'conta_bancaria_id' => 700,
        'config_json'       => Crypt::encryptString(json_encode(['api_key' => 'k'])),
        'created_at'        => now(),
        'updated_at'        => now(),
    ]);

    DB::table('fin_contas_bancarias')->insert([
        'business_id'  => 1,
        'account_id'   => 700,
        'banco_codigo' => '274',
        'created_at'   => now(),
        'updated_at'   => now(),
    ]);

    Http::fake();

    (new SyncBankStatementsJob())->handle();

    Http::assertNothingSent();
    expect(DB::table('fin_extrato_lancamentos')->count())->toBe(0);
});

it('Tier 0: credencial Inter de outra empresa apontando para o mesmo account_id não liga a conta', function () {
    // Onda 4 (2026-11-24): a ligação conta → credencial exige o mesmo business_id dos dois lados.
    DB::table('business')->insert([['id' => 1, 'name' => 'Biz 1'], ['id' => 2, 'name' => 'Biz 2']]);
    DB::table('payment_gateway_credentials')->insert([
        'business_id'       => 2,
        'gateway_key'       => 'inter',
        'ativo'             => true,
        'conta_bancaria_id' => 800,
        'config_json'       => Crypt::encryptString(json_encode(['client_id' => 'outra-empresa'])),
        'created_at'        => now(),
        'updated_at'        => now(),
    ]);
    DB::table('fin_contas_bancarias')->insert([
        'business_id' => 1, 'account_id' => 800, 'banco_codigo' => '077',
        'created_at'  => now(), 'updated_at' => now(),
    ]);

    Http::fake();

    (new SyncBankStatementsJob())->handle();

    Http::assertNothingSent();
});

it('vínculo antigo: fin_contas_bancarias.payment_gateway_credential_id também liga a conta', function () {
    DB::table('business')->insert(['id' => 1, 'name' => 'Biz 1']);
    $credId = DB::table('payment_gateway_credentials')->insertGetId([
        'business_id' => 1,
        'gateway_key' => 'inter',
        'ativo'       => true,
        'config_json' => Crypt::encryptString(json_encode([
            'client_id'           => 'cid',
            'client_secret'       => 'csec',
            'certificado_crt_b64' => base64_encode(SYNC_EXTRATO_CRT),
            'certificado_key_b64' => base64_encode(SYNC_EXTRATO_KEY),
            'conta_corrente'      => '12345678',
        ])),
        'created_at'  => now(),
        'updated_at'  => now(),
    ]);
    $contaId = DB::table('fin_contas_bancarias')->insertGetId([
        'business_id' => 1, 'banco_codigo' => '077', 'payment_gateway_credential_id' => $credId,
        'created_at'  => now(), 'updated_at' => now(),
    ]);
    fakeInterExtrato([
        ['idTransacao' => 'tx-legado', 'dataInclusao' => '2026-05-07', 'tipoOperacao' => 'C', 'valor' => '10', 'titulo' => 'PIX', 'descricao' => 'a'],
    ]);

    (new SyncBankStatementsJob())->handle();

    expect(DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $contaId)->count())->toBe(1);
});

it('on-demand: passa contaBancariaId pra sincar só uma conta', function () {
    $contaA = fakeInterCredential(businessId: 1);
    $contaB = fakeInterCredential(businessId: 2);

    fakeInterExtrato([
        ['idTransacao' => 'tx-only-a', 'dataInclusao' => '2026-05-07', 'tipoOperacao' => 'C', 'valor' => '10', 'titulo' => 'PIX', 'descricao' => 'a'],
    ]);

    (new SyncBankStatementsJob(contaBancariaId: $contaA))->handle();

    expect(DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $contaA)->count())->toBe(1)
        ->and(DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $contaB)->count())->toBe(0);
});

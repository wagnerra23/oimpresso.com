<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Http\Controllers\ConciliacaoController;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\C6Driver;
use Modules\RecurringBilling\Jobs\SyncBankStatementsJob;
use Tests\Support\WithSeededTenant;

/**
 * Extrato do C6 (API Saldo & Extrato v2.0.1) entra em `fin_extrato_lancamentos`, a tabela que a
 * Conciliação do Financeiro lê — pelo mesmo `SyncBankStatementsJob` diário do Inter.
 *
 * Valor (regra mestre — dupla prova): o C6 manda `amount` positivo em texto e o sentido em
 * `operation_type`. Caminho (a): a linha gravada (`tipo` + `valor`). Caminho (b): o valor com
 * sinal que a própria Conciliação monta para a linha (`normalizeApi`). Entrada de 1.500,00 →
 * +1500.00; saída de 320,40 → -320.40.
 *
 * Tenant 98 (ADR 0358); adversário 99. Nunca biz=4, nunca biz=1.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('fin_extrato_lancamentos')) {
        $this->markTestSkipped('Schema MySQL ausente — roda na lane do PaymentGateway.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->outra = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }

    // Conta do Financeiro com a credencial C6 ligada pelo account_id (wizard do PaymentGateway).
    $this->contaC6 = function (int $biz, string $ambiente = 'production'): int {
        $accountId = DB::table('accounts')->insertGetId([
            'business_id' => $biz, 'name' => 'PEST-C6-' . uniqid(), 'account_number' => '336',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        PaymentGatewayCredential::withoutGlobalScopes()->create([
            'business_id' => $biz, 'gateway_key' => 'c6', 'ambiente' => $ambiente, 'ativo' => true,
            'nome_display' => "C6 {$ambiente}", 'conta_bancaria_id' => $accountId,
            'config_json' => ['client_id' => "cid-{$biz}", 'client_secret' => 's'],
        ]);

        return (int) DB::table('fin_contas_bancarias')->insertGetId([
            'business_id' => $biz, 'account_id' => $accountId, 'banco_codigo' => '336',
            'agencia' => '0001', 'carteira' => '15',
            'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — CNPJ fixture de teste (nao-PII real)
            'beneficiario_razao_social' => 'Teste C6',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    };

    $this->entrada = ['reference' => 'ref-in-' . uniqid(), 'created_at' => '2027-01-12T10:00:00', 'entry_date' => '2027-01-12',
        'amount' => '1500.00', 'title' => 'Pix Recebido', 'description' => 'Pagamento boleto', 'operation_type' => 'INCOMING',
        'transaction_type' => 'CREDIT_QRCODE_PIX_PAYMENT_RECEIVED'];
    $this->saida = ['reference' => 'ref-out-' . uniqid(), 'created_at' => '2027-01-13T09:00:00', 'entry_date' => '2027-01-13',
        'amount' => '320.40', 'title' => 'Pix Enviado', 'description' => 'Fornecedor', 'operation_type' => 'OUTGOING',
        'transaction_type' => 'DEBIT_PIX_PAYMENT_REALIZED'];

    $this->fakeC6 = fn (array $entries) => Http::fake([
        '*/v1/auth/'      => Http::response(['access_token' => 'tk', 'expires_in' => 600], 200),
        '*/v1/statement/*' => Http::response(['entries' => $entries], 200),
    ]);
});

function c6ValorNaConciliacao(int $linhaId): float
{
    $linha = DB::table('fin_extrato_lancamentos')->where('id', $linhaId)->first();
    $ref = new ReflectionMethod(ConciliacaoController::class, 'normalizeApi');
    $ref->setAccessible(true);

    return (float) $ref->invoke(new ConciliacaoController(), $linha)['valor'];
}

it('o sync diário grava o extrato do C6 com o sentido certo, lido igual pela Conciliação, sem duplicar', function () {
    $conta = ($this->contaC6)($this->biz);
    ($this->fakeC6)([$this->entrada, $this->saida]);

    (new SyncBankStatementsJob($conta))->handle();
    (new SyncBankStatementsJob($conta))->handle(); // re-sync: mesma reference, nada novo

    $linhas = DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $conta)->orderBy('data')->get();
    expect($linhas)->toHaveCount(2);

    [$in, $out] = [$linhas[0], $linhas[1]];
    // Caminho (a): o que foi gravado.
    expect($in->tipo)->toBe('C')->and((float) $in->valor)->toBe(1500.0)->and($in->data)->toBe('2027-01-12')
        ->and((int) $in->business_id)->toBe($this->biz)->and($in->idempotency_key)->toBe($this->entrada['reference']);
    expect($out->tipo)->toBe('D')->and((float) $out->valor)->toBe(320.40);
    // Caminho (b): o valor com sinal que a tela de Conciliação monta.
    expect(c6ValorNaConciliacao((int) $in->id))->toBe(1500.0)
        ->and(c6ValorNaConciliacao((int) $out->id))->toBe(-320.40);
});

it('credencial de sandbox não alimenta o extrato da conta', function () {
    $conta = ($this->contaC6)($this->biz, 'sandbox');
    ($this->fakeC6)([$this->entrada]);

    (new SyncBankStatementsJob($conta))->handle();

    expect(DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $conta)->count())->toBe(0);
    Http::assertNothingSent();
});

it('período maior que 30 dias é pedido ao C6 em janelas de no máximo 30 dias', function () {
    ($this->contaC6)($this->biz);
    $cred = PaymentGatewayCredential::withoutGlobalScopes()->where('business_id', $this->biz)->where('gateway_key', 'c6')->latest('id')->first();
    ($this->fakeC6)([]);

    app(C6Driver::class)->extrato($cred, new DateTimeImmutable('2027-01-01'), new DateTimeImmutable('2027-02-15'));

    $janelas = collect(Http::recorded())
        ->map(fn ($par) => $par[0])
        ->filter(fn (HttpRequest $r) => str_contains($r->url(), '/v1/statement/'))
        ->map(fn (HttpRequest $r) => $r['start_date'] . '..' . $r['end_date'])
        ->values()->all();
    expect($janelas)->toBe(['2027-01-01..2027-01-30', '2027-01-31..2027-02-15']);
});

it('[T0] o sync de uma conta da empresa 98 grava só nela, com o business_id dela', function () {
    $c98 = ($this->contaC6)($this->biz);
    $c99 = ($this->contaC6)($this->outra);
    ($this->fakeC6)([$this->entrada]);

    (new SyncBankStatementsJob($c98))->handle();

    expect((int) DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $c98)->value('business_id'))->toBe($this->biz)
        ->and(DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $c99)->count())->toBe(0);
});

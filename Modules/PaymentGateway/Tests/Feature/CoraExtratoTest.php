<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Http\Controllers\ConciliacaoController;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Drivers\CoraDriver;
use Modules\RecurringBilling\Jobs\SyncBankStatementsJob;
use Tests\Support\WithSeededTenant;

/**
 * Extrato da Cora entra em `fin_extrato_lancamentos`, a tabela que a Conciliação do Financeiro
 * lê, pelo mesmo `SyncBankStatementsJob` diário do Inter e do C6.
 *
 * Valor (regra mestre — dupla prova): a Cora manda `amount` em CENTAVOS inteiros e o sentido em
 * `type`. Caminho (a): a linha gravada (`tipo` + `valor` em reais). Caminho (b): o valor com sinal
 * que a própria Conciliação monta (`normalizeApi`). Entrada de 150000 centavos → +1500.00; saída
 * de 32040 centavos → -320.40. BLOCK/UNBLOCK (bloqueio de saldo) não entram.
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

    $this->contaCora = function (int $biz, string $ambiente = 'production'): int {
        $accountId = DB::table('accounts')->insertGetId([
            'business_id' => $biz, 'name' => 'PEST-CORA-' . uniqid(), 'account_number' => '403',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        PaymentGatewayCredential::withoutGlobalScopes()->create([
            'business_id' => $biz, 'gateway_key' => 'cora', 'ambiente' => $ambiente, 'ativo' => true,
            'nome_display' => "Cora {$ambiente}", 'conta_bancaria_id' => $accountId,
            'config_json' => ['client_id' => "int-cora-{$biz}"],
        ]);

        return (int) DB::table('fin_contas_bancarias')->insertGetId([
            'business_id' => $biz, 'account_id' => $accountId, 'banco_codigo' => '403',
            'agencia' => '0001', 'carteira' => '1',
            'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — CNPJ fixture de teste (nao-PII real)
            'beneficiario_razao_social' => 'Teste Cora',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    };

    $u = uniqid();
    $this->entrada = ['id' => "ent_in{$u}", 'type' => 'CREDIT', 'amount' => 150000, 'createdAt' => '2027-01-12T13:00:00+00',
        'transaction' => ['id' => "trx_in{$u}", 'type' => 'PIX', 'description' => 'Pix recebido',
            'counterParty' => ['name' => 'Cliente Teste', 'identity' => '00000000000000']]]; // pii-allowlist — CNPJ fixture de teste (nao-PII real)
    // 01:30 UTC do dia 14 = 22:30 de Brasília do dia 13.
    $this->saida = ['id' => "ent_out{$u}", 'type' => 'DEBIT', 'amount' => 32040, 'createdAt' => '2027-01-14T01:30:00+00',
        'transaction' => ['id' => "trx_out{$u}", 'type' => 'TRANSFER', 'description' => 'Fornecedor']];
    $this->bloqueio = ['id' => "ent_blk{$u}", 'type' => 'BLOCK', 'amount' => 99900, 'createdAt' => '2027-01-13T12:00:00+00',
        'transaction' => ['id' => "trx_blk{$u}", 'type' => 'JUD_BLOCKER', 'description' => 'Bloqueio judicial']];

    $this->fakeCora = fn (array $entries) => Http::fake([
        '*/token'                      => Http::response(['access_token' => 'jwt', 'expires_in' => 86400], 200),
        '*/bank-statement/statement*'  => Http::response(['start' => ['date' => '', 'balance' => 0], 'entries' => $entries, 'end' => ['date' => '', 'balance' => 0], 'header' => []], 200),
    ]);
});

function coraValorNaConciliacao(int $linhaId): float
{
    $linha = DB::table('fin_extrato_lancamentos')->where('id', $linhaId)->first();
    $ref = new ReflectionMethod(ConciliacaoController::class, 'normalizeApi');
    $ref->setAccessible(true);

    return (float) $ref->invoke(new ConciliacaoController(), $linha)['valor'];
}

it('o sync diário grava o extrato da Cora em reais com o sentido certo, lido igual pela Conciliação, sem duplicar', function () {
    $conta = ($this->contaCora)($this->biz);
    ($this->fakeCora)([$this->entrada, $this->saida, $this->bloqueio]);

    (new SyncBankStatementsJob($conta))->handle();
    (new SyncBankStatementsJob($conta))->handle(); // re-sync: mesmos ids, nada novo

    $linhas = DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $conta)->orderBy('data')->get();
    expect($linhas)->toHaveCount(2); // o BLOCK não entra

    [$in, $out] = [$linhas[0], $linhas[1]];
    // Caminho (a): o que foi gravado — centavos viraram reais.
    expect($in->tipo)->toBe('C')->and((float) $in->valor)->toBe(1500.0)->and($in->data)->toBe('2027-01-12')
        ->and($in->idempotency_key)->toBe($this->entrada['id'])
        ->and($in->contraparte_nome)->toBe('Cliente Teste');
    // 01:30 UTC do dia 14 é dia 13 em Brasília.
    expect($out->tipo)->toBe('D')->and((float) $out->valor)->toBe(320.40)->and($out->data)->toBe('2027-01-13');
    // Caminho (b): o valor com sinal que a tela de Conciliação monta.
    expect(coraValorNaConciliacao((int) $in->id))->toBe(1500.0)
        ->and(coraValorNaConciliacao((int) $out->id))->toBe(-320.40);
});

it('credencial de stage não alimenta o extrato da conta', function () {
    $conta = ($this->contaCora)($this->biz, 'sandbox');
    ($this->fakeCora)([$this->entrada]);

    (new SyncBankStatementsJob($conta))->handle();

    expect(DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $conta)->count())->toBe(0);
    Http::assertNothingSent();
});

it('lê as páginas até vir uma incompleta, no host da Integração Direta', function () {
    ($this->contaCora)($this->biz);
    $cred = PaymentGatewayCredential::withoutGlobalScopes()->where('business_id', $this->biz)->where('gateway_key', 'cora')->sole();
    $cheia = array_map(fn ($i) => ['id' => "ent_p{$i}", 'type' => 'CREDIT', 'amount' => 100, 'createdAt' => '2027-01-12T13:00:00+00'], range(1, 200));
    Http::fake([
        '*/token' => Http::response(['access_token' => 'jwt'], 200),
        '*/bank-statement/statement*' => Http::sequence()
            ->push(['entries' => $cheia], 200)
            ->push(['entries' => [$this->entrada]], 200),
    ]);

    $l = app(CoraDriver::class)->extrato($cred, new DateTimeImmutable('2027-01-01'), new DateTimeImmutable('2027-01-31'));

    expect($l)->toHaveCount(201);
    $paginas = collect(Http::recorded())->map(fn ($p) => $p[0])
        ->filter(fn (HttpRequest $r) => str_contains($r->url(), '/bank-statement/statement'))
        ->values();
    expect($paginas)->toHaveCount(2)
        ->and($paginas[0]->url())->toStartWith('https://matls-clients.api.cora.com.br/bank-statement/statement')
        ->and($paginas[0]['start'])->toBe('2027-01-01')->and($paginas[0]['end'])->toBe('2027-01-31')
        ->and((int) $paginas[0]['page'])->toBe(1)->and((int) $paginas[1]['page'])->toBe(2);
});

it('[T0] o sync de uma conta da empresa 98 grava só nela, com o business_id dela', function () {
    $c98 = ($this->contaCora)($this->biz);
    $c99 = ($this->contaCora)($this->outra);
    ($this->fakeCora)([$this->entrada]);

    (new SyncBankStatementsJob($c98))->handle();

    expect((int) DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $c98)->value('business_id'))->toBe($this->biz)
        ->and(DB::table('fin_extrato_lancamentos')->where('conta_bancaria_id', $c99)->count())->toBe(0);
});

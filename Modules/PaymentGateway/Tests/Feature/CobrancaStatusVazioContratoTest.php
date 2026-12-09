<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\PaymentGateway\Services\StatusDaCobrancaMigrada;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Derivado do defeito medido em produção (2026-12-09), não do código: a lista de /financeiro/cobranca
 * mostrava a coluna Status vazia e as abas com 0, porque o backfill WR2 gravou `'aguardando'` (fora do
 * enum) e o MySQL sem modo estrito guardou string vazia.
 *
 * A fixture reproduz o defeito do mesmo jeito: grava `'aguardando'` com o modo estrito desligado só
 * naquele INSERT. MySQL · tenant 98 (ADR 0358), adversário = 99. DatabaseTransactions.
 */
function csvGravarComoNoBackfill(int $biz, string $origemType, ?int $origemId, array $payload = []): int
{
    $modo = DB::selectOne('SELECT @@SESSION.sql_mode AS m')->m;
    DB::statement("SET SESSION sql_mode = 'NO_ENGINE_SUBSTITUTION'");
    try {
        DB::table('cobrancas')->insert([
            'business_id' => $biz, 'tipo' => 'boleto', 'status' => 'aguardando', 'valor_centavos' => 1000,
            'vencimento' => '2026-06-01', 'descricao' => 'teste status vazio',
            'idempotency_key' => 'csv-'.uniqid('', true), 'origem_type' => $origemType, 'origem_id' => $origemId,
            'payload_gateway' => json_encode($payload), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return (int) DB::getPdo()->lastInsertId();
    } finally {
        DB::statement('SET SESSION sql_mode = ?', [$modo]);
    }
}

function csvFatura(int $biz, string $status): int
{
    $owner = (int) DB::table('business')->where('id', $biz)->value('owner_id');
    $contato = (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'ZZ CSV '.uniqid(), 'mobile' => '0',
        'created_by' => $owner, 'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('rb_invoices')->insertGetId([
        'business_id' => $biz, 'contact_id' => $contato, 'numero_documento' => 'CSV-'.uniqid(),
        'valor' => 10, 'status' => $status, 'vencimento' => '2026-06-01', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function csvStatus(int $id): string
{
    return (string) DB::table('cobrancas')->where('id', $id)->value('status');
}

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('rb_invoices')) {
        $this->markTestSkipped('Schema MySQL ausente — roda na lane paymentgateway-pest.');
    }
    $this->biz = $this->seededTenant()->id;
    $this->outra = $this->seededSupportClientTenant()->id;
});

it('a fixture reproduz o defeito: valor fora do enum vira status vazio', function () {
    $id = csvGravarComoNoBackfill($this->biz, 'avulsa', null);

    expect(csvStatus($id))->toBe('');
});

it('o mapa do legado só devolve valor do enum', function () {
    $saidas = [
        StatusDaCobrancaMigrada::deFaturaRb('open'), StatusDaCobrancaMigrada::deFaturaRb('paid'),
        StatusDaCobrancaMigrada::deFaturaRb('overdue'), StatusDaCobrancaMigrada::deFaturaRb('canceled'),
        StatusDaCobrancaMigrada::deFaturaRb('refunded'), StatusDaCobrancaMigrada::deFaturaRb(null),
        StatusDaCobrancaMigrada::deBoletoFirebird(null), StatusDaCobrancaMigrada::deBoletoFirebird('EMABERTO'),
        StatusDaCobrancaMigrada::deBoletoFirebird('VENCIDO'), StatusDaCobrancaMigrada::deBoletoFirebird('expirado'),
    ];

    expect($saidas)->toBe(['emitida', 'paga', 'vencida', 'cancelada', 'cancelada', 'emitida', 'emitida', 'emitida', 'vencida', 'vencida']);
    foreach ($saidas as $s) {
        expect(StatusDaCobrancaMigrada::VALIDOS)->toContain($s);
    }
});

it('simulação não grava nada', function () {
    $id = csvGravarComoNoBackfill($this->biz, 'avulsa', null, ['firebird' => ['situacao_boleto' => 'VENCIDO']]);

    $this->artisan('paymentgateway:cobrancas-status-vazio', ['--business' => $this->biz])->assertSuccessful();

    expect(csvStatus($id))->toBe('');
});

it('aplicar deriva o status da origem: fatura RB e situação do boleto Firebird', function () {
    $aberta = csvGravarComoNoBackfill($this->biz, 'invoice', csvFatura($this->biz, 'open'));
    $atrasada = csvGravarComoNoBackfill($this->biz, 'invoice', csvFatura($this->biz, 'overdue'));
    $vencido = csvGravarComoNoBackfill($this->biz, 'avulsa', null, ['firebird' => ['situacao_boleto' => 'VENCIDO']]);
    $semSituacao = csvGravarComoNoBackfill($this->biz, 'avulsa', null, ['firebird' => ['situacao_boleto' => null]]);

    $this->artisan('paymentgateway:cobrancas-status-vazio', ['--business' => $this->biz, '--aplicar' => true])->assertSuccessful();

    expect(csvStatus($aberta))->toBe('emitida')
        ->and(csvStatus($atrasada))->toBe('vencida')
        ->and(csvStatus($vencido))->toBe('vencida')
        ->and(csvStatus($semSituacao))->toBe('emitida');
});

it('aplicar de novo não muda nada (idempotente)', function () {
    $id = csvGravarComoNoBackfill($this->biz, 'invoice', csvFatura($this->biz, 'overdue'));
    $this->artisan('paymentgateway:cobrancas-status-vazio', ['--business' => $this->biz, '--aplicar' => true])->assertSuccessful();
    DB::table('cobrancas')->where('id', $id)->update(['status' => 'paga']);

    $this->artisan('paymentgateway:cobrancas-status-vazio', ['--business' => $this->biz, '--aplicar' => true])->assertSuccessful();

    expect(csvStatus($id))->toBe('paga');
});

it('corrigir a 98 não toca a 99, e a fatura da 99 não decide o status da 98', function () {
    $da99 = csvGravarComoNoBackfill($this->outra, 'avulsa', null, ['firebird' => ['situacao_boleto' => 'VENCIDO']]);
    // Cobrança da 98 apontando para uma fatura VENCIDA da 99: o join exige a mesma empresa,
    // então a 98 não enxerga a fatura alheia e fica como emitida.
    $forjada = csvGravarComoNoBackfill($this->biz, 'invoice', csvFatura($this->outra, 'overdue'));

    $this->artisan('paymentgateway:cobrancas-status-vazio', ['--business' => $this->biz, '--aplicar' => true])->assertSuccessful();

    expect(csvStatus($da99))->toBe('')
        ->and(csvStatus($forjada))->toBe('emitida');
});

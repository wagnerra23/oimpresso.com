<?php

declare(strict_types=1);

use App\Transaction;
use App\TransactionPayment;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\Concerns\BusinessScopeImpl;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\RegrasDreDaEmpresa;
use Tests\Support\EstoqueFixture;

/**
 * ADR 0482 D2 ligada POR EMPRESA (D-G6). Venda final paga no ato:
 *   - chave desligada → comportamento antigo (título cancelado / sem título), byte a byte;
 *   - chave ligada    → título QUITADO, com a baixa do pagamento;
 *   - a chave de uma empresa não muda a outra (98 × 99, ADR 0093/0358);
 *   - financeiro:aplicar-regra-d2 regulariza o passado e é idempotente.
 *
 * Período 2099-06, dentro de transação desfeita (fin_titulos não aceita delete).
 * Casos: UC-D2-01..05.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('fin_titulos')) {
        $this->markTestSkipped('Financeiro usa schema MySQL (fin_titulos ausente).');
    }

    $this->bizId = (int) $this->seededTenant()->id;
    $this->local = EstoqueFixture::locationId($this->bizId, '-D2-'.uniqid());
    $this->userId = EstoqueFixture::userId($this->bizId);
});

/** Venda final paga no ato, gravada como o PDV grava: transação já 'paid' + pagamento. */
function d2VendaPaga(int $biz, int $local, int $userId, float $total): Transaction
{
    $tx = Transaction::create([
        'business_id' => $biz,
        'location_id' => $local,
        'type' => 'sell',
        'status' => 'final',
        'payment_status' => 'paid',
        'contact_id' => null,
        'invoice_no' => 'D2-'.Str::random(8),
        'transaction_date' => '2099-06-10 10:00:00',
        'total_before_tax' => $total,
        'final_total' => $total,
        'created_by' => $userId,
    ]);

    TransactionPayment::create([
        'transaction_id' => $tx->id,
        'business_id' => $biz,
        'amount' => $total,
        'method' => 'cash',
        'paid_on' => '2099-06-10 10:00:00',
        'created_by' => $userId,
    ]);

    return $tx;
}

function d2Titulo(Transaction $tx): ?Titulo
{
    // SUPERADMIN: leitura do teste por business_id explícito (a venda pode ser de outra empresa)
    return Titulo::query()->withoutGlobalScope(BusinessScopeImpl::class)
        ->where('business_id', $tx->business_id)->where('origem', 'venda')
        ->where('origem_id', $tx->id)->whereNull('parcela_numero')->first();
}

function d2Baixas(Titulo $t): int
{
    // SUPERADMIN: leitura do teste por business_id explícito
    return TituloBaixa::query()->withoutGlobalScope(BusinessScopeImpl::class)
        ->where('business_id', $t->business_id)->where('titulo_id', $t->id)->count();
}

test('UC-D2-01 chave desligada: venda paga no ato segue sem título vivo (comportamento antigo)', function () {
    RegrasDreDaEmpresa::definir($this->bizId, 'd2', false);

    $titulo = d2Titulo(d2VendaPaga($this->bizId, $this->local, $this->userId, 100.00));

    expect($titulo === null || $titulo->status === 'cancelado')->toBeTrue();
});

test('UC-D2-02 chave ligada: venda paga no ato fica com título QUITADO e uma baixa do valor', function () {
    RegrasDreDaEmpresa::definir($this->bizId, 'd2', true);

    $titulo = d2Titulo(d2VendaPaga($this->bizId, $this->local, $this->userId, 100.00));

    expect($titulo)->not->toBeNull();
    expect($titulo->status)->toBe('quitado');
    expect((float) $titulo->valor_total)->toBe(100.0);
    expect((float) $titulo->valor_aberto)->toBe(0.0);
    expect(d2Baixas($titulo))->toBe(1);
});

test('UC-D2-03 Tier 0: a chave da empresa 98 não liga a D2 na 99', function () {
    $alheio = (int) $this->seededSupportClientTenant()->id;
    expect($alheio)->not->toBe($this->bizId);

    RegrasDreDaEmpresa::definir($this->bizId, 'd2', true);
    RegrasDreDaEmpresa::definir($alheio, 'd2', false);

    expect(RegrasDreDaEmpresa::ativa($alheio, 'd2'))->toBeFalse();

    $localAlheio = EstoqueFixture::locationId($alheio, '-D2-'.uniqid());
    $titulo = d2Titulo(d2VendaPaga($alheio, $localAlheio, EstoqueFixture::userId($alheio), 777.00));

    expect($titulo === null || $titulo->status === 'cancelado')->toBeTrue();
});

test('UC-D2-04 aplicar-regra-d2 --apply regulariza a venda paga do passado e é idempotente', function () {
    RegrasDreDaEmpresa::definir($this->bizId, 'd2', false);
    $tx = d2VendaPaga($this->bizId, $this->local, $this->userId, 150.00);
    $antes = d2Titulo($tx);
    expect($antes === null || $antes->status === 'cancelado')->toBeTrue();

    $args = ['--business' => $this->bizId, '--de' => '2099-06', '--apply' => true];
    expect(Artisan::call('financeiro:aplicar-regra-d2', $args))->toBe(0);
    expect(Artisan::call('financeiro:aplicar-regra-d2', $args))->toBe(0);

    $titulo = d2Titulo($tx);
    expect(RegrasDreDaEmpresa::ativa($this->bizId, 'd2'))->toBeTrue();
    expect($titulo->status)->toBe('quitado');
    expect(d2Baixas($titulo))->toBe(1);
});

test('UC-D2-05 aplicar-regra-d2 sem --apply não grava nada nem liga a chave', function () {
    RegrasDreDaEmpresa::definir($this->bizId, 'd2', false);
    $tx = d2VendaPaga($this->bizId, $this->local, $this->userId, 150.00);
    $antes = d2Titulo($tx)?->status;

    expect(Artisan::call('financeiro:aplicar-regra-d2', ['--business' => $this->bizId, '--de' => '2099-06', '--dry-run' => true]))->toBe(0);

    expect(RegrasDreDaEmpresa::ativa($this->bizId, 'd2'))->toBeFalse();
    expect(d2Titulo($tx)?->status)->toBe($antes);
});

<?php

declare(strict_types=1);
// Cobre UC-CIDX-49 (Index.casos.md) — números do resumo do Extrato na gaveta, vindos do servidor.

use App\Http\Controllers\ContactController;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * G-17 (2026-12-16): o Extrato da gaveta mostra "Valor total" e "Crédito a favor". Os dois saem de
 * ContactController::buildClienteIndexCustomers, na mesma linha do cliente que já traz OS e saldo.
 *
 * - valor_total = soma de final_total das vendas sem rascunho nem cancelada (o recorte da aba
 *   Vendas) e sem bonificação (como o valor_aberto, UC-SBON-09).
 * - credito_a_favor = contacts.balance quando positivo (adiantamento do cliente); 0 caso contrário.
 *
 * Só leitura: nada é gravado fora do fixture, e o fixture é revertido por caso. Tenant 98 (ADR 0358).
 * Os valores esperados são somados à mão a partir do fixture (caminho independente da SQL).
 * Não roda local (proibicoes.md): lane `PHP / Pest (Cliente · MySQL)`.
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente — roda na lane cliente-pest.yml.');
    }

    $this->bizId = EstoqueFixture::businessId();
    expect($this->bizId)->toBe(98);
    $this->outroBizId = EstoqueFixture::secondBusinessId();

    $this->user = $this->usuarioComPermissoes(['customer.view'], $this->seededTenant());
    $this->actingAs($this->user);
    session(['user.business_id' => $this->bizId, 'user.id' => $this->user->id]);
    $this->prefixo = 'CEXR'.strtoupper(substr(uniqid(), -6)).'-';
});

function cexrCliente(object $t, string $nome, float $balance = 0.0): int
{
    $linha = [
        'business_id' => $t->bizId, 'type' => 'customer', 'name' => $t->prefixo.$nome,
        'contact_status' => 'active', 'created_by' => $t->user->id, 'balance' => $balance,
        'created_at' => now(), 'updated_at' => now(),
    ];
    if (Schema::hasColumn('contacts', 'is_customer')) {
        $linha['is_customer'] = 1;
    }

    return (int) DB::table('contacts')->insertGetId($linha);
}

function cexrVenda(object $t, int $bizId, int $contactId, float $total, string $status = 'final', ?string $subType = null): void
{
    DB::table('transactions')->insert([
        'business_id' => $bizId,
        'location_id' => EstoqueFixture::locationId($bizId, 'CEXR'),
        'contact_id' => $contactId,
        'created_by' => $t->user->id,
        'type' => 'sell',
        'sub_type' => $subType,
        'status' => $status,
        'payment_status' => 'paid',
        'is_direct_sale' => 1,
        'invoice_no' => $t->prefixo.uniqid(),
        'transaction_date' => now(),
        'total_before_tax' => $total,
        'final_total' => $total,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function cexrLinha(object $t, int $contactId): array
{
    request()->merge(['q' => $t->prefixo, 'per_page' => 100]);
    $m = new ReflectionMethod(ContactController::class, 'buildClienteIndexCustomers');
    $m->setAccessible(true);
    $payload = $m->invoke(app(ContactController::class), $t->bizId, 'customer');
    $linha = collect($payload['data'])->firstWhere('id', $contactId);
    expect($linha)->not->toBeNull();

    return $linha;
}

it('UC-CIDX-49 "Valor total" soma as vendas válidas e deixa de fora rascunho, cancelada e bonificação', function () {
    $c = cexrCliente($this, 'Soma');
    cexrVenda($this, $this->bizId, $c, 100.00);
    cexrVenda($this, $this->bizId, $c, 250.50);
    cexrVenda($this, $this->bizId, $c, 999.00, 'draft');
    cexrVenda($this, $this->bizId, $c, 777.00, 'cancelled');
    cexrVenda($this, $this->bizId, $c, 50.00, 'final', 'bonificacao');

    $linha = cexrLinha($this, $c);

    // À mão: 100,00 + 250,50 = 350,50. Rascunho, cancelada e bonificação ficam fora.
    expect((float) $linha['valor_total'])->toBe(350.50)
        // As 5 vendas seguem contando como OS (critério de total_os inalterado).
        ->and((int) $linha['total_os'])->toBe(5);
});

it('UC-CIDX-49 "Crédito a favor" é o saldo a favor do cadastro; saldo negativo ou zero dá 0', function () {
    $comCredito = cexrCliente($this, 'Credito', 80.25);
    $semCredito = cexrCliente($this, 'Deve', -20.00);

    expect((float) cexrLinha($this, $comCredito)['credito_a_favor'])->toBe(80.25)
        ->and((float) cexrLinha($this, $semCredito)['credito_a_favor'])->toBe(0.0)
        // Sem venda, o valor total é zero.
        ->and((float) cexrLinha($this, $semCredito)['valor_total'])->toBe(0.0);
});

it('UC-CIDX-49 [T0] venda de outra empresa não entra no "Valor total"', function () {
    if ($this->outroBizId === null) {
        $this->markTestSkipped('Segunda empresa não semeada — o caso cross-tenant precisa dela.');
    }

    $c = cexrCliente($this, 'OutraEmpresa');
    cexrVenda($this, $this->outroBizId, $c, 333.00);
    expect((float) cexrLinha($this, $c)['valor_total'])->toBe(0.0);

    // Controle positivo: a mesma venda nesta empresa conta.
    cexrVenda($this, $this->bizId, $c, 333.00);
    expect((float) cexrLinha($this, $c)['valor_total'])->toBe(333.0);
});

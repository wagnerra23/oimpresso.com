<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tier 0 — o cliente da cobrança tem de ser da empresa da sessão (`CobrancaController::store/storeCartao`
 * gravava `contact_id` sem filtro de empresa). Auditoria Financeiro 2026-11-05, lote 0, PR 0.2.
 *
 * Este arquivo também cobria o UC-CP-01 (conta bancária alheia na baixa de Contas a Pagar). A tela e a
 * baixa própria dela saíram em 2026-12-10 (redirect para a Visão Unificada); a mesma regra na baixa
 * da Unificada é o UC-FUNI-04 (`BaixaConservacaoValorContratoTest`).
 *
 * Tenant 98 (seededTenant) contra o 99 (ADR 0358). Nunca biz=4 nem biz=1.
 * ⚠️ Skip em SQLite: leia as assertions, não "0 failed" (LC-13).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requer MySQL (schema fin_* + UltimatePOS).');
    }
    foreach (['fin_contas_bancarias', 'accounts', 'contacts'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente — financeiro:install pendente.");
        }
    }

    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->user = $this->usuarioComPermissoes([
        'financeiro.dashboard.view',
    ]);

    session([
        'user.business_id' => $this->b98,
        'user.id'          => $this->user->id,
        'business.id'      => $this->b98,
    ]);
});

function cp12Conta(int $biz): int
{
    $accountId = DB::table('accounts')->insertGetId([
        'business_id' => $biz, 'name' => 'PEST-CP12-'.uniqid(), 'account_number' => '999',
        'created_at' => now(), 'updated_at' => now(),
    ]);

    return (int) DB::table('fin_contas_bancarias')->insertGetId([
        'business_id' => $biz, 'account_id' => $accountId, 'banco_codigo' => '077', 'agencia' => '0001',
        'carteira' => '112',
        'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — CNPJ fixture de teste (nao-PII real)
        'beneficiario_razao_social' => 'Teste CP12', 'created_at' => now(), 'updated_at' => now(),
    ]);
}

function cp12Contato(int $biz, int $userId): int
{
    return (int) DB::table('contacts')->insertGetId([
        'business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente CP12 '.uniqid(), 'mobile' => '',
        'contact_id' => 'CP12-'.uniqid(), 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('Tier 0 · cobrança com cliente de outra empresa é recusada na validação (CobrancaController)', function () {
    $conta = cp12Conta($this->b98);
    $payload = fn (int $contactId) => [
        // tipo=card devolve erro antes de chamar o gateway — o teste não sai para a rede.
        'tipo' => 'card', 'valor_centavos' => 1000, 'vencimento' => now()->addDays(5)->toDateString(),
        'account_id' => $conta, 'contact_id' => $contactId, 'payer_name' => 'Pagador teste',
    ];

    $alheio = $this->actingAs($this->user)
        ->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)
        ->from('/financeiro/cobranca')
        ->post('/financeiro/cobranca/emitir', $payload(cp12Contato($this->b99, $this->user->id)));
    $alheio->assertSessionHasErrors('contact_id');

    // Controle: com cliente da própria empresa a validação passa e o fluxo chega ao `tipo`.
    $proprio = $this->actingAs($this->user)
        ->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class)
        ->from('/financeiro/cobranca')
        ->post('/financeiro/cobranca/emitir', $payload(cp12Contato($this->b98, $this->user->id)));
    $proprio->assertSessionDoesntHaveErrors('contact_id');
    $proprio->assertSessionHasErrors('tipo');
});

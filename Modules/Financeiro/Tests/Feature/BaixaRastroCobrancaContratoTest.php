<?php
// @covers-us US-FIN-086

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Listeners\OnCobrancaPagaCreateFinanceiroTitulo;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\LinkDePagamentoDoTitulo;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Tests\Support\WithSeededTenant;

/**
 * US-FIN-086 — a baixa feita quando o banco avisa o pagamento aponta para a cobrança que pagou.
 *
 * Tenant 98 (ADR 0358). Nunca biz=4, nunca biz=1. Nenhum valor muda: os casos conferem que a
 * baixa sai com o mesmo valor de antes e, além disso, com o `cobranca_id`.
 *
 * Números feitos à mão: título de 150,00 · banco avisa 15000 centavos → baixa de 150,00.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    foreach (['fin_titulo_baixas', 'fin_titulos', 'cobrancas', 'payment_gateway_credentials', 'fin_titulo_links_pagamento'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}) — roda na lane MySQL.");
        }
    }
    if (! Schema::hasColumn('fin_titulo_baixas', 'cobranca_id')) {
        $this->fail('fin_titulo_baixas.cobranca_id ausente: a migration 2026_12_09_100000 não rodou.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }
    $this->user = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant());

    $this->cred = $cred = (int) DB::table('payment_gateway_credentials')->insertGetId([
        'business_id' => $this->biz, 'gateway_key' => 'inter', 'ambiente' => 'sandbox', 'ativo' => true,
        'nome_display' => 'Rastro teste', 'config_json' => '{}', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $account = (int) DB::table('accounts')->insertGetId([
        'business_id' => $this->biz, 'name' => 'Conta rastro teste', 'account_number' => '779',
        'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('fin_contas_bancarias')->insert([
        'business_id' => $this->biz, 'account_id' => $account, 'banco_codigo' => '077', 'agencia' => '0001',
        'carteira' => '112', 'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
        'beneficiario_razao_social' => 'Teste', 'payment_gateway_credential_id' => $cred,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->novaCobranca = fn (string $origemType, ?int $origemId) => (int) DB::table('cobrancas')->insertGetId([
        'business_id' => $this->biz, 'payment_gateway_credential_id' => $this->cred, 'gateway_external_id' => 'ext-' . uniqid(),
        'tipo' => 'boleto', 'status' => 'paga', 'valor_centavos' => 15000, 'valor_pago_centavos' => 15000,
        'vencimento' => now()->toDateString(), 'paga_em' => now(), 'payer_name' => 'Cliente rastro',
        'origem_type' => $origemType, 'origem_id' => $origemId, 'forma_pagamento' => 'boleto',
        'idempotency_key' => 'idem-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->bancoAvisa = fn (int $cobrancaId, string $origemType, ?int $origemId) => (new OnCobrancaPagaCreateFinanceiroTitulo())
        ->handle(new CobrancaPaga(
            cobrancaId: $cobrancaId, businessId: $this->biz, valorPagoCentavos: 15000, pagaEm: new DateTimeImmutable(),
            formaPagamento: 'boleto', occurredAt: new DateTimeImmutable(), payerCpfCnpj: null,
            origemType: $origemType, origemId: $origemId,
        ));
});

it('UC-FBT-05 · US-FIN-086 · boleto do título pago: a baixa aponta para a cobrança, com o mesmo valor de antes', function () {
    config(['financeiro.link_pagamento.enabled' => true]);
    $titulo = Titulo::create([
        'business_id' => $this->biz, 'numero' => 'RST-' . bin2hex(random_bytes(3)), 'tipo' => 'receber',
        'status' => 'aberto', 'cliente_descricao' => 'Cliente rastro', 'valor_total' => 150.0, 'valor_aberto' => 150.0,
        'moeda' => 'BRL', 'emissao' => now()->toDateString(), 'vencimento' => now()->addDays(5)->toDateString(),
        'competencia_mes' => now()->format('Y-m'), 'origem' => 'manual', 'created_by' => $this->user->id,
    ]);
    app(LinkDePagamentoDoTitulo::class)->gerar($this->biz, (int) $titulo->id, $this->user->id);
    $cobrancaId = ($this->novaCobranca)('fin_titulo', (int) $titulo->id);

    ($this->bancoAvisa)($cobrancaId, 'fin_titulo', (int) $titulo->id);

    $baixas = DB::table('fin_titulo_baixas')->where('business_id', $this->biz)->where('titulo_id', $titulo->id)->get();
    expect($baixas)->toHaveCount(1)
        ->and((int) $baixas[0]->cobranca_id)->toBe($cobrancaId)
        ->and(number_format((float) $baixas[0]->valor_baixa, 2, '.', ''))->toBe('150.00');

    // O log de atividade da baixa também carrega o vínculo.
    $log = DB::table('activity_log')->where('log_name', 'financeiro.baixa')
        ->where('subject_id', $baixas[0]->id)->orderByDesc('id')->value('properties');
    expect(json_decode((string) $log, true)['attributes']['cobranca_id'] ?? null)->toBe($cobrancaId);
});

it('UC-FBT-05 · US-FIN-086 · empresa dona do SaaS: o título PG- nasce quitado com baixa apontando para a cobrança', function () {
    config(['app.saas_owner_business_id' => $this->biz]);
    $cobrancaId = ($this->novaCobranca)('avulsa', null);

    ($this->bancoAvisa)($cobrancaId, 'avulsa', null);

    $titulo = Titulo::withoutGlobalScopes()->where('business_id', $this->biz)
        ->where('origem', 'manual')->where('origem_id', $cobrancaId)->first();
    expect($titulo)->not->toBeNull()->and($titulo->status)->toBe('quitado');
    $baixa = DB::table('fin_titulo_baixas')->where('business_id', $this->biz)->where('titulo_id', $titulo->id)->first();
    expect((int) $baixa->cobranca_id)->toBe($cobrancaId)
        ->and(number_format((float) $baixa->valor_baixa, 2, '.', ''))->toBe('150.00');
});

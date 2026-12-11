<?php

declare(strict_types=1);

use App\TransactionPayment;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Listeners\OnCobrancaPagaCreateFinanceiroTitulo;
use Modules\Financeiro\Models\Titulo;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Listeners\LancarPagamentoDaCobrancaNaVenda;
use Tests\Support\WithSeededTenant;

/**
 * UC-COB-14 — boleto gerado pelo TÍTULO da venda, pago no banco: o título recebe a baixa E a venda
 * fica paga, com o dinheiro entrando UMA vez só.
 *
 * Pedido [W] 2026-12-11 ("Sim, siga" o boleto do título chegar à venda). Antes: o título recebia a
 * baixa e a venda seguia "a receber". Lançar o pagamento na venda sem cuidado daria baixa DUPLA,
 * porque o Financeiro transforma todo pagamento de venda em baixa no título.
 *
 * Números à mão (venda e título de 150,00):
 *   pago 150,00 → pagamento na venda 150,00 · 1 baixa de 150,00 no título · venda paga
 *   pago 153,50 → pagamento na venda 150,00 (juros não são venda) · 1 baixa 150,00 + juros 3,50
 * Dupla prova: (a) soma dos pagamentos da venda; (b) soma das baixas do título. Os dois = 150,00.
 *
 * Tenant 98 (ADR 0358), que não é a dona do SaaS; adversário 99. Nunca biz=4, nunca biz=1.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    foreach (['fin_titulo_baixas', 'fin_titulos', 'cobrancas', 'payment_gateway_credentials', 'fin_contas_bancarias', 'transaction_payments'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}) — roda na lane MySQL.");
        }
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->outro = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }
    config(['app.saas_owner_business_id' => 1, 'paymentgateway.lancar_pagamento_na_venda' => true, 'financeiro.link_pagamento.enabled' => false]);
    $this->user = $this->usuarioComPermissoes(['sell.view', 'financeiro.dashboard.view'], $this->seededTenant());

    $cred = (int) DB::table('payment_gateway_credentials')->insertGetId([
        'business_id' => $this->biz, 'gateway_key' => 'bb_api', 'ambiente' => 'sandbox', 'ativo' => true,
        'nome_display' => 'BB teste', 'config_json' => '{}', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $account = (int) DB::table('accounts')->insertGetId([
        'business_id' => $this->biz, 'name' => 'Conta boleto venda', 'account_number' => '881',
        'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('fin_contas_bancarias')->insert([
        'business_id' => $this->biz, 'account_id' => $account, 'banco_codigo' => '001', 'agencia' => '0001',
        'carteira' => '17', 'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
        'beneficiario_razao_social' => 'Teste', 'payment_gateway_credential_id' => $cred,
        'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->cred = $cred;

    $this->venda = fn (int $biz) => (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'type' => 'sell',
        'status' => 'final', 'payment_status' => 'due', 'contact_id' => 1, 'invoice_no' => 'BTV-' . uniqid(), 'transaction_date' => now(),
        'total_before_tax' => '150.00', 'final_total' => '150.00', 'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now()]);
    $this->titulo = fn (int $biz, int $vendaId, string $origem = 'venda') => Titulo::create([
        'business_id' => $biz, 'numero' => 'BTV-' . bin2hex(random_bytes(3)), 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_descricao' => 'Cliente boleto venda', 'valor_total' => 150.0, 'valor_aberto' => 150.0, 'moeda' => 'BRL',
        'emissao' => now()->toDateString(), 'vencimento' => now()->addDays(5)->toDateString(),
        'competencia_mes' => now()->format('Y-m'), 'origem' => $origem, 'origem_id' => $vendaId, 'created_by' => $this->user->id,
    ]);
    $this->cobranca = fn (int $biz, int $tituloId, int $pago) => (int) DB::table('cobrancas')->insertGetId([
        'business_id' => $biz, 'payment_gateway_credential_id' => $this->cred, 'gateway_external_id' => 'ext-' . uniqid(),
        'tipo' => 'boleto', 'status' => 'paga', 'valor_centavos' => 15000, 'valor_pago_centavos' => $pago,
        'vencimento' => now()->toDateString(), 'paga_em' => now(), 'payer_name' => 'Cliente boleto venda',
        'origem_type' => 'fin_titulo', 'origem_id' => $tituloId, 'forma_pagamento' => 'boleto',
        'idempotency_key' => 'btv-' . uniqid('', true), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->evento = fn (int $cob, int $biz, int $tituloId, int $pago) => new CobrancaPaga(
        cobrancaId: $cob, businessId: $biz, valorPagoCentavos: $pago, pagaEm: new DateTimeImmutable(),
        formaPagamento: 'boleto', occurredAt: new DateTimeImmutable(), payerCpfCnpj: null,
        origemType: 'fin_titulo', origemId: $tituloId,
    );
    $this->pagamentos = fn (int $tx) => TransactionPayment::query()->withoutGlobalScopes()->where('transaction_id', $tx)->get();
    $this->baixas = fn (int $tituloId) => DB::table('fin_titulo_baixas')->where('titulo_id', $tituloId)->get();
    $this->fmt = fn ($v) => number_format((float) $v, 2, '.', '');
    $this->cenario = function (int $pago) {
        $tx = ($this->venda)($this->biz);
        $titulo = ($this->titulo)($this->biz, $tx);
        $cob = ($this->cobranca)($this->biz, (int) $titulo->id, $pago);

        return [$tx, (int) $titulo->id, $cob];
    };
});

it('UC-COB-14 · boleto do título pago: a venda fica paga e o título tem UMA baixa (150,00 entra uma vez)', function () {
    [$tx, $titulo, $cob] = ($this->cenario)(15000);

    event(($this->evento)($cob, $this->biz, $titulo, 15000));

    $pag = ($this->pagamentos)($tx);
    $baixas = ($this->baixas)($titulo);
    // (a) venda
    expect($pag)->toHaveCount(1)
        ->and(($this->fmt)($pag[0]->amount))->toBe('150.00')
        ->and($pag[0]->transaction_no)->toBe(LancarPagamentoDaCobrancaNaVenda::PREFIXO_TITULO . $cob)
        ->and(DB::table('transactions')->where('id', $tx)->value('payment_status'))->toBe('paid');
    // (b) título: uma baixa só, com o rastro da cobrança, e nenhuma ligada ao pagamento da venda
    expect($baixas)->toHaveCount(1)
        ->and(($this->fmt)($baixas[0]->valor_baixa))->toBe('150.00')
        ->and((int) $baixas[0]->cobranca_id)->toBe($cob)
        ->and($baixas[0]->transaction_payment_id)->toBeNull()
        // A baixa veio antes da venda paga: nada virou pendência sem destino. (O título da venda
        // paga segue a regra de sempre do TituloAutoService — fora deste caso.)
        ->and(DB::table('fin_pagamentos_sem_destino')->where('business_id', $this->biz)->where('cobranca_id', $cob)->exists())->toBeFalse();
});

it('UC-COB-14 · pago com juros (153,50): a venda recebe 150,00 e o título 150,00 + 3,50 de juros', function () {
    [$tx, $titulo, $cob] = ($this->cenario)(15350);

    event(($this->evento)($cob, $this->biz, $titulo, 15350));

    $pag = ($this->pagamentos)($tx);
    $baixas = ($this->baixas)($titulo);
    expect($pag)->toHaveCount(1)
        ->and(($this->fmt)($pag[0]->amount))->toBe('150.00')
        ->and($baixas)->toHaveCount(1)
        ->and(($this->fmt)($baixas[0]->valor_baixa))->toBe('150.00')
        ->and(($this->fmt)($baixas[0]->juros))->toBe('3.50');
});

it('UC-COB-14 · a venda só recebe depois da baixa do título; aviso repetido não duplica', function () {
    [$tx, $titulo, $cob] = ($this->cenario)(15000);
    $ev = ($this->evento)($cob, $this->biz, $titulo, 15000);

    // O listener da venda pelo evento, sozinho, não lança o boleto do título: se lançasse antes,
    // a venda paga cancelaria o título e a baixa viraria pendência sem destino.
    app(LancarPagamentoDaCobrancaNaVenda::class)->handle($ev);
    expect(($this->pagamentos)($tx))->toHaveCount(0);

    (new OnCobrancaPagaCreateFinanceiroTitulo())->handle($ev);
    event($ev);
    event($ev);

    expect(($this->pagamentos)($tx))->toHaveCount(1)
        ->and(($this->baixas)($titulo))->toHaveCount(1);
});

it('UC-COB-14 · título que não é de venda: a baixa acontece e nenhuma venda recebe pagamento', function () {
    $tx = ($this->venda)($this->biz);
    $titulo = ($this->titulo)($this->biz, $tx, 'manual');
    $cob = ($this->cobranca)($this->biz, (int) $titulo->id, 15000);

    event(($this->evento)($cob, $this->biz, (int) $titulo->id, 15000));

    expect(($this->pagamentos)($tx))->toHaveCount(0)
        ->and(($this->baixas)((int) $titulo->id))->toHaveCount(1);
});

it('UC-COB-14 · [T0] cobrança de outra empresa nunca paga a venda da 98', function () {
    $tx = ($this->venda)($this->biz);
    $titulo = ($this->titulo)($this->biz, $tx);
    // Cobrança da 99 apontando para o título da 98, com o evento chegando como 98 e como 99.
    $cob = ($this->cobranca)($this->outro, (int) $titulo->id, 15000);

    app(LancarPagamentoDaCobrancaNaVenda::class)->handle(($this->evento)($cob, $this->biz, (int) $titulo->id, 15000));
    app(LancarPagamentoDaCobrancaNaVenda::class)->handle(($this->evento)($cob, $this->outro, (int) $titulo->id, 15000));

    expect(($this->pagamentos)($tx))->toHaveCount(0);
});

<?php
// @covers-us US-FIN-088

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Listeners\OnCobrancaPagaCreateFinanceiroTitulo;
use Modules\Financeiro\Models\Titulo;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Tests\Support\WithSeededTenant;

/**
 * US-FIN-088 — boleto gerado a partir de um título, pago no banco, baixa esse título em qualquer
 * empresa (UC-FBT-04, 06..11 do Unificado/Index.casos.md).
 *
 * Tenant 98 (ADR 0358), que NÃO é a empresa dona do SaaS; o adversário cross-tenant é o 99.
 * Nunca biz=4, nunca biz=1. Sem link de pagamento e com a flag do link DESLIGADA: a baixa não
 * depende mais deles.
 *
 * Números feitos à mão (título de 150,00 · recebido = principal + juros − desconto):
 *   pago 150,00  → principal 150,00 · juros 0,00 · aberto 0,00   · quitado
 *   pago  50,00  → principal  50,00 · juros 0,00 · aberto 100,00 · aberto
 *   pago 153,50  → principal 150,00 · juros 3,50 · aberto 0,00   · quitado (150,00 + 3,50 = 153,50)
 *   sem conta    → nenhuma baixa · aberto 150,00 · aberto
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    foreach (['fin_titulo_baixas', 'fin_titulos', 'cobrancas', 'payment_gateway_credentials', 'fin_contas_bancarias'] as $t) {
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
    // A 98 não é a dona do SaaS: exercita o caminho de qualquer cliente. Link desligado.
    config(['app.saas_owner_business_id' => 1, 'financeiro.link_pagamento.enabled' => false]);
    $this->user = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant());

    $this->cred = $cred = (int) DB::table('payment_gateway_credentials')->insertGetId([
        'business_id' => $this->biz, 'gateway_key' => 'bb_api', 'ambiente' => 'sandbox', 'ativo' => true,
        'nome_display' => 'BB teste', 'config_json' => '{}', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $account = (int) DB::table('accounts')->insertGetId([
        'business_id' => $this->biz, 'name' => 'Conta boleto teste', 'account_number' => '880',
        'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->conta = (int) DB::table('fin_contas_bancarias')->insertGetId([
        'business_id' => $this->biz, 'account_id' => $account, 'banco_codigo' => '001', 'agencia' => '0001',
        'carteira' => '17', 'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
        'beneficiario_razao_social' => 'Teste', 'payment_gateway_credential_id' => $cred,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->novoTitulo = fn (int $biz, string $status = 'aberto') => Titulo::create([
        'business_id' => $biz, 'numero' => 'FBT-' . bin2hex(random_bytes(3)), 'tipo' => 'receber',
        'status' => $status, 'cliente_descricao' => 'Cliente boleto', 'valor_total' => 150.0, 'valor_aberto' => 150.0,
        'moeda' => 'BRL', 'emissao' => now()->toDateString(), 'vencimento' => now()->addDays(5)->toDateString(),
        'competencia_mes' => now()->format('Y-m'), 'origem' => 'manual', 'created_by' => $this->user->id,
    ]);
    // Cobrança gerada a partir do título ("Gerar boleto"), já paga no banco.
    $this->cobranca = fn (int $biz, int $tituloId, int $pagoCentavos, ?int $cred = null) => (int) DB::table('cobrancas')->insertGetId([
        'business_id' => $biz, 'payment_gateway_credential_id' => $cred ?? $this->cred, 'gateway_external_id' => 'ext-' . uniqid(),
        'tipo' => 'boleto', 'status' => 'paga', 'valor_centavos' => 15000, 'valor_pago_centavos' => $pagoCentavos,
        'vencimento' => now()->toDateString(), 'paga_em' => now(), 'payer_name' => 'Cliente boleto',
        'origem_type' => 'fin_titulo', 'origem_id' => $tituloId, 'forma_pagamento' => 'boleto',
        'idempotency_key' => 'idem-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->bancoAvisa = fn (int $cobrancaId, int $biz, int $tituloId, int $pagoCentavos) => (new OnCobrancaPagaCreateFinanceiroTitulo())
        ->handle(new CobrancaPaga(
            cobrancaId: $cobrancaId, businessId: $biz, valorPagoCentavos: $pagoCentavos, pagaEm: new DateTimeImmutable(),
            formaPagamento: 'boleto', occurredAt: new DateTimeImmutable(), payerCpfCnpj: null,
            origemType: 'fin_titulo', origemId: $tituloId,
        ));
    $this->pagar = function (int $pagoCentavos) {
        $titulo = ($this->novoTitulo)($this->biz);
        $cob = ($this->cobranca)($this->biz, (int) $titulo->id, $pagoCentavos);
        ($this->bancoAvisa)($cob, $this->biz, (int) $titulo->id, $pagoCentavos);

        return [$titulo, $cob];
    };
    $this->baixas = fn (int $tituloId) => DB::table('fin_titulo_baixas')->where('titulo_id', $tituloId)->get();
    $this->titulo = fn (int $tituloId) => DB::table('fin_titulos')->where('id', $tituloId)->first();
    $this->fmt = fn ($v) => number_format((float) $v, 2, '.', '');
});

it('UC-FBT-04 · boleto do título pago quita o mesmo título em empresa que não é a dona, sem link e sem criar outro', function () {
    $antes = DB::table('fin_titulos')->where('business_id', $this->biz)->count();

    [$titulo, $cob] = ($this->pagar)(15000);

    $baixas = ($this->baixas)((int) $titulo->id);
    $depois = ($this->titulo)((int) $titulo->id);
    expect($baixas)->toHaveCount(1)
        ->and(($this->fmt)($baixas[0]->valor_baixa))->toBe('150.00')
        ->and((int) $baixas[0]->conta_bancaria_id)->toBe($this->conta)
        ->and($depois->status)->toBe('quitado')
        ->and(($this->fmt)($depois->valor_aberto))->toBe('0.00');
    // Nenhum título PG- nem outro qualquer nasceu: o recebível não conta em dobro.
    expect(DB::table('fin_titulos')->where('business_id', $this->biz)->count())->toBe($antes + 1)
        ->and(DB::table('fin_titulos')->where('business_id', $this->biz)->where('numero', 'PG-' . $cob)->exists())->toBeFalse();
});

it('UC-FBT-06 · o banco avisando de novo não gera segunda baixa', function () {
    [$titulo, $cob] = ($this->pagar)(5000);
    ($this->bancoAvisa)($cob, $this->biz, (int) $titulo->id, 5000);

    expect(($this->baixas)((int) $titulo->id))->toHaveCount(1)
        ->and(($this->fmt)(($this->titulo)((int) $titulo->id)->valor_aberto))->toBe('100.00');
});

it('UC-FBT-07 · pago a menor: a baixa é o que entrou e o resto fica em aberto', function () {
    [$titulo] = ($this->pagar)(5000);

    $baixas = ($this->baixas)((int) $titulo->id);
    $depois = ($this->titulo)((int) $titulo->id);
    expect($baixas)->toHaveCount(1)
        ->and(($this->fmt)($baixas[0]->valor_baixa))->toBe('50.00')
        ->and(($this->fmt)($baixas[0]->juros))->toBe('0.00')
        ->and($depois->status)->toBe('aberto')
        ->and(($this->fmt)($depois->valor_aberto))->toBe('100.00');
});

it('UC-FBT-08 · pago com juros: principal é o aberto e o excedente entra como juros', function () {
    [$titulo] = ($this->pagar)(15350);

    $b = ($this->baixas)((int) $titulo->id)[0];
    expect(($this->fmt)($b->valor_baixa))->toBe('150.00')
        ->and(($this->fmt)($b->juros))->toBe('3.50')
        ->and(($this->fmt)($b->desconto))->toBe('0.00')
        // 2º caminho: recebido = principal + juros − desconto = o que o banco avisou.
        ->and(($this->fmt)((float) $b->valor_baixa + (float) $b->juros - (float) $b->desconto))->toBe('153.50')
        ->and(($this->titulo)((int) $titulo->id)->status)->toBe('quitado');
});

it('UC-FBT-09 · sem conta bancária resolvida, nada é baixado e o valor em aberto não muda', function () {
    DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->update(['ativo_para_boleto' => false]);
    $credSemConta = (int) DB::table('payment_gateway_credentials')->insertGetId([
        'business_id' => $this->biz, 'gateway_key' => 'bb_api', 'ambiente' => 'production', 'ativo' => true, // UNIQUE biz+gateway+ambiente
        'nome_display' => 'BB sem conta', 'config_json' => '{}', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $titulo = ($this->novoTitulo)($this->biz);
    $cob = ($this->cobranca)($this->biz, (int) $titulo->id, 15000, $credSemConta);

    ($this->bancoAvisa)($cob, $this->biz, (int) $titulo->id, 15000);

    $depois = ($this->titulo)((int) $titulo->id);
    expect(($this->baixas)((int) $titulo->id))->toHaveCount(0)
        ->and($depois->status)->toBe('aberto')
        ->and(($this->fmt)($depois->valor_aberto))->toBe('150.00')
        ->and(json_decode((string) $depois->metadata, true)['boleto_pago']['sem_conta'] ?? null)->toBeTrue();
});

it('UC-FBT-10 [T0] a cobrança de uma empresa nunca baixa o título de outra', function () {
    $titulo = ($this->novoTitulo)($this->biz);
    // Cobrança da 99 apontando para o título da 98, avisada como da 99.
    $cob99 = ($this->cobranca)($this->outro, (int) $titulo->id, 15000);
    ($this->bancoAvisa)($cob99, $this->outro, (int) $titulo->id, 15000);
    // Evento em nome da 98 com a cobrança da 99: a cobrança não é achada na 98.
    ($this->bancoAvisa)($cob99, $this->biz, (int) $titulo->id, 15000);

    $depois = ($this->titulo)((int) $titulo->id);
    expect(($this->baixas)((int) $titulo->id))->toHaveCount(0)
        ->and($depois->status)->toBe('aberto')
        ->and(($this->fmt)($depois->valor_aberto))->toBe('150.00');
});

it('UC-FBT-11 · título cancelado ou já quitado não recebe baixa', function () {
    foreach (['cancelado', 'quitado'] as $status) {
        $titulo = ($this->novoTitulo)($this->biz, $status);
        $cob = ($this->cobranca)($this->biz, (int) $titulo->id, 15000);

        ($this->bancoAvisa)($cob, $this->biz, (int) $titulo->id, 15000);

        expect(($this->baixas)((int) $titulo->id))->toHaveCount(0, "status {$status}")
            ->and(($this->titulo)((int) $titulo->id)->status)->toBe($status);
    }
});

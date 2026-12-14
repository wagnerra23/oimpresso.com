<?php
// @covers-us US-FIN-089

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Listeners\OnCobrancaPagaCreateFinanceiroTitulo;
use Modules\Financeiro\Models\Titulo;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Tests\Support\WithSeededTenant;

/**
 * US-FIN-089 — boleto pago que não tem título aberto para baixar vira PENDÊNCIA visível
 * (UC-FBT-12..15 do Unificado/Index.casos.md). Nada baixa, nenhum título nasce, o aberto não muda.
 *
 * Tenant 98 (ADR 0358), que NÃO é a empresa dona do SaaS; o adversário cross-tenant é o 99.
 * Nunca biz=4, nunca biz=1.
 *
 * Números feitos à mão (título de 150,00):
 *   1º boleto pago 150,00 → baixa 150,00 · aberto 0,00 · quitado
 *   2º boleto pago 150,00 → nenhuma baixa nova · aberto 0,00 · pendência 150,00 (titulo_quitado)
 *   cancelado, pago 150,00 → nenhuma baixa · pendência 150,00 (titulo_cancelado)
 *   sem conta, pago 150,00 → nenhuma baixa · aberto 150,00 · pendência 150,00 (sem_conta)
 * Segundo caminho: soma das baixas do título antes e depois do aviso (não pode mudar) e contagem
 * de títulos da empresa (não pode crescer).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    foreach (['fin_titulo_baixas', 'fin_titulos', 'cobrancas', 'payment_gateway_credentials', 'fin_contas_bancarias', 'fin_pagamentos_sem_destino'] as $t) {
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
    config(['app.saas_owner_business_id' => 1, 'financeiro.link_pagamento.enabled' => false]);
    $this->user = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant());

    $this->cred = $cred = (int) DB::table('payment_gateway_credentials')->insertGetId([
        'business_id' => $this->biz, 'gateway_key' => 'bb_api', 'ambiente' => 'sandbox', 'ativo' => true,
        'nome_display' => 'BB teste', 'config_json' => '{}', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $account = (int) DB::table('accounts')->insertGetId([
        'business_id' => $this->biz, 'name' => 'Conta boleto teste', 'account_number' => '881',
        'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->conta = (int) DB::table('fin_contas_bancarias')->insertGetId([
        'business_id' => $this->biz, 'account_id' => $account, 'banco_codigo' => '001', 'agencia' => '0001',
        'carteira' => '17', 'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
        'beneficiario_razao_social' => 'Teste', 'payment_gateway_credential_id' => $cred,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->novoTitulo = fn (int $biz, string $status = 'aberto') => Titulo::create([
        'business_id' => $biz, 'numero' => 'PSD-' . bin2hex(random_bytes(3)), 'tipo' => 'receber',
        'status' => $status, 'cliente_descricao' => 'Cliente boleto', 'valor_total' => 150.0,
        'valor_aberto' => $status === 'quitado' ? 0.0 : 150.0,
        'moeda' => 'BRL', 'emissao' => now()->toDateString(), 'vencimento' => now()->addDays(5)->toDateString(),
        'competencia_mes' => now()->format('Y-m'), 'origem' => 'manual', 'created_by' => $this->user->id,
    ]);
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
    $this->somaBaixas = fn (int $tituloId) => number_format((float) DB::table('fin_titulo_baixas')->where('titulo_id', $tituloId)->sum('valor_baixa'), 2, '.', '');
    $this->pendencias = fn (int $biz) => DB::table('fin_pagamentos_sem_destino')->where('business_id', $biz)->get();
    $this->titulos = fn (int $biz) => DB::table('fin_titulos')->where('business_id', $biz)->count();
    $this->fmt = fn ($v) => number_format((float) $v, 2, '.', '');
});

it('UC-FBT-12 · segundo boleto pago de título já quitado vira pendência, sem segunda baixa', function () {
    $titulo = ($this->novoTitulo)($this->biz);
    $cobA = ($this->cobranca)($this->biz, (int) $titulo->id, 15000);
    $cobB = ($this->cobranca)($this->biz, (int) $titulo->id, 15000); // reemissão: o cliente pagou os dois
    ($this->bancoAvisa)($cobA, $this->biz, (int) $titulo->id, 15000);
    $somaAntes = ($this->somaBaixas)((int) $titulo->id);
    $titulosAntes = ($this->titulos)($this->biz);

    ($this->bancoAvisa)($cobB, $this->biz, (int) $titulo->id, 15000);
    ($this->bancoAvisa)($cobB, $this->biz, (int) $titulo->id, 15000); // aviso repetido
    ($this->bancoAvisa)($cobA, $this->biz, (int) $titulo->id, 15000); // repetido do 1º: não é pendência

    $pend = ($this->pendencias)($this->biz);
    expect($somaAntes)->toBe('150.00')
        ->and(($this->somaBaixas)((int) $titulo->id))->toBe('150.00')
        ->and(($this->titulos)($this->biz))->toBe($titulosAntes)
        ->and($pend)->toHaveCount(1)
        ->and((int) $pend[0]->cobranca_id)->toBe($cobB)
        ->and((int) $pend[0]->titulo_id)->toBe((int) $titulo->id)
        ->and($pend[0]->motivo)->toBe('titulo_quitado')
        ->and($pend[0]->status)->toBe('pendente')
        ->and(($this->fmt)($pend[0]->valor_pago))->toBe('150.00');
});

it('UC-FBT-13 · boleto pago de título cancelado vira pendência e o título segue cancelado', function () {
    $titulo = ($this->novoTitulo)($this->biz, 'cancelado');
    $cob = ($this->cobranca)($this->biz, (int) $titulo->id, 15000);
    $titulosAntes = ($this->titulos)($this->biz);

    ($this->bancoAvisa)($cob, $this->biz, (int) $titulo->id, 15000);

    $pend = ($this->pendencias)($this->biz);
    expect(($this->somaBaixas)((int) $titulo->id))->toBe('0.00')
        ->and(DB::table('fin_titulos')->where('id', $titulo->id)->value('status'))->toBe('cancelado')
        ->and(($this->titulos)($this->biz))->toBe($titulosAntes)
        ->and($pend)->toHaveCount(1)
        ->and($pend[0]->motivo)->toBe('titulo_cancelado')
        ->and(($this->fmt)($pend[0]->valor_pago))->toBe('150.00');
});

it('UC-FBT-14 · sem conta bancária resolvida, o pagamento vira pendência e o aberto não muda', function () {
    DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->update(['ativo_para_boleto' => false]);
    $credSemConta = (int) DB::table('payment_gateway_credentials')->insertGetId([
        'business_id' => $this->biz, 'gateway_key' => 'bb_api', 'ambiente' => 'production', 'ativo' => true, // UNIQUE biz+gateway+ambiente
        'nome_display' => 'BB sem conta', 'config_json' => '{}', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $titulo = ($this->novoTitulo)($this->biz);
    $cob = ($this->cobranca)($this->biz, (int) $titulo->id, 15000, $credSemConta);

    ($this->bancoAvisa)($cob, $this->biz, (int) $titulo->id, 15000);

    $pend = ($this->pendencias)($this->biz);
    expect(($this->somaBaixas)((int) $titulo->id))->toBe('0.00')
        ->and(($this->fmt)(DB::table('fin_titulos')->where('id', $titulo->id)->value('valor_aberto')))->toBe('150.00')
        ->and($pend)->toHaveCount(1)
        ->and($pend[0]->motivo)->toBe('sem_conta')
        ->and(($this->fmt)($pend[0]->valor_pago))->toBe('150.00');
});

it('UC-FBT-15 [T0] cobrança de uma empresa apontando título de outra vira pendência só na dona da cobrança', function () {
    $titulo98 = ($this->novoTitulo)($this->biz);
    $cob99 = ($this->cobranca)($this->outro, (int) $titulo98->id, 15000);
    $pend98Antes = ($this->pendencias)($this->biz)->count();

    ($this->bancoAvisa)($cob99, $this->outro, (int) $titulo98->id, 15000);
    // Evento em nome da 98 com a cobrança da 99: a cobrança não é achada na 98, nada é gravado.
    ($this->bancoAvisa)($cob99, $this->biz, (int) $titulo98->id, 15000);

    $pend99 = DB::table('fin_pagamentos_sem_destino')->where('business_id', $this->outro)->where('cobranca_id', $cob99)->get();
    expect(($this->somaBaixas)((int) $titulo98->id))->toBe('0.00')
        ->and(($this->pendencias)($this->biz)->count())->toBe($pend98Antes)
        ->and($pend99)->toHaveCount(1)
        ->and($pend99[0]->titulo_id)->toBeNull()
        ->and($pend99[0]->motivo)->toBe('titulo_nao_encontrado');
});

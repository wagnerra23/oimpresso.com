<?php
// @covers-us US-FIN-089

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\ResolverPagamentoSemDestino;
use Modules\PaymentGateway\Events\CobrancaCanceladaPaga;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\ReconciliarCobrancaService;
use Tests\Support\WithSeededTenant;

/**
 * UC-COB-22 — cobrança CANCELADA que recebe pagamento vira pendência, sem quitar nada sozinha.
 *
 * Decisão [W] 2026-12-23. Passa pela porta real (ReconciliarCobrancaService::marcarPaga) com os
 * ouvintes reais ligados: o que se prova é que título e venda NÃO se mexem e o dinheiro aparece.
 *
 * Tenant 98 (ADR 0358), fora da empresa dona do SaaS; adversário 99. Nunca biz=4, nunca biz=1.
 *
 * Números feitos à mão (título e venda de 150,00, pago 150,00):
 *   emitida   (controle) → baixa 150,00 · aberto   0,00 · pendência nenhuma
 *   cancelada            → baixa   0,00 · aberto 150,00 · pendência 150,00 (cobranca_cancelada)
 * Dois caminhos: o valor gravado na pendência e a conta do MySQL (aberto + baixas = total do título).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    foreach (['fin_titulo_baixas', 'fin_titulos', 'cobrancas', 'payment_gateway_credentials', 'fin_contas_bancarias', 'fin_pagamentos_sem_destino'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}) — roda na lane MySQL.");
        }
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    config(['app.saas_owner_business_id' => 1, 'paymentgateway.lancar_pagamento_na_venda' => true]);
    $this->user = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant());

    $this->cred = (int) DB::table('payment_gateway_credentials')->insertGetId([
        'business_id' => $this->biz, 'gateway_key' => 'bb_api', 'ambiente' => 'sandbox', 'ativo' => true,
        'nome_display' => 'BB teste', 'config_json' => '{}', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $account = (int) DB::table('accounts')->insertGetId([
        'business_id' => $this->biz, 'name' => 'Conta boleto cancelado', 'account_number' => '882',
        'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('fin_contas_bancarias')->insert([
        'business_id' => $this->biz, 'account_id' => $account, 'banco_codigo' => '001', 'agencia' => '0001',
        'carteira' => '17', 'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
        'beneficiario_razao_social' => 'Teste', 'payment_gateway_credential_id' => $this->cred,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->novoTitulo = fn (int $biz): int => (int) Titulo::create([
        'business_id' => $biz, 'numero' => 'CCP-' . bin2hex(random_bytes(3)), 'tipo' => 'receber',
        'status' => 'aberto', 'cliente_descricao' => 'Cliente boleto', 'valor_total' => 150.0, 'valor_aberto' => 150.0,
        'moeda' => 'BRL', 'emissao' => now()->toDateString(), 'vencimento' => now()->addDays(5)->toDateString(),
        'competencia_mes' => now()->format('Y-m'), 'origem' => 'manual', 'created_by' => $this->user->id,
    ])->id;
    $this->cobranca = fn (int $biz, string $status, string $origem, int $origemId): Cobranca => Cobranca::withoutGlobalScopes()->findOrFail(
        DB::table('cobrancas')->insertGetId([
            'business_id' => $biz, 'payment_gateway_credential_id' => $biz === $this->biz ? $this->cred : null,
            'gateway_external_id' => 'ext-' . uniqid('', true), 'tipo' => 'boleto', 'status' => $status, 'valor_centavos' => 15000,
            'vencimento' => now()->toDateString(), 'payer_name' => 'Cliente boleto', 'descricao' => 'Boleto cancelado pago',
            'origem_type' => $origem, 'origem_id' => $origemId, 'idempotency_key' => 'ccp-' . uniqid('', true),
            'created_at' => now(), 'updated_at' => now(),
        ])
    );
    $this->bancoPaga = fn (Cobranca $c, int $biz): bool => app(ReconciliarCobrancaService::class)
        ->marcarPaga($c, $biz, 15000, new DateTimeImmutable('2026-12-20 10:00:00'), 'boleto');
    $this->pendencias = fn (int $biz) => DB::table('fin_pagamentos_sem_destino')->where('business_id', $biz)->get();
    $this->retrato = function (int $tituloId): array {
        $t = DB::selectOne('SELECT t.status, t.valor_aberto,
            (SELECT COALESCE(SUM(b.valor_baixa), 0) FROM fin_titulo_baixas b WHERE b.titulo_id = t.id) AS baixado,
            (t.valor_aberto + (SELECT COALESCE(SUM(b.valor_baixa), 0) FROM fin_titulo_baixas b WHERE b.titulo_id = t.id) = t.valor_total) AS fecha
            FROM fin_titulos t WHERE t.id = ?', [$tituloId]);

        return [$t->status, number_format((float) $t->valor_aberto, 2, '.', ''), number_format((float) $t->baixado, 2, '.', ''), (int) $t->fecha];
    };
});

it('UC-COB-22 · boleto cancelado do título pago no banco: o título segue aberto e nasce uma pendência', function () {
    // Controle: o mesmo boleto NÃO cancelado continua baixando sozinho.
    $tituloOk = ($this->novoTitulo)($this->biz);
    ($this->bancoPaga)(($this->cobranca)($this->biz, 'emitida', 'fin_titulo', $tituloOk), $this->biz);
    expect(($this->retrato)($tituloOk))->toBe(['quitado', '0.00', '150.00', 1])
        ->and(($this->pendencias)($this->biz))->toHaveCount(0);

    $titulo = ($this->novoTitulo)($this->biz);
    $cob = ($this->cobranca)($this->biz, 'cancelada', 'fin_titulo', $titulo);
    ($this->bancoPaga)($cob, $this->biz);

    $pend = ($this->pendencias)($this->biz);
    expect(($this->retrato)($titulo))->toBe(['aberto', '150.00', '0.00', 1])
        ->and($pend)->toHaveCount(1)
        ->and((int) $pend[0]->cobranca_id)->toBe((int) $cob->id)
        ->and((int) $pend[0]->titulo_id)->toBe($titulo)
        ->and($pend[0]->motivo)->toBe('cobranca_cancelada')
        ->and($pend[0]->status)->toBe('pendente')
        ->and(number_format((float) $pend[0]->valor_pago, 2, '.', ''))->toBe('150.00')
        ->and(substr((string) $pend[0]->paga_em, 0, 10))->toBe('2026-12-20');
    // O dinheiro fica registrado na cobrança.
    $linha = DB::table('cobrancas')->where('id', $cob->id)->first(['status', 'valor_pago_centavos']);
    expect($linha->status)->toBe('paga')->and((int) $linha->valor_pago_centavos)->toBe(15000);
});

it('UC-COB-22 · cobrança cancelada da venda paga no banco: a venda não é paga sozinha', function () {
    $venda = fn (): int => (int) DB::table('transactions')->insertGetId(['business_id' => $this->biz, 'type' => 'sell',
        'status' => 'final', 'payment_status' => 'due', 'contact_id' => 1, 'invoice_no' => 'CCP-' . uniqid(), 'transaction_date' => now(),
        'total_before_tax' => '150.00', 'final_total' => '150.00', 'created_by' => $this->user->id,
        'created_at' => now(), 'updated_at' => now()]);
    $situacao = fn (int $id): array => [
        DB::table('transactions')->where('id', $id)->value('payment_status'),
        DB::table('transaction_payments')->where('transaction_id', $id)->count(),
    ];
    $controle = $venda();
    ($this->bancoPaga)(($this->cobranca)($this->biz, 'emitida', 'sale', $controle), $this->biz);
    expect($situacao($controle))->toBe(['paid', 1]);

    $cancelada = $venda();
    ($this->bancoPaga)(($this->cobranca)($this->biz, 'cancelada', 'sale', $cancelada), $this->biz);

    expect($situacao($cancelada))->toBe(['due', 0])
        ->and(($this->pendencias)($this->biz))->toHaveCount(1)
        ->and(($this->pendencias)($this->biz)[0]->motivo)->toBe('cobranca_cancelada');
});

it('UC-COB-22 · o banco avisa duas vezes: continua uma pendência só', function () {
    $titulo = ($this->novoTitulo)($this->biz);
    $cob = ($this->cobranca)($this->biz, 'cancelada', 'fin_titulo', $titulo);

    $primeiro = ($this->bancoPaga)($cob, $this->biz);
    $segundo = ($this->bancoPaga)(Cobranca::withoutGlobalScopes()->findOrFail($cob->id), $this->biz);

    expect($primeiro)->toBeTrue()
        ->and($segundo)->toBeFalse()
        ->and(($this->pendencias)($this->biz))->toHaveCount(1)
        ->and(($this->retrato)($titulo))->toBe(['aberto', '150.00', '0.00', 1]);
});

it('UC-COB-22 · o financeiro aplica a pendência no próprio título: uma baixa, título quitado', function () {
    $titulo = ($this->novoTitulo)($this->biz);
    ($this->bancoPaga)(($this->cobranca)($this->biz, 'cancelada', 'fin_titulo', $titulo), $this->biz);
    $pendencia = (int) ($this->pendencias)($this->biz)[0]->id;

    app(ResolverPagamentoSemDestino::class)->baixarEmOutroTitulo($this->biz, $pendencia, $titulo, null, (int) $this->user->id);

    expect(($this->retrato)($titulo))->toBe(['quitado', '0.00', '150.00', 1])
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $titulo)->count())->toBe(1)
        ->and(($this->pendencias)($this->biz)[0]->status)->toBe('resolvido');
});

it('UC-COB-22 · se a pendência não puder ser gravada, a cobrança volta a cancelada', function () {
    $cob = ($this->cobranca)($this->biz, 'cancelada', 'fin_titulo', ($this->novoTitulo)($this->biz));
    Event::listen(CobrancaCanceladaPaga::class, function () {
        throw new RuntimeException('falha simulada ao gravar');
    });

    expect(fn () => ($this->bancoPaga)($cob, $this->biz))->toThrow(RuntimeException::class, 'falha simulada ao gravar');

    expect(DB::table('cobrancas')->where('id', $cob->id)->value('status'))->toBe('cancelada')
        ->and(($this->pendencias)($this->biz))->toHaveCount(0);
});

it('UC-COB-22 [T0] a pendência nasce só na empresa da cobrança e nunca aponta título de outra', function () {
    $titulo98 = ($this->novoTitulo)($this->biz);
    $cob99 = ($this->cobranca)($this->outra, 'cancelada', 'fin_titulo', $titulo98);
    $antes99 = ($this->pendencias)($this->outra)->count();

    // A 98 não alcança a cobrança da 99.
    expect(($this->bancoPaga)($cob99, $this->biz))->toBeFalse()
        ->and(DB::table('cobrancas')->where('id', $cob99->id)->value('status'))->toBe('cancelada');

    ($this->bancoPaga)($cob99, $this->outra);

    $pend99 = DB::table('fin_pagamentos_sem_destino')->where('cobranca_id', $cob99->id)->get();
    expect(($this->pendencias)($this->biz))->toHaveCount(0)
        ->and(($this->pendencias)($this->outra)->count())->toBe($antes99 + 1)
        ->and($pend99)->toHaveCount(1)
        ->and((int) $pend99[0]->business_id)->toBe($this->outra)
        ->and($pend99[0]->titulo_id)->toBeNull()
        ->and(($this->retrato)($titulo98))->toBe(['aberto', '150.00', '0.00', 1]);
});

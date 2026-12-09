<?php
// @covers-us US-FIN-089

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\PagamentoSemDestinoRecusado;
use Modules\Financeiro\Services\PagamentosSemDestinoAbertos;
use Modules\Financeiro\Services\ResolverPagamentoSemDestino;
use Tests\Support\WithSeededTenant;

/**
 * US-FIN-089 PR 3 — ações do aviso da Cobrança (UC-COB-09 baixar em outro título, UC-COB-10 devolver).
 *
 * Tenant 98 (ADR 0358); adversário 99. Nunca biz=4, nunca biz=1.
 *
 * Números à mão (pagamento sem título de 150,00):
 *   outro título aberto 200,00 → baixa 150,00 (juros 0) · aberto 50,00 · pendência resolvida
 *   outro título aberto 100,00 → baixa 100,00 · quitado · pendência segue com 50,00
 *     depois título aberto 80,00 → baixa 50,00 · aberto 30,00 · pendência resolvida
 *   devolver → título a receber 150,00 quitado + baixa 150,00 na conta · título a pagar 150,00 aberto
 * Segundo caminho: soma das baixas gravadas com cobranca_id da pendência = valor pago.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    foreach (['fin_titulo_baixas', 'fin_titulos', 'cobrancas', 'payment_gateway_credentials', 'fin_contas_bancarias', 'fin_pagamentos_sem_destino'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}) — roda na lane MySQL.");
        }
    }
    if (! Schema::hasColumn('fin_pagamentos_sem_destino', 'valor_restante')) {
        $this->markTestSkipped('Migration de resolução ausente — roda na lane MySQL.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->outro = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Tenant de teste ausente: ' . $e->getMessage());
    }
    $this->user = $this->usuarioComPermissoes(['financeiro.contas_receber.baixar'], $this->seededTenant());
    $this->resolver = app(ResolverPagamentoSemDestino::class);

    $this->credencial = fn (int $biz, string $ambiente = 'sandbox') => (int) DB::table('payment_gateway_credentials')->insertGetId([
        'business_id' => $biz, 'gateway_key' => 'bb_api', 'ambiente' => $ambiente, 'ativo' => true,
        'nome_display' => 'BB teste', 'config_json' => '{}', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->novaConta = function (int $biz, ?int $cred) {
        $account = (int) DB::table('accounts')->insertGetId([
            'business_id' => $biz, 'name' => 'Conta teste', 'account_number' => '882',
            'created_by' => $this->user->id, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return (int) DB::table('fin_contas_bancarias')->insertGetId([
            'business_id' => $biz, 'account_id' => $account, 'banco_codigo' => '001', 'agencia' => '0001',
            'carteira' => '17', 'beneficiario_documento' => '00.000.000/0000-00', // pii-allowlist — fixture
            'beneficiario_razao_social' => 'Teste', 'payment_gateway_credential_id' => $cred,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    };
    $this->cred = ($this->credencial)($this->biz);
    $this->conta = ($this->novaConta)($this->biz, $this->cred);

    $this->titulo = fn (int $biz, float $aberto) => Titulo::create([
        'business_id' => $biz, 'numero' => 'PSA-' . bin2hex(random_bytes(3)), 'tipo' => 'receber', 'status' => 'aberto',
        'cliente_descricao' => 'Cliente destino', 'valor_total' => $aberto, 'valor_aberto' => $aberto, 'moeda' => 'BRL',
        'emissao' => now()->toDateString(), 'vencimento' => now()->addDays(5)->toDateString(),
        'competencia_mes' => now()->format('Y-m'), 'origem' => 'manual', 'created_by' => $this->user->id,
    ]);
    $this->pendencia = function (int $biz, int $centavos, string $motivo = 'titulo_quitado', ?int $cred = null) {
        $cob = (int) DB::table('cobrancas')->insertGetId([
            'business_id' => $biz, 'payment_gateway_credential_id' => $cred, 'gateway_external_id' => 'ext-' . uniqid(),
            'tipo' => 'boleto', 'status' => 'paga', 'valor_centavos' => $centavos, 'valor_pago_centavos' => $centavos,
            'vencimento' => now()->toDateString(), 'paga_em' => now(), 'payer_name' => 'Pagador sem título',
            'origem_type' => 'fin_titulo', 'origem_id' => 0, 'forma_pagamento' => 'boleto',
            'idempotency_key' => 'idem-' . uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return (int) DB::table('fin_pagamentos_sem_destino')->insertGetId([
            'business_id' => $biz, 'cobranca_id' => $cob, 'titulo_id' => null, 'motivo' => $motivo,
            'valor_pago' => $centavos / 100, 'paga_em' => now()->toDateString(), 'status' => 'pendente',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    };
    $this->linha = fn (int $id) => DB::table('fin_pagamentos_sem_destino')->where('id', $id)->first();
    $this->baixasDaCobranca = fn (int $pendId) => DB::table('fin_titulo_baixas')
        ->where('cobranca_id', DB::table('fin_pagamentos_sem_destino')->where('id', $pendId)->value('cobranca_id'))->get();
    $this->fmt = fn ($v) => number_format((float) $v, 2, '.', '');
});

it('UC-COB-09 · baixar em outro título usa a conta da cobrança e fecha a pendência', function () {
    $p = ($this->pendencia)($this->biz, 15000, 'titulo_quitado', $this->cred);
    $t = ($this->titulo)($this->biz, 200.00);

    $r = $this->resolver->baixarEmOutroTitulo($this->biz, $p, (int) $t->id, null, (int) $this->user->id);

    $baixas = ($this->baixasDaCobranca)($p);
    $linha = ($this->linha)($p);
    expect($baixas)->toHaveCount(1)
        ->and(($this->fmt)($baixas[0]->valor_baixa))->toBe('150.00')
        ->and(($this->fmt)($baixas[0]->juros))->toBe('0.00')
        ->and((int) $baixas[0]->conta_bancaria_id)->toBe($this->conta)
        ->and((int) $baixas[0]->titulo_id)->toBe((int) $t->id)
        ->and(($this->fmt)(DB::table('fin_titulos')->where('id', $t->id)->value('valor_aberto')))->toBe('50.00')
        ->and(DB::table('fin_titulos')->where('id', $t->id)->value('status'))->toBe('parcial')
        ->and($linha->status)->toBe('resolvido')
        ->and($linha->resolucao)->toBe('baixado_em_outro_titulo')
        ->and((int) $linha->destino_titulo_id)->toBe((int) $t->id)
        ->and((int) $linha->destino_baixa_id)->toBe($r['baixa_id'])
        ->and((int) $linha->resolvido_por)->toBe((int) $this->user->id)
        ->and(($this->fmt)($linha->valor_restante))->toBe('0.00');

    // Duplo clique: a segunda decisão é recusada e nada mais é baixado.
    expect(fn () => $this->resolver->baixarEmOutroTitulo($this->biz, $p, (int) $t->id, null, (int) $this->user->id))
        ->toThrow(PagamentoSemDestinoRecusado::class);
    expect(($this->baixasDaCobranca)($p))->toHaveCount(1);
});

it('UC-COB-09 · o que passa do aberto fica na pendência, nunca como juros', function () {
    $p = ($this->pendencia)($this->biz, 15000, 'titulo_quitado', $this->cred);
    $t1 = ($this->titulo)($this->biz, 100.00);
    $t2 = ($this->titulo)($this->biz, 80.00);

    $r1 = $this->resolver->baixarEmOutroTitulo($this->biz, $p, (int) $t1->id, null, (int) $this->user->id);
    $meio = ($this->linha)($p);
    $lista = collect(app(PagamentosSemDestinoAbertos::class)->listar($this->biz)['itens'])->keyBy('id');

    expect($r1['principal'])->toBe(100.0)->and($r1['sobra'])->toBe(50.0)
        ->and(DB::table('fin_titulos')->where('id', $t1->id)->value('status'))->toBe('quitado')
        ->and($meio->status)->toBe('pendente')
        ->and(($this->fmt)($meio->valor_restante))->toBe('50.00')
        ->and($lista[$p]['valor_restante'])->toBe(50.0);

    $this->resolver->baixarEmOutroTitulo($this->biz, $p, (int) $t2->id, null, (int) $this->user->id);

    $baixas = ($this->baixasDaCobranca)($p);
    expect($baixas)->toHaveCount(2)
        ->and(($this->fmt)($baixas->sum('valor_baixa')))->toBe('150.00') // 2º caminho: soma = pago
        ->and(($this->fmt)($baixas->sum('juros')))->toBe('0.00')
        ->and(($this->fmt)(DB::table('fin_titulos')->where('id', $t2->id)->value('valor_aberto')))->toBe('30.00')
        ->and(DB::table('fin_titulos')->where('id', $t2->id)->value('status'))->toBe('parcial')
        ->and(($this->linha)($p)->status)->toBe('resolvido');
});

it('UC-COB-09 [T0] · sem conta resolvida pede a conta, e só aceita conta da própria empresa', function () {
    DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->update(['ativo_para_boleto' => false]);
    $credSemConta = ($this->credencial)($this->biz, 'production'); // UNIQUE biz+gateway+ambiente
    $p = ($this->pendencia)($this->biz, 15000, 'sem_conta', $credSemConta);
    $t = ($this->titulo)($this->biz, 150.00);
    $contaDa99 = ($this->novaConta)($this->outro, null);

    expect(fn () => $this->resolver->baixarEmOutroTitulo($this->biz, $p, (int) $t->id, null, (int) $this->user->id))
        ->toThrow(PagamentoSemDestinoRecusado::class);
    expect(fn () => $this->resolver->baixarEmOutroTitulo($this->biz, $p, (int) $t->id, $contaDa99, (int) $this->user->id))
        ->toThrow(PagamentoSemDestinoRecusado::class);
    expect(($this->baixasDaCobranca)($p))->toHaveCount(0);

    $this->resolver->baixarEmOutroTitulo($this->biz, $p, (int) $t->id, $this->conta, (int) $this->user->id);

    $baixas = ($this->baixasDaCobranca)($p);
    expect($baixas)->toHaveCount(1)
        ->and((int) $baixas[0]->conta_bancaria_id)->toBe($this->conta)
        ->and(DB::table('fin_titulos')->where('id', $t->id)->value('status'))->toBe('quitado');
});

it('UC-COB-09 [T0] · pendência ou título de outra empresa não são tocados', function () {
    $pDa99 = ($this->pendencia)($this->outro, 15000);
    $p = ($this->pendencia)($this->biz, 15000, 'titulo_quitado', $this->cred);
    $tDa99 = ($this->titulo)($this->outro, 200.00);

    expect(fn () => $this->resolver->baixarEmOutroTitulo($this->biz, $pDa99, (int) ($this->titulo)($this->biz, 200.00)->id, null, (int) $this->user->id))
        ->toThrow(PagamentoSemDestinoRecusado::class);
    expect(fn () => $this->resolver->baixarEmOutroTitulo($this->biz, $p, (int) $tDa99->id, null, (int) $this->user->id))
        ->toThrow(PagamentoSemDestinoRecusado::class);

    expect(($this->linha)($pDa99)->status)->toBe('pendente')
        ->and(($this->linha)($p)->status)->toBe('pendente')
        ->and(($this->fmt)(DB::table('fin_titulos')->where('id', $tDa99->id)->value('valor_aberto')))->toBe('200.00')
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $tDa99->id)->count())->toBe(0);
});

it('UC-COB-10 · devolver registra a entrada na conta e abre um título a pagar ao cliente', function () {
    $p = ($this->pendencia)($this->biz, 15000, 'titulo_cancelado', $this->cred);

    $r = $this->resolver->devolver($this->biz, $p, null, (int) $this->user->id);

    $entrada = DB::table('fin_titulos')->where('id', $r['entrada_titulo_id'])->first();
    $pagar = DB::table('fin_titulos')->where('id', $r['pagar_titulo_id'])->first();
    $baixas = ($this->baixasDaCobranca)($p);
    $linha = ($this->linha)($p);
    expect($entrada->tipo)->toBe('receber')
        ->and($entrada->status)->toBe('quitado')
        ->and((int) $entrada->business_id)->toBe($this->biz)
        ->and(($this->fmt)($entrada->valor_total))->toBe('150.00')
        ->and($baixas)->toHaveCount(1)
        ->and((int) $baixas[0]->titulo_id)->toBe((int) $entrada->id)
        ->and((int) $baixas[0]->conta_bancaria_id)->toBe($this->conta)
        ->and(($this->fmt)($baixas[0]->valor_baixa))->toBe('150.00')
        ->and($pagar->tipo)->toBe('pagar')
        ->and($pagar->status)->toBe('aberto')
        ->and((int) $pagar->business_id)->toBe($this->biz)
        ->and(($this->fmt)($pagar->valor_aberto))->toBe('150.00')
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $pagar->id)->count())->toBe(0) // nada sai do banco sozinho
        ->and($linha->status)->toBe('resolvido')
        ->and($linha->resolucao)->toBe('devolver_ao_cliente')
        ->and((int) $linha->destino_titulo_id)->toBe((int) $pagar->id);

    expect(fn () => $this->resolver->devolver($this->biz, $p, null, (int) $this->user->id))
        ->toThrow(PagamentoSemDestinoRecusado::class);
    expect(DB::table('fin_titulos')->where('business_id', $this->biz)->where('tipo', 'pagar')->where('id', '>', $pagar->id)->count())->toBe(0);
});

it('UC-COB-09 · as ações exigem a permissão de baixa do contas a receber', function () {
    $p = ($this->pendencia)($this->biz, 15000, 'titulo_quitado', $this->cred);
    $t = ($this->titulo)($this->biz, 200.00);
    $semPermissao = $this->usuarioComPermissoes(['financeiro.dashboard.view'], $this->seededTenant());
    $sessao = ['user.business_id' => $this->biz, 'business.id' => $this->biz];

    $this->actingAs($semPermissao)->withSession($sessao)
        ->post("/financeiro/cobranca/sem-destino/{$p}/baixar-em-titulo", ['titulo_id' => $t->id])->assertForbidden();
    $this->actingAs($semPermissao)->withSession($sessao)
        ->post("/financeiro/cobranca/sem-destino/{$p}/devolver")->assertForbidden();
    expect(($this->baixasDaCobranca)($p))->toHaveCount(0);

    $this->actingAs($this->user)->withSession($sessao)
        ->getJson("/financeiro/cobranca/sem-destino/{$p}/titulos?q=" . $t->numero)
        ->assertOk()->assertJsonPath('titulos.0.id', (int) $t->id);
    $this->actingAs($this->user)->withSession($sessao)
        ->post("/financeiro/cobranca/sem-destino/{$p}/baixar-em-titulo", ['titulo_id' => $t->id])->assertRedirect();
    expect(($this->baixasDaCobranca)($p))->toHaveCount(1);
});

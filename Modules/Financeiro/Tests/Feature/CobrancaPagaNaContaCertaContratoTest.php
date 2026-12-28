<?php

// @covers-us US-FIN-097

declare(strict_types=1);

use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use Modules\Financeiro\Jobs\ReguaCobrancaJob;
use Modules\Financeiro\Listeners\OnCobrancaPagaCreateFinanceiroTitulo;
use Modules\Financeiro\Services\LinkDePagamentoDoTitulo;
use Modules\Financeiro\Services\ReguaCobrancaConfig;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Dto\EmitirCobrancaInput;
use Modules\PaymentGateway\Events\CobrancaPaga;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Services\BaixaDeBoletoMigrado;
use Modules\PaymentGateway\Tests\Support\CobrancaFicticia;

/**
 * US-FIN-097 — boleto ou Pix pago baixa a conta certa, pelo valor certo, uma vez: na empresa dona do sistema, na
 * venda paga com juros ou com desconto, em dois avisos da mesma conta e no boleto que veio do sistema antigo.
 * Recebido = principal + juros + multa − desconto. Empresas 98 e 99, fictícias; nada sai para o banco.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    $this->f = new CobrancaFicticia($this);
    $this->cred = $this->f->credencial('inter');
    /** Dinheiro lançado na própria venda. */
    $this->naVenda = fn (int $venda): float => (float) DB::table('transaction_payments')->where('business_id', $this->f->biz)
        ->where('transaction_id', $venda)->sum('amount');
    $this->lembretes = function (int $titulo): int {
        app(ReguaCobrancaConfig::class)->definir($this->f->biz, true);
        (new ReguaCobrancaJob($this->f->biz, '2031-06-15'))->handle(app(ReguaCobrancaConfig::class));

        return DB::table('fin_titulo_lembretes')->where('titulo_id', $titulo)->where('status', 'enviado')->count();
    };
});

it('US-FIN-097 · empresa dona do sistema: cobrança avulsa quita só pelo que entrou', function (int $pago, string $status, float $aberto, float $juros) {
    config(['app.saas_owner_business_id' => $this->f->biz]);
    $c = $this->f->cobranca($this->cred, null, null, 10000);
    $this->f->pagar($c, $pago);

    $t = DB::table('fin_titulos')->where('business_id', $this->f->biz)->where('numero', 'PG-'.$c->id)->first();
    $b = DB::table('fin_titulo_baixas')->where('titulo_id', $t->id)->get();
    // À mão: 100,00 − 60,00 = 40,00 em aberto; 102,30 = 100,00 + 2,30 de juros.
    expect($t->status)->toBe($status)
        ->and((float) $t->valor_aberto)->toBe($aberto)
        ->and($b)->toHaveCount(1)
        ->and((float) $b[0]->juros)->toBe($juros)
        // Segundo caminho: total = principal baixado + aberto, e o recebido é o que o banco disse.
        ->and((float) $b[0]->valor_baixa + (float) $t->valor_aberto)->toBe(100.0)
        ->and($this->f->recebido([(int) $t->id]))->toBe((float) ($pago / 100));
})->with(['a menor' => [6000, 'parcial', 40.0, 0.0], 'certo' => [10000, 'quitado', 0.0, 0.0], 'com juros' => [10230, 'quitado', 0.0, 2.3]]);

it('US-FIN-097 · empresa dona do sistema: boleto da venda pago entra na conta da venda, e só nela', function () {
    config(['app.saas_owner_business_id' => $this->f->biz]);
    [$venda, $titulo] = $this->f->venda('100.00');
    $c = $this->f->cobranca($this->cred, 'sale', $venda, 10000);
    $this->f->pagar($c, 10000);
    $this->f->pagar($c, 10000);

    expect($this->f->situacaoDaVenda($venda))->toBe('paid')
        ->and(($this->naVenda)($venda))->toBe(100.0)
        ->and((float) $this->f->conta($titulo)->valor_aberto)->toBe(0.0)
        // Segundo caminho: todas as contas que falam deste dinheiro somam 100,00, não 200,00.
        ->and(DB::table('fin_titulos')->where('business_id', $this->f->biz)->where('numero', 'PG-'.$c->id)->count())->toBe(0)
        ->and($this->f->recebido([$titulo]))->toBe(100.0);
});

it('US-FIN-097 · empresa dona do sistema: com o lançamento na venda desligado, ou já com título antigo, nada conta duas vezes', function () {
    config(['app.saas_owner_business_id' => $this->f->biz, 'paymentgateway.lancar_pagamento_na_venda' => false]);
    [$venda] = $this->f->venda('100.00');
    $c = $this->f->cobranca($this->cred, 'sale', $venda, 10000);
    $this->f->pagar($c, 10000);
    $pg = fn (): int => DB::table('fin_titulos')->where('business_id', $this->f->biz)->where('numero', 'PG-'.$c->id)->count();
    expect($pg())->toBe(1)->and(($this->naVenda)($venda))->toBe(0.0);

    // Aviso reenviado depois de ligar: o dinheiro já está no título antigo.
    config(['paymentgateway.lancar_pagamento_na_venda' => true]);
    event(new CobrancaPaga(cobrancaId: (int) $c->id, businessId: $this->f->biz, valorPagoCentavos: 10000, pagaEm: new DateTimeImmutable('2031-06-15'),
        formaPagamento: 'boleto', occurredAt: new DateTimeImmutable, payerCpfCnpj: null, origemType: 'sale', origemId: $venda));
    expect($pg())->toBe(1)->and(($this->naVenda)($venda))->toBe(0.0);
});

it('US-FIN-097 · boleto da venda pago com juros: a venda fica paga, os juros esperam destino e a régua para', function (string $total, int $boleto, int $pago, string $situacao, float $aberto, float $sobra) {
    [$venda, $titulo] = $this->f->venda($total);
    DB::table('fin_titulos')->where('id', $titulo)->update(['vencimento' => '2031-06-10']);
    $c = $this->f->cobranca($this->cred, 'sale', $venda, $boleto);
    $this->f->pagar($c, $pago);

    // À mão: na venda entra o valor do boleto; pago − boleto é o que espera destino.
    $p = $this->f->pendencia((int) $c->id);
    expect($this->f->situacaoDaVenda($venda))->toBe($situacao)
        ->and(($this->naVenda)($venda))->toBe((float) ($boleto / 100))
        ->and((float) $this->f->conta($titulo)->valor_aberto)->toBe($aberto)
        ->and((float) $p->valor_pago)->toBe((float) ($pago / 100))
        ->and((float) $p->valor_restante)->toBe($sobra)
        // Segundo caminho: o que o banco recebeu = venda + pendência.
        ->and(round(($this->naVenda)($venda) + (float) $p->valor_restante, 2))->toBe((float) ($pago / 100));
    if ($situacao === 'paid') {
        expect(($this->lembretes)($titulo))->toBe(0);
    }
})->with([
    'venda inteira' => ['100.00', 10000, 10230, 'paid', 0.0, 2.3],
    'parte da venda' => ['1000.00', 30000, 30600, 'partial', 700.0, 6.0],
]);

it('US-FIN-097 · guarda da régua: a mesma conta, sem pagamento, recebe o lembrete', function () {
    [, $titulo] = $this->f->venda('100.00');
    DB::table('fin_titulos')->where('id', $titulo)->update(['vencimento' => '2031-06-10']);
    expect(($this->lembretes)($titulo))->toBe(1);
});

it('US-FIN-097 · boleto da venda já recebida à mão: nada entra de novo, e o valor inteiro espera destino', function () {
    [$venda] = $this->f->venda('100.00');
    DB::table('transaction_payments')->insert(['business_id' => $this->f->biz, 'transaction_id' => $venda, 'amount' => '80.00', 'is_return' => 0,
        'method' => 'cash', 'paid_on' => now(), 'created_by' => $this->f->pessoa->id, 'created_at' => now(), 'updated_at' => now()]);
    $c = $this->f->cobranca($this->cred, 'sale', $venda, 10000);
    $this->f->pagar($c, 10230);

    // Os 80,00 podem ser este mesmo dinheiro: quem decide é a pessoa.
    expect(($this->naVenda)($venda))->toBe(80.0)
        ->and((float) $this->f->pendencia((int) $c->id)->valor_pago)->toBe(102.3)
        ->and($this->f->pendencia((int) $c->id)->valor_restante)->toBeNull();
});

it('US-FIN-097 · boleto da venda com desconto de pontualidade: no prazo quita a venda, fora dele não', function (string $em, int $pago, string $situacao, float $aberto) {
    [$venda, $titulo] = $this->f->venda('100.00');
    $c = $this->f->cobranca($this->cred, 'sale', $venda, 10000, ['vencimento' => '2031-06-14', 'payload_gateway' => json_encode([
        'desconto_pontualidade' => ['tipo' => 'valor_fixo_ate_data', 'percentual' => 5, 'valor_centavos' => 500, 'data_limite' => '2031-06-14']])]);
    $this->f->pagar($c, $pago, $em);
    $this->f->pagar($c, $pago, $em);

    // À mão: 95,00 + 5,00 de desconto = 100,00. O desconto não é dinheiro: na venda e no recebido ficam 95,00.
    expect($this->f->situacaoDaVenda($venda))->toBe($situacao)
        ->and((float) $this->f->conta($titulo)->valor_aberto)->toBe($aberto)
        ->and(($this->naVenda)($venda))->toBe((float) ($pago / 100))
        ->and($this->f->recebido([$titulo]))->toBe((float) ($pago / 100))
        ->and($this->f->pendencia((int) $c->id))->toBeNull();

    // Salvar a venda de novo (o núcleo recalcula só pelos pagamentos) não desfaz a quitação.
    app(\App\Utils\TransactionUtil::class)->updatePaymentStatus($venda);
    expect($this->f->situacaoDaVenda($venda))->toBe($situacao)->and((float) $this->f->conta($titulo)->valor_aberto)->toBe($aberto);
})->with([
    'no último dia do prazo' => ['2031-06-14', 9500, 'paid', 0.0],
    'um dia depois' => ['2031-06-15', 9500, 'partial', 5.0],
    'pagou menos que o combinado' => ['2031-06-14', 9000, 'partial', 10.0],
]);

it('US-FIN-097 · Pix e boleto da mesma conta: o segundo aviso lê a conta já travada e vira pendência', function () {
    $titulo = $this->f->titulo('100.00');
    $a = $this->f->cobranca($this->cred, 'fin_titulo', $titulo, 10000);
    $b = $this->f->cobranca($this->cred, 'fin_titulo', $titulo, 10000, ['tipo' => 'pix_cobv']);
    $ordem = [];
    DB::listen(function (QueryExecuted $q) use (&$ordem) {
        if (str_starts_with($q->sql, 'select') && str_contains($q->sql, 'from `fin_titulos`') && str_contains($q->sql, 'for update')) {
            $ordem[] = 'trava';
        } elseif (str_starts_with($q->sql, 'select') && str_contains($q->sql, 'from `fin_titulos`') && str_contains($q->sql, '`id` = ?') && ! str_contains($q->sql, '`origem` = ?')) {
            $ordem[] = 'leitura sem trava';
        } elseif (str_starts_with($q->sql, 'insert into `fin_titulo_baixas`')) {
            $ordem[] = 'baixa';
        }
    });
    $this->f->pagar($a, 10000);
    // O valor em aberto que decide a baixa vem da linha travada: antes dela, nenhuma leitura do título.
    expect(array_slice($ordem, 0, 2))->toBe(['trava', 'baixa']);

    $this->f->pagar($b, 10000);
    // À mão: a conta é de 100,00; dos 200,00 que entraram, 100,00 esperam destino.
    expect($this->f->recebido([$titulo]))->toBe(100.0)
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $titulo)->count())->toBe(1)
        ->and($this->f->pendencia((int) $a->id))->toBeNull()
        ->and((float) $this->f->pendencia((int) $b->id)->valor_pago)->toBe(100.0);
});

it('US-FIN-097 · dinheiro sem destino aplicado na conta de uma venda atualiza a venda', function (string $total, string $situacao, float $sobra) {
    [$venda, $contaDaVenda] = $this->f->venda($total);
    $titulo = $this->f->titulo('100.00');
    [$a, $b] = [$this->f->cobranca($this->cred, 'fin_titulo', $titulo, 10000), $this->f->cobranca($this->cred, 'fin_titulo', $titulo, 10000)];
    $this->f->pagar($a, 10000);
    $this->f->pagar($b, 10000);
    $p = $this->f->pendencia((int) $b->id);

    $this->actingAs($this->f->pessoa)->withSession($this->f->sessao())
        ->post("/financeiro/cobranca/sem-destino/{$p->id}/baixar-em-titulo", ['titulo_id' => $contaDaVenda])->assertSessionHas('success');

    expect($this->f->situacaoDaVenda($venda))->toBe($situacao)
        ->and((float) $this->f->pendencia((int) $b->id)->valor_restante)->toBe($sobra)
        // Segundo caminho: nas duas contas, mais o que sobrou, estão os 200,00 que entraram.
        ->and($this->f->recebido([$titulo, $contaDaVenda]) + $sobra)->toBe(200.0)
        // Só a situação muda: nenhum pagamento é lançado na venda.
        ->and(($this->naVenda)($venda))->toBe(0.0);
})->with(['quita' => ['80.00', 'paid', 20.0], 'abate' => ['250.00', 'partial', 0.0]]);

it('US-FIN-097 · boleto do sistema antigo pago inteiro numa conta já recebida em parte: a sobra é do cliente, não juros', function () {
    $conta = $this->f->contaBancaria($this->cred);
    $titulo = $this->f->titulo('100.00', ['valor_aberto' => '40.00', 'status' => 'parcial',
        'metadata' => json_encode(['boleto_nosso_numero' => '52', 'boleto_banco' => '77'])]);
    $pago = ['ref' => 'REF1', 'seu_numero' => '52', 'nosso_numero' => '', 'banco' => '077', 'valor_nominal' => 100.0, 'valor_pago' => 102.5,
        'vencimento' => '2031-06-10', 'pago_em' => '2031-06-12', 'pagador_doc' => null];
    $r = app(BaixaDeBoletoMigrado::class)->baixar($this->f->biz, $pago, $conta, $this->f->pessoa->id);

    // À mão: entraram 102,50 = 40,00 que faltavam + 2,50 de atraso + 60,00 a mais.
    expect($r['resultado'])->toBe('baixado')->and($r['juros'])->toBe(2.5)->and($r['sobra'])->toBe(60.0)
        ->and($this->f->conta($titulo)->status)->toBe('quitado')
        ->and($this->f->recebido([$titulo]))->toBe(42.5);
    $p = DB::table('fin_pagamentos_sem_destino')->where('business_id', $this->f->biz)->where('titulo_id', $titulo)->first();
    expect($p->cobranca_id)->toBeNull()->and((float) $p->valor_restante)->toBe(60.0);

    // Rodar de novo não acha a conta (já quitada) e não cria outra pendência.
    expect(app(BaixaDeBoletoMigrado::class)->baixar($this->f->biz, $pago, $conta, $this->f->pessoa->id)['resultado'])->toBe('nenhum')
        ->and(DB::table('fin_pagamentos_sem_destino')->where('titulo_id', $titulo)->count())->toBe(1);

    // Na tela aparece com o cliente, pede a conta do banco, e devolver deixa 60,00 a pagar para ele.
    $tela = $this->actingAs($this->f->pessoa)->withSession($this->f->sessao());
    $tela->get('/financeiro/cobranca')->assertInertia(fn (AssertableInertia $i) => $i->loadDeferredProps(fn (AssertableInertia $d) => $d
        ->where('pagamentosSemDestino.itens.0.id', (int) $p->id)->where('pagamentosSemDestino.itens.0.cobranca_id', null)
        ->where('pagamentosSemDestino.itens.0.precisa_conta', true)->where('pagamentosSemDestino.itens.0.valor_restante', 60)));
    $tela->post("/financeiro/cobranca/sem-destino/{$p->id}/devolver")->assertSessionHas('error');
    $tela->post("/financeiro/cobranca/sem-destino/{$p->id}/devolver", ['conta_bancaria_id' => $conta])->assertSessionHas('success');
    $aPagar = DB::table('fin_titulos')->where('business_id', $this->f->biz)->where('tipo', 'pagar')->orderByDesc('id')->first();
    expect((float) $aPagar->valor_aberto)->toBe(60.0)->and((int) $aPagar->cliente_id)->toBe($this->f->contato)
        ->and($aPagar->observacoes)->toContain('boleto do sistema antigo');
});

it('US-FIN-097 · link do cliente: boleto novo sai pelo valor em aberto, uma vez, e pago quita a conta', function () {
    config(['financeiro.link_pagamento.enabled' => true]);
    $titulo = $this->f->titulo('150.00', ['valor_aberto' => '120.00', 'status' => 'parcial', 'vencimento' => '2031-06-25']);
    $token = app(LinkDePagamentoDoTitulo::class)->gerar($this->f->biz, $titulo, $this->f->pessoa->id)['token'];
    $pedidos = [];
    $this->mock(PaymentGatewayContract::class, function ($m) use (&$pedidos) {
        $m->shouldReceive('for')->andReturnSelf();
        $m->shouldReceive('emitirBoleto')->andReturnUsing(function (EmitirCobrancaInput $in) use (&$pedidos) {
            $pedidos[] = $in;
            $c = $this->f->cobranca($this->cred, (string) $in->origemType, (int) $in->origemId, $in->valorCentavos, ['linha_digitavel' => '07790001161234567890']);

            return new CobrancaEmitidaResult(cobrancaId: (int) $c->id, gatewayExternalId: (string) $c->gateway_external_id, tipo: 'boleto',
                emitidaEm: new DateTimeImmutable, linhaDigitavel: '07790001161234567890');
        });
    });

    $this->post("/pagar/{$token}/boleto")->assertRedirect("/pagar/{$token}")->assertSessionHas('pagamento_gerado');
    $this->post("/pagar/{$token}/boleto")->assertRedirect("/pagar/{$token}");
    expect($pedidos)->toHaveCount(1)->and($pedidos[0]->valorCentavos)->toBe(12000)->and($pedidos[0]->vencimento->format('Y-m-d'))->toBe('2031-06-25');
    $this->get("/pagar/{$token}")->assertInertia(fn (AssertableInertia $p) => $p->where('titulo.meio.linha_digitavel', '07790001161234567890'));

    $this->f->pagar(Cobranca::withoutGlobalScopes()->where('origem_type', 'fin_titulo')->where('origem_id', $titulo)->firstOrFail(), 12000);
    expect($this->f->conta($titulo)->status)->toBe('quitado')->and($this->f->recebido([$titulo]))->toBe(120.0);
    $this->get("/pagar/{$token}")->assertInertia(fn (AssertableInertia $p) => $p->where('titulo.situacao', 'pago'));
});

it('US-FIN-097 [T0] · cobrança de uma empresa não baixa a conta nem a venda de outra', function () {
    [$venda, $contaDaVenda] = $this->f->venda('100.00');
    $credVizinha = $this->f->credencial('inter', $this->f->vizinha);
    foreach ([['sale', $venda], ['fin_titulo', $contaDaVenda]] as [$origem, $id]) {
        $c = $this->f->cobranca($credVizinha, $origem, $id, 10000, ['business_id' => $this->f->vizinha, 'contact_id' => null, 'status' => 'paga']);
        foreach ([$this->f->vizinha, $this->f->biz] as $empresaDoAviso) {
            (new OnCobrancaPagaCreateFinanceiroTitulo)->handle($aviso = new CobrancaPaga(cobrancaId: (int) $c->id, businessId: $empresaDoAviso,
                valorPagoCentavos: 10000, pagaEm: new DateTimeImmutable('2031-06-15'), formaPagamento: 'boleto', occurredAt: new DateTimeImmutable,
                payerCpfCnpj: null, origemType: $origem, origemId: $id));
            app(\Modules\PaymentGateway\Listeners\LancarPagamentoDaCobrancaNaVenda::class)->handle($aviso);
        }
    }
    expect((float) $this->f->conta($contaDaVenda)->valor_aberto)->toBe(100.0)
        ->and($this->f->situacaoDaVenda($venda))->toBe('due')
        ->and(($this->naVenda)($venda))->toBe(0.0)
        ->and($this->f->recebido([$contaDaVenda]))->toBe(0.0);
});

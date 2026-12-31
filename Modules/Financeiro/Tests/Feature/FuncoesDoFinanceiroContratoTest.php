<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Services\Conciliacao\ConciliacaoComBaixa;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;
use Modules\PaymentGateway\Dto\CobrancaEmitidaResult;
use Modules\PaymentGateway\Tests\Support\CobrancaFicticia;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-099 — funções novas do Financeiro, ligadas por empresa: juros na baixa, sangria, conferência do caixa,
 * conciliação com baixa, lançamento pela linha do extrato, baixa automática, segunda via com atraso, perda, categoria
 * pelo histórico e aviso de repetido. Empresa 98, fictícia; a vizinha é a 99.
 *
 * @covers-us US-FIN-099
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->prepararDinheiro();
    $this->eu->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('financeiro.conciliacao.manage', 'web'));
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
});
afterEach(fn () => $this->travelBack());

function ffiLigar(object $t, string ...$recursos): void
{
    foreach ($recursos as $r) {
        app(RecursosDoFinanceiro::class)->definir($t->biz, $r, true, $t->eu->id);
    }
}

/** @param array<string, mixed> $extra */
function ffiTitulo(object $t, string $tipo, float $valor, array $extra = []): int
{
    return (int) DB::table('fin_titulos')->insertGetId($extra + ['business_id' => $t->biz, 'numero' => 'FFI-'.substr(uniqid(), -8), 'tipo' => $tipo,
        'status' => 'aberto', 'cliente_descricao' => 'Pessoa FFI', 'valor_total' => $valor, 'valor_aberto' => $valor, 'emissao' => '2031-04-01',
        'vencimento' => '2031-04-10', 'competencia_mes' => '2031-04', 'origem' => 'manual', 'created_by' => $t->eu->id, 'created_at' => now(), 'updated_at' => now()]);
}

function ffiLinha(object $t, float $valor, array $extra = []): int
{
    return (int) DB::table('fin_bank_statement_lines')->insertGetId($extra + ['business_id' => $t->biz, 'conta_bancaria_id' => $t->conta, 'fitid' => uniqid('ffi'),
        'data_movimento' => '2031-04-11', 'descricao' => 'Linha FFI', 'valor' => $valor, 'tipo' => $valor < 0 ? 'debit' : 'credit', 'status' => 'pendente',
        'created_at' => now(), 'updated_at' => now()]);
}

/** Dinheiro que andou nos títulos: principal + juros + multa − desconto, lido das baixas. */
function ffiDinheiro(array $titulos): float
{
    return round((float) DB::table('fin_titulo_baixas')->whereIn('titulo_id', $titulos)->selectRaw('SUM(valor_baixa + juros + multa - desconto) s')->value('s'), 2);
}

function ffiConta(int $id): object
{
    $c = DB::table('fin_titulos')->find($id);

    return (object) ['status' => $c->status, 'aberto' => round((float) $c->valor_aberto, 2)];
}

function ffiTurno(object $t, float $fundo = 100, ?int $dono = null): int
{
    $id = (int) DB::table('cash_registers')->insertGetId(['business_id' => $t->biz, 'location_id' => $t->local, 'user_id' => $dono ?? $t->eu->id, 'status' => 'open',
        'created_at' => now(), 'updated_at' => now()]);
    DB::table('cash_register_transactions')->insert(['cash_register_id' => $id, 'amount' => $fundo, 'pay_method' => 'cash', 'type' => 'credit',
        'transaction_type' => 'initial', 'created_at' => now(), 'updated_at' => now()]);

    return $id;
}

it('US-FIN-099 · tudo nasce desligado: rota responde 404 e a baixa segue como era', function () {
    expect(array_filter(app(RecursosDoFinanceiro::class)->daEmpresa($this->biz)))->toBe([]);
    $t = ffiTitulo($this, 'receber', 100);
    $linha = ffiLinha($this, -10);
    $turno = ffiTurno($this);
    $this->como()->post("/financeiro/unificado/{$t}/perda", ['motivo' => 'x'])->assertNotFound();
    $this->como()->post("/financeiro/conciliacao/{$linha}/lancar", ['descricao' => 'Tarifa'])->assertNotFound();
    $this->como()->post("/financeiro/caixa/{$turno}/movimentos", ['tipo' => 'sangria', 'valor' => 10, 'motivo' => 'x'])->assertNotFound();
    $this->como()->post("/financeiro/caixa/{$turno}/aprovar")->assertNotFound();
    $this->como()->post("/financeiro/conciliacao/{$linha}/match", ['titulos' => [['titulo_id' => $t]]])->assertNotFound();

    // Juros mandados com a função desligada não entram: 100,00 e só.
    $this->baixarTitulo($t, ['valor_baixa' => 100, 'juros' => 5]);
    expect(ffiDinheiro([$t]))->toBe(100.0)->and(ffiConta($t)->status)->toBe('quitado');
});

it('US-FIN-099 · o comando liga e desliga por empresa, e a vizinha não muda', function () {
    $this->artisan('financeiro:recursos', ['empresa' => $this->biz, '--ligar' => ['perda']])->assertSuccessful();
    $r = app(RecursosDoFinanceiro::class);
    expect($r->ligado($this->biz, 'perda'))->toBeTrue()->and($r->ligado((int) $this->seededSupportClientTenant()->id, 'perda'))->toBeFalse();
    $this->artisan('financeiro:recursos', ['empresa' => $this->biz, '--ligar' => ['nada-disso']])->assertFailed();
    $this->artisan('financeiro:recursos', ['empresa' => $this->biz, '--desligar' => ['perda']])->assertSuccessful();
    expect($r->ligado($this->biz, 'perda'))->toBeFalse();
});

it('US-FIN-099 · UC-FUNI-40 · juros, multa e desconto na baixa ficam separados do valor da conta', function () {
    ffiLigar($this, 'acrescimos_na_baixa');
    $t = ffiTitulo($this, 'receber', 100);
    // À mão: 100,00 + 3,50 de juros + 2,00 de multa − 1,25 de desconto = 104,25 no banco, e a conta zera.
    $this->baixarTitulo($t, ['valor_baixa' => 100, 'juros' => 3.5, 'multa' => 2, 'desconto' => 1.25])->assertSessionHas('success');
    $b = DB::table('fin_titulo_baixas')->where('titulo_id', $t)->first();
    expect([(float) $b->valor_baixa, (float) $b->juros, (float) $b->multa, (float) $b->desconto])->toBe([100.0, 3.5, 2.0, 1.25])
        ->and(ffiDinheiro([$t]))->toBe(104.25)->and(ffiConta($t)->aberto)->toBe(0.0);

    // Em parte: 40,00 com 1,00 de juros; faltam 60,00, e o juro não abate a dívida.
    $p = ffiTitulo($this, 'receber', 100);
    $this->baixarTitulo($p, ['valor_baixa' => 40, 'juros' => 1]);
    $filho = (int) DB::table('fin_titulos')->where('titulo_pai_id', $p)->value('id');
    expect(ffiConta($p)->aberto)->toBe(60.0)->and(ffiDinheiro([$p, $filho]))->toBe(41.0);

    $r = ffiTitulo($this, 'pagar', 50);
    $this->baixarTitulo($r, ['valor_baixa' => 50, 'desconto' => 50.01])->assertSessionHas('error');
    $this->baixarTitulo($r, ['valor_baixa' => 50, 'juros' => -1])->assertSessionHasErrors('juros');
    expect(ffiConta($r)->aberto)->toBe(50.0);
});

it('US-FIN-099 · UC-SCAIXA-21 · sangria e suprimento mudam o esperado do caixa em todas as telas', function () {
    ffiLigar($this, 'caixa_movimentos');
    $turno = ffiTurno($this, 100);
    $mover = fn (string $tipo, $valor, ?string $chave = null) => $this->como()->post("/financeiro/caixa/{$turno}/movimentos",
        ['tipo' => $tipo, 'valor' => $valor, 'motivo' => 'Cofre', 'conta_bancaria_id' => $this->conta, 'idempotency_key' => $chave]);
    // À mão: 100 + 50 − 30 = 120. O mesmo envio repetido conta uma vez.
    $mover('suprimento', 50)->assertSessionHas('success');
    $chave = (string) Str::uuid();
    $mover('sangria', 30, $chave)->assertSessionHas('success');
    $mover('sangria', 30, $chave);
    $d = app(\App\Utils\CashRegisterUtil::class)->getRegisterDetails($turno);
    expect((float) $d->total_movimento_caixa)->toBe(20.0)
        ->and(app(\Modules\Financeiro\Services\Recursos\MovimentoDoCaixa::class)->esperado($this->biz, $turno)['cash'])->toBe(12000);
    $this->como()->withHeader('X-Requested-With', 'XMLHttpRequest')->get("/cash-register/close-register/{$turno}")->assertSee('value="120,00"', false);

    // Não há 200 na gaveta; zero e texto não passam; caixa de outra empresa não abre.
    $mover('sangria', 200)->assertSessionHasErrors('valor');
    $mover('sangria', 0)->assertSessionHasErrors('valor');
    $vizinho = (int) DB::table('cash_registers')->insertGetId(['business_id' => $this->seededSupportClientTenant()->id, 'user_id' => $this->eu->id, 'status' => 'open', 'created_at' => now()]);
    $this->como()->post("/financeiro/caixa/{$vizinho}/movimentos", ['tipo' => 'suprimento', 'valor' => 5, 'motivo' => 'x'])->assertNotFound();
    expect(DB::table('fin_caixa_sangrias')->where('cash_register_id', $turno)->count())->toBe(2)
        ->and(DB::table('fin_titulos')->where('business_id', $this->biz)->where('observacoes', 'like', '%Cofre%')->count())->toBe(0);

    DB::table('cash_registers')->where('id', $turno)->update(['status' => 'close']);
    $mover('suprimento', 5)->assertSessionHasErrors('valor');
});

it('US-FIN-099 · UC-FCX-09 · UC-SCAIXA-22 · o fechamento guarda a sobra e a falta por forma, e outra pessoa confere', function () {
    ffiLigar($this, 'caixa_conferencia', 'caixa_movimentos');
    $turno = ffiTurno($this, 100);
    foreach ([['card', 80.0], ['cash', 60.0]] as [$forma, $valor]) {
        DB::table('cash_register_transactions')->insert(['cash_register_id' => $turno, 'amount' => $valor, 'pay_method' => $forma, 'type' => 'credit',
            'transaction_type' => 'sell', 'created_at' => now(), 'updated_at' => now()]);
    }
    // Dinheiro: esperado 160, contado 155,50 = falta 4,50. Cartão: esperado 80, contado 81 = sobra 1,00. No total, falta 3,50.
    $this->como()->post('/cash-register/close-register', ['user_id' => $this->eu->id, 'closing_amount' => '155,50', 'total_card_slips' => 1, 'total_cheques' => 0,
        'closing_note' => 'Troco errado', 'contado' => ['card' => '81,00']]);
    $c = DB::table('fin_caixa_conferencias')->where('cash_register_id', $turno)->first();
    expect(json_decode($c->formas, true))->toEqual(['cash' => ['esperado' => 16000, 'contado' => 15550, 'diferenca' => -450], 'card' => ['esperado' => 8000, 'contado' => 8100, 'diferenca' => 100]])
        ->and((int) $c->diferenca_centavos)->toBe(-350)->and($c->justificativa)->toBe('Troco errado');

    $this->como()->post("/financeiro/caixa/{$turno}/aprovar")->assertSessionHasErrors('valor');
    expect(DB::table('fin_caixa_conferencias')->value('conferido_em'))->toBeNull();
    $gerente = $this->usuarioComPermissoes(['view_cash_register', 'close_cash_register', 'financeiro.dashboard.view'], $this->seededTenant());
    $linhaDoCaixa = fn () => collect($this->como($gerente)->get('/financeiro/caixa')->assertOk()->viewData('page')['props']['caixas'])->firstWhere('id', $turno)['conferencia'];
    expect($linhaDoCaixa())->toMatchArray(['justificativa' => 'Troco errado', 'conferido_por' => null, 'pode_aprovar' => true])
        ->and((float) collect($linhaDoCaixa()['formas'])->firstWhere('forma', 'cash')['diferenca'])->toBe(-4.5);
    $this->como($gerente)->post("/financeiro/caixa/{$turno}/aprovar")->assertSessionHas('success');
    expect($linhaDoCaixa()['pode_aprovar'])->toBeFalse();
    expect((int) DB::table('fin_caixa_conferencias')->where('cash_register_id', $turno)->value('conferido_por'))->toBe((int) $gerente->id);
});

it('US-FIN-099 · UC-FCC-24 · conciliar dá baixa na conta do banco, e desfazer tira a baixa', function () {
    ffiLigar($this, 'conciliar_baixando');
    $venda = $this->transacao('sell', 100);
    $t = (int) $this->tituloDe($venda)->id;
    // Entrou 103,00 para uma conta de 100,00: 100,00 de principal e 3,00 de juros.
    $linha = ffiLinha($this, 103);
    $this->como()->post("/financeiro/conciliacao/{$linha}/match", ['titulo_id' => $t])->assertSessionHas('success');
    $b = DB::table('fin_titulo_baixas')->where('titulo_id', $t)->first();
    expect([(float) $b->valor_baixa, (float) $b->juros, (int) $b->conta_bancaria_id, $b->data_baixa])->toBe([100.0, 3.0, $this->conta, '2031-04-11'])
        ->and(ffiConta($t)->status)->toBe('quitado')->and($venda->fresh()->payment_status)->toBe('paid')
        ->and(DB::table('fin_bank_statement_lines')->where('id', $linha)->value('status'))->toBe('conciliado');

    $this->como()->post("/financeiro/conciliacao/{$linha}/match", ['titulo_id' => $t]); // de novo: nada muda
    expect(DB::table('fin_titulo_baixas')->where('titulo_id', $t)->count())->toBe(1);

    $this->como()->post("/financeiro/conciliacao/{$linha}/reabrir")->assertSessionHas('success');
    expect(ffiConta($t))->toEqual((object) ['status' => 'aberto', 'aberto' => 100.0])->and(ffiDinheiro([$t]))->toBe(0.0)
        ->and($venda->fresh()->payment_status)->toBe('due')
        ->and(DB::table('fin_bank_statement_lines')->where('id', $linha)->value('status'))->toBe('pendente');
    $this->como()->post("/financeiro/conciliacao/{$linha}/reabrir");
    expect(DB::table('fin_titulo_baixas')->where('titulo_id', $t)->count())->toBe(2); // a baixa e um estorno só
});

it('US-FIN-099 · UC-FCC-25 · uma linha paga várias contas, e várias linhas pagam uma', function () {
    ffiLigar($this, 'conciliar_baixando');
    [$a, $b] = [ffiTitulo($this, 'pagar', 60), ffiTitulo($this, 'pagar', 40.5)];
    $linha = ffiLinha($this, -100.5);
    $this->como()->post("/financeiro/conciliacao/{$linha}/match", ['titulos' => [['titulo_id' => $a, 'valor' => 60], ['titulo_id' => $b, 'valor' => 40]]])
        ->assertSessionHas('error');
    expect(ffiConta($a)->aberto)->toBe(60.0); // não fechou: nada foi baixado
    $this->como()->post("/financeiro/conciliacao/{$linha}/match", ['titulos' => [['titulo_id' => $a, 'valor' => 60], ['titulo_id' => $b, 'valor' => 40.5]]])
        ->assertSessionHas('success');
    expect(ffiConta($a)->status)->toBe('quitado')->and(ffiConta($b)->status)->toBe('quitado')->and(ffiDinheiro([$a, $b]))->toBe(100.5);

    // Conta de 90,00 paga em duas entradas, de 50,00 e de 40,00.
    $c = ffiTitulo($this, 'receber', 90);
    foreach ([50, 40] as $v) {
        $l = ffiLinha($this, $v);
        $this->como()->post("/financeiro/conciliacao/{$l}/match", ['titulo_id' => $c])->assertSessionHas('success');
    }
    $familia = DB::table('fin_titulos')->where('id', $c)->orWhere('titulo_pai_id', $c)->pluck('id')->all();
    expect(ffiConta($c)->status)->toBe('quitado')->and(ffiDinheiro($familia))->toBe(90.0);

    // Entrada não paga conta a pagar; conta e linha da vizinha não existem aqui; linha sem conta do banco avisa.
    $errada = ffiLinha($this, 10);
    $this->como()->post("/financeiro/conciliacao/{$errada}/match", ['titulo_id' => ffiTitulo($this, 'pagar', 10)])->assertSessionHas('error');
    $viz = (int) $this->seededSupportClientTenant()->id;
    $this->como()->post("/financeiro/conciliacao/{$errada}/match", ['titulos' => [['titulo_id' => ffiTitulo($this, 'receber', 10, ['business_id' => $viz])]]])->assertNotFound();
    $semConta = ffiLinha($this, 10, ['conta_bancaria_id' => null]);
    $this->como()->post("/financeiro/conciliacao/{$semConta}/match", ['titulo_id' => ffiTitulo($this, 'receber', 10)])->assertSessionHas('error');
});

it('US-FIN-099 · quem só confere o extrato não dá baixa por ele', function () {
    ffiLigar($this, 'conciliar_baixando', 'lancar_do_extrato');
    $so = $this->usuarioComPermissoes(['financeiro.conciliacao.manage'], $this->seededTenant());
    $t = ffiTitulo($this, 'receber', 10);
    $linha = ffiLinha($this, 10);
    $this->como($so)->post("/financeiro/conciliacao/{$linha}/match", ['titulo_id' => $t])->assertForbidden();
    $this->como($so)->post("/financeiro/conciliacao/{$linha}/lancar", ['descricao' => 'x'])->assertForbidden();
    expect(ffiConta($t)->aberto)->toBe(10.0);
});

it('US-FIN-099 · UC-FCC-26 · tarifa do banco lançada pela linha nasce paga; desfazer cancela o lançamento', function () {
    ffiLigar($this, 'lancar_do_extrato');
    $plano = (int) DB::table('fin_planos_conta')->insertGetId(['business_id' => $this->biz, 'codigo' => '9.9.'.random_int(100, 999), 'nome' => 'Tarifas', 'tipo' => 'despesa',
        'nivel' => 3, 'aceita_lancamento' => true, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
    $linha = ffiLinha($this, -12.9, ['descricao' => 'TARIFA PACOTE']);
    $this->como()->post("/financeiro/conciliacao/{$linha}/lancar", ['descricao' => 'Tarifa do banco', 'plano_conta_id' => $plano])->assertSessionHas('success');
    $t = DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', 'Tarifa do banco')->first();
    expect([$t->tipo, $t->status, (float) $t->valor_total, (int) $t->plano_conta_id, $t->vencimento, $t->competencia_mes])
        ->toBe(['pagar', 'quitado', 12.9, $plano, '2031-04-11', '2031-04'])->and(ffiDinheiro([$t->id]))->toBe(12.9);

    $this->como()->post("/financeiro/conciliacao/{$linha}/lancar", ['descricao' => 'Tarifa do banco'])->assertSessionHas('error');
    $this->como()->post("/financeiro/conciliacao/{$linha}/reabrir");
    expect(DB::table('fin_titulos')->where('id', $t->id)->value('status'))->toBe('cancelado')->and(ffiDinheiro([$t->id]))->toBe(0.0);

    $doVizinho = (int) DB::table('fin_planos_conta')->insertGetId(['business_id' => $this->seededSupportClientTenant()->id, 'codigo' => '9.9.1', 'nome' => 'V', 'tipo' => 'despesa',
        'nivel' => 3, 'aceita_lancamento' => true, 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
    $this->como()->post("/financeiro/conciliacao/{$linha}/lancar", ['descricao' => 'x', 'plano_conta_id' => $doVizinho])->assertSessionHasErrors('plano_conta_id');
});

it('US-FIN-099 · a baixa automática só age quando não há dúvida', function () {
    $certo = ffiTitulo($this, 'receber', 70);
    [$g1, $g2] = [ffiTitulo($this, 'receber', 33), ffiTitulo($this, 'receber', 33)];   // duas contas iguais: dúvida
    $longe = ffiTitulo($this, 'receber', 55, ['vencimento' => '2031-06-20']);           // fora da janela
    $naoAprovado = ffiTitulo($this, 'pagar', 44, ['aprovacao_status' => 'pendente']);   // espera o sim de alguém
    foreach ([70, 33, 55, -44, 70.01] as $v) {
        ffiLinha($this, $v);
    }
    $duas = ffiTitulo($this, 'receber', 21);                                             // duas linhas para uma conta: dúvida
    ffiLinha($this, 21);
    ffiLinha($this, 21);

    $this->como()->post('/financeiro/conciliacao/aplicar-regras');
    expect(ffiConta($certo)->aberto)->toBe(70.0); // desligada: só sugere

    ffiLigar($this, 'baixa_automatica');
    $this->como()->post('/financeiro/conciliacao/aplicar-regras');
    expect(ffiConta($certo)->status)->toBe('quitado')->and(ffiDinheiro([$certo]))->toBe(70.0);
    foreach ([$g1, $g2, $longe, $naoAprovado, $duas] as $id) {
        expect(ffiConta($id)->status)->toBe('aberto');
    }
    expect(app(ConciliacaoComBaixa::class)->automatica($this->biz))->toBe(0); // de novo: nada a fazer

    // O comando da agenda faz o mesmo, só na empresa que ligou.
    $novo = ffiTitulo($this, 'receber', 71);
    ffiLinha($this, 71);
    $this->artisan('financeiro:conciliar-sozinho')->assertSuccessful();
    expect(ffiConta($novo)->status)->toBe('quitado');
});

it('US-FIN-099 · segunda via de conta vencida sai com multa e juros, e o pagamento quita a conta', function () {
    $f = new CobrancaFicticia($this); // hoje é 15/06/2031
    $cred = $f->credencial('inter');
    $this->actingAs($f->pessoa);
    $t = $f->titulo('100.00', ['vencimento' => '2031-05-16']); // 30 dias de atraso
    $pedido = null;
    $banco = Mockery::mock(PaymentGatewayContract::class);
    $banco->shouldReceive('for')->andReturnSelf();
    $banco->shouldReceive('emitirBoleto')->andReturnUsing(function ($input) use (&$pedido, $f, $cred) {
        $pedido = $input;
        $c = $f->cobranca($cred, 'fin_titulo', $input->origemId, $input->valorCentavos, ['idempotency_key' => $input->idempotencyKey, 'vencimento' => '2031-06-15']);

        return new CobrancaEmitidaResult(cobrancaId: (int) $c->id, gatewayExternalId: 'x', tipo: 'boleto', emitidaEm: new DateTimeImmutable(), linhaDigitavel: '1', nossoNumero: '1');
    });
    app()->instance(PaymentGatewayContract::class, $banco);

    app(RecursosDoFinanceiro::class)->definir($f->biz, 'acrescimos_na_segunda_via', true);
    $this->withSession($f->sessao())->post("/financeiro/unificado/{$t}/boleto")->assertSessionHas('success');
    // À mão: 2% de multa = 2,00; 1% ao mês por 30 dias = 1,00. Boleto de 103,00.
    expect($pedido->valorCentavos)->toBe(10300)->and($pedido->vencimento->format('Y-m-d'))->toBe('2031-06-15');
    $c = \Modules\PaymentGateway\Models\Cobranca::withoutGlobalScopes()->where('origem_type', 'fin_titulo')->where('origem_id', $t)->firstOrFail();
    expect((int) $c->acrescimo_centavos)->toBe(300);

    // Pedir de novo não acha "valor antigo" nem emite outro.
    $this->withSession($f->sessao())->post("/financeiro/unificado/{$t}/boleto")->assertSessionHas('success');
    expect(\Modules\PaymentGateway\Models\Cobranca::withoutGlobalScopes()->where('origem_id', $t)->where('origem_type', 'fin_titulo')->count())->toBe(1);

    $f->pagar($c, 10300);
    $b = DB::table('fin_titulo_baixas')->where('titulo_id', $t)->first();
    expect([(float) $b->valor_baixa, (float) $b->juros])->toBe([100.0, 3.0])->and($f->conta($t)->status)->toBe('quitado')->and($f->pendencia((int) $c->id))->toBeNull();
});

it('US-FIN-099 · conta em dia sai pelo valor dela, e a multa nunca passa de 2%', function () {
    $a = app(\Modules\Financeiro\Services\Recursos\AcrescimoDoAtraso::class);
    $em = \Carbon\CarbonImmutable::parse('2031-05-20');
    expect($a->calcular($this->biz, 10000, '2031-05-20', $em)['total'])->toBe(0)->and($a->calcular($this->biz, 10000, '2031-06-01', $em)['total'])->toBe(0)
        ->and($a->calcular($this->biz, 33333, '2031-05-13', $em))->toBe(['dias' => 7, 'multa' => 667, 'juros' => 78, 'total' => 745]); // 666,66 e 77,777 em centavos
    app(RecursosDoFinanceiro::class)->definir($this->biz, 'acrescimos_na_segunda_via', true, null, ['multa_pct' => 10, 'juros_mes_pct' => 3]);
    expect($a->calcular($this->biz, 10000, '2031-05-10', $em))->toBe(['dias' => 10, 'multa' => 200, 'juros' => 100, 'total' => 300]);
});

it('US-FIN-099 · UC-FUNI-33 · dívida perdida sai do que há a receber sem virar dinheiro recebido', function () {
    ffiLigar($this, 'perda');
    $this->travelTo('2031-04-20 10:00:00');
    $venda = $this->transacao('sell', 100, ['transaction_date' => '2031-02-01 10:00:00']);
    $t = (int) $this->tituloDe($venda)->id;
    $this->baixarTitulo($t, ['valor_baixa' => 30]);
    $recebidoAntes = (float) DB::table('fin_titulo_baixas')->where('business_id', $this->biz)->whereNotIn('meio_pagamento', ['perda'])->sum('valor_baixa');

    $this->como()->post("/financeiro/unificado/{$t}/perda", [])->assertSessionHasErrors('motivo');
    $this->como()->post("/financeiro/unificado/{$t}/perda", ['motivo' => 'Empresa fechou'])->assertSessionHas('success');
    $b = DB::table('fin_titulo_baixas')->where('titulo_id', $t)->where('meio_pagamento', 'perda')->first();
    expect((float) $b->valor_baixa)->toBe(70.0)->and($b->conta_bancaria_id)->toBeNull()->and(ffiConta($t)->status)->toBe('quitado')
        ->and((float) DB::table('fin_titulo_baixas')->where('business_id', $this->biz)->whereNotIn('meio_pagamento', ['perda'])->sum('valor_baixa'))->toBe($recebidoAntes)
        ->and($venda->fresh()->payment_status)->toBe('partial'); // o cliente pagou 30: a venda não vira paga

    $emDia = ffiTitulo($this, 'receber', 10, ['vencimento' => '2031-04-20']);
    $aPagar = ffiTitulo($this, 'pagar', 10);
    foreach ([$t, $emDia, $aPagar] as $id) {
        $this->como()->post("/financeiro/unificado/{$id}/perda", ['motivo' => 'x'])->assertSessionHas('error');
    }
    $vizinho = ffiTitulo($this, 'receber', 10, ['business_id' => $this->seededSupportClientTenant()->id]);
    $this->como()->post("/financeiro/unificado/{$vizinho}/perda", ['motivo' => 'x'])->assertNotFound();
});

it('US-FIN-099 · a categoria sugerida é a da maioria, e com pouco histórico não há sugestão', function () {
    $cat = fn (string $n, ?int $biz = null) => (int) DB::table('fin_categorias')->insertGetId(['business_id' => $biz ?? $this->biz, 'nome' => $n.uniqid(), 'tipo' => 'ambos', 'ativo' => true, 'created_at' => now()]);
    [$luz, $outra] = [$cat('Energia'), $cat('Outra')];
    $pedir = fn (string $quem) => $this->como()->get('/financeiro/unificado/sugerir-valor?tipo=pagar&contraparte='.urlencode($quem))->assertOk()->json('categoria');
    foreach ([$luz, $luz, $outra] as $c) {
        ffiTitulo($this, 'pagar', 10, ['cliente_descricao' => 'Companhia FFI', 'categoria_id' => $c]);
    }
    ffiTitulo($this, 'pagar', 10, ['cliente_descricao' => 'Uma vez FFI', 'categoria_id' => $luz]);
    $viz = (int) $this->seededSupportClientTenant()->id;
    foreach ([1, 2] as $i) {
        ffiTitulo($this, 'pagar', 10, ['business_id' => $viz, 'cliente_descricao' => 'Da vizinha FFI', 'categoria_id' => $cat('V', $viz)]);
    }
    expect($pedir('Companhia FFI'))->toBeNull(); // desligada
    ffiLigar($this, 'sugerir_categoria');
    expect($pedir('Companhia FFI'))->toMatchArray(['categoria_id' => $luz, 'vezes' => 2, 'de' => 3])
        ->and($pedir('Uma vez FFI'))->toBeNull()->and($pedir('Da vizinha FFI'))->toBeNull();
});

it('US-FIN-099 · UC-FUNI-41 · lançamento repetido avisa antes de gravar, e a pessoa pode confirmar', function () {
    $novo = fn (array $extra = []) => $this->como()->post('/financeiro/unificado', $extra + ['tipo' => 'pagar', 'cliente_descricao' => 'Aluguel FFI', 'valor_total' => 900.5,
        'vencimento' => '2031-04-10', 'idempotency_key' => (string) Str::uuid()]);
    $quantos = fn () => DB::table('fin_titulos')->where('business_id', $this->biz)->where('cliente_descricao', 'Aluguel FFI')->count();
    ffiLigar($this, 'avisar_repetido');
    $novo()->assertSessionHasNoErrors();
    $novo(['vencimento' => '2031-04-12'])->assertSessionHasErrors('repetido');
    expect($quantos())->toBe(1);
    $novo(['vencimento' => '2031-04-12', 'repetido_ok' => true])->assertSessionHasNoErrors();
    $novo(['vencimento' => '2031-05-10'])->assertSessionHasNoErrors(); // o do mês seguinte não é repetido
    $novo(['valor_total' => 900.51])->assertSessionHasNoErrors();
    $novo(['tipo' => 'receber'])->assertSessionHasNoErrors();
    expect($quantos())->toBe(5);
});

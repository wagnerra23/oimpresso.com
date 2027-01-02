<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\Utils\CashRegisterUtil;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\Events\TransactionBeginning;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Financeiro\Services\DreService;
use Tests\Support\CenarioDoDinheiro;

/**
 * US-FIN-104 — desfazer na tela, Recebido e Pago só com dinheiro, saldo da conta, gaveta e juros no resultado. Cada
 * função é provada desligada (nada muda) e ligada. Empresa 98, fictícia; a vizinha é a 99.
 *
 * @covers-us US-FIN-104
 * @covers-us US-FIN-102
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
    \Spatie\Permission\Models\Permission::findOrCreate('financeiro.relatorios.view', 'web');
    $this->eu->givePermissionTo('financeiro.relatorios.view');
    $this->viz = (int) $this->seededSupportClientTenant()->id;
});
afterEach(fn () => $this->travelBack());

/** Lê a tela pelo caminho que o navegador usa. */
function nqbTela(object $t, string $url, array $parcial = []): array
{
    $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
    $p = $t->como()->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $v, 'X-Requested-With' => 'XMLHttpRequest'] + $parcial)->get($url)->assertOk()->json('props');
    $t->flushHeaders();

    return $p;
}

function nqbCartoes(object $t): array
{
    $k = nqbTela($t, '/financeiro/unificado?data_campo=pagamento&data_inicio=2031-04-01&data_fim=2031-04-30')['kpis'];

    return ['recebido' => (float) $k['recebido']['valor'], 'pago' => (float) $k['pago']['valor']];
}

function nqbBaixar(object $t, int $id, array $corpo = []): void
{
    $t->como()->post("/financeiro/unificado/{$id}/baixar", $corpo + ['conta_bancaria_id' => $t->conta])->assertSessionHas('success');
}

function nqbDesfazer(object $t, int $id, string $motivo = 'Marquei a conta errada', $quem = null)
{
    return $t->como($quem)->post("/financeiro/unificado/{$id}/estornar", ['motivo' => $motivo]);
}

it('US-FIN-104 · UC-FUNI-35 · desfazer na tela: desligado não existe; ligado reabre a conta e a venda, sem apagar nada, uma vez só', function () {
    $venda = $this->transacao('sell', 100);
    $id = (int) $this->tituloDe($venda)->id;
    nqbBaixar($this, $id);
    expect($this->situacao($venda))->toBe('paid');
    nqbDesfazer($this, $id)->assertNotFound();

    rfLigar($this, 'estornar_na_tela');
    nqbDesfazer($this, $id, '')->assertSessionHasErrors('motivo');
    nqbDesfazer($this, $id)->assertSessionHas('success');
    $baixas = DB::table('fin_titulo_baixas')->where('titulo_id', $id)->orderBy('id')->get();
    expect(rfT($id)->status)->toBe('aberto')->and(rfT($id)->aberto)->toBe(100.0)
        ->and($this->situacao($venda))->toBe('due')
        ->and($baixas->pluck('valor_baixa')->map(fn ($v) => (float) $v)->all())->toBe([100.0, -100.0])
        ->and($baixas[1]->observacoes)->toContain('Marquei a conta errada');

    nqbDesfazer($this, $id)->assertSessionHas('error'); // de novo: não há o que desfazer
    expect(DB::table('fin_titulo_baixas')->where('titulo_id', $id)->count())->toBe(2);
});

it('US-FIN-104 · UC-FUNI-35 · o que veio da venda, do banco ou de outra empresa não se desfaz aqui', function () {
    rfLigar($this, 'estornar_na_tela');
    $venda = $this->transacao('sell', 100);
    $this->pagarNaOrigem($venda, '100,00');
    nqbDesfazer($this, (int) $this->tituloDe($venda)->id)->assertSessionHas('error');
    expect($this->situacao($venda))->toBe('paid');

    $doBanco = rfTitulo($this, 'receber', 50, ['status' => 'quitado', 'valor_aberto' => 0]);
    $cob = DB::table('cobrancas')->where('business_id', $this->biz)->value('id') ?? 1;
    DB::statement('SET FOREIGN_KEY_CHECKS=0');
    DB::table('fin_titulo_baixas')->insert(['business_id' => $this->biz, 'titulo_id' => $doBanco, 'valor_baixa' => 50, 'data_baixa' => '2031-04-14', 'meio_pagamento' => 'boleto',
        'cobranca_id' => $cob, 'idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'created_by' => $this->eu->id, 'created_at' => now()]);
    DB::statement('SET FOREIGN_KEY_CHECKS=1');
    nqbDesfazer($this, $doBanco)->assertSessionHas('error');
    expect(rfT($doBanco)->status)->toBe('quitado');

    $alheio = rfTitulo($this, 'receber', 70, ['business_id' => $this->viz, 'status' => 'quitado', 'valor_aberto' => 0]);
    nqbDesfazer($this, $alheio)->assertNotFound();

    // Quem só vê as contas a receber não desfaz.
    $curioso = $this->usuarioComPermissoes(['financeiro.contas_receber.view'], $this->seededTenant());
    $meu = rfTitulo($this, 'receber', 30);
    nqbBaixar($this, $meu);
    nqbDesfazer($this, $meu, 'x', $curioso)->assertForbidden();
});

it('US-FIN-104 · UC-FUNI-36 · agrupar 60 e 40 e receber os 100: ligada, o Recebido, o relatório e a base do DAS somam 100, e não 200', function (bool $ligada, float $esperado) {
    if ($ligada) {
        rfLigar($this, 'so_dinheiro');
    }
    $das = fn () => (float) nqbTela($this, '/financeiro/impostos?competencia=2031-04')['receita_recebida'];
    $rel = fn () => (float) nqbTela($this, '/financeiro/relatorios?data_de=2031-04-01&data_ate=2031-04-30',
        ['X-Inertia-Partial-Data' => 'resumo', 'X-Inertia-Partial-Component' => 'Financeiro/Relatorios/Index'])['resumo']['recebido_periodo']['valor'];
    $antes = [nqbCartoes($this)['recebido'], $das(), $rel()];
    $ids = [rfTitulo($this, 'receber', 60, ['cliente_id' => $this->contato]), rfTitulo($this, 'receber', 40, ['cliente_id' => $this->contato])];
    $this->agruparTitulos($ids);
    nqbBaixar($this, (int) $this->parcelaDoGrupo($ids[0])->id);

    expect(round(nqbCartoes($this)['recebido'] - $antes[0], 2))->toBe($esperado)
        ->and(round($das() - $antes[1], 2))->toBe($esperado)
        ->and(round($rel() - $antes[2], 2))->toBe($esperado);
})->with(['desligada, como sempre foi' => [false, 200.0], 'ligada' => [true, 100.0]]);

it('US-FIN-104 · UC-FUNI-36 · venda de 100 trocada por compra de 30: o Recebido é 70, e o imposto conta os 100 da venda', function () {
    rfLigar($this, 'so_dinheiro');
    $das = fn () => (float) nqbTela($this, '/financeiro/impostos?competencia=2031-04')['receita_recebida'];
    [$cartao, $base] = [nqbCartoes($this)['recebido'], $das()];
    $ids = [rfTitulo($this, 'receber', 100, ['cliente_id' => $this->contato]), rfTitulo($this, 'pagar', 30, ['cliente_id' => $this->contato])];
    $this->agruparTitulos($ids);
    expect(round($das() - $base, 2))->toBe(30.0); // a parte trocada já é recebimento; o resto espera a parcela
    nqbBaixar($this, (int) $this->parcelaDoGrupo($ids[0])->id);
    expect(round(nqbCartoes($this)['recebido'] - $cartao, 2))->toBe(70.0)->and(round($das() - $base, 2))->toBe(100.0);
});

it('US-FIN-104 · UC-FUNI-36 · despesa de 300 paga em Despesas entra no Pago só com a função ligada', function () {
    $antes = nqbCartoes($this)['pago'];
    $this->pagarNaOrigem($this->transacao('expense', 300), '300,00');
    expect(round(nqbCartoes($this)['pago'] - $antes, 2))->toBe(0.0);
    rfLigar($this, 'so_dinheiro');
    $ligada = nqbCartoes($this)['pago'];
    $this->pagarNaOrigem($this->transacao('expense', 50), '50,00');
    expect(round(nqbCartoes($this)['pago'] - $ligada, 2))->toBe(50.0)->and($ligada - $antes)->toBeGreaterThanOrEqual(300.0);
});

it('US-FIN-104 · saldo da conta: desligada não move; ligada, receber 250 soma, pagar 40 tira e desfazer devolve', function () {
    nqbBaixar($this, rfTitulo($this, 'receber', 90));
    expect(rfSaldo($this))->toBe(0.0);

    rfLigar($this, 'saldo_da_conta', 'estornar_na_tela', 'acrescimos_na_baixa');
    $r = rfTitulo($this, 'receber', 250);
    nqbBaixar($this, $r, ['juros' => '10']);
    expect(rfSaldo($this))->toBe(260.0);
    nqbBaixar($this, rfTitulo($this, 'pagar', 40));
    expect(rfSaldo($this))->toBe(220.0);
    nqbDesfazer($this, $r)->assertSessionHas('success');
    expect(rfSaldo($this))->toBe(-40.0);

    // Desfazer o que foi recebido antes de ligar não tira do saldo o que nunca entrou.
    $antiga = (int) DB::table('fin_titulos')->where('business_id', $this->biz)->where('valor_total', 90)->where('created_by', $this->eu->id)->value('id');
    nqbDesfazer($this, $antiga)->assertSessionHas('success');
    expect(rfSaldo($this))->toBe(-40.0);
});

it('US-FIN-104 · saldo da conta: o pagamento feito na venda não entra duas vezes', function () {
    rfLigar($this, 'saldo_da_conta');
    DB::table('business')->where('id', $this->biz)->update(['enabled_modules' => json_encode(['account'])]);
    $conta = DB::table('fin_contas_bancarias')->where('id', $this->conta)->value('account_id');
    $this->pagarNaOrigem($this->transacao('sell', 100), '100,00', ['account_id' => $conta]);
    expect(rfSaldo($this))->toBe(100.0);
});

it('US-FIN-104 · saldo da conta: mensalidade paga no arquivo do banco soma uma vez; a que o aviso por API já creditou não soma de novo', function (?string $gateway, bool $ligada, float $esperado) {
    if ($ligada) {
        rfLigar($this, 'saldo_da_conta');
    }
    $numero = 'NQB-'.substr(uniqid(), -8);
    $fatura = (int) DB::table('rb_invoices')->insertGetId(['business_id' => $this->biz, 'contact_id' => $this->contato, 'numero_documento' => $numero, 'valor' => 100, 'status' => 'paid',
        'vencimento' => '2031-04-10', 'pago_em' => '2031-04-12', 'conta_bancaria_id' => $this->conta, 'created_at' => now(), 'updated_at' => now()]);
    $titulo = rfTitulo($this, 'receber', 100, ['origem' => 'recurring', 'origem_id' => $fatura]);
    if ($gateway !== null) { // sem cobrança: é o aviso por API da mensalidade, que credita a conta antes da baixa
        $cred = (int) \Modules\PaymentGateway\Models\PaymentGatewayCredential::withoutGlobalScopes()->updateOrCreate(
            ['business_id' => $this->biz, 'gateway_key' => $gateway, 'ambiente' => 'sandbox'], ['ativo' => true, 'nome_display' => 'NQB', 'config_json' => ['conta' => '1']])->id;
        DB::table('cobrancas')->insert(['business_id' => $this->biz, 'payment_gateway_credential_id' => $cred, 'gateway_external_id' => 'ext-'.uniqid(), 'tipo' => 'boleto', 'status' => 'paga',
            'valor_centavos' => 10000, 'vencimento' => '2031-04-10', 'contact_id' => $this->contato, 'descricao' => 'NQB', 'origem_type' => 'invoice', 'origem_id' => $fatura,
            'idempotency_key' => uniqid('nqb-', true), 'created_at' => now(), 'updated_at' => now()]);
    }
    // 100,00 da mensalidade e 2,00 de juros: o banco pôs 102,00 na conta.
    $pago = new \Modules\RecurringBilling\Events\InvoicePaid($this->biz, $numero, 102.0, '2031-04-12');
    $baixar = fn () => app(\Modules\Financeiro\Listeners\BaixarTituloDaFaturaRecorrente::class)->baixar($pago);

    expect($baixar())->toBe('baixado')
        ->and($baixar())->toBe('ja_baixado')
        ->and(rfT($titulo)->status)->toBe('quitado')
        ->and(rfSaldo($this))->toBe($esperado);
})->with([
    'arquivo do Inter, ligada' => ['inter_cnab', true, 102.0],
    'arquivo de outro banco, ligada' => ['bradesco_cnab', true, 102.0],
    'arquivo do Inter, desligada' => ['inter_cnab', false, 0.0],
    'cobrança por API, ligada' => ['inter', true, 0.0],
    'aviso por API sem cobrança, ligada' => [null, true, 0.0],
]);

it('US-FIN-104 · UC-SCAIXA-23 · gaveta: com 50 de troco, receber 100 de uma venda de ontem e pagar 30 de despesa em dinheiro deixa 120', function (bool $ligada, float $esperado) {
    if ($ligada) {
        rfLigar($this, 'gaveta_completa');
    }
    $venda = $this->transacao('sell', 100, ['transaction_date' => now()->subDay()->toDateTimeString()]);
    $despesa = $this->transacao('expense', 30);
    $this->como()->post('/cash-register', ['amount' => '50', 'location_id' => $this->local]);
    $this->pagarNaOrigem($venda, '100,00');
    $this->pagarNaOrigem($despesa, '30,00');
    $gaveta = function (): float {
        $this->actingAs($this->eu);
        $d = app(CashRegisterUtil::class)->getRegisterDetails();

        return round((float) $d->cash_in_hand + (float) $d->total_cash - (float) $d->total_cash_refund - (float) $d->total_cash_expense, 2);
    };
    expect($gaveta())->toBe($esperado);

    // Apagar o pagamento desfaz só o que ele tinha posto.
    $this->apagarPagamento($despesa);
    expect($gaveta())->toBe($ligada ? 150.0 : 50.0);
    $this->apagarPagamento($venda);
    expect($gaveta())->toBe(50.0);

    // Recebido pela ficha do cliente, com sobra que vira sinal: tudo passou pela gaveta.
    $this->transacao('sell', 20);
    $this->pagarPelaFicha('sell', '35,00');
    expect($gaveta())->toBe($ligada ? 85.0 : 50.0);
})->with(['desligada, como sempre foi' => [false, 50.0], 'ligada' => [true, 120.0]]);

it('US-FIN-104 · juros de 50 recebidos melhoram o resultado em 50 só com a função ligada, e desfazer tira', function () {
    $resultado = fn () => (float) collect(app(DreService::class)->montar($this->biz, 'mes', '2031-04')['linhas'])->firstWhere('label', 'Resultado operacional')['v'];
    rfLigar($this, 'acrescimos_na_baixa', 'estornar_na_tela');
    $t = rfTitulo($this, 'receber', 1000, ['plano_conta_id' => rfPlano($this, 'receita')]);
    nqbBaixar($this, $t, ['juros' => '50', 'desconto' => '8']);
    $antes = $resultado();
    rfLigar($this, 'juros_no_resultado');
    expect(round($resultado() - $antes, 2))->toBe(42.0);
    nqbDesfazer($this, $t)->assertSessionHas('success');
    expect(round($resultado() - $antes, 2))->toBe(0.0);
});

it('US-FIN-104 · receber na venda: nenhuma leitura comum antes das travas, senão o valor que falta viria velho', function () {
    (new ReflectionProperty(PagamentoDaVendaPeloFinanceiro::class, 'temTitulos'))->setValue(null, false); // como num processo novo
    $venda = $this->transacao('sell', 100);
    $dentro = $travou = false;
    $antes = [];
    Event::listen(TransactionBeginning::class, function () use (&$dentro) { $dentro = true; });
    Event::listen(QueryExecuted::class, function (QueryExecuted $q) use (&$dentro, &$travou, &$antes) {
        if (! $dentro || $travou) {
            return;
        }
        $travou = str_contains($q->sql, 'fin_titulos') && str_contains($q->sql, 'for update');
        if (! str_contains($q->sql, 'for update') && str_starts_with($q->sql, 'select')) {
            $antes[] = $q->sql;
        }
    });
    $this->pagarNaOrigem($venda, '100,00');
    expect($travou)->toBeTrue()->and($antes)->toBe([])->and($this->situacao($venda))->toBe('paid');
});

it('US-FIN-104 · data que não existe na baixa é recusada com aviso, sem erro da tela e sem gravar', function () {
    $id = rfTitulo($this, 'receber', 10);
    $this->como()->post("/financeiro/unificado/{$id}/baixar", ['conta_bancaria_id' => $this->conta, 'data_baixa' => 'ontem de manhã cedo'])->assertSessionHasErrors('data_baixa');
    expect(rfT($id)->status)->toBe('aberto');
});

/** Devolução cujo valor virou saldo do cliente, como o botão "vale-troca" faz. */
function nqbVale(object $t, float $valor): void
{
    $dev = $t->transacao('sell_return', $valor);
    app(\App\Services\Sells\ValeTrocaService::class)->creditar($t->biz, (int) $dev->id, (int) $t->eu->id);
}

/** @return list<array{0: string, 1: float, 2: bool}> meio, valor e se tem conta */
function nqbBaixas(object $t, \App\Transaction $venda): array
{
    return DB::table('fin_titulo_baixas')->where('titulo_id', $t->tituloDe($venda)->id)->orderBy('id')->get()
        ->map(fn ($b) => [$b->meio_pagamento, (float) $b->valor_baixa, $b->conta_bancaria_id !== null])->all();
}

function nqbNoCaixa(object $t): float
{
    return (float) DB::table('fin_caixa_movimentos')->where('business_id', $t->biz)->sum('valor');
}

it('US-FIN-104 · vale da troca quita a venda sem entrar como dinheiro: 72,00 de vale e 8,00 em dinheiro dão 8,00 recebidos', function () {
    \Modules\Financeiro\Services\RegrasDreDaEmpresa::definir($this->biz, 'd2', true); // a venda paga fica quitada, não cancelada
    nqbVale($this, 72);
    expect($this->saldoDoContato())->toBe(72.0);
    $antes = nqbCartoes($this)['recebido'];
    $caixa = nqbNoCaixa($this);
    $venda = $this->transacao('sell', 80);
    $this->pagarNaOrigem($venda, '72,00', ['method' => 'advance']);
    $this->pagarNaOrigem($venda, '8,00');

    expect(nqbBaixas($this, $venda))->toBe([['vale', 72.0, false], ['dinheiro', 8.0, true]])
        ->and(round(nqbCartoes($this)['recebido'] - $antes, 2))->toBe(8.0)
        ->and(round(nqbNoCaixa($this) - $caixa, 2))->toBe(8.0)
        ->and($this->situacao($venda))->toBe('paid')
        ->and($this->tituloDe($venda)->status)->toBe('quitado')
        ->and($this->saldoDoContato())->toBe(0.0);
    $confere = app(\Modules\Financeiro\Services\ConferenciaDoDinheiro::class);
    $semCaixa = (new ReflectionMethod($confere, 'baixaSemCaixa'))->invoke($confere, $this->biz, null);
    $vale = (int) DB::table('fin_titulo_baixas')->where('titulo_id', $this->tituloDe($venda)->id)->where('meio_pagamento', 'vale')->value('id');
    expect(array_column($semCaixa, 'id'))->not->toContain($vale);
});

it('US-FIN-104 · adiantamento que o cliente depositou de verdade segue entrando como sempre', function () {
    DB::table('contacts')->where('id', $this->contato)->update(['balance' => 50]);
    $venda = $this->transacao('sell', 50);
    $this->pagarNaOrigem($venda, '50,00', ['method' => 'advance']);
    expect(nqbBaixas($this, $venda))->toBe([['outro', 50.0, true]]);
});

it('US-FIN-104 · saldo de vale e de depósito juntos: o vale é usado primeiro, só o depósito entra, e apagar devolve os dois', function () {
    DB::table('contacts')->where('id', $this->contato)->update(['balance' => 50]);
    nqbVale($this, 30);
    $caixa = nqbNoCaixa($this);
    $um = $this->transacao('sell', 20);
    $this->pagarNaOrigem($um, '20,00', ['method' => 'advance']);
    $dois = $this->transacao('sell', 45);
    $this->pagarNaOrigem($dois, '45,00', ['method' => 'advance']);
    expect(nqbBaixas($this, $um))->toBe([['vale', 20.0, false]])
        ->and(nqbBaixas($this, $dois))->toBe([['vale', 10.0, false], ['outro', 35.0, true]])
        ->and(round(nqbNoCaixa($this) - $caixa, 2))->toBe(35.0)
        ->and($this->familia($dois))->toBe(['aberto' => 0.0, 'baixado' => 45.0]);

    $this->apagarPagamento($dois);
    expect($this->familia($dois))->toBe(['aberto' => 45.0, 'baixado' => 0.0])->and($this->situacao($dois))->toBe('due')
        ->and(round((float) DB::table('fin_titulo_baixas')->where('titulo_id', $this->tituloDe($dois)->id)->where('meio_pagamento', 'vale')->sum('valor_baixa'), 2))->toBe(0.0);
});

it('US-FIN-104 · vale de outra pessoa ou de outra empresa não muda a conta desta', function () {
    $meu = $this->contato;
    $this->contato = $this->novoContato('customer');
    nqbVale($this, 40);
    $this->contato = $meu;
    DB::table('contacts')->where('id', $meu)->update(['balance' => 40]);
    $venda = $this->transacao('sell', 40);
    $this->pagarNaOrigem($venda, '40,00', ['method' => 'advance']);
    expect(nqbBaixas($this, $venda))->toBe([['outro', 40.0, true]]);

    $pago = \App\TransactionPayment::where('transaction_id', $venda->id)->firstOrFail();
    $pago->business_id = $this->viz;
    expect(app(\Modules\Financeiro\Services\CreditoDeDevolucao::class)->parteDoPagamento($pago))->toBe(0.0);
});

/** A linha do título na Visão unificada, no período dado. */
function nqbLinha(object $t, int $id, string $filtro): ?array
{
    return collect(nqbTela($t, '/financeiro/unificado?'.$filtro)['lancamentos'])->firstWhere('id', $id);
}

it('US-FIN-102 · UC-FUNI-38 · a venda aparece pelo número dela, a parcial diz quanto falta e o período tem o nome certo', function () {
    DB::table('business')->where('id', $this->biz)->update(['custom_labels' => json_encode(['payments' => ['custom_pay_1' => 'Pix da loja']])]);
    $venda = $this->transacao('sell', 200, ['invoice_no' => 'LOJA-1001']);
    $titulo = $this->tituloDe($venda);
    $mes = 'data_inicio=2031-05-01&data_fim=2031-05-31';
    $marca = '#V-'.$venda->id;

    $linha = nqbLinha($this, (int) $titulo->id, $mes);
    expect($linha['referencias'])->toBe([$marca => 'Venda LOJA-1001'])
        ->and($linha['contraparte'])->toContain($marca)
        ->and($linha['forma_pagamento_nome'])->toBeNull()
        ->and(nqbLinha($this, (int) $titulo->id, $mes.'&busca=LOJA-1001'))->not->toBeNull()
        ->and(nqbLinha($this, (int) $titulo->id, $mes.'&busca=LOJA-9999'))->toBeNull();

    $this->pagarNaOrigem($venda, '80,00', ['method' => 'custom_pay_1'])->assertRedirect();
    $linha = nqbLinha($this, (int) $titulo->id, $mes);
    expect($linha['forma_pagamento_nome'])->toBe('Pix da loja')
        ->and((float) $linha['valor'])->toBe(200.0)->and((float) $linha['valor_aberto'])->toBe(120.0)->and($linha['tem_baixa_ativa'])->toBeTrue();

    // Marca que não aponta para a origem do próprio título fica como foi escrita.
    DB::table('fin_titulos')->where('id', $titulo->id)->update(['cliente_descricao' => 'Digitado #V-1']);
    expect(nqbLinha($this, (int) $titulo->id, $mes)['referencias'])->toBeNull();

    $rotulo = fn (string $f) => nqbTela($this, '/financeiro/unificado?'.$f)['periodLabel'];
    expect($rotulo('data_inicio=2000-01-01&data_fim=2099-12-31'))->toBe('Todo o período')
        ->and($rotulo($mes))->toBe('Maio 2031')
        ->and($rotulo('data_inicio=2031-04-15&data_fim=2031-04-15'))->toBe('15/04/2031')
        ->and($rotulo('data_inicio=2031-04-13&data_fim=2031-04-19'))->toBe('13/04/2031 a 19/04/2031');
});

it('US-FIN-102 · UC-FUNI-52 · a parte separada por um recebimento e a parcela do agrupamento também dizem a venda pelo número', function () {
    [$a, $b] = [$this->transacao('sell', 60, ['invoice_no' => 'LOJA-2001']), $this->transacao('sell', 40, ['invoice_no' => 'LOJA-2002'])];
    $ids = [(int) $this->tituloDe($a)->id, (int) $this->tituloDe($b)->id];
    $this->agruparTitulos($ids);
    $parcela = \Modules\Financeiro\Models\Titulo::withoutGlobalScopes()->findOrFail($this->parcelaDoGrupo($ids[0])->id);
    $marca = '#V-'.$a->id;
    DB::table('fin_titulos')->where('id', $parcela->id)->update(['cliente_descricao' => "Cliente {$marca}"]);
    // Parte de outra conta, e uma marca que não é dela.
    $parte = $parcela->replicate(['numero', 'origem_chave']);
    $parte->forceFill(['numero' => 'P-9001', 'titulo_pai_id' => $ids[1], 'origem_id' => null, 'cliente_descricao' => "Cliente #V-{$b->id}"])->save();
    $alheia = $parte->replicate(['numero']);
    $alheia->forceFill(['numero' => 'P-9002', 'cliente_descricao' => "Cliente {$marca}"])->save();

    $nomes = app(\Modules\Financeiro\Services\NomesDaListaUnificada::class)->dosTitulos($this->biz, \Modules\Financeiro\Models\Titulo::withoutGlobalScopes()->whereIn('id', [$parcela->id, $parte->id, $alheia->id])->get());
    expect($nomes[(int) $parcela->id])->toBe([$marca => 'Venda LOJA-2001'])
        ->and($nomes[(int) $parte->id])->toBe(["#V-{$b->id}" => 'Venda LOJA-2002'])
        ->and($nomes)->not->toHaveKey((int) $alheia->id);

    // Quem não vê a conta de onde a parte veio lê a marca, sem o número da venda.
    foreach (\Tests\Support\PessoaLimitada::TIPOS as $tipo) {
        \Illuminate\Support\Facades\DB::beginTransaction();
        $this->actingAs(\Tests\Support\PessoaLimitada::limitar($this->usuarioComPermissoes(['financeiro.dashboard.view'], \App\Business::findOrFail($this->biz)), $tipo));
        expect(app(\Modules\Financeiro\Services\NomesDaListaUnificada::class)->dosTitulos($this->biz, \Modules\Financeiro\Models\Titulo::withoutGlobalScopes()->whereIn('id', [$parcela->id, $parte->id])->get()))->toBe([], $tipo);
        \Illuminate\Support\Facades\DB::rollBack();
    }
});

it('US-FIN-102 · UC-FUNI-42 · título de outro módulo mostra a pessoa do cadastro; editar sem mexer não muda o texto gravado', function () {
    $contato = fn (int $biz, string $nome) => (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '0', 'created_by' => $this->eu->id, 'created_at' => now(), 'updated_at' => now()]);
    $texto = 'Ana Ficticia · Sistema Basico · RB-7-2031-05';
    $criar = fn (?int $quem, string $descricao, int $origem) => app(\Modules\Financeiro\Contracts\CriaTituloAReceber::class)->criarAReceber(new \Modules\Financeiro\Dto\NovoTituloAReceber(
        businessId: $this->biz, contatoId: $quem, valor: '200.00', vencimento: \Illuminate\Support\Carbon::parse('2031-05-10'), descricao: $descricao, origemTipo: 'recurring', origemId: $origem, criadoPor: (int) $this->eu->id));
    $ana = $contato($this->biz, 'Ana Ficticia');
    $id = (int) $criar($ana, $texto, 900001)->id;
    $semCadastro = (int) $criar(null, 'Doacao anonima', 900002)->id;
    $mes = 'data_inicio=2031-05-01&data_fim=2031-05-31';
    $linha = nqbLinha($this, $id, $mes);
    expect([$linha['pessoa'], $linha['contraparte'], $linha['descricao']])->toBe(['Ana Ficticia', $texto, $texto])
        ->and(nqbLinha($this, $semCadastro, $mes)['pessoa'])->toBeNull();

    // Abrir Editar e salvar sem mexer: a gaveta devolve os oito campos com o texto gravado, e a linha do banco fica igual.
    $venda = $this->transacao('sell', 90, ['invoice_no' => 'LOJA-1002']);
    foreach ([$id, (int) $this->tituloDe($venda)->id] as $cada) {
        $gravado = fn () => collect((array) DB::table('fin_titulos')->find($cada))->except(['updated_at', 'updated_by'])->all();
        [$antes, $tela] = [$gravado(), nqbLinha($this, $cada, $mes)];
        $this->como()->put("/financeiro/unificado/{$cada}", ['cliente_descricao' => $tela['contraparte'], 'observacoes' => $tela['observacao'] ?? '', 'categoria_id' => $tela['categoria_id'] ?? '',
            'plano_conta_id' => $tela['plano_conta_id'], 'vencimento' => $tela['vencimento'], 'valor_total' => $tela['valor'], 'forma_pagamento' => $tela['forma_pagamento'] ?? '',
            'conta_bancaria_id' => $tela['conta_bancaria_id'] ?? ''])->assertSessionHasNoErrors()->assertSessionHas('success');
        expect($gravado())->toBe($antes);
    }
    expect(DB::table('fin_titulos')->where('id', $id)->value('cliente_descricao'))->toBe($texto);

    // Venda continua como era, e contato de outra empresa não empresta o nome.
    expect(nqbLinha($this, (int) $this->tituloDe($venda)->id, $mes)['pessoa'])->toBeNull();
    $fora = $contato($this->viz, 'Vizinha Ficticia');
    DB::table('fin_titulos')->where('id', $id)->update(['cliente_id' => $fora]);
    expect(nqbLinha($this, $id, $mes)['pessoa'])->toBeNull();
});

it('US-FIN-102 · UC-FUNI-47 · conta paga: o resto se edita, o valor não; a forma prevista fica como estava', function (bool $inteira) {
    $venda = $this->transacao('sell', 100);
    $id = (int) $this->tituloDe($venda)->id;
    DB::table('fin_titulos')->where('id', $id)->update(['forma_pagamento' => 'boleto']);
    $inteira ? nqbBaixar($this, $id, ['meio_pagamento' => 'pix']) : $this->pagarNaOrigem($venda, '40,00')->assertRedirect();
    $gravado = fn () => collect((array) DB::table('fin_titulos')->find($id))->except(['updated_at', 'updated_by'])->all();
    $tela = nqbLinha($this, $id, 'data_inicio=2031-05-01&data_fim=2031-05-31');
    // Os campos que a gaveta manda (tests/js/financeiro-editar-mantem-a-origem.test.tsx): sem o valor travado e sem a forma da baixa.
    $corpo = ['cliente_descricao' => $tela['contraparte'], 'observacoes' => '', 'categoria_id' => '', 'plano_conta_id' => $tela['plano_conta_id'], 'vencimento' => $tela['vencimento'],
        'conta_bancaria_id' => $tela['conta_bancaria_id'] ?? ''] + ($tela['valor_mutavel'] ? ['valor_total' => $tela['valor']] : []);
    $antes = $gravado();
    expect([$tela['forma_pagamento_realizada'], $tela['valor_mutavel'], $antes['forma_pagamento']])->toBe([true, ! $inteira, 'boleto']);

    $this->como()->put("/financeiro/unificado/{$id}", $corpo)->assertSessionHas('success');
    expect($gravado())->toBe($antes);
    $this->como()->put("/financeiro/unificado/{$id}", ['observacoes' => 'Pago no balcão'] + $corpo)->assertSessionHas('success');
    expect($gravado())->toEqual(['observacoes' => 'Pago no balcão'] + $antes);

    if ($inteira) { // a regra segue: valor de conta paga não se muda, nem mandado por fora da tela
        $this->como()->put("/financeiro/unificado/{$id}", $corpo + ['valor_total' => 1])->assertStatus(422);
        expect((float) DB::table('fin_titulos')->where('id', $id)->value('valor_total'))->toBe(100.0);
    }
})->with(['paga' => true, 'recebida em parte' => false]);

it('US-FIN-102 · UC-FUNI-47 · conta paga: vencimento e conta bancária não mudam, nem com o mês fechado; o recebido fica no mês dele', function () {
    $id = rfTitulo($this, 'receber', 100, ['vencimento' => '2031-03-10', 'competencia_mes' => '2031-03', 'emissao' => '2031-03-01', 'conta_bancaria_id' => $this->conta]);
    nqbBaixar($this, $id, ['meio_pagamento' => 'pix']);
    rfLigar($this, 'fechar_mes');
    app(\Modules\Financeiro\Services\Recursos\MesFechado::class)->fechar($this->biz, '2031-03', $this->eu->id);
    $recebido = fn (string $mes) => (float) nqbTela($this, "/financeiro/unificado?data_inicio={$mes}-01&data_fim={$mes}-30")['kpis']['recebido']['valor'];
    $gravado = fn () => collect((array) DB::table('fin_titulos')->find($id))->except(['updated_at', 'updated_by'])->all();
    [$antes, $marco, $maio] = [$gravado(), $recebido('2031-03'), $recebido('2031-05')];
    $corpo = ['cliente_descricao' => 'Pessoa RF', 'vencimento' => '2031-03-10', 'conta_bancaria_id' => $this->conta];
    $mandar = fn (array $muda) => $this->como()->put("/financeiro/unificado/{$id}", $muda + $corpo);

    $mandar(['vencimento' => '2031-05-10'])->assertSessionHasErrors('vencimento');
    $mandar(['conta_bancaria_id' => ''])->assertSessionHasErrors('conta_bancaria_id');
    $mandar(['vencimento' => '2031-05-10', 'cliente_descricao' => 'Outro nome'])->assertSessionHasErrors('vencimento'); // recusa inteira: o nome não entra sozinho
    expect($gravado())->toBe($antes)->and([$recebido('2031-03'), $recebido('2031-05')])->toBe([$marco, $maio]);

    // A ficha troca a categoria mandando os outros campos iguais, e o lote manda só a categoria: nenhum dos dois leva a data ou a conta.
    $categoria = (int) DB::table('fin_categorias')->insertGetId(['business_id' => $this->biz, 'nome' => 'Cat NQB', 'created_at' => now(), 'updated_at' => now()]);
    $mandar(['categoria_id' => $categoria])->assertSessionHas('success');
    expect($gravado())->toEqual(['categoria_id' => $categoria] + $antes);
    $this->como()->post('/financeiro/unificado/bulk', ['action' => 'categoria', 'ids' => [$id], 'payload' => ['categoria_id' => $categoria, 'vencimento' => '2031-05-10', 'conta_bancaria_id' => null]])->assertSessionHas('success');
    expect($gravado())->toEqual(['categoria_id' => $categoria] + $antes);

    // Sem o campo da conta, ela fica; o nome muda.
    $this->como()->put("/financeiro/unificado/{$id}", ['cliente_descricao' => 'Outro nome', 'vencimento' => '2031-03-10'])->assertSessionHas('success');
    expect($gravado())->toEqual(['cliente_descricao' => 'Outro nome'] + $antes);
});

it('US-FIN-106 · UC-FUNI-47 · conta paga: mudar o nome guarda quem aprovou; se o pagamento é desfeito, pagar ao nome novo pede outro sim', function (bool $mudaNome) {
    rfLigar($this, 'estornar_na_tela');
    app(\Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::class)->definir($this->biz, 'alcada', true, $this->eu->id, ['limite' => 1000]);
    $id = (int) app(\Modules\Financeiro\Services\LancamentoDeTitulo::class)->criar(['business_id' => $this->biz, 'tipo' => 'pagar', 'valor_total' => 1500, 'cliente_descricao' => 'Fornecedor NQB', 'vencimento' => '2031-04-30', 'created_by' => $this->eu->id])->id;
    $chefe = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.titulo.aprovar', 'access_all_locations'], $this->seededTenant());
    $sim = fn () => (array) DB::table('fin_titulos')->where('id', $id)->first(['aprovacao_status', 'aprovado_by', 'aprovado_at']);
    expect($sim()['aprovacao_status'])->toBe('pendente')
        ->and(app(\Modules\Financeiro\Services\AprovacaoDePagamentoDoTitulo::class)->aprovarComo($this->biz, $id, $chefe)['aprovado'])->toBeTrue();
    nqbBaixar($this, $id);
    $antes = $sim();
    expect([$antes['aprovacao_status'], (int) $antes['aprovado_by']])->toBe(['aprovado', $chefe->id]);

    $this->como()->put("/financeiro/unificado/{$id}", ['cliente_descricao' => $mudaNome ? 'Outro fornecedor' : 'Fornecedor NQB', 'observacoes' => 'nota 5', 'vencimento' => '2031-04-30'])->assertSessionHas('success');
    expect($sim())->toBe($antes);

    nqbDesfazer($this, $id)->assertSessionHas('success');
    expect(rfT($id)->status)->toBe('aberto')->and($sim()['aprovacao_status'])->toBe($mudaNome ? 'pendente' : 'aprovado');
})->with(['mudou o nome' => true, 'só a observação' => false]);

it('US-FIN-106 · UC-FUNI-47 · despesa, compra e folha aprovadas e pagas na origem: nome trocado e pagamento apagado, reabrem pendentes, e quem trocou não aprova', function (string $tipo, bool $semCadastro) {
    app(\App\Services\Gestao\FuncoesDaGestao::class)->mudar($this->biz, ['folha' => true]);
    app(\Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro::class)->definir($this->biz, 'alcada', true, $this->eu->id, ['limite' => 1000]);
    $origem = $this->transacao($tipo, 1500, $semCadastro ? ['contact_id' => null] : []);
    $conta = fn () => DB::table('fin_titulos')->where('business_id', $this->biz)->where('origem_id', $origem->id)->where('tipo', 'pagar')->whereNull('parcela_numero')->first();
    $id = (int) $conta()->id;
    $aprovar = app(\Modules\Financeiro\Services\AprovacaoDePagamentoDoTitulo::class);
    $chefe = fn () => $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.titulo.aprovar', 'access_all_locations', 'financeiro.contas_pagar.view'], $this->seededTenant());
    [$um, $dois] = [$chefe(), $chefe()];
    expect($aprovar->aprovarComo($this->biz, $id, $um)['aprovado'])->toBeTrue();
    $this->pagarNaOrigem($origem, '1500,00')->assertRedirect();
    expect($conta()->status)->not->toBe('aberto');

    // Outra pessoa: sem cadastro é o nome escrito no Financeiro; na compra, o cadastro da origem.
    $semCadastro
        ? $this->como($um)->put("/financeiro/unificado/{$id}", ['cliente_descricao' => 'Outro favorecido', 'vencimento' => substr((string) $conta()->vencimento, 0, 10)])->assertSessionHas('success')
        : $this->como($um) && \App\Transaction::findOrFail($origem->id)->update(['contact_id' => $this->novoContato('supplier')]);
    $this->apagarPagamento($origem);

    expect([$conta()->status, $conta()->aprovacao_status, $conta()->aprovado_by])->toBe(['aberto', 'pendente', null])
        ->and($aprovar->aprovarComo($this->biz, $id, $um)['aprovado'])->toBe(! $semCadastro)
        ->and(! $semCadastro || $aprovar->aprovarComo($this->biz, $id, $dois)['aprovado'])->toBeTrue();
})->with(['despesa' => ['expense', true], 'compra' => ['purchase', false], 'folha' => ['payroll', true]]);

it('US-FIN-102 · UC-FUNI-46 · recebida ou paga em parte: mudar o vencimento muda só o prazo do que falta, e o que entrou fica no mês dele', function (string $tipo, string $cartao, string $aberto) {
    $origem = $this->transacao($tipo, 100, ['transaction_date' => '2031-03-11 10:00:00']);
    $id = (int) $this->tituloDe($origem)->id;
    expect(rfT($id)->venc)->toBe('2031-04-10');
    $mes = function (string $m) use ($cartao, $aberto): array {
        $k = nqbTela($this, "/financeiro/unificado?data_inicio={$m}-01&data_fim={$m}-30")['kpis'];

        return [round((float) $k[$cartao]['valor'], 2), round((float) $k[$aberto]['valor'], 2)];
    };
    $meses = fn () => [$mes('2031-04'), $mes('2031-05'), $mes('2031-06')];
    $base = $meses();
    $dif = fn () => array_map(fn ($a, $b) => [round($a[0] - $b[0], 2), round($a[1] - $b[1], 2)], $meses(), $base);
    $mandar = fn (string $dia, array $mais = []) => $this->como()->put("/financeiro/unificado/{$id}", $mais + ['cliente_descricao' => 'Pessoa NQB', 'vencimento' => $dia])->assertSessionHas('success');

    $this->pagarNaOrigem($origem, '40,00');
    expect(rfT($id)->status)->toBe('parcial')->and($dif())->toBe([[40.0, -40.0], [0.0, 0.0], [0.0, 0.0]]);

    $deFora = fn (string $m) => nqbTela($this, "/financeiro/unificado?data_inicio={$m}-01&data_fim={$m}-30")['kpis'][$cartao]['de_fora'] ?? null;
    expect($deFora('2031-04'))->toBeNull();
    $mandar('2031-05-10');
    expect(rfT($id)->venc)->toBe('2031-05-10')->and($dif())->toBe([[40.0, -100.0], [0.0, 60.0], [0.0, 0.0]]);
    // Abril não lista mais a conta: a tela diz de onde vêm os 40,00.
    expect($deFora('2031-04'))->toEqual(['valor' => 40, 'qtd' => 1, 'contas' => [['id' => $id, 'nome' => 'Pessoa NQB', 'vencimento' => '2031-05-10', 'valor' => 40]]])
        ->and($deFora('2031-05'))->toBeNull();

    // Salvar a origem monta o título de novo e não perde o que ficou guardado.
    $origem->fresh()->update(['additional_notes' => 'nota nova']);
    expect(rfT($id)->venc)->toBe('2031-05-10')->and($dif())->toBe([[40.0, -100.0], [0.0, 60.0], [0.0, 0.0]]);

    // Entra outra parte e o prazo muda de novo: cada parte no mês dela.
    $this->pagarNaOrigem($origem, '25,00');
    expect($dif())->toBe([[40.0, -100.0], [25.0, 35.0], [0.0, 0.0]]);
    $mandar('2031-06-10');
    expect($dif())->toBe([[40.0, -100.0], [25.0, 0.0], [0.0, 35.0]]);
    nqbBaixar($this, $id); // o resto, pelo Financeiro
    expect(rfT($id)->status)->toBe('quitado')->and($dif())->toBe([[40.0, -100.0], [25.0, 0.0], [35.0, 0.0]]);

    // O pagamento apagado na origem sai do mês em que estava.
    $this->apagarPagamento($origem);
    expect($dif()[0][0])->toBe(0.0);
})->with(['a receber' => ['sell', 'recebido', 'a_receber'], 'a pagar' => ['purchase', 'pago', 'a_pagar']]);

it('US-FIN-104 · UC-FUNI-39 · receber não derruba o saldo previsto quando nenhuma conta tem saldo do banco', function () {
    DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->update(['saldo_cached' => null]);
    $previsto = fn () => (float) nqbTela($this, '/financeiro/unificado?data_inicio=2031-05-01&data_fim=2031-05-31')['kpis']['saldo_previsto'];
    $antes = $previsto();
    $id = (int) $this->tituloDe($this->transacao('sell', 100))->id;
    expect(round($previsto() - $antes, 2))->toBe(100.0);

    nqbBaixar($this, $id);
    expect(round($previsto() - $antes, 2))->toBe(0.0); // desligada, como é hoje

    rfLigar($this, 'saldo_previsto_do_periodo');
    $semNada = $previsto() - 100;
    $outra = (int) $this->tituloDe($this->transacao('sell', 40))->id;
    expect(round($previsto() - $semNada, 2))->toBe(140.0);
    nqbBaixar($this, $outra);
    expect(round($previsto() - $semNada, 2))->toBe(140.0); // receber não muda o previsto

    // Com saldo informado, o banco já conta o que entrou: não soma de novo.
    DB::table('fin_contas_bancarias')->where('id', $this->conta)->update(['saldo_cached' => 500]);
    expect(round($previsto() - $antes, 2))->toBe(500.0);
});

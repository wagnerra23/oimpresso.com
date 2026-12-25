<?php
// @covers-us US-SELL-084

declare(strict_types=1);

use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\Transaction;
use App\Utils\ContactUtil;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Services\Recursos\DesfazerBaixa;
use Tests\Support\CenarioDoDinheiro;

/**
 * UC-SH-21 — o que entrou (ou saiu) pela tela do Financeiro conta igual em toda tela que mostra pago, falta ou saldo:
 * extrato, ficha, relatórios, listas antigas, compras e painel. Uma regra só, em `PagamentoDaVendaPeloFinanceiro`.
 *
 * Seis contas do mesmo contato, à mão:
 *   100,00 paga na origem (falta 0) · 60,00 com 25,00 no Financeiro (falta 35) · 40,00 paga no Financeiro (falta 0) ·
 *   80,00 paga e estornada no Financeiro (falta 80) · 90,00 com 30,00 na origem e 40,00 no Financeiro (falta 20) ·
 *   50,00 sem pagamento (falta 50). Total 420,00 · pago 235,00 · falta 185,00.
 * Empresa 98; a vizinha é a 99.
 */
uses(DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->prepararDinheiro();
    foreach (['sell.view', 'direct_sell.view', 'direct_sell.access', 'purchase.view', 'supplier.view', 'customer.view', 'contacts_report.view',
        'purchase_n_sell_report.view', 'dashboard.data', 'compras.view', 'all_expense.access'] as $p) {
        \Spatie\Permission\Models\Permission::findOrCreate($p, 'web');
        $this->eu->givePermissionTo($p);
    }
    app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();

    /** As seis contas, na ordem do cabeçalho. */
    $this->seisContas = function (string $tipo): array {
        $this->contato = $this->novoContato($tipo === 'sell' ? 'customer' : 'supplier');
        $nova = fn (float $total) => $this->transacao($tipo, $total);
        $baixar = fn (Transaction $t, string $v) => $this->baixarTitulo((int) $this->tituloDe($t)->id, ['valor_baixa' => $v])->assertSessionHasNoErrors();
        $contas = array_map($nova, [100.0, 60.0, 40.0, 80.0, 90.0, 50.0]);
        $this->pagarNaOrigem($contas[0], '100')->assertSessionHasNoErrors();
        $baixar($contas[1], '25');
        $baixar($contas[2], '40');
        $baixar($contas[3], '80');
        app(DesfazerBaixa::class)->desfazer($this->biz, (int) $this->tituloDe($contas[3])->id, 'teste', $this->eu->id);
        $this->pagarNaOrigem($contas[4], '30')->assertSessionHasNoErrors();
        $baixar($contas[4], '40');

        return $contas;
    };
    /** Abre a rota como a tela abre e devolve os props do Inertia. */
    $this->props = function (string $url): array {
        $lidas = [];
        $this->como()->get($url)->assertOk()->assertInertia(function ($p) use (&$lidas) {
            $lidas = $p->toArray()['props'];

            return $p;
        });

        return $lidas;
    };
    /** Linhas de uma lista antiga (DataTables), só as destas contas. */
    $this->listaAntiga = fn (string $url): array => $this->como()->get($url, ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json('data');
    /** Soma o número guardado no `data-orig-value` da coluna. */
    $this->somar = fn (array $linhas, string $coluna): float => round((float) collect($linhas)
        ->sum(fn ($l) => preg_match('/data-orig-value="([-\d.]+)"/', (string) $l[$coluna], $m) ? (float) $m[1] : 0), 2);
});

it('UC-SH-21 · saldo, extrato, ficha e relatório do contato dão o mesmo que falta', function (string $tipo) {
    $contas = ($this->seisContas)($tipo);
    $hoje = now()->toDateString();
    // O outro caminho: os títulos em aberto, lidos das linhas gravadas.
    expect(round(collect($contas)->sum(fn ($c) => $this->familia($c)['aberto']), 2))->toBe(185.0);

    $util = app(TransactionUtil::class);
    $this->como()->get('/contacts/ledger?contact_id='.$this->contato); // monta a sessão da empresa
    expect(round((float) $util->getContactDue($this->contato, $this->biz), 2))->toBe(185.0);

    foreach (['format_1', 'format_2', 'format_3'] as $formato) {
        $extrato = $util->getLedgerDetails($this->contato, $hoje, $hoje, $formato);
        expect(round((float) $extrato['balance_due'], 2))->toBe(185.0)
            ->and(round((float) $extrato['all_balance_due'], 2))->toBe(185.0);
    }
    // Linha a linha: cada baixa do Financeiro aparece uma vez (25 + 40 + 40), sem a estornada, e a última linha fecha em 185,00.
    $linhas = collect($util->getLedgerDetails($this->contato, $hoje, $hoje)['ledger']);
    $doFinanceiro = $linhas->filter(fn ($l) => str_contains((string) ($l['others'] ?? ''), 'no Financeiro'));
    expect($doFinanceiro->count())->toBe(3)
        ->and(round((float) $doFinanceiro->sum(fn ($l) => (float) ($l['debit'] ?: 0) + (float) ($l['credit'] ?: 0)), 2))->toBe(105.0)
        ->and(abs(round((float) $linhas->last()['balance_value'], 2)))->toBe(185.0);
    // Período que começa amanhã: o que falta entra inteiro como saldo anterior.
    $amanha = now()->addDay()->toDateString();
    expect(round((float) $util->getLedgerDetails($this->contato, $amanha, $amanha)['beginning_balance'], 2))->toBe(185.0);

    $ficha = app(ContactUtil::class)->getContactInfo($this->biz, $this->contato);
    expect(round($tipo === 'sell' ? $ficha->total_invoice - $ficha->invoice_received : $ficha->total_purchase - $ficha->purchase_paid, 2))->toBe(185.0);

    // Clientes e fornecedores: o que se deve ao fornecedor sai negativo, como já saía.
    $sinal = $tipo === 'sell' ? 1 : -1;
    $filtro = "contact_id={$this->contato}&start_date={$hoje}&end_date={$hoje}";
    expect(round((float) ($this->props)("/reports/customer-supplier?tela=nova&{$filtro}")['rodape']['devido'], 2))->toBe(185.0 * $sinal);
    expect(($this->somar)(($this->listaAntiga)("/reports/customer-supplier?{$filtro}"), 'due'))->toBe(185.0 * $sinal);
})->with(['sell', 'purchase']);

it('UC-SH-21 · a lista antiga de vendas mostra pago e falta com o que entrou pelo Financeiro', function () {
    ($this->seisContas)('sell');
    $linhas = ($this->listaAntiga)("/sells?customer_id={$this->contato}&length=50");
    expect($linhas)->toHaveCount(6)
        ->and(($this->somar)($linhas, 'total_paid'))->toBe(235.0)
        ->and(($this->somar)($linhas, 'total_remaining'))->toBe(185.0);
});

it('UC-SH-21 · a compra paga no Financeiro sai do "a pagar" nas listas, no detalhe, no relatório e no painel', function () {
    $hoje = now()->toDateString();
    $relatorio = fn (): float => (float) $this->como()->get("/reports/purchase-sell?start_date={$hoje}&end_date={$hoje}", ['X-Requested-With' => 'XMLHttpRequest'])
        ->assertOk()->json('purchase.purchase_due');
    $painel = fn (): float => (float) ($this->props)("/home?from={$hoje}&to={$hoje}")['totals']['purchase_due'];
    $antes = [$relatorio(), $painel()];
    $contas = ($this->seisContas)('purchase');
    expect(round($relatorio() - $antes[0], 2))->toBe(185.0)->and(round($painel() - $antes[1], 2))->toBe(185.0);

    $linhas = ($this->listaAntiga)("/purchases?supplier_id={$this->contato}&length=50");
    expect($linhas)->toHaveCount(6)->and(($this->somar)($linhas, 'payment_due'))->toBe(185.0);

    $util = app(TransactionUtil::class);
    $lista = $util->getListPurchases($this->biz)->where('transactions.contact_id', $this->contato)->get();
    app(PagamentoDaVendaPeloFinanceiro::class)->completarPago($this->biz, $lista, 'amount_paid');
    expect(round((float) $lista->sum('amount_paid'), 2))->toBe(235.0);

    foreach ([[1, 25.0, 35.0], [2, 40.0, 0.0], [3, 0.0, 80.0], [4, 70.0, 20.0]] as [$i, $pago, $falta]) {
        $p = ($this->props)('/purchases/'.$contas[$i]->id);
        $lido = null;
        array_walk_recursive($p, function ($v, $k) use (&$lido) {
            $k === 'payment_due' && $lido = round((float) $v, 2);
        });
        expect($lido)->toBe($falta);
    }

    $compras = app(\Modules\Compras\Services\ComprasService::class);
    $antesDoResumo = (float) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'purchase')->where('contact_id', $this->contato)->sum('final_total');
    expect($antesDoResumo)->toBe(420.0);
    foreach ([[1, 25.0, 35.0], [2, 40.0, 0.0], [3, 0.0, 80.0], [4, 70.0, 20.0]] as [$i, $pago, $falta]) {
        $resumo = $compras->calcularSummary($this->biz, ['q' => $contas[$i]->ref_no]);
        expect([round((float) $resumo['pago'], 2), round((float) $resumo['a_pagar'], 2)])->toBe([$pago, $falta]);
    }
});

it('UC-SH-21 · a despesa paga no Financeiro sai do devido da lista de despesas', function () {
    $contas = ($this->seisContas)('expense');
    $linhas = ($this->listaAntiga)('/expenses?length=100');
    $refs = array_map(fn ($c) => $c->ref_no, $contas);
    $daqui = array_values(array_filter($linhas, fn ($l) => collect($refs)->contains(fn ($r) => str_contains((string) $l['ref_no'], $r))));
    expect($daqui)->toHaveCount(6)->and(($this->somar)($daqui, 'payment_due'))->toBe(185.0);
});

it('UC-SH-21 · lista antiga comprida não faz uma consulta por linha', function (string $tipo, string $url) {
    $this->contato = $this->novoContato($tipo === 'sell' ? 'customer' : 'supplier');
    $abrir = function () use ($url): array {
        $this->como()->get($url.$this->contato.'&length=100', ['X-Requested-With' => 'XMLHttpRequest'])->assertOk(); // aquece caches
        DB::enableQueryLog();
        DB::flushQueryLog();
        $linhas = ($this->listaAntiga)($url.$this->contato.'&length=100');
        $n = count(DB::getQueryLog());
        DB::disableQueryLog();

        return [count($linhas), $n];
    };
    $recebida = function () use ($tipo): void {
        $conta = $this->transacao($tipo, 60.0);
        $this->baixarTitulo((int) $this->tituloDe($conta)->id, ['valor_baixa' => '60'])->assertSessionHasNoErrors();
    };
    $recebida();
    $recebida();
    [$linhas, $comDuas] = $abrir();
    expect($linhas)->toBe(2);
    foreach (range(1, 18) as $_) {
        $recebida();
    }
    [$linhas, $comVinte] = $abrir();
    expect($linhas)->toBe(20)->and($comVinte - $comDuas)->toBeLessThanOrEqual(2);
})->with([['sell', '/sells?customer_id='], ['purchase', '/purchases?supplier_id=']]);

it('UC-SH-21 · pagamento antigo sem empresa gravada conta no que falta: o link cobra 60,00, e não 100,00', function () {
    $venda = $this->transacao('sell', 100.0);
    DB::table('transaction_payments')->insert(['transaction_id' => $venda->id, 'business_id' => null, 'amount' => 40, 'method' => 'cash',
        'is_return' => 0, 'paid_on' => now(), 'payment_ref_no' => 'CDD-'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
    $servico = app(PagamentoDaVendaPeloFinanceiro::class);
    expect($servico->falta($this->biz, (int) $venda->id, 100.0))->toBe(6000)
        ->and($servico->falta((int) $this->seededSupportClientTenant()->id, (int) $venda->id, 100.0))->toBe(10000); // a vizinha não lê o pagamento daqui
});

it('UC-SH-21 [T0] · o que a empresa vizinha recebeu no Financeiro não entra na conta daqui', function () {
    ($this->seisContas)('sell');
    $servico = app(PagamentoDaVendaPeloFinanceiro::class);
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $minhas = Transaction::where('transactions.contact_id', $this->contato);
    expect($servico->recebidoSoNoFinanceiro($vizinha, $minhas))->toBe(0.0)
        ->and($servico->lancamentosSoNoFinanceiro($vizinha, $minhas))->toBe([])
        ->and($servico->recebidoSoNoFinanceiroPorContato($this->biz, $minhas))->toBe([$this->contato => 105.0]);
});

/** Venda de 100,00 com devolução de 30,00, juntadas numa cobrança de 70,00 que ainda não foi paga. */
function pnfVendaComDevolucaoAgrupada($t): Transaction
{
    $venda = $t->transacao('sell', 100.0, ['invoice_token' => app(\App\Utils\Util::class)->generateToken()]);
    $devolucao = DB::table('fin_titulos')->insertGetId(['business_id' => $t->biz, 'numero' => 'DEV-'.substr(uniqid(), -8), 'tipo' => 'pagar', 'status' => 'aberto',
        'valor_total' => 30, 'valor_aberto' => 30, 'moeda' => 'BRL', 'emissao' => now()->toDateString(), 'vencimento' => now()->addDays(10)->toDateString(),
        'competencia_mes' => now()->format('Y-m'), 'origem' => 'manual', 'origem_chave' => 'devolucao:'.uniqid(), 'cliente_id' => $t->contato, 'created_by' => $t->eu->id,
        'created_at' => now(), 'updated_at' => now()]);
    \Spatie\Permission\Models\Permission::findOrCreate('financeiro.titulo.agrupar', 'web');
    $t->eu->givePermissionTo('financeiro.titulo.agrupar');
    $t->agruparTitulos([(int) $t->tituloDe($venda)->id, $devolucao])->assertSessionHasNoErrors();
    expect((float) $t->parcelaDoGrupo((int) $t->tituloDe($venda)->id)->valor_aberto)->toBe(70.0);

    return $venda;
}

it('UC-SH-23 · a venda juntada com a devolução deve 70,00: o link diz onde pagar, sem cobrar e sem dizer que está paga', function () {
    $venda = pnfVendaComDevolucaoAgrupada($this);
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['enable_payment_link' => 1, 'razor_pay_key_id' => 'teste',
        'stripe_public_key' => 'teste', 'stripe_secret_key' => 'teste'])]);
    auth()->logout();
    session()->flush();

    $this->get('/pay/'.$venda->invoice_token)->assertOk()->assertSee('juntado a outra cobrança')->assertSee('70,00')->assertDontSee('confirm-payment', false);
    $this->post('/confirm-payment/'.$venda->invoice_token, ['gateway' => 'stripe', 'stripeToken' => 'x'])->assertRedirect(route('invoice_payment', ['token' => $venda->invoice_token]))
        ->assertSessionHas('status', fn ($s) => $s['success'] === 0 && str_contains($s['msg'], 'outra cobrança') && ! str_contains($s['msg'], 'já está paga'));
    expect(DB::table('transaction_payments')->where('transaction_id', $venda->id)->exists())->toBeFalse();
});

it('UC-SH-23 · cartão cobrado e pagamento que não grava: quem paga recebe o código e o aviso de não pagar de novo', function () {
    $venda = $this->transacao('sell', 100.0, ['invoice_token' => app(\App\Utils\Util::class)->generateToken()]);
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['enable_payment_link' => 1, 'stripe_public_key' => 'teste', 'stripe_secret_key' => 'teste'])]);
    $cartao = Mockery::mock(\App\Http\Controllers\SellPosController::class, array_map(app(...), array_map(
        fn (ReflectionParameter $p) => $p->getType()->getName(), (new ReflectionMethod(\App\Http\Controllers\SellPosController::class, '__construct'))->getParameters()
    )))->makePartial();
    $cartao->shouldReceive('pay_stripe')->once()->andReturn('ch_ficticia');
    app()->instance(\App\Http\Controllers\SellPosController::class, $cartao);
    \App\TransactionPayment::creating(fn () => throw new RuntimeException('banco fora'));

    $this->post('/confirm-payment/'.$venda->invoice_token, ['gateway' => 'stripe', 'stripeToken' => 'x'])
        ->assertSessionHas('status', fn ($s) => $s['success'] === 0 && str_contains($s['msg'], 'Não pague de novo') && str_contains($s['msg'], 'ch_ficticia'));
    expect(DB::table('transaction_payments')->where('transaction_id', $venda->id)->exists())->toBeFalse();
});

it('UC-SH-23 · a cobrança vai em centavos inteiros e com a chave de repetição da venda com aquele cartão', function () {
    $venda = $this->transacao('sell', 19.99, ['invoice_token' => app(\App\Utils\Util::class)->generateToken()]);
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['enable_payment_link' => 1, 'stripe_public_key' => 'teste', 'stripe_secret_key' => 'teste'])]);
    $pedidos = [];
    $http = Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
    $http->shouldReceive('request')->andReturnUsing(function (...$p) use (&$pedidos) {
        $pedidos[] = $p;

        return [json_encode(['id' => 'ch_ficticia', 'object' => 'charge']), 200, []];
    });
    \Stripe\ApiRequestor::setHttpClient($http);
    try {
        $this->post('/confirm-payment/'.$venda->invoice_token, ['gateway' => 'stripe', 'stripeToken' => 'tok_ficticio'])->assertSessionHas('status.success', 1);
    } finally {
        \Stripe\ApiRequestor::setHttpClient(\Stripe\HttpClient\CurlClient::instance());
    }
    expect($pedidos)->toHaveCount(1)
        ->and($pedidos[0][3]['amount'])->toBe(1999)
        ->and(implode("\n", $pedidos[0][2]))->toContain("Idempotency-Key: venda-{$venda->id}-".hash('sha256', 'tok_ficticio'));
});

it('UC-SH-23 · código de cartão fora do formato não chega à operadora', function (string $operadora, string $campo) {
    $venda = $this->transacao('sell', 100.0, ['invoice_token' => app(\App\Utils\Util::class)->generateToken()]);
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['enable_payment_link' => 1, 'stripe_public_key' => 'teste', 'stripe_secret_key' => 'teste',
        'razor_pay_key_id' => 'teste', 'razor_pay_key_secret' => 'teste'])]);
    $http = Mockery::mock(\Stripe\HttpClient\ClientInterface::class);
    $http->shouldNotReceive('request');
    \Stripe\ApiRequestor::setHttpClient($http);
    try {
        foreach (['', 'tok ficticio', 'tok/ficticio', ['tok']] as $codigo) {
            $this->post('/confirm-payment/'.$venda->invoice_token, ['gateway' => $operadora, $campo => $codigo])->assertSessionHas('status.success', 0);
        }
    } finally {
        \Stripe\ApiRequestor::setHttpClient(\Stripe\HttpClient\CurlClient::instance());
    }
    expect(DB::table('transaction_payments')->where('transaction_id', $venda->id)->exists())->toBeFalse();
})->with([['stripe', 'stripeToken'], ['razorpay', 'razorpay_payment_id']]);

it('UC-SH-23 · cartão cobrado e a primeira gravação falha: grava de novo, uma vez, sem cobrar outra', function () {
    $venda = $this->transacao('sell', 100.0, ['invoice_token' => app(\App\Utils\Util::class)->generateToken()]);
    DB::table('business')->where('id', $this->biz)->update(['pos_settings' => json_encode(['enable_payment_link' => 1, 'stripe_public_key' => 'teste', 'stripe_secret_key' => 'teste'])]);
    $cartao = Mockery::mock(\App\Http\Controllers\SellPosController::class, array_map(app(...), array_map(
        fn (ReflectionParameter $p) => $p->getType()->getName(), (new ReflectionMethod(\App\Http\Controllers\SellPosController::class, '__construct'))->getParameters()
    )))->makePartial();
    $cartao->shouldReceive('pay_stripe')->once()->andReturn('ch_ficticia');
    app()->instance(\App\Http\Controllers\SellPosController::class, $cartao);
    $vezes = 0;
    \App\TransactionPayment::creating(function () use (&$vezes): void {
        if (++$vezes === 1) {
            throw new RuntimeException('impasse');
        }
    });

    $this->post('/confirm-payment/'.$venda->invoice_token, ['gateway' => 'stripe', 'stripeToken' => 'x'])->assertSessionHas('status.success', 1);
    expect($this->pago($venda))->toBe(100.0)->and($this->familia($venda))->toBe(['aberto' => 0.0, 'baixado' => 100.0])
        ->and(DB::table('transactions')->where('id', $venda->id)->value('payment_status'))->toBe('paid');
});

it('UC-SH-23 · a espera pela Razorpay é limitada a 20 segundos por chamada', function () {
    \App\Support\Pagamento\RazorpayComPrazo::ligar();
    $usado = new ReflectionMethod(\WpOrg\Requests\Requests::class, 'get_transport_class');
    $prazo = new ReflectionMethod(\App\Support\Pagamento\RazorpayComPrazo::class, 'comPrazo');
    expect($usado->invoke(null, [\WpOrg\Requests\Capability::SSL => true]))->toBe(\App\Support\Pagamento\RazorpayComPrazo::class)
        ->and($prazo->invoke(null, ['timeout' => 60, 'auth' => 'x']))->toBe(['timeout' => 20, 'auth' => 'x']);
});

it('UC-SCAIXA-24 · o dia fecha com venda recebida em parte no Financeiro e com devolução abatida', function () {
    $dia = fn (): array => (new ReflectionMethod(\App\Http\Controllers\SellController::class, 'buildCaixaDiaPayload'))->invoke(app(\App\Http\Controllers\SellController::class),
        $this->biz, now()->startOfDay(), now()->endOfDay(), [], null);
    $forma = fn (array $d, string $chave): float => round((float) (collect($d['porFormaPagamento'])->firstWhere('key', $chave)['total'] ?? 0), 2);
    $antes = $dia();

    $parte = $this->transacao('sell', 100.0);
    $this->baixarTitulo((int) $this->tituloDe($parte)->id, ['valor_baixa' => '25'])->assertSessionHasNoErrors();
    pnfVendaComDevolucaoAgrupada($this);
    $aVista = $this->transacao('sell', 80.0);
    $this->pagarNaOrigem($aVista, '80')->assertSessionHasNoErrors();

    $depois = $dia();
    $mudou = fn (string $chave): float => round($forma($depois, $chave) - $forma($antes, $chave), 2);
    // 100 + 100 + 80 faturados = 25 no Financeiro + 30 da devolução + 80 em dinheiro + 75 e 70 a receber.
    expect($mudou('financeiro_recebido'))->toBe(25.0)->and($mudou('financeiro_devolvido'))->toBe(30.0)->and($mudou('cash'))->toBe(80.0)
        ->and(round($depois['aReceberDia'] - $antes['aReceberDia'], 2))->toBe(145.0)
        ->and(round($depois['totalDia'] - $antes['totalDia'], 2))->toBe(280.0)
        ->and(collect($depois['porFormaPagamento'])->firstWhere('key', 'financeiro_recebido')['label'])->toBe('Recebido no Financeiro');
    $soma = fn (array $d): float => round(collect($d['porFormaPagamento'])->sum('total') + $d['aReceberDia'] - $d['totalDia'], 2);
    expect(round($soma($depois) - $soma($antes), 2))->toBe(0.0);
});

it('UC-SH-21 · a aba Vendas da ficha e o total em aberto dos clientes contam o que entrou pelo Financeiro', function () {
    $total = fn (): float => (float) (new ReflectionMethod(\App\Http\Controllers\ContactController::class, 'buildClienteIndexKpis'))
        ->invoke(app(\App\Http\Controllers\ContactController::class), $this->biz, 'customer')['valor_total_aberto'];
    $antes = $total();
    ($this->seisContas)('sell');

    $linhas = collect((new ReflectionMethod(\App\Http\Controllers\ContactController::class, 'buildClienteSalesPaginator'))
        ->invoke(app(\App\Http\Controllers\ContactController::class), $this->contato, $this->biz, request())['data']);
    expect($linhas)->toHaveCount(6)
        ->and(round($linhas->sum('total_paid'), 2))->toBe(235.0)
        ->and(round($linhas->sum('total_due'), 2))->toBe(185.0)
        ->and(round($total() - $antes, 2))->toBe(185.0);
});

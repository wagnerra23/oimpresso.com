<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';

use App\Services\Loja\RegrasDaLoja;
use App\User;
use App\Utils\CashRegisterUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Laravel\Passport\Passport;
use Modules\Financeiro\Jobs\NegativarNoAsaasJob;
use Modules\Financeiro\Services\LancamentoDeTitulo;
use Modules\Financeiro\Services\MeioDePagarDoTitulo;
use Modules\Financeiro\Services\Recursos\Trilha;
use Modules\PaymentGateway\Jobs\ConferirCobrancaDoAvisoJob;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Webhook\CobrancaWebhookResolver;
use Spatie\Permission\Models\Permission;
use Tests\Support\CenarioDoDinheiro;
use Tests\Support\EstoqueFixture;

/**
 * US-FIN-107 — o que a quinta avaliação reprovou, de 25/12/2026. Empresa 98, fictícia; a vizinha é a 99. Banco simulado.
 *
 * @covers-us US-FIN-107
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
});
afterEach(fn () => $this->travelBack());

function rqLoja(object $t, string ...$regras): void
{
    foreach ($regras as $r) {
        app(RegrasDaLoja::class)->definir($t->biz, $r, true);
    }
}

function rqApp(object $t, string $metodo, string $rota, array $corpo = [], ?User $quem = null): TestResponse
{
    $mu = Mockery::mock(App\Utils\ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($biz, $perm) => $perm === 'financeiro_module');
    app()->instance(App\Utils\ModuleUtil::class, $mu);
    Passport::actingAs($quem ?? $t->usuarioComPermissoes(['financeiro.access', 'financeiro.dashboard.view', 'access_all_locations', 'financeiro.lancamentos.create', 'financeiro.contas_receber.baixar', 'financeiro.contas_pagar.pagar'], $t->seededTenant()), [], 'api');

    return $t->json($metodo, '/api/app'.$rota, $corpo, ['Idempotency-Key' => (string) Str::uuid()]);
}

function rqAberto(object $t, $venda): float
{
    $raiz = (int) $t->tituloDe($venda)->id;

    return round((float) DB::table('fin_titulos')->where('business_id', $t->biz)->whereIn('status', ['aberto', 'parcial'])
        ->where(fn ($q) => $q->where('id', $raiz)->orWhere('titulo_pai_id', $raiz))->sum('valor_aberto'), 2);
}

function rqGaveta(object $t): float
{
    $t->actingAs($t->eu);
    $d = app(CashRegisterUtil::class)->getRegisterDetails();

    return round((float) $d->cash_in_hand + (float) $d->total_cash - (float) $d->total_cash_refund - (float) $d->total_cash_expense, 2);
}

/** Pessoa que só alcança a loja do cenário. */
function rqDaLoja(object $t): User
{
    Permission::findOrCreate("location.{$t->local}", 'web');
    $p = $t->usuarioComPermissoes(['financeiro.access', 'financeiro.dashboard.view', 'financeiro.contas_receber.view', 'sell.payments', 'purchase.payments', 'customer.view', 'customer.update', 'direct_sell.view'], $t->seededTenant());
    $p->givePermissionTo("location.{$t->local}");

    return $p;
}

it('US-FIN-107 · P11 · com o crediário da loja, desfazer 40 de 100 e receber 100 na venda não deixa nada a cobrar', function () {
    rqLoja($this, 'crediario');
    $venda = $this->transacao('sell', 100);
    $id = (int) $this->tituloDe($venda)->id;
    $this->baixarTitulo($id, ['valor_baixa' => 40, 'conta_bancaria_id' => $this->conta])->assertSessionHas('success');
    $pedaco = (int) DB::table('fin_titulos')->where('titulo_pai_id', $id)->value('id');
    $this->como()->post("/financeiro/unificado/{$pedaco}/estornar", ['motivo' => 'recebi errado'])->assertSessionHas('success');
    expect(rfT($id)->aberto)->toBe(100.0)->and(rfT($pedaco)->status)->toBe('cancelado')->and($this->situacao($venda))->toBe('due');
    $this->pagarNaOrigem($venda, '100,00')->assertRedirect();
    expect($this->situacao($venda))->toBe('paid')->and(rqAberto($this, $venda))->toBe(0.0);
});

it('US-FIN-107 · G06 · contrato de 1.000: medir 600, pagar 500 e excluir o resto deixa medir só mais 500', function (string $onde) {
    rfLigar($this, 'contratos');
    $f = $this->novoContato('supplier');
    rfFazer($this, 'novo-contrato', ['numero' => 'CT-RQ', 'tipo' => 'pagar', 'pessoa' => $f, 'objeto' => 'Obra', 'valor' => 1000, 'retencao' => 0, 'fim' => '2031-12-31'])->assertSessionHas('success');
    $c = (int) DB::table('fin_contratos')->where('numero', 'CT-RQ')->value('id');
    $dados = fn (float $v) => ['contrato' => $c, 'valor' => $v, 'vencimento' => '2031-05-10'];
    rfFazer($this, 'medicao', $dados(600))->assertSessionHas('success');
    $t = (int) DB::table('fin_medicoes')->where('contrato_id', $c)->value('titulo_id');
    if ($onde === 'app') {
        rqApp($this, 'POST', "/financeiro/lancamentos/{$t}/baixar", ['pago_em' => '2031-04-15', 'valor_pago' => 500, 'vencimento_restante' => '2031-05-10'])->assertOk();
        $resto = (int) DB::table('fin_titulos')->where('titulo_pai_id', $t)->where('status', 'aberto')->value('id');
    } else {
        $this->baixarTitulo($t, ['valor_baixa' => 500, 'conta_bancaria_id' => $this->conta])->assertSessionHas('success');
        $resto = $t;
    }
    $onde === 'lote' ? $this->como()->post('/financeiro/unificado/bulk', ['action' => 'cancelar', 'ids' => [$resto]])->assertSessionHas('success')
        : rqApp($this, 'POST', "/financeiro/lancamentos/{$resto}/excluir")->assertOk();

    rfPrevia($this, 'medicao', $dados(1000))->assertStatus(422);
    rfFazer($this, 'medicao', $dados(500))->assertSessionHas('success');
    // O que foi excluído não volta: o contrato já está todo medido.
    rqApp($this, 'POST', "/financeiro/lancamentos/{$resto}/reativar")->assertStatus(409);
    $soma = (float) DB::table('fin_titulos')->where('cliente_id', $f)->where('status', '!=', 'cancelado')->sum('valor_total');
    expect($soma)->toBe(1000.0);
})->with(['app', 'lote', 'tela e app']);

it('US-FIN-107 · G06 · só a garantia excluída volta sozinha; com a medição excluída, não', function () {
    rfLigar($this, 'contratos');
    $f = $this->novoContato('supplier');
    rfFazer($this, 'novo-contrato', ['numero' => 'CT-RG', 'tipo' => 'pagar', 'pessoa' => $f, 'objeto' => 'Obra', 'valor' => 1000, 'retencao' => 5, 'fim' => '2031-12-31'])->assertSessionHas('success');
    $c = (int) DB::table('fin_contratos')->where('numero', 'CT-RG')->value('id');
    rfFazer($this, 'medicao', ['contrato' => $c, 'valor' => 600, 'vencimento' => '2031-05-10'])->assertSessionHas('success');
    $t = (int) DB::table('fin_medicoes')->where('contrato_id', $c)->value('titulo_id');
    $garantia = (int) DB::table('fin_titulos')->where('cliente_id', $f)->where('id', '!=', $t)->value('id');
    rqApp($this, 'POST', "/financeiro/lancamentos/{$garantia}/excluir")->assertOk();
    rqApp($this, 'POST', "/financeiro/lancamentos/{$garantia}/reativar")->assertOk();
    expect(rfT($garantia)->status)->toBe('aberto');
    rqApp($this, 'POST', "/financeiro/lancamentos/{$garantia}/excluir")->assertOk();
    rqApp($this, 'POST', "/financeiro/lancamentos/{$t}/excluir")->assertOk();
    rqApp($this, 'POST', "/financeiro/lancamentos/{$garantia}/reativar")->assertStatus(409);
});

it('US-FIN-107 · G24 · quem só tem uma loja não vê nem recebe a dívida da outra, na ficha, no app e no gráfico', function () {
    $outra = EstoqueFixture::locationId($this->biz, '-RQ-'.uniqid());
    $this->transacao('sell', 100);
    $la = $this->transacao('sell', 7777.77, ['location_id' => $outra]);
    DB::table('fin_contas_bancarias')->where('id', $this->conta)->update(['saldo_cached' => 5555.55]);
    $da = rqDaLoja($this);
    $deve = fn (User $u): float => (float) $this->como($u)->getJson("/payments/pay-contact-due/{$this->contato}?type=sell")->assertOk()->json('total');
    expect($deve($da))->toBe(7877.77); // desligada, segue como sempre
    rfLigar($this, 'por_loja');

    expect($deve($da))->toBe(100.0)->and($deve($this->eu))->toBe(7877.77);
    $this->como($da)->post('/payments', ['transaction_id' => $la->id, 'amount' => '100', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')])->assertForbidden();
    $this->como($da)->post('/payments/pay-contact-due', ['contact_id' => $this->contato, 'due_payment_type' => 'sell', 'amount' => '150,00', 'method' => 'cash', 'paid_on' => now()->format('d/m/Y H:i')]);
    expect((float) DB::table('transaction_payments')->where('transaction_id', $la->id)->sum('amount'))->toBe(0.0)
        ->and((float) DB::table('contacts')->where('id', $this->contato)->value('balance'))->toBe(50.0); // a sobra é saldo do cliente
    expect((float) $this->como($da)->getJson('/financeiro/unificado/saldo-sparkline')->assertOk()->json('saldo_atual'))->toBe(0.0)
        ->and((float) $this->como($this->eu)->getJson('/financeiro/unificado/saldo-sparkline')->assertOk()->json('saldo_atual'))->toBeGreaterThan(5555.0);
    $this->actingAs($da);
    expect(\App\Services\Pessoas\PessoaVendas::saldosAbertos($this->biz, [$this->contato]))->toBe([]);
    $this->actingAs($this->eu);
    expect(\App\Services\Pessoas\PessoaVendas::saldosAbertos($this->biz, [$this->contato]))->toBe([$this->contato => 7777.77]);

    // A parcela de acordo não tem loja: só quem vê todas a recebe pela ficha.
    rqLoja($this, 'juros_no_crediario');
    $acordo = rfTitulo($this, 'receber', 33, ['cliente_id' => $this->contato, 'origem_chave' => 'agrupamento:rq-1']);
    $acordos = function (User $u): int {
        $this->actingAs($u);

        return collect(app(App\Services\Loja\RecebimentoDaDivida::class)->plano($this->biz, $this->contato, 99999, '2031-04-15', true)['partes'])->filter(fn ($p) => $p['parcela']['venda'] === null)->count();
    };
    expect($acordos($this->eu))->toBe(1)->and($acordos($da))->toBe(0);
    DB::table('fin_titulos')->where('id', $acordo)->delete();

    // Com o crediário da loja o cliente paga em qualquer loja.
    rqLoja($this, 'crediario');
    expect($deve($da))->toBe(7777.77);
});

it('US-FIN-107 · UC-SCAIXA-23 · gaveta: com o crediário e os juros da loja, o recebido entra uma vez e inteiro', function (array $regras, float $esperado) {
    rfLigar($this, 'gaveta_completa');
    rqLoja($this, ...$regras);
    foreach (['crediario_multa_pct' => 2, 'crediario_juros_mes_pct' => 0] as $r => $v) {
        app(RegrasDaLoja::class)->definir($this->biz, $r, $v);
    }
    $venda = $this->transacao('sell', 100, ['transaction_date' => now()->subDays(40)->toDateTimeString()]);
    $this->como()->post('/cash-register', ['amount' => '0', 'location_id' => $this->local]);
    $this->pagarNaOrigem($venda, in_array('juros_no_crediario', $regras, true) ? '102,00' : '100,00');
    expect(rqGaveta($this))->toBe($esperado);
    // Pela ficha, com sobra que vira saldo do cliente.
    $this->transacao('sell', 20);
    $this->pagarPelaFicha('sell', '35,00');
    expect(rqGaveta($this))->toBe($esperado + 35.0);
})->with(['sem regra da loja' => [[], 100.0], 'só o crediário' => [['crediario'], 100.0], 'só os juros' => [['juros_no_crediario'], 102.0], 'os dois' => [['crediario', 'juros_no_crediario'], 102.0]]);

it('US-FIN-107 · app: a parcela vencida pede a multa e os juros da loja; dispensar pede a permissão', function () {
    rqLoja($this, 'juros_no_crediario');
    app(RegrasDaLoja::class)->definir($this->biz, 'crediario_multa_pct', 2);
    app(RegrasDaLoja::class)->definir($this->biz, 'crediario_juros_mes_pct', 0);
    [$a, $b] = [rfTitulo($this, 'receber', 100), rfTitulo($this, 'receber', 100)];
    $pagar = fn (int $id, float $v, array $mais = [], ?User $quem = null) => rqApp($this, 'POST', "/financeiro/lancamentos/{$id}/baixar", ['pago_em' => '2031-04-15', 'valor_pago' => $v] + $mais, $quem);
    $pagar($a, 100)->assertStatus(422)->assertJsonPath('mensagem', fn ($m) => str_contains((string) $m, '102,00')); // diz o devido
    $pagar($a, 100, ['dispensar_acrescimo' => true])->assertForbidden();
    expect(rfT($a)->status)->toBe('aberto');
    $pagar($a, 102)->assertOk();
    expect((array) DB::table('fin_titulo_baixas')->where('titulo_id', $a)->first(['valor_baixa', 'multa', 'juros']))->toEqual(['valor_baixa' => '100.0000', 'multa' => '2.0000', 'juros' => '0.0000']);
    $gerente = $this->usuarioComPermissoes(['financeiro.access', 'financeiro.dashboard.view', 'access_all_locations', 'financeiro.contas_receber.baixar', 'financeiro.juros.dispensar'], $this->seededTenant());
    $pagar($b, 100, ['dispensar_acrescimo' => true], $gerente)->assertOk();
    expect(rfT($b)->status)->toBe('quitado');
});

it('US-FIN-107 · M59 · criar pelo app em mês fechado é recusado com o motivo', function () {
    rfLigar($this, 'fechar_mes');
    $plano = DB::table('fin_planos_conta')->where('id', rfPlano($this, 'receita'))->value('codigo');
    rfFazer($this, 'fechar-mes', ['mes' => '2031-03'])->assertSessionHas('success');
    rqApp($this, 'POST', '/financeiro/lancamentos', ['tipo' => 'receber', 'descricao' => 'Aula', 'valor' => 10, 'vencimento' => '2031-04-30', 'emissao' => '2031-03-10', 'competencia' => '2031-03', 'plano_codigo' => $plano])
        ->assertStatus(422)->assertJsonPath('mensagem', fn ($m) => str_contains((string) $m, 'está fechado'));
});

it('US-FIN-107 · G02 · trocar o fornecedor da compra troca a pessoa e o nome na conta, só com a função ligada; o nome escrito à mão fica', function () {
    [$x, $y] = [$this->novoContato('supplier'), $this->novoContato('supplier')];
    DB::table('contacts')->where('id', $x)->update(['name' => 'Fornecedor X']);
    DB::table('contacts')->where('id', $y)->update(['name' => 'Fornecedor Y']);
    [$a, $b] = [$this->transacao('purchase', 100, ['contact_id' => $x]), $this->transacao('purchase', 100, ['contact_id' => $x])];
    DB::table('fin_titulos')->where('id', $this->tituloDe($b)->id)->update(['cliente_descricao' => 'Papel do mês']);
    $conta = fn () => (array) DB::table('fin_titulos')->where('id', $this->tituloDe($a)->id)->first(['cliente_id', 'cliente_descricao']);
    $antes = $conta();
    $a->update(['contact_id' => $y]);
    expect($conta())->toBe($antes); // desligada, como hoje
    $a->update(['contact_id' => $x]);
    rfLigar($this, 'pessoa_da_origem');
    $a->update(['contact_id' => $y]);
    $b->update(['contact_id' => $y]);
    expect((int) $conta()['cliente_id'])->toBe($y);
    expect(DB::table('fin_titulos')->where('id', $this->tituloDe($a)->id)->value('cliente_descricao'))->toStartWith('Fornecedor Y')
        ->and(DB::table('fin_titulos')->where('id', $this->tituloDe($b)->id)->value('cliente_descricao'))->toBe('Papel do mês');
});

it('US-FIN-107 · G25 · trilha: o registro entra no fim da transação, na ordem, e o que foi desfeito não entra', function () {
    rfLigar($this, 'trilha');
    $this->como();
    $lancar = fn () => app(LancamentoDeTitulo::class)->criar(['business_id' => $this->biz, 'tipo' => 'pagar', 'valor_total' => 5, 'cliente_descricao' => 'RQ', 'vencimento' => '2031-04-30', 'created_by' => $this->eu->id]);
    $quantos = fn () => DB::table('fin_trilha')->where('business_id', $this->biz)->count();
    $antes = $quantos();
    DB::flushQueryLog();
    DB::enableQueryLog();
    DB::transaction(function () use ($lancar, $quantos, $antes): void {
        $lancar();
        try {
            DB::transaction(function () use ($lancar): void {
                $lancar();
                throw new DomainException('desfaz só esta');
            });
        } catch (DomainException) {
        }
        $lancar();
        expect($quantos())->toBe($antes); // nada ainda: a trava da trilha é a última
    });
    $sql = array_column(DB::getQueryLog(), 'query');
    DB::disableQueryLog();
    $trava = array_key_first(array_filter($sql, fn ($s) => str_contains($s, 'fin_recursos') && str_contains($s, 'for update')));
    $ultimaConta = array_key_last(array_filter($sql, fn ($s) => str_starts_with($s, 'insert into `fin_titulos`')));
    expect($quantos())->toBe($antes + 2)->and($trava)->toBeGreaterThan($ultimaConta)
        ->and(app(Trilha::class)->conferir($this->biz)['quebra'])->toBeNull();
});

/** Asaas de mentira, que lembra o que foi pedido. `$t->asaas` guarda as cobranças, as negativações e o que ele responde. */
function rqAsaas(object $t): int
{
    $core = (int) DB::table('fin_contas_bancarias')->where('id', $t->conta)->value('account_id');
    PaymentGatewayCredential::query()->create(['business_id' => $t->biz, 'gateway_key' => 'asaas', 'ambiente' => 'sandbox', 'config_json' => ['api_key' => 'x'], 'conta_bancaria_id' => $core, 'ativo' => true]);
    $t->asaas = (object) ['pagamentos' => [], 'negativas' => [], 'some' => false, 'recusa' => null, 'pedidos' => []];
    Http::swap(new HttpFactory(app('events'))); // o do cenário responde a tudo, e viria antes
    Http::preventStrayRequests();
    Http::fake(['*asaas.com/*' => function (Request $r) use ($t) {
        $a = $t->asaas;
        $rota = Str::before(Str::after($r->url(), '/v3'), '?');
        $a->pedidos[] = $r->method().' '.$rota;
        parse_str((string) parse_url($r->url(), PHP_URL_QUERY), $q);
        $tem = fn (string $como) => preg_match("#^{$como}$#", $r->method().' '.$rota, $a->m) === 1;
        $novo = null;
        if ($tem('POST /payments')) {
            $n = (int) ($r['installmentCount'] ?? 1);
            $total = (float) ($r['totalValue'] ?? $r['value']);
            $cada = floor($total * 100 / $n) / 100;
            foreach (range(1, $n) as $i) {
                $a->pagamentos[$id = 'pay_'.uniqid()] = ['id' => $id, 'status' => 'PENDING', 'value' => $i === $n ? round($total - $cada * ($n - 1), 2) : $cada, 'billingType' => $r['billingType'], 'externalReference' => $r['externalReference'],
                    'invoiceUrl' => "https://sandbox.asaas.com/i/{$id}", 'pedido' => $r->data()] + ($n > 1 ? ['installment' => $parcelamento ??= 'ins_'.uniqid(), 'installmentNumber' => $i] : []);
                $novo ??= $a->pagamentos[$id];
            }
        }
        if ($tem('POST /paymentDunnings') && $a->recusa === null) {
            $a->negativas[$id = 'dun_'.uniqid()] = $novo = ['id' => $id, 'status' => 'PENDING', 'pedido' => $r->data()];
        }
        if ($r->method() === 'POST' && $a->some) {
            throw new ConnectionException('sem resposta'); // chegou lá, e a resposta não voltou
        }
        if ($r->method() === 'POST' && $a->recusa !== null) {
            return Http::response(['errors' => [['code' => 'x', 'description' => $a->recusa]]], 400);
        }

        return match (true) {
            $novo !== null => Http::response($novo),
            $tem('GET /customers') => Http::response(['data' => [['id' => 'cus_1']]]),
            $tem('GET /payments') => Http::response(['data' => array_values(array_filter($a->pagamentos, fn ($p) => $p['externalReference'] === $q['externalReference']))]),
            $tem('GET /payments/(\w+)') => Http::response($a->pagamentos[$a->m[1]]),
            $tem('GET /installments/(\w+)/payments') => Http::response(['data' => array_values(array_filter($a->pagamentos, fn ($p) => ($p['installment'] ?? null) === $a->m[1]))]),
            $tem('GET /paymentDunnings') => Http::response(['data' => array_values(array_filter($a->negativas, fn ($n) => $n['pedido']['payment'] === $q['payment']))]),
            $tem('GET /paymentDunnings/(\w+)') => Http::response($a->negativas[$a->m[1]]),
            $tem('POST /paymentDunnings/(\w+)/cancel') => Http::response(tap($a->negativas[$a->m[1]], fn () => $a->negativas[$a->m[1]]['status'] = 'CANCELLED')),
            default => Http::response(['deleted' => true]),
        };
    }, '127.0.0.1*' => Http::response('')]);

    return $core;
}

/** O Asaas avisa que uma cobrança dele mudou, e o sistema pergunta como ela está. */
function rqAvisoDoAsaas(object $t, string $pagamento, string $evento = 'PAYMENT_CONFIRMED'): ?int
{
    $payload = ['id' => uniqid('evt_'), 'event' => $evento, 'payment' => array_diff_key($t->asaas->pagamentos[$pagamento], ['pedido' => 1])];
    $cred = PaymentGatewayCredential::query()->where('business_id', $t->biz)->where('gateway_key', 'asaas')->firstOrFail();
    $c = app(CobrancaWebhookResolver::class)->resolve($t->biz, 'asaas', $payload, $cred);
    $id = (int) DB::table('gateway_webhook_events')->insertGetId(['business_id' => $t->biz, 'gateway_key' => 'asaas', 'evento' => $evento, 'gateway_event_id' => $payload['id'], 'cobranca_id' => $c?->id,
        'payload' => json_encode($payload), 'signature_valid' => true, 'created_at' => now(), 'updated_at' => now()]);
    app()->call([new ConferirCobrancaDoAvisoJob($t->biz, $id), 'handle']);

    return $c?->id;
}

function rqComentario(int $titulo): string
{
    return (string) DB::table('fin_titulo_comments')->where('titulo_id', $titulo)->orderByDesc('id')->value('body');
}

it('UC-FROT-07 · US-FIN-107 · M26 · cartão em 3 vezes: a página é do Asaas, a conta é recebida inteira e uma vez só', function () {
    $cliente = $this->novoContato('customer');
    $t = rfTitulo($this, 'receber', 100, ['cliente_id' => $cliente, 'vencimento' => '2031-04-30']);
    $this->como()->postJson('/financeiro/rotinas/cobrar-no-cartao/previa', ['dados' => ['titulo' => $t]])->assertNotFound(); // desligada
    rfLigar($this, 'cartao_parcelado');
    $dados = ['titulo' => $t, 'parcelas' => 3, 'conta' => $this->conta];
    rfPrevia($this, 'cobrar-no-cartao', $dados)->assertStatus(422); // a conta ainda não é do Asaas
    rqAsaas($this);
    rfPrevia($this, 'cobrar-no-cartao', ['parcelas' => 13] + $dados)->assertStatus(422);
    rfPrevia($this, 'cobrar-no-cartao', ['titulo' => rfTitulo($this, 'receber', 14.99)] + $dados)->assertStatus(422); // menos de 5,00 por parcela
    expect(array_map(fn (array $l) => substr($l[1], 3), rfPrevia($this, 'cobrar-no-cartao', $dados)->json('linhas')))->toBe(['33,33', '33,33', '33,34'])->and($this->asaas->pedidos)->toBe([]);

    rfFazer($this, 'cobrar-no-cartao', $dados)->assertSessionHas('success');
    $c = Cobranca::query()->where('origem_type', 'fin_titulo')->where('origem_id', $t)->sole();
    $pedido = reset($this->asaas->pagamentos)['pedido'];
    expect([$c->tipo, $c->status, $c->valor_centavos])->toBe(['card', 'emitida', 10000])->and($pedido['billingType'])->toBe('CREDIT_CARD')->and([$pedido['installmentCount'], (float) $pedido['totalValue']])->toBe([3, 100.0])
        ->and($pedido)->not->toHaveKeys(['creditCard', 'creditCardToken'])->and(rqComentario($t))->toContain((string) $c->boleto_pdf_url)
        ->and(rfT($t)->status)->toBe('aberto')
        ->and(app(MeioDePagarDoTitulo::class)->paragrafo(app(MeioDePagarDoTitulo::class)->de($this->biz, (object) ['id' => $t])))->toBe("\n\nPágina para pagar no cartão: {$c->boleto_pdf_url}");
    $this->como()->get('/financeiro/rotinas?r=cobrar-no-cartao')->assertOk()->assertSee(str_replace('/', '\/', (string) $c->boleto_pdf_url), false);
    rfPrevia($this, 'cobrar-no-cartao', $dados)->assertStatus(422); // já tem cobrança
    expect($this->asaas->pagamentos)->toHaveCount(3);

    // O cliente aprova a compra: as três parcelas ficam confirmadas e cada uma avisa.
    foreach ($this->asaas->pagamentos as $id => $p) {
        $this->asaas->pagamentos[$id] = ['status' => 'CONFIRMED', 'confirmedDate' => '2031-04-15'] + $p;
    }
    foreach (array_reverse(array_keys($this->asaas->pagamentos)) as $id) {
        expect(rqAvisoDoAsaas($this, $id))->toBe($c->id);
    }
    expect(rfT($t))->status->toBe('quitado')->aberto->toBe(0.0)->and($c->refresh()->valor_pago_centavos)->toBe(10000)
        ->and(DB::table('fin_titulo_baixas')->where('titulo_id', $t)->get(['valor_baixa', 'meio_pagamento'])->map(fn ($b) => [(float) $b->valor_baixa, $b->meio_pagamento])->all())->toBe([[100.0, 'cartao_credito']]);
});

it('US-FIN-107 · M26 · sem resposta, pedir de novo acha a cobrança que já existe; recusada, o motivo fica na conta', function () {
    rfLigar($this, 'cartao_parcelado');
    rqAsaas($this);
    $t = rfTitulo($this, 'receber', 90, ['cliente_id' => $this->novoContato('customer')]);
    $dados = ['titulo' => $t, 'parcelas' => 2, 'conta' => $this->conta];
    $this->asaas->some = true;
    rfFazer($this, 'cobrar-no-cartao', $dados)->assertSessionHas('success');
    expect(rqComentario($t))->toContain('não respondeu')->and($this->asaas->pagamentos)->toHaveCount(2);
    $this->asaas->some = false;
    rfFazer($this, 'cobrar-no-cartao', $dados)->assertSessionHas('success');
    expect($this->asaas->pagamentos)->toHaveCount(2)->and(Cobranca::query()->where('origem_type', 'fin_titulo')->where('origem_id', $t)->sole()->status)->toBe('emitida');

    // Cancelar desfaz as duas parcelas lá, e a conta pode ser cobrada de novo.
    app(App\Contracts\Cobranca\CobrancaDoApp::class)->cancelar($this->biz, (int) Cobranca::query()->where('origem_type', 'fin_titulo')->where('origem_id', $t)->value('id'));
    expect(end($this->asaas->pedidos))->toStartWith('DELETE /installments/ins_');

    $this->asaas->recusa = 'O CPF informado é inválido.';
    rfFazer($this, 'cobrar-no-cartao', $dados)->assertSessionHas('success');
    expect(rqComentario($t))->toContain('O CPF informado é inválido')->and(rfT($t)->status)->toBe('aberto');
});

it('UC-FROT-08 · US-FIN-107 · M28 · negativar: uma pessoa separa, outra aprova com prazo, e só depois dele o pedido vai; paga a conta, a retirada sai sozinha', function () {
    rqAsaas($this);
    $cliente = $this->novoContato('customer');
    $t = rfTitulo($this, 'receber', 120, ['cliente_id' => $cliente, 'cliente_descricao' => 'Devedora RQ', 'vencimento' => '2031-03-01']);
    $cred = (int) PaymentGatewayCredential::query()->where('business_id', $this->biz)->where('gateway_key', 'asaas')->value('id');
    $c = Cobranca::query()->create(['business_id' => $this->biz, 'payment_gateway_credential_id' => $cred, 'tipo' => 'boleto', 'status' => 'vencida', 'valor_centavos' => 12000, 'vencimento' => '2031-03-01', 'contact_id' => $cliente,
        'descricao' => 'Título RQ', 'idempotency_key' => uniqid('rq-'), 'origem_type' => 'fin_titulo', 'origem_id' => $t, 'gateway_external_id' => 'pay_rq']);
    $outra = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.titulo.aprovar'], $this->seededTenant());
    $situacao = fn () => DB::table('fin_protestos')->where('titulo_id', $t)->value('situacao');
    $pedir = ['acao' => 'pedir', 'titulos' => [$t]];

    $this->como($outra)->postJson('/financeiro/rotinas/negativar/previa', ['dados' => $pedir])->assertNotFound(); // desligada
    rfLigar($this, 'protesto', 'negativacao');
    rfPrevia($this, 'negativar', $pedir, $outra)->assertStatus(422); // ninguém aprovou
    rfFazer($this, 'protesto', ['acao' => 'separar', 'dias' => 30, 'titulos' => [$t]])->assertSessionHas('success');
    rfPrevia($this, 'negativar', $pedir, $outra)->assertStatus(422);
    rfFazer($this, 'protesto', ['acao' => 'aprovar', 'prazo' => 7, 'titulos' => [$t]], $outra)->assertSessionHas('success');
    expect(rfPrevia($this, 'negativar', $pedir, $outra)->assertStatus(422)->json('message'))->toContain('22/04/2031'); // ainda no prazo
    $this->travelTo('2031-04-22 10:00:00');
    expect(rfPrevia($this, 'negativar', $pedir, $outra)->assertStatus(422)->json('message'))->toContain('CPF ou CNPJ');
    DB::table('contacts')->where('id', $cliente)->update(['name' => 'Devedora RQ', 'cpf_cnpj' => '52998224725', 'mobile' => '48999990000', 'zip_code' => '88700-000', 'address_line_1' => 'Rua Um', 'numero' => '10', 'neighborhood' => 'Centro']); // pii-allowlist — fictício
    $this->como()->postJson('/financeiro/rotinas/negativar/previa', ['dados' => $pedir]);
    expect($this->asaas->negativas)->toBe([]);

    $this->asaas->some = true;
    rfFazer($this, 'negativar', $pedir, $outra)->assertSessionHas('success');
    expect($situacao())->toBe('sem_resposta')->and($this->asaas->negativas)->toHaveCount(1);
    $this->asaas->some = false;
    rfFazer($this, 'negativar', $pedir, $outra)->assertSessionHas('success');
    expect($situacao())->toBe('negativada')->and($this->asaas->negativas)->toHaveCount(1)->and(rfT($t)->aberto)->toBe(120.0);
    $enviado = reset($this->asaas->negativas)['pedido'];
    expect([$enviado['payment'], $enviado['type'], $enviado['customerPostalCode'], $enviado['customerProvince']])->toBe(['pay_rq', 'CREDIT_BUREAU', '88700000', 'Centro']);
    rfPrevia($this, 'negativar', $pedir, $outra)->assertStatus(422); // já foi
    rfPrevia($this, 'protesto', ['acao' => 'retirar', 'titulos' => [$t]], $outra)->assertStatus(422);

    // Pagou no balcão: a retirada é pedida sem ninguém lembrar.
    $this->como()->baixarTitulo($t, ['valor_baixa' => 120])->assertSessionHasNoErrors();
    expect(rfT($t)->status)->toBe('quitado')->and($situacao())->toBe('retirada')->and(reset($this->asaas->negativas)['status'])->toBe('CANCELLED')->and(rqComentario($t))->toContain('Retirada');
});

it('US-FIN-107 · M28 · recusada volta a aprovada com o motivo; paga enquanto esperava na fila não é negativada; outra empresa não entra', function () {
    rqAsaas($this);
    rfLigar($this, 'negativacao');
    $cliente = $this->novoContato('customer');
    DB::table('contacts')->where('id', $cliente)->update(['cpf_cnpj' => '52998224725', 'mobile' => '48999990000', 'zip_code' => '88700000', 'address_line_1' => 'Rua Um', 'numero' => '10', 'neighborhood' => 'Centro']); // pii-allowlist — fictício
    $cred = (int) PaymentGatewayCredential::query()->where('business_id', $this->biz)->where('gateway_key', 'asaas')->value('id');
    $novo = function (string $situacao = 'aprovada', ?int $biz = null) use ($cliente, $cred): int {
        $t = rfTitulo($this, 'receber', 50, ['business_id' => $biz ?? $this->biz, 'cliente_id' => $cliente, 'vencimento' => '2031-03-01']);
        $c = DB::table('cobrancas')->insertGetId(['business_id' => $biz ?? $this->biz, 'payment_gateway_credential_id' => $cred, 'tipo' => 'boleto', 'status' => 'vencida', 'valor_centavos' => 5000, 'vencimento' => '2031-03-01', 'descricao' => 'RQ',
            'idempotency_key' => uniqid('rq-'), 'origem_type' => 'fin_titulo', 'origem_id' => $t, 'gateway_external_id' => 'pay_'.$t, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('fin_protestos')->insert(['business_id' => $biz ?? $this->biz, 'titulo_id' => $t, 'situacao' => $situacao, 'separada_por' => $this->eu->id, 'negativar_em' => '2031-04-01', 'cobranca_id' => $c, 'created_at' => now(), 'updated_at' => now()]);

        return $t;
    };
    $outra = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.titulo.aprovar'], $this->seededTenant());
    $a = $novo();
    $this->asaas->recusa = 'Cobrança com prazo menor que o mínimo.';
    rfFazer($this, 'negativar', ['acao' => 'pedir', 'titulos' => [$a]], $outra)->assertSessionHas('success');
    expect(DB::table('fin_protestos')->where('titulo_id', $a)->value('situacao'))->toBe('aprovada')->and(rqComentario($a))->toContain('prazo menor');
    $this->asaas->recusa = null;

    $b = $novo('pedindo');
    DB::table('fin_titulos')->where('id', $b)->update(['status' => 'quitado', 'valor_aberto' => 0]);
    app()->call([new NegativarNoAsaasJob($this->biz, $b, 'pedir', $this->eu->id), 'handle']);
    expect(DB::table('fin_protestos')->where('titulo_id', $b)->value('situacao'))->toBe('retirada')->and($this->asaas->negativas)->toBe([]);

    rfPrevia($this, 'negativar', ['acao' => 'pedir', 'titulos' => [$novo('aprovada', (int) $this->seededSupportClientTenant()->id)]], $outra)->assertStatus(422);
});

it('US-FIN-107 · centros de custo: cria pela tela, divide a conta, e o fora de uso some da divisão sem mexer no que já foi dividido', function () {
    $this->como()->postJson('/financeiro/rotinas/centros-de-custo/previa', ['dados' => ['acao' => 'criar', 'nome' => 'X']])->assertNotFound(); // desligada
    rfLigar($this, 'centros_de_custo');
    $quem = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'business_settings.access'], $this->seededTenant());
    rfPrevia($this, 'centros-de-custo', ['acao' => 'criar', 'nome' => 'X'])->assertNotFound(); // sem permissão de configurar
    $this->como($quem)->get('/financeiro/rotinas?r=centros-de-custo')->assertOk();
    $novo = function (string $nome) use ($quem): int {
        rfFazer($this, 'centros-de-custo', ['acao' => 'criar', 'nome' => $nome], $quem)->assertSessionHas('success');

        return (int) DB::table('fin_centros_custo')->where('business_id', $this->biz)->where('nome', $nome)->value('id');
    };
    [$a, $b] = [$novo('Produção RQ'), $novo('Vendas RQ')];
    rfPrevia($this, 'centros-de-custo', ['acao' => 'criar', 'nome' => ' produção rq '], $quem)->assertStatus(422);
    $t = rfTitulo($this, 'pagar', 100);
    rfFazer($this, 'dividir-entre-centros', ['titulo' => $t, 'centros' => [$a => 30, $b => 70]])->assertSessionHas('success');
    rfFazer($this, 'centros-de-custo', ['acao' => 'inativar', 'centro' => $b], $quem)->assertSessionHas('success');
    expect(DB::table('fin_titulo_rateios')->where('titulo_id', $t)->orderBy('centro_custo_id')->pluck('valor')->map(fn ($v) => (float) $v)->all())->toBe([30.0, 70.0]);
    rfPrevia($this, 'dividir-entre-centros', ['titulo' => $t, 'centros' => [$a => 30, $b => 70]])->assertStatus(422);
    $viz = (int) DB::table('fin_centros_custo')->insertGetId(['business_id' => (int) $this->seededSupportClientTenant()->id, 'nome' => 'Da vizinha', 'ativo' => true, 'created_at' => now(), 'updated_at' => now()]);
    rfPrevia($this, 'centros-de-custo', ['acao' => 'renomear', 'centro' => $viz, 'nome' => 'Meu'], $quem)->assertStatus(422);
});

<?php

declare(strict_types=1);

require_once __DIR__.'/../Support/rotinas.php';

use App\Services\Loja\RegrasDaLoja;
use App\Utils\CashRegisterUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Financeiro\Contracts\RecebeTituloDaOrigem;
use Modules\Financeiro\Services\Recursos\RecursosDoFinanceiro;
use Tests\Support\CenarioDoDinheiro;
use Tests\Support\EstoqueFixture;

/**
 * US-FIN-117 · o dinheiro recebido ou pago no Financeiro passa pelo caixa aberto de quem recebeu, com `gaveta_completa`.
 * Âncora: resources/js/Pages/Sells/Caixa/Index.casos.md (UC-SCAIXA-26 a 29). Empresa 98, fictícia; a vizinha é a 99.
 *
 * @covers-us US-FIN-117
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
    \Spatie\Permission\Models\Permission::findOrCreate('direct_sell.view', 'web');
    $this->eu->givePermissionTo('direct_sell.view');
    $this->conta = (int) DB::table('fin_contas_bancarias')->where('business_id', $this->biz)->orderByDesc('id')->value('id');
    $this->abrir = fn (string $troco = '50', ?int $loja = null, $quem = null) => $this->como($quem)->post('/cash-register', ['amount' => $troco, 'location_id' => $loja ?? $this->local]);
    $this->turno = fn ($quem = null) => (int) DB::table('cash_registers')->where('business_id', $this->biz)->where('user_id', ($quem ?? $this->eu)->id)->orderByDesc('id')->value('id');
    // O esperado em dinheiro, pela mesma conta que o fechamento usa.
    $this->esperado = function (?int $turno = null): float {
        $this->actingAs($this->eu);
        $d = app(CashRegisterUtil::class)->getRegisterDetails($turno ?? ($this->turno)());

        return round((float) $d->cash_in_hand + (float) $d->total_cash - (float) $d->total_cash_refund - (float) $d->total_cash_expense, 2);
    };
    $this->receber = fn (int $id, array $corpo = [], $quem = null) => $this->como($quem)->post("/financeiro/unificado/{$id}/baixar",
        $corpo + ['conta_bancaria_id' => $this->conta, 'meio_pagamento' => 'dinheiro', 'idempotency_key' => (string) Str::uuid()]);
    $this->desfazer = fn (int $id, $quem = null) => $this->como($quem)->post("/financeiro/unificado/{$id}/estornar", ['motivo' => 'Conta errada'])->assertSessionHas('success');
    $this->tela = function (): array {
        $v = app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request());
        $p = $this->como()->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => (string) $v, 'X-Requested-With' => 'XMLHttpRequest',
            'X-Inertia-Partial-Component' => 'Sells/Caixa/Index', 'X-Inertia-Partial-Data' => 'turno'])->get('/vendas/caixa')->assertOk()->json('props');
        $this->flushHeaders();

        return $p['turno'];
    };
});
afterEach(fn () => $this->travelBack());

it('UC-SCAIXA-26 com 50 de troco, receber 100 e pagar 30 em dinheiro no Financeiro deixa 120; desligada, segue 50', function (bool $ligada, float $esperado, string $frase) {
    if ($ligada) {
        rfLigar($this, 'gaveta_completa');
    }
    ($this->abrir)();
    $venda = (int) $this->tituloDe($this->transacao('sell', 100, ['transaction_date' => now()->subDay()->toDateTimeString()]))->id;
    ($this->receber)($venda)->assertSessionHas('success', 'Recebimento confirmado'.$frase);
    ($this->receber)(rfTitulo($this, 'pagar', 30))->assertSessionHas('success', 'Pagamento confirmado'.$frase);

    expect(($this->esperado)())->toBe($esperado);
})->with(['desligada, como sempre foi' => [false, 50.0, ''], 'ligada' => [true, 120.0, '. Entrou no seu caixa aberto']]);

it('UC-SCAIXA-26 entra o que a pessoa entregou: em parte, com juros, multa e desconto; Pix não é da gaveta', function () {
    rfLigar($this, 'gaveta_completa', 'acrescimos_na_baixa');
    ($this->abrir)();
    ($this->receber)(rfTitulo($this, 'receber', 100), ['valor_baixa' => '40', 'juros' => '3', 'multa' => '2', 'desconto' => '1'])->assertSessionHas('success');
    ($this->receber)(rfTitulo($this, 'receber', 70), ['meio_pagamento' => 'pix'])->assertSessionHas('success', 'Recebimento confirmado');

    expect(($this->esperado)())->toBe(94.0); // 50 + 40 + 3 + 2 - 1
});

it('UC-SCAIXA-26 na tela do caixa aparece com o nome certo, fora das vendas e sem virar receita no fechamento', function () {
    rfLigar($this, 'gaveta_completa');
    ($this->abrir)();
    ($this->receber)(rfTitulo($this, 'receber', 100));
    ($this->receber)(rfTitulo($this, 'pagar', 30));
    $t = ($this->tela)();

    expect((float) $t['doFinanceiro'])->toBe(100.0)->and((float) $t['semVenda'])->toBe(0.0)->and((float) $t['totalVendas'])->toBe(0.0)
        ->and((float) $t['totalDespesas'])->toBe(30.0)->and((float) $t['esperadoDinheiro'])->toBe(120.0)
        ->and(array_column($t['movimentos'], 'tipoLabel'))->toBe(['Pago no Financeiro', 'Recebido no Financeiro', 'Abertura'])
        ->and(DB::table('cash_register_transactions')->where('cash_register_id', ($this->turno)())->whereNotNull('fin_baixa_id')->whereNull('sem_receita')->count())->toBe(0);
});

it('UC-SCAIXA-27 desfazer tira o que entrou, uma vez, mesmo com a função já desligada', function () {
    rfLigar($this, 'gaveta_completa', 'estornar_na_tela');
    ($this->abrir)();
    $r = rfTitulo($this, 'receber', 100);
    $p = rfTitulo($this, 'pagar', 30);
    ($this->receber)($r);
    ($this->receber)($p);
    app(RecursosDoFinanceiro::class)->definir($this->biz, 'gaveta_completa', false, $this->eu->id);
    ($this->desfazer)($r);
    expect(($this->esperado)())->toBe(20.0);
    ($this->desfazer)($p);
    expect(($this->esperado)())->toBe(50.0);
    $t = ($this->tela)();
    expect((float) $t['doFinanceiro'])->toBe(0.0)->and((float) $t['totalDespesas'])->toBe(0.0)
        ->and(array_slice(array_column($t['movimentos'], 'tipoLabel'), 0, 2))->toBe(['Pagamento desfeito no Financeiro', 'Recebimento desfeito no Financeiro']);
});

it('UC-SCAIXA-27 caixa já fechado não muda: o dinheiro sai do caixa aberto de quem desfez, e sem caixa não sai de nenhum', function (bool $outroCaixa) {
    rfLigar($this, 'gaveta_completa', 'estornar_na_tela');
    ($this->abrir)();
    $r = rfTitulo($this, 'receber', 100);
    ($this->receber)($r);
    $fechado = ($this->turno)();
    DB::table('cash_registers')->where('id', $fechado)->update(['status' => 'close', 'closed_at' => now()]);
    if ($outroCaixa) {
        ($this->abrir)('200');
    }
    ($this->desfazer)($r);

    expect(($this->esperado)($fechado))->toBe(150.0);
    if ($outroCaixa) {
        expect(($this->esperado)())->toBe(100.0);
    }
})->with(['com outro aberto' => true, 'sem caixa aberto' => false]);

it('UC-SCAIXA-28 sem caixa aberto, ou com data de outro dia, recebe normalmente e a tela diz que não entrou', function () {
    rfLigar($this, 'gaveta_completa', 'estornar_na_tela');
    $sem = rfTitulo($this, 'receber', 100);
    ($this->receber)($sem)->assertSessionHas('success', 'Recebimento confirmado. Não entrou em nenhum caixa: você não está com o caixa aberto');
    ($this->abrir)();
    ($this->receber)(rfTitulo($this, 'receber', 80), ['data_baixa' => '2031-04-14'])
        ->assertSessionHas('success', 'Recebimento confirmado. Não entrou no caixa: a data não é a do caixa aberto');
    expect(rfT($sem)->status)->toBe('quitado')->and(($this->esperado)())->toBe(50.0);

    // O que não entrou também não sai.
    ($this->desfazer)($sem);
    expect(($this->esperado)())->toBe(50.0);
});

it('UC-SCAIXA-28 [T0] o caixa é o de quem recebeu: nem o do colega, nem o da outra empresa', function () {
    rfLigar($this, 'gaveta_completa');
    $colega = $this->usuarioComPermissoes(['financeiro.dashboard.view', 'sell.create', 'view_cash_register', 'access_all_locations'], $this->seededTenant());
    ($this->abrir)();
    ($this->receber)(rfTitulo($this, 'receber', 100), [], $colega)->assertSessionHas('success');
    expect(($this->esperado)())->toBe(50.0);

    $viz = (int) $this->seededSupportClientTenant()->id;
    DB::table('cash_registers')->where('id', ($this->turno)())->update(['business_id' => $viz]);
    ($this->receber)(rfTitulo($this, 'receber', 100))->assertSessionHas('success', 'Recebimento confirmado. Não entrou em nenhum caixa: você não está com o caixa aberto');
});

it('UC-SCAIXA-28 com um caixa por loja, a conta da venda entra no da loja dela; conta sem venda, no primeiro aberto', function () {
    rfLigar($this, 'gaveta_completa');
    app(RegrasDaLoja::class)->definir($this->biz, 'caixa_por_loja', true);
    $outra = EstoqueFixture::locationId($this->biz, '-GB-'.uniqid());
    ($this->abrir)();
    $um = ($this->turno)();
    $dois = (int) DB::table('cash_registers')->insertGetId(['business_id' => $this->biz, 'user_id' => $this->eu->id, 'location_id' => $outra, 'status' => 'open', 'created_at' => now(), 'updated_at' => now()]);
    ($this->receber)((int) $this->tituloDe($this->transacao('sell', 100, ['location_id' => $outra]))->id);
    ($this->receber)(rfTitulo($this, 'receber', 10));

    expect(($this->esperado)($um))->toBe(60.0)->and(($this->esperado)($dois))->toBe(100.0);
});

it('UC-SCAIXA-29 vale nas outras portas: a conta recebida pela origem (consulta, honorário, doação) e o aplicativo', function () {
    rfLigar($this, 'gaveta_completa');
    ($this->abrir)();
    $id = rfTitulo($this, 'receber', 25, ['origem_chave' => \Modules\Financeiro\Dto\NovoTituloAReceber::chave('teste_gb', 1, null)]);
    $this->como();
    app(RecebeTituloDaOrigem::class)->receberDaOrigem($this->biz, 'teste_gb', 1, 25.0, 'dinheiro', $this->eu->id, 'k1');
    expect(rfT($id)->status)->toBe('quitado')->and(($this->esperado)())->toBe(75.0);

    $mu = Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $mu->shouldReceive('hasThePermissionInSubscription')->andReturnUsing(fn ($b, $perm) => $perm === 'financeiro_module');
    app()->instance(\App\Utils\ModuleUtil::class, $mu);
    \Spatie\Permission\Models\Permission::findOrCreate('financeiro.access', 'web');
    $this->eu->givePermissionTo('financeiro.access');
    \Laravel\Passport\Passport::actingAs($this->eu, [], 'api');
    $app = rfTitulo($this, 'receber', 15);
    $this->postJson("/api/app/financeiro/lancamentos/{$app}/baixar", ['pago_em' => '2031-04-15', 'valor_pago' => 15, 'conta_id' => null,
        'forma_pagamento' => 'Dinheiro', 'vencimento_restante' => null], ['Idempotency-Key' => (string) Str::uuid()])->assertOk();
    expect(rfT($app)->status)->toBe('quitado')->and(($this->esperado)())->toBe(90.0);
});

it('UC-SCAIXA-29 a venda recebida no balcão e a rotina sem ninguém logado não entram em dobro nem por engano', function () {
    rfLigar($this, 'gaveta_completa');
    ($this->abrir)();
    $this->pagarNaOrigem($this->transacao('sell', 100, ['transaction_date' => now()->subDay()->toDateTimeString()]), '100,00');
    expect(($this->esperado)())->toBe(150.0);

    $t = rfTitulo($this, 'receber', 40);
    auth()->logout();
    \Modules\Financeiro\Models\TituloBaixa::create(['business_id' => $this->biz, 'titulo_id' => $t, 'conta_bancaria_id' => $this->conta, 'valor_baixa' => 40, 'data_baixa' => '2031-04-15',
        'meio_pagamento' => 'dinheiro', 'idempotency_key' => (string) Str::uuid(), 'created_by' => $this->eu->id]);
    expect(($this->esperado)())->toBe(150.0);
});

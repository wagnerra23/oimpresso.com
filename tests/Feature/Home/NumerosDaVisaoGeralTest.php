<?php

declare(strict_types=1);

// @covers-us US-DASH-007

use App\Services\Dashboard\GradesDoPainelService;
use App\Services\Dashboard\NumerosDaVisaoGeral;
use App\Support\Plataforma\PlanoDaJana;
use App\Utils\TransactionUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Os números do Painel da Jana na Visão geral. Empresa de teste 98 x cliente fictício 99 (ADR 0358), numa loja nova:
 * nada do que já existe na empresa entra na conta. Os valores estão escritos à mão, e a soma do período é conferida
 * também pelo cartão "Vendas", que vem de outra consulta (`TransactionUtil::getSellTotals`).
 */

uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! Schema::hasTable('transactions') || ! Schema::hasColumn('transactions', 'sub_type') || ! Schema::hasTable('fin_titulo_baixas')) {
        $this->markTestSkipped('Schema MySQL ausente — rode com DB_CONNECTION=mysql.');
    }
    $this->business = $this->seededTenant();
    $this->seededSupportClientTenant();
    $this->withoutVite();
    DB::table('business')->where('id', $this->business->id)->update(['custom_labels' => null]);
    $this->quem = $this->usuarioComPermissoes(['dashboard.data', 'access_all_locations'], $this->business);
    $this->loja = nvgLoja((int) $this->business->id);
    $this->de = now()->subDays(29)->toDateString();
    $this->ate = now()->toDateString();
});

function nvgLoja(int $biz): int
{
    $esquema = DB::table('invoice_schemes')->insertGetId(['business_id' => $biz, 'name' => 'Esq '.uniqid(), 'scheme_type' => 'blank']);
    $modelo = DB::table('invoice_layouts')->insertGetId(['business_id' => $biz, 'name' => 'Lay '.uniqid()]);

    return (int) DB::table('business_locations')->insertGetId(['business_id' => $biz, 'name' => 'Loja '.uniqid(), 'country' => 'Brasil', 'state' => 'SC',
        'city' => 'Tubarão', 'zip_code' => '88700000', 'invoice_scheme_id' => $esquema, 'invoice_layout_id' => $modelo, 'is_active' => 1]);
}

function nvgCliente(int $quem, string $nome, int $biz = 98, int $padrao = 0): int
{
    return (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => $nome, 'mobile' => '48900000000',
        'contact_id' => 'N'.uniqid(), 'is_default' => $padrao, 'created_by' => $quem, 'contact_status' => 'active', 'created_at' => now(), 'updated_at' => now()]);
}

/** @param  array<string, mixed>  $extra */
function nvgVenda(object $t, int $cliente, float $valor, int $diasAtras, string $situacao, ?int $prazo = null, array $extra = []): int
{
    return (int) DB::table('transactions')->insertGetId($extra + ['business_id' => 98, 'location_id' => $t->loja, 'type' => 'sell', 'status' => 'final',
        'payment_status' => $situacao, 'contact_id' => $cliente, 'invoice_no' => 'N'.uniqid(), 'transaction_date' => now()->subDays($diasAtras),
        'final_total' => $valor, 'total_before_tax' => $valor, 'pay_term_number' => $prazo, 'pay_term_type' => $prazo === null ? null : 'days',
        'created_by' => $t->quem->id, 'created_at' => now(), 'updated_at' => now()]);
}

function nvgPagamento(object $t, int $venda, float $valor, string $forma, int $troco = 0): void
{
    DB::table('transaction_payments')->insert(['transaction_id' => $venda, 'business_id' => 98, 'amount' => $valor, 'method' => $forma, 'is_return' => $troco,
        'paid_on' => now(), 'created_by' => $t->quem->id, 'created_at' => now(), 'updated_at' => now()]);
}

/** O mês da empresa fictícia. No período: 100 + 300 + 50 = 450, em 3 vendas. */
function nvgCenario(object $t): void
{
    $um = nvgCliente($t->quem->id, 'Cliente Um');
    $dois = nvgCliente($t->quem->id, 'Cliente Dois');

    nvgPagamento($t, nvgVenda($t, $um, 100, 0, 'paid'), 100, 'custom_pay_1');
    // Venceu há 5 dias; pagou 130 e levou 10 de troco: faltam 180.
    $metade = nvgVenda($t, $dois, 300, 10, 'partial', 5);
    nvgPagamento($t, $metade, 130, 'cash');
    nvgPagamento($t, $metade, 10, 'cash', 1);
    // Ainda não venceu.
    nvgVenda($t, $dois, 50, 0, 'due', 30);
    // Fora do período, vencida há 50 dias: faltam 200.
    nvgVenda($t, $um, 200, 60, 'due', 10);
    // Fora do período, vencida há 40 dias; 40 entraram só pelo Financeiro: faltam 50.
    $financeiro = nvgVenda($t, $um, 90, 45, 'partial', 5);
    $titulo = DB::table('fin_titulos')->insertGetId(['business_id' => 98, 'numero' => 'NVG'.substr(uniqid(), -9), 'tipo' => 'receber', 'status' => 'parcial',
        'cliente_descricao' => 'Visão geral', 'valor_total' => 90, 'valor_aberto' => 50, 'moeda' => 'BRL', 'emissao' => $t->de, 'vencimento' => $t->de,
        'competencia_mes' => substr($t->de, 0, 7), 'origem' => 'venda', 'origem_id' => $financeiro, 'created_by' => $t->quem->id, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('fin_titulo_baixas')->insert(['business_id' => 98, 'titulo_id' => $titulo, 'valor_baixa' => 40, 'data_baixa' => $t->ate, 'meio_pagamento' => 'pix',
        'idempotency_key' => 'nvg-'.uniqid(), 'created_by' => $t->quem->id, 'created_at' => now()]);
    // Parou de comprar. O cliente padrão do balcão também, mas ele não é alguém para chamar.
    nvgVenda($t, nvgCliente($t->quem->id, 'Cliente Sumido'), 500, 400, 'paid');
    nvgVenda($t, nvgCliente($t->quem->id, 'Balcão', 98, 1), 900, 400, 'paid');
    // Não contam: bonificação, e a venda da outra empresa.
    nvgVenda($t, $um, 999, 10, 'due', 5, ['sub_type' => 'bonificacao']);
    nvgVenda($t, nvgCliente($t->quem->id, 'Cliente da Outra', 99), 777, 10, 'due', 5, ['business_id' => 99]);
}

function nvgPlano(bool $pro): void
{
    app()->instance(PlanoDaJana::class, new class($pro) extends PlanoDaJana
    {
        public function __construct(private readonly bool $pro) {}

        public function ehPro(int $businessId): bool
        {
            return $this->pro;
        }
    });
}

/** @return array<string, mixed> as props de um pedido parcial de /home */
function nvgAbrir(object $t, string $props, ?string $filtros = null): array
{
    $t->actingAs($t->quem);
    session(['user.business_id' => 98, 'user.id' => $t->quem->id, 'business.id' => 98, 'user.first_name' => 'Teste', 'business.enabled_modules' => []]);

    return $t->withHeaders(['X-Inertia' => 'true', 'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request()),
        'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Partial-Component' => 'Home/Index', 'X-Inertia-Partial-Data' => $props])
        ->get('/home?'.($filtros ?? "from={$t->de}&to={$t->ate}&location_id={$t->loja}"))->assertOk()->json('props');
}

it('UC-DASH-24 · os números batem com a conta feita à mão, e a empresa ao lado não entra', function () {
    nvgCenario($this);
    $this->actingAs($this->quem);

    $n = app(NumerosDaVisaoGeral::class)->montar(98, $this->de, $this->ate, $this->loja, true);

    expect($n['vendas'])->toBe(3)->and($n['ticket'])->toBe(150.0);
    // 180 + 200 + 50: só o que falta, e só o que já venceu.
    expect($n['vencido']['total'])->toEqual(430)->and($n['vencido']['vendas'])->toBe(3);
    expect(array_column($n['vencido']['faixas'], 'valor', 'faixa'))
        ->toEqual(['Até 30 dias' => 180, '31 a 90 dias' => 250, '91 dias a 1 ano' => 0, 'Mais de 1 ano' => 0]);
    expect(array_map(fn (array $c): array => [$c['nome'], $c['total'], $c['parte']], $n['clientes']))
        ->toEqual([['Cliente Dois', 350, 78], ['Cliente Um', 100, 22]]);
    expect(array_map(fn (array $f): array => [$f['forma'], $f['total'], $f['parte']], $n['formas']))
        ->toEqual([['Dinheiro', 120, 55], ['PIX', 100, 45]]);
    expect(array_map(fn (array $c): array => [$c['nome'], $c['total'], $c['dias']], $n['sumidos']))
        ->toEqual([['Cliente Sumido', 500, 400]]);
});

it('UC-DASH-24 · a soma do período é a mesma do cartão Vendas, que vem de outra consulta', function () {
    nvgCenario($this);
    nvgPlano(true);

    $props = nvgAbrir($this, 'totals,analises');

    expect((float) $props['totals']['total_sell'])->toBe(450.0)
        ->and($props['analises']['ticket'] * $props['analises']['vendas'])->toEqual(450);
});

it('UC-DASH-24 · a forma de pagamento usa o nome que a empresa deu', function () {
    DB::table('business')->where('id', 98)->update(['custom_labels' => json_encode(['payments' => ['custom_pay_1' => 'Pix da loja']])]);
    nvgCenario($this);
    $this->actingAs($this->quem);

    expect(array_column(app(NumerosDaVisaoGeral::class)->montar(98, $this->de, $this->ate, $this->loja, true)['formas'], 'forma'))->toBe(['Dinheiro', 'Pix da loja']);
});

it('UC-DASH-24 · loja sem venda nenhuma abre sem erro', function () {
    $this->actingAs($this->quem);

    $n = app(NumerosDaVisaoGeral::class)->montar(98, $this->de, $this->ate, $this->loja, true);

    expect($n['ticket'])->toBeNull()->and($n['vencido']['vendas'])->toBe(0)
        ->and([$n['clientes'], $n['formas'], $n['sumidos']])->toBe([[], [], []]);
});

it('UC-DASH-25 · nome de cliente só com acesso à Jana e plano Pro', function (array $permissoes, bool $pro, bool $ve) {
    nvgCenario($this);
    nvgPlano($pro);
    $this->quem = $this->usuarioComPermissoes($permissoes, $this->business);

    $a = nvgAbrir($this, 'analises')['analises'];

    expect($a['vencido']['total'])->toEqual(430)
        ->and([$a['clientes'] !== null, $a['formas'] !== null, $a['sumidos'] !== null])->toBe([$ve, $ve, $ve]);
})->with([
    'Pro e com acesso' => [['dashboard.data', 'jana.access'], true, true],
    'Pro e sem acesso à Jana' => [['dashboard.data'], true, false],
    'com acesso e no plano grátis' => [['dashboard.data', 'jana.access'], false, false],
]);

it('UC-DASH-25 · sem dashboard.data não vem número nenhum', function () {
    nvgPlano(true);
    $this->quem = $this->usuarioComPermissoes(['jana.access'], $this->business);

    expect(nvgAbrir($this, 'analises')['analises'] ?? null)->toBeNull();
});

it('UC-DASH-26 · venda sem nada a receber sai de Vencimentos e de Pendências; a que deve fica, com o troco descontado', function () {
    $this->quem = $this->usuarioComPermissoes(['dashboard.data', 'access_all_locations', 'sell.view'], $this->business);
    $this->actingAs($this->quem);
    $cliente = nvgCliente($this->quem->id, 'Cliente Um');
    // Pago a mais e pago justo, as duas ainda marcadas como parciais.
    nvgPagamento($this, nvgVenda($this, $cliente, 100, 20, 'partial', 5), 580, 'cash');
    nvgPagamento($this, nvgVenda($this, $cliente, 70, 20, 'partial', 5), 70, 'cash');
    // Entregou 110 e levou 20 de troco: pagou 90 de 100. Sem descontar o troco, pareceria quitada.
    $comTroco = nvgVenda($this, $cliente, 100, 20, 'partial', 5);
    nvgPagamento($this, $comTroco, 110, 'cash');
    nvgPagamento($this, $comTroco, 20, 'cash', 1);
    $semPagar = nvgVenda($this, $cliente, 50, 30, 'due', 5);

    $grades = app(GradesDoPainelService::class);
    $linhas = collect($grades->linhas('venc-venda', 98, $this->loja)->items());

    expect($linhas->pluck('devido', 'id')->all())->toEqual([$semPagar => 50, $comTroco => 10]);
    expect(collect($grades->pendencias(98, $this->loja))->pluck('total', 'aba')->get('venc-venda'))->toBe(2);
    // O cartão Vencido, que vem de outra consulta, diz o mesmo.
    $vencido = app(NumerosDaVisaoGeral::class)->montar(98, $this->de, $this->ate, $this->loja, false)['vencido'];
    expect($vencido['vendas'])->toBe(2)->and($vencido['total'])->toEqual(60);
});

it('UC-DASH-27 · a recarga parcial devolve variação, gráficos e pendências da loja pedida', function () {
    $this->quem = $this->usuarioComPermissoes(['dashboard.data', 'access_all_locations', 'sell.view'], $this->business);
    $this->actingAs($this->quem);
    $cliente = nvgCliente($this->quem->id, 'Cliente Um');
    // No mês, 300 a vencer em 2 dias; no mês anterior, 100. A variação das vendas é +200%.
    nvgVenda($this, $cliente, 300, 5, 'due', 7);
    nvgVenda($this, $cliente, 100, 40, 'paid');
    $vazia = nvgLoja((int) $this->business->id);

    $ver = function (int $loja): array {
        $p = nvgAbrir($this, 'deltas,charts,pendencias', "preset=mes&location_id={$loja}");

        return [$p['deltas']['total_sell'], (float) array_sum(array_column($p['charts']['dia'], 'value')),
            collect($p['pendencias'])->pluck('total', 'aba')->get('venc-venda')];
    };

    expect($ver($this->loja))->toBe([200, 300.0, 1])
        ->and($ver($vazia))->toBe([null, 0.0, null]);
});

it('UC-DASH-29 · as vendas do último dia do ano fiscal entram nos gráficos, e a soma é a do cartão Vendas', function () {
    $this->actingAs($this->quem);
    $cliente = nvgCliente($this->quem->id, 'Cliente Um');
    // Ano fixo: o caso não depende do dia em que o teste roda.
    foreach (['2031-01-01 00:00:00' => 10, '2031-12-30 15:00:00' => 100, '2031-12-31 00:00:00' => 20, '2031-12-31 23:59:59' => 300,
        '2030-12-31 23:59:59' => 7000, '2032-01-01 00:00:00' => 5000] as $quando => $valor) {
        nvgVenda($this, $cliente, $valor, 0, 'paid', null, ['transaction_date' => $quando]);
    }
    $util = app(TransactionUtil::class);

    $grafico = $util->getSellsCurrentFy(98, '2031-01-01', '2031-12-31')->where('location_id', $this->loja);
    $cartao = $util->getSellTotals(98, '2031-01-01', '2031-12-31', $this->loja);

    expect((float) $grafico->where('date', '2031-12-31')->sum('total_sells'))->toBe(320.0)
        ->and((float) $grafico->where('yearmonth', '12-2031')->sum('total_sells'))->toBe(420.0)
        // Os vizinhos de fora do ano ficam fora, e os dois caminhos dão o mesmo total.
        ->and((float) $grafico->sum('total_sells'))->toBe(430.0)
        ->and((float) $cartao['total_sell_inc_tax'])->toBe(430.0);
});

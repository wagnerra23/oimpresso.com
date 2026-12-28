<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Tela Caixa numa rede: cada um vê o dia das suas lojas.
 *
 * CONTA À MÃO (dia 2031-04-10): loja A vende 100,00 (dinheiro 60 + cartão 40) e 50,00 (dinheiro); loja B vende
 * 30,00 (dinheiro). A tela mostrava 180,00 e 3 vendas para todo mundo.
 *   só A: 150,00 · 2 vendas · dinheiro 110,00 · cartão 40,00      só B: 30,00 · 1 venda      as duas: 180,00 · 3
 * Turnos abertos: 2 em A, nenhum em B. Na empresa 99, uma venda de 70.000,00 e um turno que nunca aparecem.
 */
uses(DatabaseTransactions::class);

const VLOJ_DIA = '2031-04-10';

beforeEach(function () {
    $empresa = $this->seededTenant();
    $this->biz = (int) $empresa->id;
    app(RegrasDaLoja::class)->definir($this->biz, 'conferir_loja_ao_gravar', true);
    $this->a = EstoqueFixture::locationId($this->biz, '-CX-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-CX-B-'.uniqid());
    $this->dona = $this->usuarioComPermissoes(['direct_sell.view', 'access_all_locations'], $empresa);
    $this->daA = Lojas::daLoja($this->usuarioComPermissoes(['direct_sell.view'], $empresa), [$this->a]);

    $vender = function (int $biz, int $loja, array $pagamentos): void {
        $id = DB::table('transactions')->insertGetId([
            'business_id' => $biz, 'location_id' => $loja, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid', 'invoice_no' => 'CX-'.uniqid(),
            'transaction_date' => VLOJ_DIA.' 10:00:00', 'total_before_tax' => array_sum($pagamentos), 'final_total' => array_sum($pagamentos),
            'created_by' => $this->dona->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($pagamentos as $forma => $valor) {
            DB::table('transaction_payments')->insert(['transaction_id' => $id, 'business_id' => $biz, 'amount' => $valor, 'method' => $forma, 'is_return' => 0,
                'paid_on' => VLOJ_DIA, 'created_by' => $this->dona->id, 'payment_ref_no' => 'CX-'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        }
    };
    $abrir = fn (int $biz, int $loja, string $desde) => DB::table('cash_registers')->insert(['business_id' => $biz, 'location_id' => $loja,
        'user_id' => $this->dona->id, 'status' => 'open', 'created_at' => $desde, 'updated_at' => $desde]);
    $vender($this->biz, $this->a, ['cash' => 60, 'card' => 40]);
    $vender($this->biz, $this->a, ['cash' => 50]);
    $vender($this->biz, $this->b, ['cash' => 30]);
    $abrir($this->biz, $this->a, VLOJ_DIA.' 08:00:00');
    $abrir($this->biz, $this->a, VLOJ_DIA.' 09:00:00');
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $this->alheia = EstoqueFixture::locationId($vizinha, '-CX-X');
    $vender($vizinha, $this->alheia, ['cash' => 70000]);
    $abrir($vizinha, $this->alheia, VLOJ_DIA.' 08:00:00');

    /** Pede as propriedades como o navegador pede as deferidas. */
    $this->pedir = function ($user, string $filtro = '', array $props = ['totalDia', 'countDia', 'porFormaPagamento', 'porOrigem', 'porLoja']) {
        Lojas::entrar($this, $user);
        $manifesto = public_path('build-inertia/manifest.json');

        return $this->withHeaders(['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest', 'X-Inertia-Version' => file_exists($manifesto) ? md5_file($manifesto) : '1',
            'X-Inertia-Partial-Component' => 'Sells/Caixa/Index', 'X-Inertia-Partial-Data' => implode(',', $props)])->get('/vendas/caixa?date='.VLOJ_DIA.$filtro);
    };
    $this->resumo = function ($user, string $filtro = ''): array {
        $p = ($this->pedir)($user, $filtro)->assertOk()->json('props');
        $formas = array_map('floatval', array_column($p['porFormaPagamento'], 'total', 'key'));
        ksort($formas);

        return [(float) $p['totalDia'], (int) $p['countDia'], $formas, (float) array_sum(array_column($p['porOrigem'], 'total'))];
    };
});

it('UC-VLOJ-32 · quem só tem a loja A vê o caixa da loja A; quem tem todas vê tudo, ou a que escolher', function () {
    expect(($this->resumo)($this->daA))->toBe([150.0, 2, ['card' => 40.0, 'cash' => 110.0], 150.0]);
    expect(($this->resumo)($this->dona))->toBe([180.0, 3, ['card' => 40.0, 'cash' => 140.0], 180.0]);
    expect(($this->resumo)($this->dona, '&location_id='.$this->b))->toBe([30.0, 1, ['cash' => 30.0], 30.0]);
    expect(($this->resumo)($this->daA, '&location_id='.$this->a))->toBe([150.0, 2, ['card' => 40.0, 'cash' => 110.0], 150.0]);
});

it('UC-VLOJ-32 · [T0] loja fora da permissão, de outra empresa ou inexistente não abre pelo filtro', function () {
    ($this->pedir)($this->daA, '&location_id='.$this->b)->assertNotFound();
    ($this->pedir)($this->dona, '&location_id='.$this->alheia)->assertNotFound();
    ($this->pedir)($this->dona, '&location_id=999999999')->assertNotFound();
    $semLoja = $this->usuarioComPermissoes(['direct_sell.view'], $this->seededTenant());
    expect(($this->resumo)($semLoja))->toBe([0.0, 0, [], 0.0]);
});

it('UC-VLOJ-33 · fechamento por loja: vendas do dia e turnos abertos, com a soma igual ao total da tela', function () {
    $doTeste = fn (array $linhas): array => collect($linhas)->whereIn('location_id', [$this->a, $this->b, $this->alheia])->sortBy('location_id')
        ->map(fn ($l) => [$l['location_id'], $l['vendas'], (float) $l['total'], $l['turnos_abertos'], $l['aberto_desde']])->values()->all();
    $emA = [$this->a, 2, 150.0, 2, VLOJ_DIA.' 08:00:00'];

    $p = ($this->pedir)($this->dona)->assertOk()->json('props');
    expect($doTeste($p['porLoja']))->toBe([$emA, [$this->b, 1, 30.0, 0, null]]);
    expect(round((float) array_sum(array_column($p['porLoja'], 'total')), 2))->toBe(round((float) $p['totalDia'], 2))
        ->and(array_sum(array_column($p['porLoja'], 'vendas')))->toBe($p['countDia']);

    $soA = ($this->pedir)($this->daA)->assertOk()->json('props.porLoja');
    expect($soA)->toHaveCount(1)->and($doTeste($soA))->toBe([$emA]);

    // Não pesa na abertura da tela: só vem quando a tela pede.
    expect(($this->pedir)($this->dona, '', ['totalDia'])->assertOk()->json('props'))->not->toHaveKey('porLoja');
});

it('UC-VLOJ-616 · sem a chave, a tela Caixa mostra o dia inteiro a quem já via, como antes', function () {
    app(RegrasDaLoja::class)->definir($this->biz, 'conferir_loja_ao_gravar', null);
    $tudo = [180.0, 3, ['card' => 40.0, 'cash' => 140.0], 180.0];
    expect(($this->resumo)($this->daA))->toBe($tudo)->and(($this->resumo)($this->dona))->toBe($tudo);
    expect(($this->resumo)($this->usuarioComPermissoes(['direct_sell.view'], $this->seededTenant())))->toBe($tudo);

    // O filtro e o quadro por loja são novos: neles, só a loja da pessoa.
    expect(($this->resumo)($this->daA, '&location_id='.$this->a)[0])->toBe(150.0);
    ($this->pedir)($this->daA, '&location_id='.$this->b)->assertNotFound();
    expect(array_column(($this->pedir)($this->daA)->assertOk()->json('props.porLoja'), 'location_id'))->toBe([$this->a]);
});

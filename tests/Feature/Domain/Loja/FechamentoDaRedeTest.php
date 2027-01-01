<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Fechamento do dia de todas as lojas (chave `fechamento_da_rede`).
 *
 * CONTA À MÃO (2031-05-20): A vende 100,00 (pago) e 50,00 (recebeu 20,00) → 2 vendas, 150,00, recebido 120,00, falta 30,00.
 * Caixa da A: abriu com 100,00, entrou 80,00 em dinheiro e 40,00 no cartão, devolveu 10,00 em dinheiro → esperado 170,00;
 * contou 165,00 → diferença −5,00. B não vendeu, tem um caixa aberto e uma transferência a caminho.
 */
uses(DatabaseTransactions::class);

const FECH_DIA = '2031-05-20';

beforeEach(function () {
    $this->travelTo(FECH_DIA.' 19:00:00');
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->a = EstoqueFixture::locationId($this->biz, '-FEC-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-FEC-B-'.uniqid());
    app(RegrasDaLoja::class)->definir($this->biz, 'fechamento_da_rede', true);
    $this->dona = Lojas::daLoja($this->usuarioComPermissoes(['close_cash_register'], $this->empresa), [$this->a, $this->b]);
    $this->daA = Lojas::daLoja($this->usuarioComPermissoes(['close_cash_register'], $this->empresa), [$this->a]);
    $this->vender = function (int $biz, int $loja, float $total, float $pago): int {
        $id = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => $loja, 'type' => 'sell', 'status' => 'final',
            'payment_status' => $pago >= $total ? 'paid' : 'partial', 'invoice_no' => 'FEC-'.uniqid(), 'transaction_date' => FECH_DIA.' 10:00:00', 'total_before_tax' => $total,
            'final_total' => $total, 'created_by' => $this->dona->id, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('transaction_payments')->insert(['transaction_id' => $id, 'business_id' => $biz, 'amount' => $pago, 'method' => 'cash', 'is_return' => 0, 'paid_on' => FECH_DIA,
            'created_by' => $this->dona->id, 'payment_ref_no' => 'F-'.uniqid(), 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    };
    ($this->vender)($this->biz, $this->a, 100, 100);
    ($this->vender)($this->biz, $this->a, 50, 20);
    $caixa = (int) DB::table('cash_registers')->insertGetId(['business_id' => $this->biz, 'location_id' => $this->a, 'user_id' => $this->daA->id, 'status' => 'close',
        'closing_amount' => 165, 'closed_at' => FECH_DIA.' 18:00:00', 'created_at' => FECH_DIA.' 08:00:00', 'updated_at' => now()]);
    foreach ([['initial', 'cash', 100, 'credit'], ['sell', 'cash', 80, 'credit'], ['sell', 'card', 40, 'credit'], ['refund', 'cash', 10, 'debit']] as [$tipo, $forma, $valor, $sinal]) {
        DB::table('cash_register_transactions')->insert(['cash_register_id' => $caixa, 'amount' => $valor, 'pay_method' => $forma, 'type' => $sinal, 'transaction_type' => $tipo, 'created_at' => now(), 'updated_at' => now()]);
    }
    DB::table('cash_registers')->insert(['business_id' => $this->biz, 'location_id' => $this->b, 'user_id' => $this->dona->id, 'status' => 'open', 'created_at' => FECH_DIA.' 08:00:00', 'updated_at' => now()]);
    $grade = EstoqueFixture::variableProduct($this->biz, 1);
    Lojas::abastecer($grade, 0, $this->a, 5);
    Lojas::entrar($this, $this->usuarioComPermissoes(['access_all_locations', 'purchase.create'], $this->empresa));
    $this->post('/stock-transfers', Lojas::transferencia($grade, [0 => 2], $this->a, $this->b, 'in_transit', ['transaction_date' => FECH_DIA.' 11:00']));

    $this->ver = function ($user, string $dia = FECH_DIA): array {
        Lojas::entrar($this, $user);
        $props = [];
        $this->get('/loja/fechamento?dia='.$dia)->assertOk()->assertInertia(function ($p) use (&$props) {
            $props = $p->component('Loja/Fechamento/Index')->toArray()['props'];
        });

        return array_column($props['lojas'], null, 'id');
    };
});

it('UC-VLOJ-420 · uma tela com o dia de cada loja e as pendências: caixa, diferença, transferência e venda sem receber', function () {
    $lojas = ($this->ver)($this->dona);
    $a = $lojas[$this->a];
    $b = $lojas[$this->b];
    expect([$a['vendas'], (float) $a['total'], (float) $a['recebido']])->toBe([2, 150.0, 120.0])->and([$b['vendas'], (float) $b['total']])->toBe([0, 0.0]);
    $valores = array_column($a['pendencias'], 'valor', 'tipo');
    expect(array_keys($valores))->toBe(['diferenca', 'sem_receber'])->and((float) $valores['diferenca'])->toBe(-5.0)->and((float) $valores['sem_receber'])->toBe(30.0);
    expect(array_column($b['pendencias'], 'tipo'))->toBe(['caixa_aberto', 'transferencia']);
    // Segundo caminho: o que falta receber é o vendido menos o recebido.
    expect((float) $a['total'] - (float) $a['recebido'])->toBe((float) $valores['sem_receber']);
});

it('UC-VLOJ-421 · fechar com pendência pede o motivo, e venda lançada depois aparece como mudança', function () {
    Lojas::entrar($this, $this->daA);
    $corpo = ['loja' => $this->a, 'dia' => FECH_DIA];
    $this->postJson('/loja/fechamento', $corpo)->assertStatus(422);
    $this->postJson('/loja/fechamento', $corpo + ['observacao' => 'Cliente paga amanhã'])->assertOk();
    $this->postJson('/loja/fechamento', ['dia' => '2031-05-21'] + $corpo)->assertStatus(422);
    $f = ($this->ver)($this->daA)[$this->a]['fechado'];
    expect([$f['quem'], $f['observacao'], (float) $f['total'], $f['mudou']])->toBe([$this->daA->first_name, 'Cliente paga amanhã', 150.0, false]);

    ($this->vender)($this->biz, $this->a, 10, 10);
    expect(($this->ver)($this->daA)[$this->a]['fechado']['mudou'])->toBeTrue();
    Lojas::entrar($this, $this->daA);
    $this->postJson('/loja/fechamento', $corpo + ['observacao' => 'Conferido de novo'])->assertOk();
    expect(($this->ver)($this->daA)[$this->a]['fechado']['mudou'])->toBeFalse()->and(DB::table('loja_fechamentos')->where('business_id', $this->biz)->where('location_id', $this->a)->count())->toBe(1);
});

it('UC-VLOJ-422 · [T0] cada uma vê e fecha só as suas lojas; empresa vizinha e chave desligada ficam de fora', function () {
    expect(array_keys(($this->ver)($this->daA)))->toBe([$this->a]);
    $this->postJson('/loja/fechamento', ['loja' => $this->b, 'dia' => FECH_DIA, 'observacao' => 'x'])->assertStatus(422);

    $vizinha = $this->seededSupportClientTenant();
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'fechamento_da_rede', true);
    $deFora = $this->usuarioComPermissoes(['close_cash_register', 'access_all_locations'], $vizinha);
    $lojas = ($this->ver)($deFora);
    expect(array_intersect(array_keys($lojas), [$this->a, $this->b]))->toBe([])->and((float) array_sum(array_column($lojas, 'total')))->toBe(0.0);

    app(RegrasDaLoja::class)->definir($this->biz, 'fechamento_da_rede', false);
    Lojas::entrar($this, $this->dona);
    $this->get('/loja/fechamento')->assertNotFound();
});

/**
 * Como a tela do Financeiro grava: título da venda e baixa sem pagamento na venda. `$parte` abaixo do total é a baixa em partes, que
 * guarda o recebido num título filho.
 */
function fechEmLancamentos(int $biz, int $venda, float $total, float $parte, int $quem): int
{
    $titulo = fn (array $mais): int => (int) DB::table('fin_titulos')->insertGetId($mais + ['business_id' => $biz, 'numero' => 'FEC-'.uniqid(), 'tipo' => 'receber', 'moeda' => 'BRL', 'emissao' => FECH_DIA,
        'vencimento' => FECH_DIA, 'competencia_mes' => '2031-05', 'cliente_descricao' => 'Cliente Fictício', 'created_by' => $quem, 'created_at' => now(), 'updated_at' => now()]);
    $dono = $pai = $titulo(['origem' => 'venda', 'origem_id' => $venda, 'status' => $parte < $total ? 'aberto' : 'quitado', 'valor_total' => $total, 'valor_aberto' => $total - $parte]);
    if ($parte < $total) {
        $dono = $titulo(['origem' => 'manual', 'titulo_pai_id' => $pai, 'status' => 'quitado', 'valor_total' => $parte, 'valor_aberto' => 0]);
    }
    $baixa = (int) DB::table('fin_titulo_baixas')->insertGetId(['business_id' => $biz, 'titulo_id' => $dono, 'valor_baixa' => $parte, 'data_baixa' => FECH_DIA, 'meio_pagamento' => 'pix',
        'idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'created_by' => $quem, 'created_at' => now()]);
    app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->sincronizar($biz, $venda);

    return $baixa;
}

/** CONTA À MÃO: a B vende 352,95 e recebe tudo em Lançamentos → vendido 352,95, recebido 352,95, nada sem receber. Desfeita a baixa: recebido 0,00, falta 352,95. */
it('UC-VLOJ-822 · venda recebida em Lançamentos conta no recebido do dia, e desfazer depois da assinatura aparece como mudança', function () {
    $venda = ($this->vender)($this->biz, $this->b, 352.95, 0);
    DB::table('transaction_payments')->where('transaction_id', $venda)->delete();
    $baixa = fechEmLancamentos($this->biz, $venda, 352.95, 352.95, $this->dona->id);

    $b = ($this->ver)($this->dona)[$this->b];
    expect([(float) $b['total'], (float) $b['recebido']])->toBe([352.95, 352.95])->and(array_column($b['pendencias'], 'tipo'))->not->toContain('sem_receber');

    $this->postJson('/loja/fechamento', ['loja' => $this->b, 'dia' => FECH_DIA, 'observacao' => 'Transferência chega amanhã'])->assertOk();
    expect((float) DB::table('loja_fechamentos')->where('business_id', $this->biz)->where('location_id', $this->b)->value('recebido'))->toBe(352.95)
        ->and(($this->ver)($this->dona)[$this->b]['fechado']['mudou'])->toBeFalse();

    DB::table('fin_titulo_baixas')->insert(['estorno_de_id' => $baixa, 'valor_baixa' => -352.95, 'idempotency_key' => (string) \Illuminate\Support\Str::uuid()]
        + (array) DB::table('fin_titulo_baixas')->where('id', $baixa)->first(['business_id', 'titulo_id', 'data_baixa', 'meio_pagamento', 'created_by', 'created_at']));
    app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->sincronizar($this->biz, $venda);
    $b = ($this->ver)($this->dona)[$this->b];
    expect((float) $b['recebido'])->toBe(0.0)->and($b['fechado']['mudou'])->toBeTrue()
        ->and((float) array_column($b['pendencias'], 'valor', 'tipo')['sem_receber'])->toBe(352.95);
});

/** CONTA À MÃO: 80,00 com 30,00 em Lançamentos → falta 50,00. 40,00 pagos no caixa, com a baixa que o próprio pagamento gera → 40,00, e não 80,00. */
it('UC-VLOJ-822 · em parte, mostra só o que falta; com pagamento e baixa da mesma venda, conta uma vez', function () {
    $parte = ($this->vender)($this->biz, $this->b, 80, 0);
    DB::table('transaction_payments')->where('transaction_id', $parte)->delete();
    fechEmLancamentos($this->biz, $parte, 80, 30, $this->dona->id);
    $noCaixa = ($this->vender)($this->biz, $this->b, 40, 40);
    $baixa = fechEmLancamentos($this->biz, $noCaixa, 40, 40, $this->dona->id);
    DB::table('fin_titulo_baixas')->where('id', $baixa)->update(['transaction_payment_id' => DB::table('transaction_payments')->where('transaction_id', $noCaixa)->value('id')]);

    $b = ($this->ver)($this->dona)[$this->b];
    $falta = (float) array_column($b['pendencias'], 'valor', 'tipo')['sem_receber'];
    expect([(float) $b['total'], (float) $b['recebido'], $falta])->toBe([120.0, 70.0, 50.0])
        // Segundo caminho: o que falta é o vendido menos o recebido.
        ->and(round((float) $b['total'] - (float) $b['recebido'], 2))->toBe($falta);
});

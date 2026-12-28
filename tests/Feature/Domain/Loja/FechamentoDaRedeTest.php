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

<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Desconto, cancelamento e devolução fora do padrão (chave `fora_do_padrao`).
 *
 * CONTA À MÃO, 01 a 10/06/2031 (peças de 100,00 cheias):
 *   Ana, loja A: 4 vendas, 3 com 20,00 de desconto → 60 ÷ 400 = 15,0%   Bia, loja B: 10 vendas, 3 com 10,00 → 30 ÷ 1.000 = 3,0%
 *   Ana cancelou 3 → 3 ÷ 7 = 42,9%; Bia nenhuma (0%). Bia teve 3 devoluções de 100 → 300 ÷ 970 = 30,9%; Ana 0%.
 *   Desconto da campanha não conta: a Bia tem mais 40,00 de cupom em uma venda, e segue em 3,0%.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->a = EstoqueFixture::locationId($this->biz, '-FDP-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-FDP-B-'.uniqid());
    app(RegrasDaLoja::class)->definir($this->biz, 'fora_do_padrao', true);
    $this->ana = $this->usuarioComPermissoes(['sell.create'], $this->empresa);
    $this->bia = $this->usuarioComPermissoes(['sell.create'], $this->empresa);
    $this->ana->forceFill(['first_name' => 'Ana', 'last_name' => 'Fictícia'])->save();
    $this->gerente = Lojas::daLoja($this->usuarioComPermissoes(['sales_representative.view'], $this->empresa), [$this->a, $this->b]);
    $peca = EstoqueFixture::singleProduct($this->biz);
    $this->vender = function (int $loja, $quem, float $desconto = 0, array $venda = [], string $dia = '2031-06-05') use ($peca): int {
        $v = EstoqueFixture::saleWithLine($peca, 0, $loja, 1, 100 - $desconto);
        DB::table('transaction_sell_lines')->where('id', $v['sell_line_id'])->update(['unit_price_before_discount' => 100]);
        DB::table('transactions')->where('id', $v['transaction_id'])->update($venda + ['commission_agent' => $quem->id, 'transaction_date' => $dia.' 10:00:00', 'invoice_no' => 'FDP-'.uniqid()]);

        return $v['transaction_id'];
    };
    foreach ([20, 20, 20, 0] as $d) {
        ($this->vender)($this->a, $this->ana, $d);
    }
    foreach ([10, 10, 10, 0, 0, 0, 0, 0, 0] as $d) {
        ($this->vender)($this->b, $this->bia, $d);
    }
    // Cupom da loja: 40,00 no total da venda, que não é desconto da Bia.
    $comCupom = ($this->vender)($this->b, $this->bia, 0, ['discount_type' => 'fixed', 'discount_amount' => 40, 'final_total' => 60]);
    DB::table('sell_coupon_usos')->insert(['business_id' => $this->biz, 'sell_coupon_id' => 1, 'transaction_id' => $comCupom, 'desconto' => 40, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('transactions')->where('id', $comCupom)->update(['final_total' => 100]); // para a conta à mão da devolução
    foreach (range(1, 3) as $_) {
        ($this->vender)($this->a, $this->ana, 0, ['status' => 'cancelled', 'cancelled_at' => '2031-06-06 09:00:00']);
        DB::table('transactions')->insert(['business_id' => $this->biz, 'location_id' => $this->b, 'type' => 'sell_return', 'status' => 'final', 'return_parent_id' => $comCupom, 'final_total' => 100,
            'transaction_date' => '2031-06-07 10:00:00', 'created_by' => $this->gerente->id, 'created_at' => now(), 'updated_at' => now()]);
    }
    $this->ver = function ($user, string $mais = ''): array {
        Lojas::entrar($this, $user);
        $props = [];
        $this->get('/loja/fora-do-padrao?de=2031-06-01&ate=2031-06-10'.$mais)->assertOk()->assertInertia(function ($p) use (&$props) {
            $props = $p->component('Loja/ForaDoPadrao/Index')->toArray()['props'];
        });

        return $props;
    };
});

it('UC-VLOJ-430 · avisa quem passou do dobro da rede em desconto, cancelamento ou devolução, por vendedora e por loja', function () {
    $p = ($this->ver)($this->gerente);
    foreach ([['vendedoras', (int) $this->ana->id, (int) $this->bia->id], ['lojas', $this->a, $this->b]] as [$eixo, $ana, $bia]) {
        $por = array_column($p[$eixo], null, 'id');
        $m = fn (int $id, string $t): array => [(float) $por[$id]['medidas'][$t]['pct'], $por[$id]['medidas'][$t]['casos'], $por[$id]['medidas'][$t]['alerta']];
        expect($m($ana, 'desconto'))->toBe([15.0, 3, 'rede'])->and($m($bia, 'desconto'))->toBe([3.0, 3, null])
            ->and($m($ana, 'cancelamento'))->toBe([42.9, 3, 'rede'])->and($m($bia, 'cancelamento'))->toBe([0.0, 0, null])
            ->and($m($bia, 'devolucao'))->toBe([30.9, 3, 'rede'])->and($m($ana, 'devolucao'))->toBe([0.0, 0, null]);
    }
    // 15% não chega ao triplo de 6%: com a Bia dando 6%, o triplo não avisa e o dobro avisa.
    foreach (range(1, 3) as $_) {
        ($this->vender)($this->b, $this->bia, 20);
    }
    $aviso = fn (string $vezes) => array_column(($this->ver)($this->gerente, '&vezes='.$vezes)['vendedoras'], null, 'id')[$this->ana->id]['medidas']['desconto'];
    expect((float) $aviso('2')['rede'])->toBe(6.9)->and($aviso('2')['alerta'])->toBe('rede')->and($aviso('3')['alerta'])->toBeNull();
});

it('UC-VLOJ-431 · compara com o período anterior dela e abre as vendas do caso', function () {
    // Nos 10 dias antes, a Bia vendeu 4 cheias e deu 1,00 em uma: 1 ÷ 400 = 0,3%. Agora 3,0%: dez vezes mais.
    foreach ([1, 0, 0, 0] as $d) {
        ($this->vender)($this->b, $this->bia, $d, [], '2031-05-25');
    }
    $p = ($this->ver)($this->gerente);
    $bia = array_column($p['vendedoras'], null, 'id')[$this->bia->id]['medidas']['desconto'];
    expect($p['anterior'])->toBe(['de' => '2031-05-22', 'ate' => '2031-05-31'])->and([(float) $bia['antes'], $bia['alerta']])->toBe([0.3, 'antes']);

    $abrir = fn (string $q) => $this->getJson('/loja/fora-do-padrao/vendas?de=2031-06-01&ate=2031-06-10&'.$q)->assertOk()->json('vendas');
    $descontos = $abrir('tipo=desconto&quem='.$this->ana->id);
    expect(array_map('floatval', array_column($descontos, 'valor')))->toBe([20.0, 20.0, 20.0])->and($descontos[0]['detalhe'])->toBe('20,0% de R$ 100,00');
    expect($abrir('tipo=cancelamento&quem='.$this->ana->id))->toHaveCount(3)->and($abrir('tipo=devolucao&loja='.$this->b))->toHaveCount(3)->and($abrir('tipo=devolucao&loja='.$this->a))->toBe([]);

    // Venda excluída some do banco, mas fica no registro de quem excluiu.
    DB::table('activity_log')->insert(['business_id' => $this->biz, 'log_name' => 'default', 'description' => 'sell_deleted', 'subject_id' => 1, 'subject_type' => App\Transaction::class,
        'causer_id' => $this->ana->id, 'causer_type' => App\User::class, 'properties' => json_encode(['invoice_no' => 'SUMIU-1']), 'created_at' => '2031-06-08 10:00:00', 'updated_at' => now()]);
    expect(array_column($abrir('tipo=cancelamento&quem='.$this->ana->id), 'numero'))->toContain('SUMIU-1');
});

it('UC-VLOJ-432 · [T0] só as lojas da pessoa; empresa vizinha e chave desligada ficam de fora', function () {
    $soB = Lojas::daLoja($this->usuarioComPermissoes(['sales_representative.view'], $this->empresa), [$this->b]);
    $p = ($this->ver)($soB);
    expect(array_column($p['lojas'], 'id'))->toBe([$this->b])->and(array_column($p['vendedoras'], 'id'))->not->toContain((int) $this->ana->id);
    expect($this->getJson('/loja/fora-do-padrao/vendas?de=2031-06-01&ate=2031-06-10&tipo=desconto&loja='.$this->a)->assertOk()->json('vendas'))->toBe([]);

    $vizinha = $this->seededSupportClientTenant();
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'fora_do_padrao', true);
    $p = ($this->ver)($this->usuarioComPermissoes(['sales_representative.view', 'access_all_locations'], $vizinha));
    expect(array_intersect(array_column($p['vendedoras'], 'id'), [(int) $this->ana->id, (int) $this->bia->id]))->toBe([]);
    Lojas::entrar($this, $this->ana);
    $this->get('/loja/fora-do-padrao')->assertForbidden();
    app(RegrasDaLoja::class)->definir($this->biz, 'fora_do_padrao', false);
    Lojas::entrar($this, $this->gerente);
    $this->get('/loja/fora-do-padrao')->assertNotFound();
});

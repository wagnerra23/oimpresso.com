<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use App\Utils\ProductUtil;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Transferência que chega com falta (chave `receber_conferindo`).
 *
 * CONTA À MÃO: A com 10 P e 6 M; vão 4 P e 2 M para B, que estava zerada; chegam 3 P e 2 M.
 *   recebida         A 6 P e 4 M · B 3 P e 2 M · falta 1 P            soma 16
 *   volta à origem   A 7 P e 4 M · B 3 P e 2 M                        soma 16
 *   perda            A 6 P e 4 M · B 3 P e 2 M · ajuste de 1 P (10,00) soma 15 + 1 perdida
 *   apareceu         A 6 P e 4 M · B 4 P e 2 M                        soma 16
 * Segundo caminho em cada passo: lotes livres e saldo recalculado pela movimentação.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->a = EstoqueFixture::locationId($this->biz, '-REC-A-'.uniqid());
    $this->b = EstoqueFixture::locationId($this->biz, '-REC-B-'.uniqid());
    $this->grade = EstoqueFixture::variableProduct($this->biz, 2);
    Lojas::abastecer($this->grade, 0, $this->a, 10);
    Lojas::abastecer($this->grade, 1, $this->a, 6);
    app(RegrasDaLoja::class)->definir($this->biz, 'receber_conferindo', true);
    $this->gerente = $this->usuarioComPermissoes(['access_all_locations', 'purchase.create', 'purchase.update', 'purchase.view', 'purchase.delete'], $this->empresa);
    $this->daB = Lojas::daLoja($this->usuarioComPermissoes(['purchase.update'], $this->empresa), [$this->b]);

    $this->enviar = function (): int {
        Lojas::entrar($this, $this->gerente);
        $this->post('/stock-transfers', Lojas::transferencia($this->grade, [0 => 4, 1 => 2], $this->a, $this->b, 'in_transit'));
        expect(session('status.success'))->toBe(1);

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell_transfer')->where('location_id', $this->a)->max('id');
    };
    /** Conta pela tela: a quantidade por índice da variação. */
    $this->contar = function (int $id, array $chegou) {
        $linhas = DB::table('transaction_sell_lines')->where('transaction_id', $id)->pluck('id', 'variation_id');

        return $this->postJson("/loja/receber-transferencias/{$id}", ['linhas' => collect($chegou)
            ->map(fn ($q, $i) => ['linha' => (int) $linhas[$this->grade->variations[$i]['variation_id']], 'chegou' => $q])->values()->all()]);
    };
    $this->conferir = function (array $emA, array $emB, string $quando): void {
        foreach ([[$this->a, $emA], [$this->b, $emB]] as [$loja, $esperado]) {
            foreach ([0, 1] as $v) {
                $variacao = $this->grade->variations[$v]['variation_id'];
                expect(EstoqueFixture::currentStock($this->grade, $v, $loja))->toBe((float) $esperado[$v], "{$quando}: saldo {$v} em {$loja}");
                $lotes = (float) DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.location_id', $loja)
                    ->where('t.status', 'received')->where('l.variation_id', $variacao)->selectRaw('COALESCE(SUM(l.quantity - l.quantity_sold - l.quantity_adjusted), 0) as livre')->value('livre');
                expect($lotes)->toBe((float) $esperado[$v], "{$quando}: lotes {$v} em {$loja}");
                $conta = app(ProductUtil::class)->getVariationStockMisMatch($this->biz, $variacao, $loja)->first();
                expect((float) ($conta->total_stock_calculated ?? 0))->toBe((float) $esperado[$v], "{$quando}: movimentação {$v} em {$loja}");
            }
        }
    };
});

it('UC-VLOJ-400 · conta peça por peça: entra o que chegou, e a falta fica fora das duas lojas até a decisão', function (bool $transitoForaDoSaldo) {
    app(RegrasDaLoja::class)->definir($this->biz, 'transito_fora_do_saldo', $transitoForaDoSaldo);
    $id = ($this->enviar)();
    Lojas::entrar($this, $this->daB);
    ($this->contar)($id, [0 => 3, 1 => 2])->assertOk()->assertJson(['recebidas' => 5.0, 'faltas' => 1.0]);
    ($this->conferir)([6, 4], [3, 2], 'recebida com falta');

    $falta = DB::table('transferencia_faltas')->where('business_id', $this->biz)->where('transferencia_id', $id)->get();
    expect($falta)->toHaveCount(1)->and([(float) $falta[0]->enviada, (float) $falta[0]->recebida, (float) $falta[0]->falta, $falta[0]->decisao])->toBe([4.0, 3.0, 1.0, null])
        ->and((float) DB::table('transactions')->where('id', $id)->value('final_total'))->toBe(50.0); // 60,00 menos a peça de 10,00
    // Receber de novo não soma de novo.
    ($this->contar)($id, [0 => 3, 1 => 2])->assertStatus(422);
    ($this->conferir)([6, 4], [3, 2], 'segundo clique');
})->with(['origem baixa na saída' => true, 'origem baixa ao receber' => false]);

it('UC-VLOJ-401 · a gerente dá o destino: volta à origem, perda com motivo, ou apareceu no destino', function (string $decisao, array $emA, array $emB) {
    $id = ($this->enviar)();
    Lojas::entrar($this, $this->daB);
    ($this->contar)($id, [0 => 3, 1 => 2])->assertOk();
    $falta = (int) DB::table('transferencia_faltas')->where('transferencia_id', $id)->value('id');
    // Quem só recebe não decide.
    $this->postJson("/loja/receber-transferencias/faltas/{$falta}", ['decisao' => 'origem'])->assertForbidden();

    Lojas::entrar($this, $this->gerente);
    if ($decisao === 'perda') {
        $this->postJson("/loja/receber-transferencias/faltas/{$falta}", ['decisao' => 'perda'])->assertStatus(422);
    }
    $this->postJson("/loja/receber-transferencias/faltas/{$falta}", ['decisao' => $decisao, 'motivo' => $decisao === 'perda' ? 'furto' : null, 'observacao' => 'Caixa aberta'])->assertOk();
    ($this->conferir)($emA, $emB, $decisao);
    $this->postJson("/loja/receber-transferencias/faltas/{$falta}", ['decisao' => 'origem'])->assertStatus(422);
    ($this->conferir)($emA, $emB, $decisao.', segundo clique');

    $f = DB::table('transferencia_faltas')->where('id', $falta)->first();
    expect([$f->decisao, (int) $f->decidida_por])->toBe([$decisao, (int) $this->gerente->id]);
    if ($decisao === 'perda') {
        $ajuste = DB::table('transactions')->where('id', $f->ajuste_id)->first();
        expect([$ajuste->type, $ajuste->motivo_do_ajuste, (float) $ajuste->final_total])->toBe(['stock_adjustment', 'furto', 10.0]);
    }
})->with([
    'volta' => ['origem', [7, 4], [3, 2]],
    'perda' => ['perda', [6, 4], [3, 2]],
    'apareceu' => ['chegou', [6, 4], [4, 2]],
]);

it('UC-VLOJ-402 · peça que não veio nenhuma, contagem incompleta ou a mais, e a falta que não se mexe pela lista', function () {
    $id = ($this->enviar)();
    Lojas::entrar($this, $this->daB);
    ($this->contar)($id, [0 => 4])->assertStatus(422);
    ($this->contar)($id, [0 => 5, 1 => 2])->assertStatus(422);
    ($this->contar)($id, [0 => 0, 1 => 0])->assertStatus(422);
    ($this->conferir)([10, 6], [0, 0], 'recusas não mexem em nada');

    ($this->contar)($id, [0 => 4, 1 => 0])->assertOk();
    ($this->conferir)([6, 4], [4, 0], 'M não veio');
    $falta = DB::table('transferencia_faltas')->where('transferencia_id', $id)->first();
    Lojas::entrar($this, $this->gerente);
    $this->postJson("/stock-transfers/update-status/{$falta->falta_transferencia_id}", ['status' => 'completed'])->assertJson(['success' => 0]);
    $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->delete("/stock-transfers/{$falta->falta_transferencia_id}")->assertJson(['success' => 0]);
    ($this->conferir)([6, 4], [4, 0], 'a falta segue esperando');
});

it('UC-VLOJ-403 · [T0] só quem está no destino recebe; empresa vizinha e chave desligada não alcançam', function () {
    $id = ($this->enviar)();
    $linha = (int) DB::table('transaction_sell_lines')->where('transaction_id', $id)->value('id');
    $corpo = ['linhas' => [['linha' => $linha, 'chegou' => 1]]];
    Lojas::entrar($this, Lojas::daLoja($this->usuarioComPermissoes(['purchase.update'], $this->empresa), [$this->a]));
    $this->postJson("/loja/receber-transferencias/{$id}", $corpo)->assertNotFound();

    $vizinha = $this->seededSupportClientTenant();
    Lojas::entrar($this, $this->usuarioComPermissoes(['access_all_locations', 'purchase.update', 'purchase.create'], $vizinha));
    $this->postJson("/loja/receber-transferencias/{$id}", $corpo)->assertNotFound(); // desligada lá
    app(RegrasDaLoja::class)->definir((int) $vizinha->id, 'receber_conferindo', true);
    $this->postJson("/loja/receber-transferencias/{$id}", $corpo)->assertNotFound();
    $this->get('/loja/receber-transferencias')->assertInertia(fn ($p) => $p->component('Loja/Recebimento/Index')->where('chegando', [])->where('faltas', []));

    Lojas::entrar($this, $this->daB);
    $this->get('/loja/receber-transferencias')->assertInertia(fn ($p) => $p->has('chegando', 1)->where('chegando.0.id', $id)->where('podeDecidir', false)->has('chegando.0.linhas', 2));
    app(RegrasDaLoja::class)->definir($this->biz, 'receber_conferindo', false);
    $this->get('/loja/receber-transferencias')->assertNotFound();
    ($this->conferir)([10, 6], [0, 0], 'nada mudou');
});

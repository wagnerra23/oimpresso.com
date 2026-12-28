<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CenarioDeColecao as Colecao;
use Tests\Support\CenarioDeLojas as Lojas;
use Tests\Support\EstoqueFixture;

/**
 * Confecção própria com o que a Fabricação já faz, pelas rotas das telas dela: uma ficha técnica por tamanho, a ordem em
 * rascunho enquanto a peça está no corte e na facção, e o retorno que dá entrada no estoque. Não há código novo aqui: o
 * teste prova a jornada mínima da loja de roupa.
 *
 * CONTA À MÃO: malha a 10,00 o metro, 40 m em casa. Facção cobra 8,00 por peça costurada.
 *   camiseta M : 1,5 m por peça · ordem de 10 → 15 m = 150,00 + 80,00 da facção = 230,00 · voltam 9 (1 perdida) → 25,5556 cada
 *   camiseta GG: 2,0 m por peça · ordem de 5  → 10 m = 100,00 + 40,00 = 140,00 · voltam 5 → 28,00 cada
 *   malha 40 − 15 − 10 = 15 m
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    $this->empresa = $this->seededTenant();
    $this->biz = (int) $this->empresa->id;
    $this->oficina = EstoqueFixture::locationId($this->biz, '-CONF-'.uniqid());
    $this->costura = $this->usuarioComPermissoes(['access_all_locations', 'manufacturing.add_recipe', 'manufacturing.edit_recipe', 'manufacturing.access_production', 'manufacturing.access_recipe'], $this->empresa);
    config(['constants.administrator_usernames' => $this->costura->username]); // o pacote da Fabricação
    Lojas::entrar($this, $this->costura);
    $this->malha = EstoqueFixture::singleProduct($this->biz);
    DB::table('variations')->where('id', $this->malha->variationId())->update(['default_purchase_price' => 10, 'dpp_inc_tax' => 10]);
    $this->lote = Colecao::receber($this->malha, 0, $this->oficina, 40);
    $this->camiseta = Colecao::peca($this->biz, 'Camiseta CONF '.uniqid(), null, ['M', 'GG']);
    [$this->m, $this->gg] = array_column($this->camiseta->variations, 'variation_id');

    $this->ficha = function (int $variacao, string $metros): int {
        $this->post('/manufacturing/recipe', ['variation_id' => $variacao, 'ingredients' => [['ingredient_id' => $this->malha->variationId(), 'quantity' => $metros, 'waste_percent' => '0', 'sort_order' => 1]],
            'total' => '0', 'total_quantity' => '1', 'ingredients_cost' => '0', 'waste_percent' => '0', 'extra_cost' => '8', 'production_cost_type' => 'per_unit', 'instructions' => 'cortar, mandar costurar, conferir']);

        return (int) DB::table('mfg_recipe_ingredients')->where('mfg_recipe_id', DB::table('mfg_recipes')->where('variation_id', $variacao)->value('id'))->value('id');
    };
    $this->pedido = fn (int $variacao, int $ficha, string $pecas, string $metros, array $extra = []) => $extra + ['transaction_date' => now()->format('d/m/Y H:i'), 'location_id' => $this->oficina, 'final_total' => '0',
        'variation_id' => $variacao, 'quantity' => $pecas, 'ingredients' => [$ficha => ['quantity' => $metros]], 'production_cost' => '8', 'mfg_production_cost_type' => 'per_unit'];
    $this->cortar = function (int $variacao, int $ficha, string $pecas, string $metros): int {
        $this->post('/manufacturing/production', ($this->pedido)($variacao, $ficha, $pecas, $metros))->assertSessionHas('status.success', 1);

        return (int) DB::table('transactions')->where('business_id', $this->biz)->where('type', 'production_purchase')->max('id');
    };
    // A volta da facção: a tela da ordem manda o consumo pela linha dela.
    $this->voltou = function (int $ordem, int $variacao, string $pecas, string $metros, array $extra = []) {
        $consumo = (int) DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.mfg_parent_production_purchase_id', $ordem)->value('l.id');

        return $this->put("/manufacturing/production/{$ordem}", ($this->pedido)($variacao, $consumo, $pecas, $metros, $extra + ['finalize' => 1]));
    };
    $this->saldo = fn (int $i) => EstoqueFixture::currentStock($this->camiseta, $i, $this->oficina);
});

it('UC-VLOJ-340 · ficha por tamanho, ordem na facção sem mexer no estoque, e o retorno com perda dá entrada no que voltou, com o custo certo', function () {
    $fm = ($this->ficha)($this->m, '1,5');
    $fgg = ($this->ficha)($this->gg, '2');
    expect(DB::table('mfg_recipes')->whereIn('variation_id', [$this->m, $this->gg])->orderBy('id')->pluck('final_price')->map(fn ($v) => (float) $v)->all())->toBe([23.0, 28.0]);

    $om = ($this->cortar)($this->m, $fm, '10', '15');
    $ogg = ($this->cortar)($this->gg, $fgg, '5', '10');
    expect([($this->saldo)(0), ($this->saldo)(1), EstoqueFixture::currentStock($this->malha, 0, $this->oficina)])->toBe([0.0, 0.0, 40.0]);

    // Volta da facção: 9 das 10 M (uma perdida) e as 5 GG.
    ($this->voltou)($om, $this->m, '10', '15', ['mfg_wasted_units' => '1'])->assertSessionHas('status.success', 1);
    ($this->voltou)($ogg, $this->gg, '5', '10')->assertSessionHas('status.success', 1);
    expect([($this->saldo)(0), ($this->saldo)(1), EstoqueFixture::currentStock($this->malha, 0, $this->oficina)])->toBe([9.0, 5.0, 15.0]);

    // Segundo caminho: a malha saiu do lote comprado (25 m) e o custo das peças prontas é a malha mais a facção (370,00).
    expect((float) DB::table('purchase_lines')->where('id', $this->lote)->value('mfg_quantity_used'))->toBe(25.0);
    $prontas = DB::table('purchase_lines')->whereIn('transaction_id', [$om, $ogg])->orderBy('id')->get();
    expect($prontas->map(fn ($l) => round((float) $l->purchase_price_inc_tax, 4))->all())->toBe([25.5556, 28.0])
        ->and(round((float) $prontas->sum(fn ($l) => $l->quantity * $l->purchase_price_inc_tax), 2))->toBe(370.0);
});

it('UC-VLOJ-341 · finalizar de novo não dá entrada duas vezes, e a ordem de uma empresa não é finalizada por outra', function () {
    $f = ($this->ficha)($this->m, '1,5');
    $ordem = ($this->cortar)($this->m, $f, '4', '6');
    $vizinha = $this->seededSupportClientTenant();
    $alheia = $this->usuarioComPermissoes(['access_all_locations', 'manufacturing.access_production'], $vizinha);
    config(['constants.administrator_usernames' => $this->costura->username.','.$alheia->username]);
    Lojas::entrar($this, $alheia);
    ($this->voltou)($ordem, $this->m, '4', '6');
    expect(($this->saldo)(0))->toBe(0.0);

    Lojas::entrar($this, $this->costura);
    ($this->voltou)($ordem, $this->m, '4', '6')->assertSessionHas('status.success', 1);
    ($this->voltou)($ordem, $this->m, '4', '6')->assertSessionHas('status.success', 0);
    expect([($this->saldo)(0), EstoqueFixture::currentStock($this->malha, 0, $this->oficina)])->toBe([4.0, 34.0]);
});

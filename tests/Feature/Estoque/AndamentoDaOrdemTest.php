<?php

declare(strict_types=1);

use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Manufacturing\Services\ProductionService;
use Modules\Manufacturing\Services\VersaoDaReceita;
use Tests\Support\EstoqueFixture;
use Tests\Support\EstoqueProduto;
use Tests\Support\SuprimentosFixture as S;

/**
 * Ordem de fabricação em andamento: versão da receita, previsto contra realizado, terminar parte e trocar insumo.
 *
 * Contrato: resources/js/Pages/Estoque/Movimentacao.casos.md (UC-EST-63 a 65).
 *
 * @covers-us US-ESTOQUE-010
 */
uses(DatabaseTransactions::class);

const ANDAMENTO_AJAX = ['X-Requested-With' => 'XMLHttpRequest'];

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'andamento_da_ordem', true);
    S::entrar($this, ['manufacturing.access_production', 'manufacturing.access_recipe', 'superadmin']);
    $this->local = S::local();
    $this->acabado = EstoqueFixture::singleProduct(S::BIZ);
    $this->insumo = S::produtoComSaldo($this->local, 100);
    custoAndamento($this->insumo, 5);
    $this->receita = (int) DB::table('mfg_recipes')->insertGetId([
        'product_id' => $this->acabado->productId, 'variation_id' => $this->acabado->variationId(), 'ingredients_cost' => 0, 'final_price' => 0,
        'total_quantity' => 1, 'waste_percent' => 0, 'extra_cost' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->ingrediente = (int) DB::table('mfg_recipe_ingredients')->insertGetId([
        'mfg_recipe_id' => $this->receita, 'variation_id' => $this->insumo->variationId(), 'quantity' => 2, 'waste_percent' => 0,
    ]);
});

function custoAndamento(EstoqueProduto $p, float $custo): void
{
    DB::table('variations')->where('id', $p->variationId())->update(['default_purchase_price' => $custo, 'dpp_inc_tax' => $custo]);
}

function ordemAndamento(object $t, string $qtd, string $consumo, array $extra = []): int
{
    $antes = (int) DB::table('transactions')->max('id');
    $t->post('/manufacturing/production', array_merge([
        'transaction_date' => now()->format('d/m/Y H:i'), 'location_id' => $t->local, 'final_total' => '1', 'variation_id' => $t->acabado->variationId(),
        'quantity' => $qtd, 'ingredients' => [$t->ingrediente => ['quantity' => $consumo]],
    ], $extra));

    return (int) DB::table('transactions')->where('type', 'production_purchase')->where('id', '>', $antes)->value('id');
}

/** [situação, boas, perdidas, insumo, total] da ordem. */
function retratoAndamento(int $ordem): array
{
    $t = Transaction::findOrFail($ordem);
    $consumo = Transaction::where('mfg_parent_production_purchase_id', $ordem)->value('id');

    return [$t->status, (float) DB::table('purchase_lines')->where('transaction_id', $ordem)->sum('quantity'), (float) $t->mfg_wasted_units,
        (float) DB::table('transaction_sell_lines')->where('transaction_id', $consumo)->sum('quantity'), round((float) $t->final_total, 2)];
}

it('UC-EST-63 · mudar a receita depois não muda o previsto da ordem, e receita igual não gera versão nova', function () {
    $ordem = ordemAndamento($this, '10', '23', ['finalize' => 1]);
    ordemAndamento($this, '1', '2');
    expect(DB::table('mfg_recipe_versions')->where('mfg_recipe_id', $this->receita)->count())->toBe(1);

    DB::table('mfg_recipe_ingredients')->where('id', $this->ingrediente)->update(['quantity' => 3]);
    $nova = ordemAndamento($this, '10', '30');
    $previsto = fn (int $o) => app(ProductionService::class)->detalheOrdem(S::BIZ, $o)['previsto'];
    // Previsto pela receita da época: 2 × 10 = 20; usou 23.
    expect($previsto($ordem)['versao'])->toBe(1)
        ->and([$previsto($ordem)['insumos'][0]['previsto'], $previsto($ordem)['insumos'][0]['realizado'], $previsto($ordem)['insumos'][0]['diferenca_custo']])->toBe([20.0, 23.0, 15.0]) // 3 a mais, a 5,00
        ->and(Modules\Manufacturing\Support\OcultaCusto::detalheOrdem(['linhas' => [], 'previsto' => $previsto($ordem)])['previsto']['insumos'][0]['diferenca_custo'])->toBeNull()
        ->and([$previsto($nova)['versao'], $previsto($nova)['insumos'][0]['previsto']])->toBe([2, 30.0]);
    // Outra empresa não lê nem guarda versão desta receita.
    expect(app(VersaoDaReceita::class)->guardar(S::VIZINHA, $this->receita))->toBeNull()
        ->and(app(VersaoDaReceita::class)->previstoRealizado(S::VIZINHA, Transaction::findOrFail($ordem)))->toBeNull();
});

it('UC-EST-63 · a unidade perdida também gasta insumo no previsto', function () {
    // 10 produzidas, 2 perdidas: entram 8, e o insumo previsto é o das 10.
    $ordem = ordemAndamento($this, '10', '20', ['mfg_wasted_units' => '2', 'finalize' => 1]);
    $p = app(ProductionService::class)->detalheOrdem(S::BIZ, $ordem)['previsto'];
    expect(retratoAndamento($ordem)[1])->toBe(8.0)->and($p['insumos'][0]['previsto'])->toBe(20.0);
});

it('UC-EST-64 · terminar 4 de 10 põe 4 no estoque, baixa a parte do insumo, e o resto continua em rascunho', function () {
    $ordem = ordemAndamento($this, '10', '20', ['production_cost' => '50', 'mfg_production_cost_type' => 'fixed']);
    expect(retratoAndamento($ordem))->toBe(['pending', 10.0, 0.0, 20.0, 150.0]);

    $this->post("/manufacturing/production/{$ordem}/terminar-parte", ['quantidade' => 4], ANDAMENTO_AJAX)->assertJson(['success' => true]);
    $parte = (int) DB::table('transactions')->where('type', 'production_purchase')->where('id', '>', $ordem)->value('id');

    expect(retratoAndamento($parte))->toBe(['received', 4.0, 0.0, 8.0, 60.0])
        ->and(retratoAndamento($ordem))->toBe(['pending', 6.0, 0.0, 12.0, 90.0])
        ->and([S::saldo($this->acabado, $this->local), S::saldo($this->insumo, $this->local)])->toBe([4.0, 92.0])
        ->and((float) DB::table('purchase_lines')->where('variation_id', $this->insumo->variationId())->sum('mfg_quantity_used'))->toBe(8.0)
        ->and((string) DB::table('transactions')->where('id', $parte)->value('ref_no'))->toBe(DB::table('transactions')->where('id', $ordem)->value('ref_no').'/1');

    // O que falta, de uma vez: a própria ordem é finalizada e a soma fecha com a ordem inteira.
    $this->post("/manufacturing/production/{$ordem}/terminar-parte", ['quantidade' => 6], ANDAMENTO_AJAX)->assertJson(['success' => true]);
    expect(retratoAndamento($ordem)[0])->toBe('received')
        ->and([S::saldo($this->acabado, $this->local), S::saldo($this->insumo, $this->local)])->toBe([10.0, 80.0]);
    // Finalizada não se divide de novo.
    $this->post("/manufacturing/production/{$ordem}/terminar-parte", ['quantidade' => 1], ANDAMENTO_AJAX)->assertJson(['success' => false]);
    expect(S::saldo($this->acabado, $this->local))->toBe(10.0);
});

it('UC-EST-64 · terminar mais do que a ordem pede, ou sem insumo no estoque, não grava nada', function () {
    $ordem = ordemAndamento($this, '10', '20');
    $this->post("/manufacturing/production/{$ordem}/terminar-parte", ['quantidade' => 11], ANDAMENTO_AJAX)->assertJson(['success' => false]);

    DB::table('purchase_lines')->where('variation_id', $this->insumo->variationId())->update(['quantity' => 1]);
    DB::table('variation_location_details')->where('variation_id', $this->insumo->variationId())->update(['qty_available' => 1]);
    $this->post("/manufacturing/production/{$ordem}/terminar-parte", ['quantidade' => 4], ANDAMENTO_AJAX)->assertJson(['success' => false]);

    expect(retratoAndamento($ordem))->toBe(['pending', 10.0, 0.0, 20.0, 100.0])
        ->and(S::saldo($this->acabado, $this->local))->toBe(0.0)
        ->and(DB::table('transactions')->where('type', 'production_purchase')->where('id', '>', $ordem)->count())->toBe(0);
});

it('UC-EST-65 · trocar o insumo muda só esta ordem, refaz o custo, e quem sai do estoque é o novo', function () {
    $outro = S::produtoComSaldo($this->local, 50);
    custoAndamento($outro, 8);
    $ordem = ordemAndamento($this, '10', '20');
    $linha = (int) DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
        ->where('t.mfg_parent_production_purchase_id', $ordem)->value('l.id');
    $trocar = fn (int $variacao, $q = 15) => $this->post("/manufacturing/production/{$ordem}/trocar-insumo", ['linha_id' => $linha, 'variation_id' => $variacao, 'quantidade' => $q], ANDAMENTO_AJAX);

    $trocar(EstoqueFixture::singleProduct(S::VIZINHA)->variationId())->assertJson(['success' => false]);
    $trocar($this->acabado->variationId())->assertJson(['success' => false]);
    $trocar($outro->variationId())->assertJson(['success' => true]);
    // 15 × 8 = 120, 12 por unidade.
    expect(retratoAndamento($ordem))->toBe(['pending', 10.0, 0.0, 15.0, 120.0])
        ->and((float) DB::table('purchase_lines')->where('transaction_id', $ordem)->value('purchase_price_inc_tax'))->toBe(12.0)
        ->and((int) DB::table('mfg_recipe_ingredients')->where('id', $this->ingrediente)->value('variation_id'))->toBe($this->insumo->variationId());

    $this->post("/manufacturing/production/{$ordem}/terminar-parte", ['quantidade' => 10], ANDAMENTO_AJAX)->assertJson(['success' => true]);
    expect([S::saldo($outro, $this->local), S::saldo($this->insumo, $this->local)])->toBe([35.0, 100.0]);
    $trocar($this->insumo->variationId())->assertJson(['success' => false]);
});

it('UC-EST-64 e 65 · com a regra desligada, ou na ordem de outra empresa, as rotas não existem', function () {
    $ordem = ordemAndamento($this, '10', '20');
    $chamar = function (int $quantas) use ($ordem): void { // quantidades diferentes: o clique repetido tem trava própria
        $this->post("/manufacturing/production/{$ordem}/terminar-parte", ['quantidade' => $quantas], ANDAMENTO_AJAX)->assertNotFound();
        $this->post("/manufacturing/production/{$ordem}/trocar-insumo", ['linha_id' => 1, 'variation_id' => 1, 'quantidade' => 1], ANDAMENTO_AJAX)->assertNotFound();
    };
    DB::table('transactions')->where('id', $ordem)->update(['business_id' => S::VIZINHA]);
    $chamar(1);
    DB::table('transactions')->where('id', $ordem)->update(['business_id' => S::BIZ]);
    app(RegrasDeSuprimentos::class)->definir(S::BIZ, 'andamento_da_ordem', false);
    $chamar(2);
});

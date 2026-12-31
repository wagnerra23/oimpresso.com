<?php

declare(strict_types=1);

// @covers-us US-PCAT-006

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Repair\Tests\Support\JobSheetFixtures as Fx;
use Tests\Support\EstoqueFixture;

/**
 * Isolamento entre empresas na vitrine pública (US-PCAT-006 · ADR 0093): o que ainda não tinha teste.
 *
 * Já tem dono e não se repete aqui: local de outra empresa (PublicCatalogueSecurityTest), produto na lista e no detalhe
 * (CatalogoPublicoSituacaoContratoTest), desconto (CatalogoPublicoDescontoContratoTest), QR (UC-CQR-03 e 08) e link da
 * vendedora (UC-VLOJ-561). O módulo não tem rota que grave dado de negócio, então não há caso de escrita.
 *
 * Tenant 98 contra a adversária 99 (ADR 0358). Lane: sells-pest (MySQL). Cada recusa tem o controle positivo ao lado.
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('business_locations')) {
        $this->markTestSkipped('Vitrine pública depende do schema MySQL do UltimatePOS.');
    }
    foreach (['98' => $this->seededTenant(), '99' => $this->seededSupportClientTenant()] as $qual => $empresa) {
        $this->biz[$qual] = (int) $empresa->id;
        $this->dono[$qual] = (int) $empresa->owner_id;
        $this->local[$qual] = EstoqueFixture::locationId((int) $empresa->id, '-PCISO');
        // Variação de um produto à venda no local da própria empresa.
        $this->peca[$qual] = Fx::peca((int) $empresa->id, (int) $empresa->owner_id, "__PCISO_PECA_{$qual}__");
        $this->produto[$qual] = (int) DB::table('variations')->where('id', $this->peca[$qual])->value('product_id');
        DB::table('product_locations')->insert(['product_id' => $this->produto[$qual], 'location_id' => $this->local[$qual]]);
    }
    $this->corpo = fn (string $url): string => (string) $this->get($url)->assertOk()->getContent();
});

it('ProductCatalogue · o menu da vitrine da 98 traz as categorias dela e nenhuma da 99', function () {
    foreach (['98', '99'] as $qual) {
        DB::table('categories')->insert(['name' => "__PCISO_CAT_{$qual}__", 'business_id' => $this->biz[$qual], 'parent_id' => 0, 'category_type' => 'product',
            'created_by' => $this->dono[$qual], 'created_at' => now(), 'updated_at' => now()]);
    }

    expect(($this->corpo)("/catalogue/{$this->biz['98']}/{$this->local['98']}"))->toContain('__PCISO_CAT_98__')->not->toContain('__PCISO_CAT_99__');
    expect(($this->corpo)("/catalogue/{$this->biz['99']}/{$this->local['99']}"))->toContain('__PCISO_CAT_99__')->not->toContain('__PCISO_CAT_98__');
});

it('ProductCatalogue · o detalhe com o local da 99 na URL da 98 dá 404, e com o local certo abre', function () {
    $url = "/show-catalogue/{$this->biz['98']}/{$this->produto['98']}?location_id=";

    expect(($this->corpo)($url.$this->local['98']))->toContain('__PCISO_PECA_98__');
    expect((string) $this->get($url.$this->local['99'])->assertNotFound()->getContent())->not->toContain('__PCISO_PECA_98__');
});

it('ProductCatalogue · o combo da 98 abre com as peças dela; com peça da 99 dentro dá 404, sem nome, código ou preço dela', function () {
    DB::table('variations')->where('id', $this->peca['99'])->update(['sub_sku' => 'PCISO-SKU-99', 'sell_price_inc_tax' => 98765]);
    $combo = Fx::peca($this->biz['98'], $this->dono['98'], '__PCISO_COMBO__');
    $produtoCombo = (int) DB::table('variations')->where('id', $combo)->value('product_id');
    DB::table('products')->where('id', $produtoCombo)->update(['type' => 'combo']);
    $url = "/show-catalogue/{$this->biz['98']}/{$produtoCombo}";
    $montar = fn (array $quais) => DB::table('variations')->where('id', $combo)->update(['combo_variations' => json_encode(array_map(fn (string $qual) => [
        'variation_id' => $this->peca[$qual], 'quantity' => 1,
        'unit_id' => (int) DB::table('products')->where('id', $this->produto[$qual])->value('unit_id'),
    ], $quais))]);

    $montar(['98']);
    expect(($this->corpo)($url))->toContain('__PCISO_COMBO__')->toContain('__PCISO_PECA_98__');

    // Vínculo forjado. A peça é lida só pelo id; quem barra é a unidade dela, procurada na empresa da URL (ProductUtil::getSubUnits).
    $montar(['98', '99']);
    expect((string) $this->get($url)->assertNotFound()->getContent())
        ->not->toContain('__PCISO_PECA_99__')->not->toContain('PCISO-SKU-99')->not->toContain('98765');
});

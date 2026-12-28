<?php

declare(strict_types=1);

// @covers-us US-VEST-020
// Cobre UC-VET-26 (resources/js/Pages/Vestuario/Etiquetas/Index.casos.md). Decisão [W] de 2026-12-24: "Sim, com o preço".

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\WithSeededTenant;

/** Empresa 98, vizinha 99 (ADR 0358). Nunca biz=4. */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Requer MySQL com o schema do UltimatePOS.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->vizinha = (int) $this->seededSupportClientTenant()->id;
    $this->matriz = EstoqueFixture::locationId($this->biz, '-ETQ1');
    $this->shopping = EstoqueFixture::locationId($this->biz, '-ETQ2');
    DB::table('business_locations')->where('business_id', $this->biz)->update(['selling_price_group_id' => null]);
    // A pessoa só enxerga a tabela que o papel dela libera, na venda e aqui.
    $this->tabela = function (int $biz, string $nome): int {
        $id = (int) DB::table('selling_price_groups')->insertGetId(['name' => $nome, 'business_id' => $biz, 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->user->givePermissionTo(\Spatie\Permission\Models\Permission::findOrCreate('selling_price_group.'.$id, 'web'));

        return $id;
    };
    $this->user = $this->usuarioComPermissoes(['vestuario.etiqueta.view', 'vestuario.etiqueta.create', 'access_all_locations'], \App\Business::find($this->biz));
    $this->actingAs($this->user);
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz, 'user.id' => $this->user->id]);
    $this->lojas = function (): array {
        $lojas = [];
        $this->get('/vestuario/etiquetas')->assertOk()->assertInertia(function ($p) use (&$lojas) {
            $lojas = $p->toArray()['props']['lojas'];
        });

        return $lojas;
    };
});

it('UC-VET-26 · a busca traz o preço de venda com imposto, e o da tabela da loja quando a loja tem uma', function () {
    $peca = EstoqueFixture::singleProduct($this->biz);
    $variacao = (int) DB::table('variations')->where('product_id', $peca->productId)->value('id');
    DB::table('variations')->where('id', $variacao)->update(['default_sell_price' => 70, 'sell_price_inc_tax' => 80]);
    $shopping = ($this->tabela)($this->biz, 'Shopping');
    DB::table('variation_group_prices')->insert(['variation_id' => $variacao, 'price_group_id' => $shopping, 'price_inc_tax' => 95, 'price_type' => 'fixed', 'created_at' => now(), 'updated_at' => now()]);
    $nome = (string) DB::table('products')->where('id', $peca->productId)->value('name');
    $busca = fn (array $extra) => collect($this->getJson('/products/list?'.http_build_query(['term' => $nome] + $extra), ['X-Requested-With' => 'XMLHttpRequest'])->assertOk()->json())->firstWhere('variation_id', $variacao);

    expect((float) $busca([])['selling_price'])->toBe(80.0)
        ->and((float) $busca(['price_group' => $shopping])['variation_group_price'])->toBe(95.0);
});

it('UC-VET-26 · a tela recebe cada loja com a sua tabela, e só pergunta a loja quando alguma tem tabela', function () {
    expect(($this->lojas)())->toBe([]);

    $daCasa = ($this->tabela)($this->biz, 'Shopping');
    DB::table('business_locations')->where('id', $this->shopping)->update(['selling_price_group_id' => $daCasa]);
    $lojas = collect(($this->lojas)());
    expect($lojas->firstWhere('id', $this->shopping)['tabela'])->toBe($daCasa)
        ->and($lojas->firstWhere('id', $this->matriz)['tabela'])->toBeNull();
});

it('UC-VET-26 · [T0] loja e tabela da empresa vizinha não aparecem', function () {
    $alheia = ($this->tabela)($this->vizinha, 'Da vizinha');
    $lojaAlheia = EstoqueFixture::locationId($this->vizinha, '-ETQ');
    DB::table('business_locations')->where('id', $lojaAlheia)->update(['selling_price_group_id' => $alheia]);
    DB::table('business_locations')->where('id', $this->matriz)->update(['selling_price_group_id' => $alheia]); // dado cruzado não vale
    DB::table('business_locations')->where('id', $this->shopping)->update(['selling_price_group_id' => ($this->tabela)($this->biz, 'Shopping')]);

    $lojas = collect(($this->lojas)());
    expect($lojas->pluck('id'))->not->toContain($lojaAlheia)
        ->and($lojas->firstWhere('id', $this->matriz)['tabela'])->toBeNull()
        ->and($lojas->pluck('tabela'))->not->toContain($alheia)
        ->and($lojas->firstWhere('id', $this->shopping)['tabela'])->not->toBeNull();
});

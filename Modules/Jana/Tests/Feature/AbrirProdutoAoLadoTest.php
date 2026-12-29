<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\Modulos\EncontrarAoLado;

uses(Tests\TestCase::class);

/**
 * Pedir no chat abre o produto ao lado (UC-JUNICA-31): pelo código ou pelo nome, e a ficha do produto
 * confere de novo. Passa pela etiqueta, como a ferramenta. Empresas fictícias 98 e 99 (ADR 0358).
 * Tabelas sintéticas: só no sqlite em memória.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    foreach (['products', 'variations', 'units', 'variation_location_details', 'stock_reservations'] as $t) {
        Schema::dropIfExists($t);
    }
    Schema::create('products', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('name');
        $t->string('sku')->nullable();
        $t->string('type')->default('single');
        $t->unsignedInteger('unit_id')->nullable();
        $t->boolean('enable_stock')->default(false);
        $t->decimal('alert_quantity', 22, 4)->nullable();
    });
    Schema::create('variations', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('product_id');
        $t->string('sub_sku')->nullable();
        $t->string('ean', 14)->nullable();
        $t->decimal('default_sell_price', 22, 4)->nullable();
        $t->decimal('default_purchase_price', 22, 4)->nullable();
        $t->softDeletes();
    });
    Schema::create('units', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->string('short_name');
    });
    Schema::create('variation_location_details', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('product_id');
        $t->unsignedInteger('variation_id');
        $t->unsignedInteger('location_id');
        $t->decimal('qty_available', 22, 4)->default(0);
    });
    $base = ['business_id' => 98, 'sku' => null, 'type' => 'single'];
    DB::table('products')->insert([
        ['id' => 1, 'name' => 'Banner lona', 'sku' => 'BAN-01'] + $base,
        ['id' => 2, 'name' => 'Banner lona fosca'] + $base,
        ['id' => 3, 'name' => 'Adesivo vinil'] + $base,
        ['id' => 4, 'name' => 'Banner lona', 'business_id' => 99] + $base,
        ['id' => 5, 'name' => 'Banner ilhós extra', 'type' => 'modifier'] + $base,
        ['id' => 6, 'name' => 'Placa ACM'] + $base,
    ]);
    DB::table('variations')->insert([
        ['id' => 1, 'product_id' => 1, 'sub_sku' => 'BAN-01', 'deleted_at' => null],
        ['id' => 2, 'product_id' => 6, 'sub_sku' => 'ACM-3MM', 'deleted_at' => null],
        ['id' => 3, 'product_id' => 3, 'sub_sku' => 'VIN-OLD', 'deleted_at' => '2026-12-01 10:00:00'],
        ['id' => 4, 'product_id' => 4, 'sub_sku' => 'OUTRA-01', 'deleted_at' => null],
    ]);
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (['products', 'variations', 'units', 'variation_location_details'] as $t) {
            Schema::dropIfExists($t);
        }
    }
});

/** Usuário 10 da empresa 98, só com as permissões dadas, em todos os locais. */
function aplUsuario(string ...$pode): User
{
    $u = new class extends User
    {
        /** @var list<string> */
        public array $pode = [];

        public function can($abilities, $arguments = [])
        {
            return in_array($abilities, $this->pode, true);
        }

        public function permitted_locations($business_id = null)
        {
            return 'all';
        }
    };
    $u->forceFill(['id' => 10, 'business_id' => 98]);
    $u->pode = $pode;

    return $u;
}

function aplAchar(string $pedido, User $u, int $empresa = 98): array
{
    return array_column(app(EncontrarAoLado::class)->procurar($u, $empresa, 'produto', $pedido), 'id');
}

it('UC-JUNICA-31: o código vem sozinho, com o título da ficha, e o nome igual também', function () {
    expect(app(EncontrarAoLado::class)->procurar(aplUsuario('product.view'), 98, 'produto', 'o produto BAN-01'))
        ->toBe([['tipo' => 'produto', 'id' => 1, 'titulo' => 'Banner lona']])
        // O código de uma variação.
        ->and(aplAchar('código ACM-3MM', aplUsuario('product.view')))->toBe([6])
        // Variação apagada não vale como código.
        ->and(aplAchar('VIN-OLD', aplUsuario('product.view')))->toBe([])
        // Nome igual, mesmo havendo outro que contém o nome.
        ->and(aplAchar('o produto Banner lona', aplUsuario('product.view')))->toBe([1]);
});

it('UC-JUNICA-31: parte do nome devolve a lista para a pessoa escolher, sem modificador', function () {
    expect(aplAchar('banner', aplUsuario('product.view')))->toBe([2, 1]);
});

it('UC-JUNICA-31 [T0]: outra empresa ou sem permissão não trazem o produto', function () {
    expect(aplAchar('OUTRA-01', aplUsuario('product.view')))->toBe([])
        ->and(aplAchar('Banner lona', aplUsuario('product.view'), 99))->toBe([])
        ->and(aplAchar('Banner lona', aplUsuario('customer.view')))->toBe([])
        ->and(aplAchar('a', aplUsuario('product.view')))->toBe([]);
});

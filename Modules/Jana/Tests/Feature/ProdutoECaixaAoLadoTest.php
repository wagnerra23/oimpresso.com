<?php

declare(strict_types=1);

use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Jana\Services\Modulos\FichasAoLado;

uses(Tests\TestCase::class);

/**
 * O produto e o caixa previsto ao lado da conversa da Jana (ADR 0501 · UC-JUNICA-19 e 20). Passa pela etiqueta,
 * como a rota. Empresas fictícias 98 e 99 (ADR 0358).
 */
const PEC_TABELAS = [
    'units' => ['business_id', 'short_name'],
    'products' => ['business_id', 'name', 'sku', 'unit_id', 'enable_stock', 'alert_quantity'],
    'variations' => ['product_id', 'default_sell_price', 'default_purchase_price', 'deleted_at'],
    'variation_location_details' => ['product_id', 'variation_id', 'location_id', 'qty_available'],
    'stock_reservations' => ['business_id', 'product_id', 'variation_id', 'location_id', 'qty_reserved', 'status'],
    'accounts' => ['business_id', 'name', 'deleted_at'],
    'fin_contas_bancarias' => ['business_id', 'account_id', 'saldo_cached', 'ativo_para_boleto', 'deleted_at'],
    'fin_categorias' => ['business_id', 'nome', 'deleted_at'],
    'fin_titulos' => ['business_id', 'numero', 'tipo', 'status', 'cliente_descricao', 'categoria_id', 'valor_aberto', 'vencimento', 'deleted_at'],
    'fin_titulo_baixas' => ['business_id', 'titulo_id', 'valor_baixa', 'data_baixa', 'meio_pagamento', 'estorno_de_id'],
];

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria tabelas sintéticas: só no sqlite em memória.');
    }
    $this->travelTo('2026-12-14 10:00:00');
    session()->flush();
    foreach (PEC_TABELAS as $tabela => $colunas) {
        Schema::dropIfExists($tabela);
        Schema::create($tabela, function ($t) use ($colunas) {
            $t->increments('id');
            foreach ($colunas as $c) {
                match (true) {
                    str_ends_with($c, '_id') || in_array($c, ['enable_stock', 'ativo_para_boleto'], true) => $t->unsignedInteger($c)->nullable(),
                    (bool) preg_match('/price|qty|quantity|saldo|valor/', $c) => $t->decimal($c, 22, 4)->nullable(),
                    default => $t->string($c)->nullable(),
                };
            }
        });
    }
    DB::table('units')->insert(['id' => 1, 'business_id' => 98, 'short_name' => 'm']);
    DB::table('products')->insert([
        ['id' => 1, 'business_id' => 98, 'name' => 'Lona fictícia', 'sku' => 'L1', 'unit_id' => 1, 'enable_stock' => 1, 'alert_quantity' => 15],
        ['id' => 2, 'business_id' => 99, 'name' => 'Da outra empresa', 'sku' => 'X1', 'unit_id' => 1, 'enable_stock' => 1, 'alert_quantity' => 1],
        ['id' => 3, 'business_id' => 98, 'name' => 'Instalação', 'sku' => 'S1', 'unit_id' => null, 'enable_stock' => 0, 'alert_quantity' => null],
    ]);
    DB::table('variations')->insert([
        ['id' => 1, 'product_id' => 1, 'default_sell_price' => 30, 'default_purchase_price' => 10, 'deleted_at' => null],
        ['id' => 2, 'product_id' => 1, 'default_sell_price' => 40, 'default_purchase_price' => 10, 'deleted_at' => null],
        ['id' => 3, 'product_id' => 1, 'default_sell_price' => 999, 'default_purchase_price' => 999, 'deleted_at' => '2026-01-01'],
    ]);
    // Local 1 é o da pessoa; o local 2 e a variação apagada não entram na soma dela.
    DB::table('variation_location_details')->insert([
        ['product_id' => 1, 'variation_id' => 1, 'location_id' => 1, 'qty_available' => 4.5],
        ['product_id' => 1, 'variation_id' => 2, 'location_id' => 1, 'qty_available' => 2],
        ['product_id' => 1, 'variation_id' => 1, 'location_id' => 2, 'qty_available' => 100],
        ['product_id' => 1, 'variation_id' => 3, 'location_id' => 1, 'qty_available' => 100],
    ]);
    DB::table('stock_reservations')->insert([
        ['business_id' => 98, 'product_id' => 1, 'variation_id' => 1, 'location_id' => 1, 'qty_reserved' => 3, 'status' => 'active'],
        ['business_id' => 98, 'product_id' => 1, 'variation_id' => 1, 'location_id' => 1, 'qty_reserved' => 50, 'status' => 'released'],
        ['business_id' => 98, 'product_id' => 1, 'variation_id' => 1, 'location_id' => 2, 'qty_reserved' => 50, 'status' => 'active'],
    ]);
    DB::table('accounts')->insert(['id' => 1, 'business_id' => 98, 'name' => 'Conta fictícia']);
    DB::table('fin_contas_bancarias')->insert(['business_id' => 98, 'account_id' => 1, 'saldo_cached' => 100, 'ativo_para_boleto' => 1]);
    foreach ([[98, 'receber', 30, '2026-12-14'], [98, 'pagar', 120, '2026-12-17'], [98, 'receber', 50, '2026-12-21'],
        [98, 'pagar', 500, '2026-12-22'], [99, 'pagar', 9999, '2026-12-15']] as [$empresa, $tipo, $valor, $vence]) {
        DB::table('fin_titulos')->insert(['business_id' => $empresa, 'tipo' => $tipo, 'status' => 'aberto', 'valor_aberto' => $valor, 'vencimento' => $vence]);
    }
});

afterEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        foreach (array_keys(PEC_TABELAS) as $t) {
            Schema::dropIfExists($t);
        }
    }
});

/** Usuário da empresa 98, só com as permissões dadas e o local 1. */
function pecUsuario(string ...$pode): User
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
            return [1];
        }
    };
    $u->forceFill(['id' => 10, 'business_id' => 98]);
    $u->pode = $pode;

    return $u;
}

function pecAbrir(string $tipo, int $id, User $u, int $empresa = 98): ?array
{
    return app(FichasAoLado::class)->abrir($u, $empresa, $tipo, $id)?->paraTela();
}

function pecCampos(?array $ficha): array
{
    return array_column($ficha['campos'] ?? [], 'valor', 'chave');
}

it('UC-JUNICA-19 [T0]: o produto mostra o saldo dos locais da pessoa; preço e custo só com a permissão de cada um', function () {
    $basico = ['codigo' => 'L1', 'estoque' => '6,5 m', 'minimo' => '15 m', 'reservado' => '3 m'];

    expect(pecCampos(pecAbrir('produto', 1, pecUsuario('product.view'))))->toBe($basico)
        ->and(pecCampos(pecAbrir('produto', 1, pecUsuario('product.view', 'access_default_selling_price'))))
        ->toBe($basico + ['preco' => 'de '.\App\Contracts\Jana\Ficha::reais(30).' a '.\App\Contracts\Jana\Ficha::reais(40)])
        ->and(pecCampos(pecAbrir('produto', 1, pecUsuario('product.view', 'view_purchase_price'))))
        ->toBe($basico + ['custo' => \App\Contracts\Jana\Ficha::reais(10)])
        ->and(pecAbrir('produto', 1, pecUsuario('product.view'))['href'])->toBe('/products?ver=1')
        ->and(pecCampos(pecAbrir('produto', 3, pecUsuario('product.view')))['estoque'])->toBe('Não controla estoque');
});

it('UC-JUNICA-19 [T0]: produto de outra empresa ou sem permissão dão a mesma resposta', function () {
    expect(pecAbrir('produto', 2, pecUsuario('product.view')))->toBeNull()
        ->and(pecAbrir('produto', 1, pecUsuario('product.view'), 99))->toBeNull()
        ->and(pecAbrir('produto', 1, pecUsuario('sell.view')))->toBeNull();
});

it('UC-JUNICA-20 [T0]: a semana soma 7 dias da empresa e aponta o dia mais apertado', function () {
    $f = pecAbrir('caixa', 7, pecUsuario('financeiro.dashboard.view'));
    $reais = fn (float $v) => \App\Contracts\Jana\Ficha::reais($v);

    // À mão: 100 + 30 = 130 hoje; −120 em 17/12 = 10; +50 em 21/12 = 60. O de 22/12 fica fora.
    expect($f['titulo'])->toBe('Caixa da semana')
        ->and(pecCampos($f))->toBe(['saldo' => $reais(100), 'entra' => $reais(80), 'sai' => $reais(120),
            'pior_dia' => '17/12, com '.$reais(10), 'fim' => $reais(60),
            'a_receber' => $reais(80), 'a_pagar' => $reais(620)]) // tudo o que está em aberto, não só a semana (US-FIN-102)
        ->and(array_column($f['serie'], 'rotulo'))->toBe(['14/12', '15/12', '16/12', '17/12', '18/12', '19/12', '20/12', '21/12'])
        ->and(array_column($f['serie'], 'valor'))->toEqual([130, 130, 130, 10, 10, 10, 10, 60])
        ->and(pecAbrir('caixa', 7, pecUsuario('product.view')))->toBeNull();
});

it('UC-JUNICA-20: o sinal de menos vem antes do cifrão, e quase zero não vira menos zero', function () {
    expect(\App\Contracts\Jana\Ficha::reais(-20))->toStartWith('-R$ ')
        ->and(\App\Contracts\Jana\Ficha::reais(-0.001))->toStartWith('R$ 0');
});

it('UC-JUNICA-20: sem saldo de banco informado, não inventa saldo nem pior dia', function () {
    DB::table('fin_contas_bancarias')->update(['saldo_cached' => null]);
    $f = pecAbrir('caixa', 7, pecUsuario('financeiro.dashboard.view'));

    expect(array_keys(pecCampos($f)))->toBe(['saldo', 'entra', 'sai', 'a_receber', 'a_pagar'])
        ->and(pecCampos($f)['saldo'])->toBe('Nenhuma conta com saldo informado')
        ->and($f['serie'])->toBe([]);
});

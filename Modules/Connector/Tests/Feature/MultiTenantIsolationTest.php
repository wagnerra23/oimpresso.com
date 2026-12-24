<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\TokenPassport;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Tier 0 (ADR 0093) — leitura da API com token Passport de verdade, 98 × 99 (ADR 0358).
 *
 * Contrato: o token de uma empresa lê só o que é dela. O registro da outra não vem na lista, não vem
 * pelo id e não vem num pedido que mistura os dois ids; o da própria vem nos três. Cada caso roda nos
 * dois sentidos, para que uma empresa fixa no código também reprove.
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Requer schema MySQL UltimatePOS (ADR 0358).');
    }
    $permissoes = ['customer.view', 'supplier.view', 'sell.view', 'direct_sell.view', 'access_all_locations'];
    $this->usuarios = [
        98 => $this->usuarioComPermissoes($permissoes),
        99 => $this->usuarioComPermissoes($permissoes, $this->seededSupportClientTenant()),
    ];
    expect([$this->usuarios[98]->business_id, $this->usuarios[99]->business_id])->toEqual([98, 99]);
});

/** Um registro do recurso na empresa. */
function registroDaApi(string $recurso, int $biz, int $usuario): int
{
    $base = ['business_id' => $biz, 'created_at' => now(), 'updated_at' => now()];
    $nome = $base + ['name' => 'Isolamento '.$biz];
    $dono = ['created_by' => $usuario];
    $local = fn (): int => EstoqueFixture::locationId($biz, '-ISO');
    $criar = fn (string $tabela, array $dados): int => (int) DB::table($tabela)->insertGetId($dados);

    return match ($recurso) {
        'contato' => $criar('contacts', $nome + $dono + ['type' => 'customer', 'mobile' => '', 'contact_id' => 'ISO'.uniqid()]),
        'produto' => EstoqueFixture::singleProduct($biz, false)->productId,
        'variacao' => EstoqueFixture::singleProduct($biz, false)->variationId(),
        'venda', 'despesa' => $criar('transactions', $base + $dono + [
            'location_id' => $local(), 'type' => $recurso === 'venda' ? 'sell' : 'expense', 'status' => 'final',
            'payment_status' => 'due', 'transaction_date' => now(), 'essentials_duration' => 0,
            'contact_id' => registroDaApi('contato', $biz, $usuario),
        ]),
        'usuario' => $usuario,
        'conta' => $criar('accounts', $nome + $dono + ['account_number' => 'ISO'.$biz]),
        'categoria' => $criar('categories', $nome + $dono + ['parent_id' => 0, 'category_type' => 'product']),
        'marca' => $criar('brands', $nome + $dono),
        'unidade' => $criar('units', $base + $dono + ['actual_name' => 'Isolamento', 'short_name' => 'ISO', 'allow_decimal' => 0]),
        'imposto' => $criar('tax_rates', $nome + $dono + ['amount' => 10, 'for_tax_group' => 0]),
        'mesa' => $criar('res_tables', $nome + $dono + ['location_id' => $local()]),
        'tipo de serviço' => $criar('types_of_services', $nome),
        'categoria de despesa' => $criar('expense_categories', $nome),
        'grupo de preço' => $criar('selling_price_groups', $nome),
        'local' => $local(),
        'caixa' => $criar('cash_registers', $base + ['user_id' => $usuario, 'location_id' => $local(), 'status' => 'open']),
    };
}

/** Ids que a API devolveu, entre os dois do teste. */
function idsDevolvidos(object $teste, string $token, string $uri, array $meus): array
{
    $r = TokenPassport::json($teste, $token, 'GET', '/connector/api/'.$uri);
    expect($r->getStatusCode())->toBe(200, $uri);

    // A variação sai como `variation_id`; os demais recursos, como `id`.
    $vieram = array_map(fn (array $l) => $l['id'] ?? $l['variation_id'], $r->json('data'));

    return array_values(array_intersect($meus, $vieram));
}

dataset('recursos_da_api', [
    'contatos' => ['contato', 'contactapi?per_page=-1', 'contactapi/%s'],
    'contatos (new_contactapi)' => ['contato', 'new_contactapi?per_page=-1', 'new_contactapi?per_page=-1&contact_ids=%s'],
    'produtos' => ['produto', 'product?per_page=-1', 'product/%s'],
    'produtos (new_product)' => ['produto', 'new_product?per_page=-1', 'new_product?per_page=-1&product_ids=%s'],
    'variações' => ['variacao', 'variation?per_page=-1', 'variation/%s?per_page=-1'],
    'vendas' => ['venda', 'sell?per_page=-1', 'sell/%s'],
    'vendas (new_sell)' => ['venda', 'new_sell?per_page=-1', 'new_sell?per_page=-1&sell_ids=%s'],
    'despesas' => ['despesa', 'expense?per_page=-1', 'expense/%s'],
    'usuários' => ['usuario', 'user', 'user/%s'],
    'categorias' => ['categoria', 'taxonomy', 'taxonomy/%s'],
    'marcas' => ['marca', 'brand', 'brand/%s'],
    'unidades' => ['unidade', 'unit', 'unit/%s'],
    'impostos' => ['imposto', 'tax', 'tax/%s'],
    'mesas' => ['mesa', 'table', 'table/%s'],
    'tipos de serviço' => ['tipo de serviço', 'types-of-service', 'types-of-service/%s'],
    'locais' => ['local', 'business-location', 'business-location/%s'],
    'caixas' => ['caixa', 'cash-register?per_page=-1', 'cash-register/%s'],
    // Sem rota de busca por id:
    'contas' => ['conta', 'payment-accounts', null],
    'categorias de despesa' => ['categoria de despesa', 'expense-categories', null],
    'grupos de preço' => ['grupo de preço', 'selling-price-group', null],
]);

it('token lê só o da própria empresa, na lista e pelo id', function (string $recurso, string $lista, ?string $porId) {
    $ids = array_map(fn ($u) => registroDaApi($recurso, (int) $u->business_id, (int) $u->id), $this->usuarios);

    foreach ([98 => 99, 99 => 98] as $minha => $outra) {
        $token = TokenPassport::emitir($this->usuarios[$minha]);
        $ler = fn (string $uri): array => idsDevolvidos($this, $token, $uri, array_values($ids));

        expect($ler($lista))->toBe([$ids[$minha]], "lista com token da {$minha}");
        if ($porId !== null) {
            expect($ler(sprintf($porId, $ids[$minha])))->toBe([$ids[$minha]], "o próprio, com token da {$minha}");
            expect($ler(sprintf($porId, $ids[$outra])))->toBe([], "o da {$outra}, com token da {$minha}");
            expect($ler(sprintf($porId, implode(',', $ids))))->toBe([$ids[$minha]], "os dois ids, com token da {$minha}");
        }
    }
})->with('recursos_da_api');

it('business-details devolve a empresa do token, mesmo pedindo outra', function () {
    foreach ([98 => 99, 99 => 98] as $minha => $outra) {
        $token = TokenPassport::emitir($this->usuarios[$minha]);
        $meuLocal = EstoqueFixture::locationId($minha, '-ISO');
        $deFora = EstoqueFixture::locationId($outra, '-ISO');

        $r = TokenPassport::json($this, $token, 'GET', "/connector/api/business-details?business_id={$outra}&id={$outra}");

        $r->assertOk()->assertJsonPath('data.id', $minha);
        $locais = array_column($r->json('data.locations'), 'id');
        expect(in_array($meuLocal, $locais, true))->toBeTrue("local próprio da {$minha}");
        expect(in_array($deFora, $locais, true))->toBeFalse("local da {$outra} com token da {$minha}");
    }
});

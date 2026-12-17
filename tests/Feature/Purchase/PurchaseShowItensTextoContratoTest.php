<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * UC-PURSHW-14 `[T0]` `[V0]` — o item da compra importada do Delphi cujo produto não existe mais
 * aparece no detalhe como texto e entra no subtotal; o total da nota segue o do banco.
 *
 * Decisão [W] 2026-12-15 (2A): o item sem produto fica só como texto em `itens_historico_texto`.
 * Sem esta leitura, a tabela de itens da compra somava menos que o total gravado da nota.
 *
 * Números à mão (dois caminhos, REGRA MESTRE):
 *   PS2       3 × 12,50  = 37,50
 *   Parafuso  2 × 0,335  =  0,67
 *   soma                 = 38,17  → net_total sobe 38,17; final_total segue 1234,56 (o do banco).
 * O segundo caminho é o antes → depois: a mesma compra lida sem e com os itens.
 *
 * O item é semeado por INSERT (quem grava é o importador, com teste Python próprio). Tenant 98
 * (ADR 0358). Exemplo fictício.
 *
 * @covers-uc UC-PURSHW-14
 * @covers-uc UC-PURSHW-15
 *
 * @see app/Http/Controllers/PurchaseController.php::itensSoTextoDaCompra
 * @see resources/js/Pages/Purchase/Show.casos.md (UC-PURSHW-14)
 */
uses(DatabaseTransactions::class);

const PURTXT_TENANT = 98;
const PURTXT_TOTAL_GRAVADO = 1234.56;

function purtxtCriarCompra(int $businessId, int $locationId, int $userId): int
{
    $agora = now();

    return DB::table('transactions')->insertGetId([
        'business_id' => $businessId,
        'location_id' => $locationId,
        'created_by' => $userId,
        'type' => 'purchase',
        'status' => 'received',
        'payment_status' => 'due',
        'ref_no' => 'CT-PURTXT-' . uniqid(),
        'transaction_date' => $agora,
        'total_before_tax' => PURTXT_TOTAL_GRAVADO,
        'final_total' => PURTXT_TOTAL_GRAVADO,
        'tax_amount' => 0,
        'discount_amount' => 0,
        'essentials_duration' => 0,
        'created_at' => $agora,
        'updated_at' => $agora,
    ]);
}

function purtxtSemear(int $businessId, int $compraId, string $legado, ?string $codigo, string $descricao, float $qtd, float $valor): void
{
    DB::table('itens_historico_texto')->insert([
        'business_id' => $businessId, 'transaction_id' => $compraId, 'legacy_codigo' => $legado,
        'codigo_produto' => $codigo, 'descricao' => $descricao, 'quantidade' => $qtd, 'unidade' => 'UN',
        'valor_unitario' => $valor, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: exige schema MySQL UltimatePOS (ADR 0062).');
    }
    foreach (['transactions', 'business', 'business_locations', 'invoice_schemes', 'invoice_layouts', 'itens_historico_texto'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Schema ausente ({$t}).");
        }
    }
    if (! \App\Business::find(PURTXT_TENANT)) {
        $this->markTestSkipped('Lane sem tenant 98 semeado (ADR 0358).');
    }

    $schemeId = DB::table('invoice_schemes')->value('id')
        ?: DB::table('invoice_schemes')->insertGetId([
            'business_id' => PURTXT_TENANT, 'name' => 'CT Scheme', 'scheme_type' => 'blank',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    $layoutId = DB::table('invoice_layouts')->value('id')
        ?: DB::table('invoice_layouts')->insertGetId([
            'business_id' => PURTXT_TENANT, 'name' => 'CT Layout',
            'created_at' => now(), 'updated_at' => now(),
        ]);

    $this->location = DB::table('business_locations')->insertGetId([
        'business_id' => PURTXT_TENANT, 'name' => 'CT Filial Itens Texto',
        'location_id' => strtoupper(substr(md5('purtxt' . microtime()), 0, 8)),
        'country' => 'BR', 'state' => 'SC', 'city' => 'CT City', 'zip_code' => '00000000',
        'invoice_scheme_id' => $schemeId, 'invoice_layout_id' => $layoutId, 'is_active' => 1,
        'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->user = \App\User::factory()->create([
        'business_id' => PURTXT_TENANT,
        'username' => 'ct_purtxt_' . uniqid(),
        'user_type' => 'user',
        'allow_login' => 1,
    ]);
    Permission::firstOrCreate(['name' => 'purchase.view', 'guard_name' => 'web']);
    $this->user->givePermissionTo('purchase.view');

    $this->compraId = purtxtCriarCompra(PURTXT_TENANT, $this->location, $this->user->id);

    $this->abrir = fn () => $this->actingAs($this->user)
        ->withSession(['user' => ['business_id' => PURTXT_TENANT, 'id' => $this->user->id]])
        ->withHeaders([
            'X-Inertia' => 'true',
            'X-Inertia-Version' => file_exists(public_path('build-inertia/manifest.json'))
                ? md5_file(public_path('build-inertia/manifest.json'))
                : '1',
        ])
        ->get("/purchases/{$this->compraId}")
        ->assertStatus(200)
        ->json('props.purchase');
});

it('UC-PURSHW-14 · o item só texto aparece no detalhe e entra no subtotal; o total segue o do banco', function () {
    // Antes: sem item em texto.
    $antes = ($this->abrir)();
    expect($antes['itens_texto'])->toBe([]);
    expect((float) $antes['itens_texto_total'])->toBe(0.0);

    purtxtSemear(PURTXT_TENANT, $this->compraId, 'NFP-1', 'PS2', 'Placa PS 2mm', 3, 12.5);
    purtxtSemear(PURTXT_TENANT, $this->compraId, 'NFP-2', null, 'Parafuso', 2, 0.335);

    // Depois.
    $depois = ($this->abrir)();
    $itens = $depois['itens_texto'];

    expect($itens)->toHaveCount(2);
    expect([$itens[0]['codigo'], $itens[0]['descricao'], (float) $itens[0]['quantidade'], $itens[0]['unidade'], (float) $itens[0]['valor_unitario'], (float) $itens[0]['subtotal']])
        ->toBe(['PS2', 'Placa PS 2mm', 3.0, 'UN', 12.5, 37.5]);
    expect([$itens[1]['codigo'], $itens[1]['descricao'], (float) $itens[1]['subtotal']])
        ->toBe([null, 'Parafuso', 0.67]);
    expect(round((float) $depois['itens_texto_total'], 2))->toBe(38.17);

    // O subtotal sobe exatamente a soma dos itens em texto.
    expect(round((float) $depois['net_total'] - (float) $antes['net_total'], 2))->toBe(38.17);

    // O total da nota não muda: segue o do banco (UC-PURSHW-05).
    expect((float) $antes['final_total'])->toBe(PURTXT_TOTAL_GRAVADO);
    expect((float) $depois['final_total'])->toBe(PURTXT_TOTAL_GRAVADO);

    // O item em texto não vira linha de compra.
    expect($depois['purchase_lines'])->toBe([]);
});

it('UC-PURSHW-14 · o item só texto de outra empresa não aparece nem entra na soma (Tier 0)', function () {
    $outroBiz = DB::table('business')->where('id', '!=', PURTXT_TENANT)->value('id');
    if ($outroBiz === null) {
        $this->markTestSkipped('DB só tem 1 business — sem par cross-tenant.');
    }

    // Controle positivo: o item da própria empresa aparece (sem ele, a lista vazia abaixo passaria por vácuo).
    purtxtSemear(PURTXT_TENANT, $this->compraId, 'NFP-1', 'PS2', 'Placa PS 2mm', 3, 12.5);
    // O de outra empresa aponta para a MESMA compra.
    purtxtSemear((int) $outroBiz, $this->compraId, 'NFP-X', 'XX9', 'Item de outra empresa', 100, 99);

    $p = ($this->abrir)();

    expect(array_column($p['itens_texto'], 'descricao'))->toBe(['Placa PS 2mm']);
    expect(round((float) $p['itens_texto_total'], 2))->toBe(37.5);
});

/*
 * UC-PURSHW-15 `[V0]` — compra sem alíquota mostra o imposto da nota e as despesas adicionais.
 *
 * Decisões 2 e 3 de memory/decisions/proposals/2026-12-16-compra-importada-impostos-no-total-decisao-w.md.
 *
 * Números à mão (dois caminhos, REGRA MESTRE): imposto 100,00 + outras despesas 30,00 aparecem como
 * linhas; o total da nota segue 1234,56 (o do banco, UC-PURSHW-05). O segundo caminho é o antes →
 * depois: a mesma compra lida sem e com os valores gravados.
 */
it('UC-PURSHW-15 · compra sem alíquota mostra "Impostos da nota" e as despesas adicionais; o total segue o do banco', function () {
    $antes = ($this->abrir)();
    expect($antes['tax_breakdown'])->toBe([]);
    expect($antes['additional_expenses'])->toBe([]);

    DB::table('transactions')->where('id', $this->compraId)->update([
        'tax_id' => null, 'tax_amount' => 100,
        'additional_expense_key_1' => 'Outras despesas', 'additional_expense_value_1' => 30,
        // Posição com valor e sem nome: aparece com nome genérico.
        'additional_expense_key_2' => null, 'additional_expense_value_2' => 5.5,
    ]);

    $depois = ($this->abrir)();
    expect(array_map(fn ($t) => [$t['name'], (float) $t['amount']], $depois['tax_breakdown']))
        ->toBe([['Impostos da nota', 100.0]]);
    expect(array_map(fn ($d) => [$d['name'], (float) $d['amount']], $depois['additional_expenses']))
        ->toBe([['Outras despesas', 30.0], ['Despesa adicional', 5.5]]);

    expect((float) $antes['final_total'])->toBe(PURTXT_TOTAL_GRAVADO);
    expect((float) $depois['final_total'])->toBe(PURTXT_TOTAL_GRAVADO);
});

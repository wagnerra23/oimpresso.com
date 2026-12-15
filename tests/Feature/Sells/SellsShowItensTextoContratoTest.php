<?php

declare(strict_types=1);
// Cobre UC-VSHOW-28 (resources/js/Pages/Sells/Show.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * Decisão [W] 2026-12-15 (2A): o item de venda importada do Delphi cujo produto não existe mais fica
 * só como texto em `itens_historico_texto` e aparece no detalhe da venda, sem link para produto.
 * Proposta: memory/decisions/proposals/2026-12-14-mesmo-produto-repetido-na-venda-decisao-w.md.
 *
 * O item é semeado por INSERT (quem grava é o importador, com teste Python próprio). Aqui só se
 * prova a leitura. Tenant 98 (ADR 0358). Exemplo fictício.
 */
uses(DatabaseTransactions::class, \Tests\Support\WithSeededTenant::class);

function itensTextoShowGet(object $test, int $saleId)
{
    $manifest = public_path('build-inertia/manifest.json');

    return $test->withHeaders([
        'X-Inertia' => 'true',
        'X-Inertia-Version' => file_exists($manifest) ? md5_file($manifest) : '1',
        'X-Inertia-Partial-Component' => 'Sells/Show',
        'X-Inertia-Partial-Data' => 'detail',
    ])->get("/sells/{$saleId}");
}

function itensTextoSemear(int $bizId, int $saleId, string $legado, string $descricao): void
{
    DB::table('itens_historico_texto')->insert([
        'business_id' => $bizId, 'transaction_id' => $saleId, 'legacy_codigo' => $legado,
        'codigo_produto' => 'PS2', 'descricao' => $descricao, 'quantidade' => 3, 'unidade' => 'UN',
        'valor_unitario' => 12.5, 'created_at' => now(), 'updated_at' => now(),
    ]);
}

beforeEach(function () {
    if (! EstoqueFixture::schemaReady() || ! Schema::hasTable('itens_historico_texto')) {
        $this->markTestSkipped('Schema UltimatePOS/itens_historico_texto ausente — roda na lane MySQL.');
    }

    $this->bizId = EstoqueFixture::businessId();
    $biz = \App\Business::findOrFail($this->bizId);
    $this->user = $this->usuarioComPermissoes(['sell.view'], $biz);
    $this->actingAs($this->user);
    session(['user.business_id' => $this->bizId, 'user.id' => $this->user->id]);

    $produto = EstoqueFixture::singleProduct($this->bizId);
    $venda = EstoqueFixture::saleWithLine($produto, 0, EstoqueFixture::locationId($this->bizId), 2.0, 50.0);
    $this->saleId = $venda['transaction_id'];
});

it('UC-VSHOW-28 · o item só texto aparece no detalhe da venda, ao lado dos itens normais', function () {
    // Controle: sem item em texto, a lista chega vazia e o item normal segue lá.
    $antes = json_decode(itensTextoShowGet($this, $this->saleId)->assertStatus(200)->getContent(), true);
    expect($antes['props']['detail']['itens_texto'])->toBe([]);
    expect($antes['props']['detail']['lines'])->toHaveCount(1);

    itensTextoSemear($this->bizId, $this->saleId, 'VP-9', 'Placa PS 2mm');

    $page = json_decode(itensTextoShowGet($this, $this->saleId)->assertStatus(200)->getContent(), true);
    $itens = $page['props']['detail']['itens_texto'];

    expect($itens)->toHaveCount(1);
    // O JSON escreve 3.0 como 3: compara a quantidade como número decimal.
    expect([$itens[0]['codigo'], $itens[0]['descricao'], (float) $itens[0]['quantidade'], $itens[0]['unidade'], $itens[0]['valor_unitario']])
        ->toBe(['PS2', 'Placa PS 2mm', 3.0, 'UN', 12.5]);
    // O item em texto não vira linha de venda.
    expect($page['props']['detail']['lines'])->toHaveCount(1);
});

it('UC-VSHOW-28 · o item só texto de outra empresa não aparece na venda (Tier 0)', function () {
    $outroBizId = EstoqueFixture::secondBusinessId();
    if ($outroBizId === null) {
        $this->markTestSkipped('DB só tem 1 business — sem par cross-tenant.');
    }

    // Linha de outra empresa apontando para o MESMO transaction_id desta venda.
    itensTextoSemear($outroBizId, $this->saleId, 'VP-ALHEIO', 'Item Alheio');
    itensTextoSemear($this->bizId, $this->saleId, 'VP-9', 'Placa PS 2mm');

    $corpo = itensTextoShowGet($this, $this->saleId)->assertStatus(200)->getContent();
    $itens = json_decode($corpo, true)['props']['detail']['itens_texto'];

    expect(array_column($itens, 'descricao'))->toBe(['Placa PS 2mm']);
    expect($corpo)->not->toContain('Item Alheio');
});

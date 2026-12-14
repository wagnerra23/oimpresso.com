<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\Support\EstoqueFixture;

/**
 * Campos do cadastro de produto para receber os dados do Delphi: tipo do item, códigos anteriores e
 * "a conferir". Âncora: as regras 1, 2, 4 e 5 de
 * memory/decisions/proposals/2026-12-14-migracao-delphi-produtos-e-compras-decisao-w.md.
 *
 * Nenhum código lê os campos ainda, então o teste prova o banco: padrões e unicidade.
 * Tenant semeado do CI (ADR 0358). Nunca biz=4. Roda só em MySQL.
 */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/seed ausente — roda na lane MySQL.');
    }
    $this->biz = EstoqueFixture::businessId();
    $this->lona = EstoqueFixture::singleProduct($this->biz)->productId;
    $this->vinil = EstoqueFixture::singleProduct($this->biz)->productId;

    $this->codigoAnterior = fn (int $produto, string $codigo) => DB::table('product_codigos_anteriores')->insert([
        'business_id' => $this->biz, 'product_id' => $produto, 'codigo' => $codigo,
        'trocado_em' => '2025-03-10 00:00:00', 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->aConferir = fn (int $produto, string $motivo) => DB::table('product_conferencias')->insert([
        'business_id' => $this->biz, 'product_id' => $produto, 'motivo' => $motivo,
        'created_at' => now(), 'updated_at' => now(),
    ]);
});

it('produto sem tipo informado continua valendo: tipo_item nasce vazio', function () {
    expect(DB::table('products')->where('id', $this->lona)->value('tipo_item'))->toBeNull();

    DB::table('products')->where('id', $this->lona)->update(['tipo_item' => 'materia_prima']);
    expect(DB::table('products')->where('id', $this->lona)->value('tipo_item'))->toBe('materia_prima');
});

it('guarda o nome e o modelo que vieram do Delphi, mesmo fora da lista de 8 modelos', function () {
    DB::table('products')->where('id', $this->lona)->update([
        'tipo_item' => 'uso_consumo', 'tipo_origem_nome' => 'MANUTENÇÃO', 'tipo_origem_modelo' => 'BEMDECONSUMO',
    ]);

    $lona = DB::table('products')->where('id', $this->lona)->first();
    expect([$lona->tipo_item, $lona->tipo_origem_nome, $lona->tipo_origem_modelo])
        ->toBe(['uso_consumo', 'MANUTENÇÃO', 'BEMDECONSUMO']);

    $vinil = DB::table('products')->where('id', $this->vinil)->first();
    expect([$vinil->tipo_origem_nome, $vinil->tipo_origem_modelo])->toBe([null, null]);
});

it('um produto guarda mais de um código anterior, mas não o mesmo duas vezes', function () {
    ($this->codigoAnterior)($this->lona, 'LN10');
    ($this->codigoAnterior)($this->lona, 'LN-10');
    expect(DB::table('product_codigos_anteriores')->where('business_id', $this->biz)
        ->where('product_id', $this->lona)->count())->toBe(2);

    expect(fn () => ($this->codigoAnterior)($this->lona, 'LN10'))->toThrow(QueryException::class);
});

it('o mesmo código antigo pode ter sido de dois produtos', function () {
    ($this->codigoAnterior)($this->lona, 'LN10');
    ($this->codigoAnterior)($this->vinil, 'LN10');

    expect(DB::table('product_codigos_anteriores')->where('business_id', $this->biz)
        ->where('codigo', 'LN10')->count())->toBe(2);
});

it('o produto pode ter vários avisos a conferir, um por motivo, que nascem sem conferência', function () {
    ($this->aConferir)($this->lona, 'sem_ncm');
    ($this->aConferir)($this->lona, 'formula_sem_composicao');

    $avisos = DB::table('product_conferencias')->where('business_id', $this->biz)
        ->where('product_id', $this->lona)->get();
    expect($avisos)->toHaveCount(2);
    expect($avisos->pluck('conferido_em')->filter()->all())->toBe([]);

    expect(fn () => ($this->aConferir)($this->lona, 'sem_ncm'))->toThrow(QueryException::class);
});

it('rodar a migration de novo não falha nem apaga nada', function () {
    ($this->codigoAnterior)($this->lona, 'LN10');

    (require database_path('migrations/2026_12_17_120000_add_campos_da_migracao_delphi_to_products.php'))->up();

    expect(Schema::hasColumn('products', 'tipo_item'))->toBeTrue();
    expect(DB::table('product_codigos_anteriores')->where('product_id', $this->lona)->count())->toBe(1);
});

<?php
// @covers-us US-COMVIS-008

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\ProdutosDoFaturamento;
use Tests\Support\WithSeededTenant;

/**
 * comunicacao-visual:preparar-faturamento — os dois produtos do core que o OsViraVenda procura pelo SKU.
 *
 * Âncora: BRIEFING ComunicacaoVisual §"Antes de ligar o faturamento" + OsViraVenda (desenho aprovado pelo
 * [W] 2026-12-06: material em NF-e, instalação em NFS-e, produto sem estoque) + D-NATUREZA ([W] 2026-10-06:
 * "o contador, por produto, com fonte registrada; a Jana nunca decide").
 * Contratos: Index.casos.md UC-CVFATP-01..03.
 *
 * Nenhum valor: os produtos nascem com os cinco preços zerados (a venda leva o valor do orçamento aceito).
 * SKU único por run para nunca colidir com dado da base. Tenant 98 contra 99 (ADR 0358). Nunca biz=4.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('products')) {
        $this->markTestSkipped('Requer MySQL com o núcleo de produto migrado.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->outra = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }
    $this->skuMat = 'CVMATP-'.strtoupper(bin2hex(random_bytes(3)));
    $this->skuSrv = 'CVSRVP-'.strtoupper(bin2hex(random_bytes(3)));
    config([
        'comunicacao-visual.faturamento.sku_material' => $this->skuMat,
        'comunicacao-visual.faturamento.sku_servico' => $this->skuSrv,
    ]);
    $this->produto = fn (int $biz, string $sku) => DB::table('products')->where('business_id', $biz)->where('sku', $sku)->first();
});

it('UC-CVFATP-01 · cria os dois produtos sem estoque, sem preço, com NCM/CFOP vazios e natureza pendente', function () {
    $this->artisan('comunicacao-visual:preparar-faturamento', ['business' => $this->biz])->assertExitCode(0);

    foreach ([$this->skuMat, $this->skuSrv] as $sku) {
        $p = ($this->produto)($this->biz, $sku);
        expect($p)->not->toBeNull()
            ->and((int) $p->enable_stock)->toBe(0)
            ->and($p->type)->toBe('single');
        foreach (ProdutosDoFaturamento::CAMPOS_FISCAIS_VAZIOS as $campo) {
            if (Schema::hasColumn('products', $campo)) {
                expect((string) $p->{$campo})->toBe('', "{$sku}.{$campo} nasce vazio");
            }
        }
        $variacao = DB::table('variations')->where('product_id', $p->id)->first();
        expect($variacao)->not->toBeNull()
            ->and((float) $variacao->default_sell_price)->toBe(0.0)
            ->and((float) $variacao->sell_price_inc_tax)->toBe(0.0);
        if (Schema::hasTable('nfe_naturezas_produto')) {
            $natureza = DB::table('nfe_naturezas_produto')->where('business_id', $this->biz)->where('product_id', $p->id)->first();
            expect($natureza)->not->toBeNull()
                ->and($natureza->natureza)->toBe('pendente')
                ->and($natureza->codigo_servico)->toBeNull();
        }
    }
});

it('UC-CVFATP-02 · rodar de novo não duplica e não altera; a outra empresa não recebe nada', function () {
    $this->artisan('comunicacao-visual:preparar-faturamento', ['business' => $this->biz])->assertExitCode(0);
    $antes = ($this->produto)($this->biz, $this->skuMat);
    // A gráfica mexeu no cadastro entre uma rodada e outra: a segunda rodada não desfaz.
    DB::table('products')->where('id', $antes->id)->update(['name' => 'Renomeado pela gráfica']);

    $r = app(ProdutosDoFaturamento::class)->garantir($this->biz);

    expect(array_column($r, 'criado'))->toBe([false, false])
        ->and(DB::table('products')->where('business_id', $this->biz)->whereIn('sku', [$this->skuMat, $this->skuSrv])->count())->toBe(2)
        ->and(($this->produto)($this->biz, $this->skuMat)->name)->toBe('Renomeado pela gráfica')
        ->and(DB::table('products')->where('business_id', $this->outra)->whereIn('sku', [$this->skuMat, $this->skuSrv])->count())->toBe(0);
});

it('UC-CVFATP-03 · produto existente que controla estoque é apontado e não é mexido; empresa inexistente falha', function () {
    $this->artisan('comunicacao-visual:preparar-faturamento', ['business' => $this->biz])->assertExitCode(0);
    $srv = ($this->produto)($this->biz, $this->skuSrv);
    DB::table('products')->where('id', $srv->id)->update(['enable_stock' => 1]);

    $this->artisan('comunicacao-visual:preparar-faturamento', ['business' => $this->biz])->assertExitCode(1);
    expect((int) ($this->produto)($this->biz, $this->skuSrv)->enable_stock)->toBe(1);

    $this->artisan('comunicacao-visual:preparar-faturamento', ['business' => 0])->assertExitCode(1);
    $inexistente = (int) DB::table('business')->max('id') + 1000;
    $this->artisan('comunicacao-visual:preparar-faturamento', ['business' => $inexistente])->assertExitCode(1);
});

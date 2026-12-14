<?php
// @covers-us US-COMVIS-008

declare(strict_types=1);

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\OsViraVenda;
use Tests\Support\EstoqueFixture;
use Tests\Support\WithSeededTenant;

/**
 * B1 da auditoria de uso (2026-12-06) · OS concluída vira UMA venda do core.
 *
 * Âncora: memory/requisitos/ComunicacaoVisual/BRIEFING.md §"Auditoria de uso" B1 (desenho aprovado
 * pelo [W] 2026-12-06: uma venda, material em NF-e/ICMS + instalação em NFS-e/ISS, cobrança pelo
 * caminho existente) e US-COMVIS-008/009 do SPEC. Contrato:
 * resources/js/Pages/ComunicacaoVisual/Index.casos.md UC-CVFAT-01..07.
 *
 * ⚠️ Eixo VALOR (regra mestre). Conta à mão do arranjo, tenant 98 contra 99 (ADR 0358):
 *   Banner  3,000 × 1,500 × 1 = 4,500 m² × 60,00 = 270,00   → material
 *   Adesivo 2,000 × 1,000 × 3 = 6,000 m² × 40,00 = 240,00   → material
 *   extras (adicionais)                              30,00   → material
 *   instalação                                      200,00   → serviço
 *   entrega 50,00 = frete · desconto 40,00
 *   total = 510 − 40 + 30 + 200 + 50 = 750,00
 * Dois caminhos: (a) a conta acima e o OrcamentoCalculator; (b) Σ(qtd × preço) das linhas gravadas
 * + frete − desconto, lido da venda. Os dois têm de dar 750,00 e bater com o final_total.
 * ⚠️ SKIP em SQLite: leia assertions, não "0 failed" (LC-13).
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, WithSeededTenant::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasColumn('comvis_os', 'transaction_id')
        || ! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Requer MySQL com as tabelas comvis_* e o núcleo de venda migrados.');
    }
    try {
        $this->biz = (int) $this->seededTenant()->id;
        $this->outra = (int) $this->seededSupportClientTenant()->id;
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }

    EstoqueFixture::locationId($this->biz, '-CV');
    if (! DB::table('contacts')->where('business_id', $this->biz)->where('is_default', 1)->whereIn('type', ['customer', 'both'])->exists()) {
        DB::table('contacts')->insert([
            'business_id' => $this->biz, 'type' => 'customer', 'name' => 'Consumidor Final', 'contact_id' => 'CF-CV',
            'mobile' => '', 'is_default' => 1, 'created_by' => EstoqueFixture::userId($this->biz),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    // Os dois produtos da CV, sem estoque, com SKU único por run (nunca colide com dado da base).
    $this->skuMat = 'CVMAT-'.strtoupper(bin2hex(random_bytes(3)));
    $this->skuSrv = 'CVSRV-'.strtoupper(bin2hex(random_bytes(3)));
    $this->mat = EstoqueFixture::singleProduct($this->biz, false);
    $this->srv = EstoqueFixture::singleProduct($this->biz, false);
    DB::table('products')->where('id', $this->mat->productId)->update(['sku' => $this->skuMat]);
    DB::table('products')->where('id', $this->srv->productId)->update(['sku' => $this->skuSrv]);
    config([
        'comunicacao-visual.faturamento.ligado' => true,
        'comunicacao-visual.faturamento.sku_material' => $this->skuMat,
        'comunicacao-visual.faturamento.sku_servico' => $this->skuSrv,
    ]);

    $this->payload = [
        'data_emissao' => '2026-12-06', 'desconto' => 40, 'extras' => 30, 'custo_instalacao' => 200, 'custo_entrega' => 50,
        'itens' => [
            ['descricao' => 'Banner lona 440g', 'largura_m' => 3, 'altura_m' => 1.5, 'quantidade' => 1, 'preco_unitario_m2' => 60],
            ['descricao' => 'Adesivo vitrine', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 3, 'preco_unitario_m2' => 40],
        ],
    ];
    $orc = app(OrcamentoGravador::class)->gravar($this->biz, app(OrcamentoCalculator::class)->calcular($this->payload), 'enviado');
    [$this->os] = app(OrcamentoViraOs::class)->aprovar($this->biz, $orc->id);
    $this->orcId = $orc->id;

    $this->concluir = function (Os $os): void {
        $os->status_etapa = 'concluida';
        $os->save();
    };
});

it('UC-CVFAT-01 · OS concluída vira uma venda final com o total aceito do orçamento (dupla prova)', function () {
    ($this->concluir)($this->os);

    $txId = (int) DB::table('comvis_os')->where('id', $this->os->id)->value('transaction_id');
    expect($txId)->toBeGreaterThan(0);
    $venda = DB::table('transactions')->where('id', $txId)->first();
    $somaLinhas = (float) DB::table('transaction_sell_lines')->where('transaction_id', $txId)
        ->selectRaw('SUM(quantity * unit_price_inc_tax) s')->value('s');

    // Caminho (a): conta à mão = calculator = total gravado no orçamento.
    $aMao = round(3 * 1.5 * 60 + 2 * 1 * 3 * 40 - 40 + 30 + 200 + 50, 2);
    expect($aMao)->toBe(750.0)
        ->and(app(OrcamentoCalculator::class)->calcular($this->payload)['total'])->toBe($aMao)
        ->and(round((float) DB::table('comvis_orcamentos')->where('id', $this->orcId)->value('total'), 2))->toBe($aMao);

    // Caminho (b): linhas + frete − desconto lidos da venda.
    expect(round($somaLinhas, 2))->toBe(740.0)
        ->and(round((float) $venda->shipping_charges, 2))->toBe(50.0)
        ->and(round((float) $venda->discount_amount, 2))->toBe(40.0)
        ->and(round($somaLinhas + (float) $venda->shipping_charges - (float) $venda->discount_amount, 2))->toBe($aMao)
        ->and(round((float) $venda->final_total, 2))->toBe($aMao);

    expect((int) $venda->business_id)->toBe($this->biz)
        ->and($venda->type)->toBe('sell')
        ->and($venda->status)->toBe('final')
        ->and($venda->source)->toBe(OsViraVenda::SOURCE)
        ->and($venda->payment_status)->toBe('due')
        ->and((int) DB::table('business_locations')->where('id', $venda->location_id)->value('business_id'))->toBe($this->biz);
});

it('UC-CVFAT-02 · peças e adicionais somam na linha de material, a instalação é a linha de serviço', function () {
    [$txId, $criada] = app(OsViraVenda::class)->faturar($this->biz, tap($this->os, fn ($os) => $os->forceFill(['status_etapa' => 'concluida'])->saveQuietly())->id);

    // Uma linha por produto: o núcleo recusa dois itens do mesmo produto na venda (uk_tsl_dup_prevent).
    expect($criada)->toBeTrue();
    $linhas = DB::table('transaction_sell_lines')->where('transaction_id', $txId)->orderBy('id')->get();
    expect($linhas)->toHaveCount(2)
        ->and($linhas->pluck('product_id')->map(fn ($v) => (int) $v)->all())->toBe([$this->mat->productId, $this->srv->productId])
        ->and($linhas->map(fn ($l) => round((float) $l->unit_price_inc_tax, 2))->all())->toBe([540.0, 200.0])
        ->and($linhas->map(fn ($l) => (float) $l->quantity)->all())->toBe([1.0, 1.0])
        ->and($linhas[1]->sell_line_note)->toBe('Instalação = 200,00');
    // A nota da linha de material lista cada parcela com o seu valor (270 + 240 + 30 = 540).
    expect($linhas[0]->sell_line_note)->toContain('Banner lona 440g · 3,000 × 1,500 m × 1 (4,500 m²) = 270,00');
    expect($linhas[0]->sell_line_note)->toContain('Adesivo vitrine · 2,000 × 1,000 m × 3 (6,000 m²) = 240,00');
    expect($linhas[0]->sell_line_note)->toContain('Adicionais do orçamento = 30,00');
});

it('UC-CVFAT-03 · concluir de novo e faturar de novo não criam segunda venda', function () {
    ($this->concluir)($this->os);
    $primeira = (int) DB::table('comvis_os')->where('id', $this->os->id)->value('transaction_id');

    $os = Os::query()->where('business_id', $this->biz)->findOrFail($this->os->id);
    $os->status_etapa = 'instalacao';
    $os->save();
    ($this->concluir)($os);
    [$txId, $criada] = app(OsViraVenda::class)->faturar($this->biz, $os->id);

    expect($criada)->toBeFalse()->and($txId)->toBe($primeira)
        ->and((int) DB::table('comvis_os')->where('id', $os->id)->value('transaction_id'))->toBe($primeira)
        ->and(DB::table('transactions')->where('business_id', $this->biz)->where('source', OsViraVenda::SOURCE)
            ->where('staff_note', 'like', "OS {$os->numero} %")->count())->toBe(1);
});

it('UC-CVFAT-04 · flag desligada: concluir a OS não gera venda e faturar recusa', function () {
    config(['comunicacao-visual.faturamento.ligado' => false]);
    $antes = DB::table('transactions')->where('business_id', $this->biz)->count();

    ($this->concluir)($this->os);

    expect(DB::table('comvis_os')->where('id', $this->os->id)->value('transaction_id'))->toBeNull()
        ->and(DB::table('comvis_os')->where('id', $this->os->id)->value('status_etapa'))->toBe('concluida')
        ->and(DB::table('transactions')->where('business_id', $this->biz)->count())->toBe($antes)
        ->and(fn () => app(OsViraVenda::class)->faturar($this->biz, $this->os->id))->toThrow(\DomainException::class);
});

it('UC-CVFAT-05 · outra empresa não fatura a OS, e o produto de outra empresa não serve', function () {
    DB::table('comvis_os')->where('id', $this->os->id)->update(['status_etapa' => 'concluida']);

    expect(fn () => app(OsViraVenda::class)->faturar($this->outra, $this->os->id))->toThrow(ModelNotFoundException::class);

    // O SKU de material passa a existir só na 99: a 98 não acha o produto e não cria venda.
    $alheio = 'CVMAT99-'.strtoupper(bin2hex(random_bytes(3)));
    $p99 = EstoqueFixture::singleProduct($this->outra, false);
    DB::table('products')->where('id', $p99->productId)->update(['sku' => $alheio]);
    config(['comunicacao-visual.faturamento.sku_material' => $alheio]);

    expect(fn () => app(OsViraVenda::class)->faturar($this->biz, $this->os->id))->toThrow(\DomainException::class)
        ->and(DB::table('comvis_os')->where('id', $this->os->id)->value('transaction_id'))->toBeNull()
        ->and(DB::table('transactions')->where('business_id', $this->outra)->where('source', OsViraVenda::SOURCE)->count())->toBe(0);
});

it('UC-CVFAT-06 · OS não concluída, produto ausente ou com estoque: nada é criado', function () {
    $antes = DB::table('transactions')->where('business_id', $this->biz)->count();
    $svc = app(OsViraVenda::class);

    expect(fn () => $svc->faturar($this->biz, $this->os->id))->toThrow(\DomainException::class, 'não está concluída');

    DB::table('comvis_os')->where('id', $this->os->id)->update(['status_etapa' => 'concluida']);
    DB::table('products')->where('id', $this->srv->productId)->update(['enable_stock' => 1]);
    expect(fn () => $svc->faturar($this->biz, $this->os->id))->toThrow(\DomainException::class, 'controla estoque');

    config(['comunicacao-visual.faturamento.sku_servico' => 'SKU-QUE-NAO-EXISTE']);
    expect(fn () => $svc->faturar($this->biz, $this->os->id))->toThrow(\DomainException::class, 'Cadastre no core');

    expect(DB::table('transactions')->where('business_id', $this->biz)->count())->toBe($antes)
        ->and(DB::table('comvis_os')->where('id', $this->os->id)->value('transaction_id'))->toBeNull();
});

it('UC-CVFAT-07 · soma que não bate com o total aceito recusa, sem recalcular nada', function () {
    $itens = [
        ['descricao' => 'Banner', 'largura_m' => '3.000', 'altura_m' => '1.500', 'quantidade' => 1, 'area_m2' => '4.500', 'subtotal' => '270.00', 'valor_acabamentos' => '0.00'],
        ['descricao' => 'Adesivo', 'largura_m' => '2.000', 'altura_m' => '1.000', 'quantidade' => 3, 'area_m2' => '6.000', 'subtotal' => '240.00', 'valor_acabamentos' => '12.35'],
    ];
    $cab = ['extras' => '30.00', 'custo_instalacao' => '200.00', 'custo_entrega' => '50.00', 'desconto' => '40.00', 'total' => '762.35'];

    $plano = OsViraVenda::montar($itens, $cab);
    expect(array_column($plano['pecas'], 'valor'))->toBe([270.0, 252.35, 30.0, 200.0])
        ->and(array_column($plano['pecas'], 'natureza'))->toBe(['mercadoria', 'mercadoria', 'mercadoria', 'servico'])
        ->and(array_column($plano['linhas'], 'valor'))->toBe([552.35, 200.0])
        ->and(array_column($plano['linhas'], 'natureza'))->toBe(['mercadoria', 'servico'])
        ->and($plano['final_total'])->toBe(762.35);

    // Um centavo de diferença no total aceito: recusa, não ajusta.
    expect(fn () => OsViraVenda::montar($itens, ['total' => '762.36'] + $cab))->toThrow(\DomainException::class, 'não batem');

    // OS do orçamento: nenhum valor do orçamento mudou depois de faturar.
    $antes = (array) DB::table('comvis_orcamentos')->where('id', $this->orcId)->first(['subtotal', 'desconto', 'extras', 'custo_instalacao', 'custo_entrega', 'total']);
    ($this->concluir)($this->os);
    expect((array) DB::table('comvis_orcamentos')->where('id', $this->orcId)->first(['subtotal', 'desconto', 'extras', 'custo_instalacao', 'custo_entrega', 'total']))->toBe($antes);
});

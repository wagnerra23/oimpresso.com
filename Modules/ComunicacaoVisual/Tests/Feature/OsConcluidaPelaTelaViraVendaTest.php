<?php
// @covers-us US-COMVIS-020

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\OrcamentoCalculator;
use Modules\ComunicacaoVisual\Services\OrcamentoGravador;
use Modules\ComunicacaoVisual\Services\OrcamentoViraOs;
use Modules\ComunicacaoVisual\Services\OsViraVenda;
use Tests\Support\EstoqueFixture;
use Tests\Support\WithSeededTenant;

/**
 * B4 + B1 da auditoria de uso (2026-12-06), ponta a ponta: a OS da CV é concluída PELA TELA de Ordens
 * (OrdemController::avancar, a regra de etapas da CV — `comvis_os` não é FSM) e é essa conclusão que
 * vira a venda do core (Os::updated → OsViraVenda), atrás da flag `comunicacao-visual.faturamento.ligado`.
 *
 * Contrato: Ordens.casos.md UC-CVOSL-06/07. O serviço de faturamento em si tem contrato próprio
 * (OsViraVendaContratoTest, UC-CVFAT-*); aqui só se prova que o caminho do operador chega nele, uma vez.
 *
 * ⚠️ Eixo VALOR. Mesmo arranjo do OsViraVendaContratoTest, tenant 98 (ADR 0358):
 *   3 × 1,5 × 60 + 2 × 1 × 3 × 40 − 40 + 30 + 200 + 50 = 750,00
 * Dois caminhos: a conta à mão e o `total` gravado no orçamento; a venda tem de bater com os dois.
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
    } catch (\Throwable $e) {
        $this->markTestSkipped('Schema UltimatePOS ausente: '.$e->getMessage());
    }

    EstoqueFixture::locationId($this->biz, '-CVT');
    if (! DB::table('contacts')->where('business_id', $this->biz)->where('is_default', 1)->whereIn('type', ['customer', 'both'])->exists()) {
        DB::table('contacts')->insert([
            'business_id' => $this->biz, 'type' => 'customer', 'name' => 'Consumidor Final', 'contact_id' => 'CF-CVT',
            'mobile' => '', 'is_default' => 1, 'created_by' => EstoqueFixture::userId($this->biz),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
    $mat = EstoqueFixture::singleProduct($this->biz, false);
    $srv = EstoqueFixture::singleProduct($this->biz, false);
    $skuMat = 'CVTMAT-'.strtoupper(bin2hex(random_bytes(3)));
    $skuSrv = 'CVTSRV-'.strtoupper(bin2hex(random_bytes(3)));
    DB::table('products')->where('id', $mat->productId)->update(['sku' => $skuMat]);
    DB::table('products')->where('id', $srv->productId)->update(['sku' => $skuSrv]);
    config([
        'comunicacao-visual.faturamento.ligado' => true,
        'comunicacao-visual.faturamento.sku_material' => $skuMat,
        'comunicacao-visual.faturamento.sku_servico' => $skuSrv,
    ]);

    $payload = [
        'data_emissao' => '2026-12-07', 'desconto' => 40, 'extras' => 30, 'custo_instalacao' => 200, 'custo_entrega' => 50,
        'itens' => [
            ['descricao' => 'Banner lona 440g', 'largura_m' => 3, 'altura_m' => 1.5, 'quantidade' => 1, 'preco_unitario_m2' => 60],
            ['descricao' => 'Adesivo vitrine', 'largura_m' => 2, 'altura_m' => 1, 'quantidade' => 3, 'preco_unitario_m2' => 40],
        ],
    ];
    $orc = app(OrcamentoGravador::class)->gravar($this->biz, app(OrcamentoCalculator::class)->calcular($payload), 'enviado');
    [$os] = app(OrcamentoViraOs::class)->aprovar($this->biz, $orc->id);
    $this->osId = (int) $os->id;
    $this->orcId = (int) $orc->id;
    // O gate de pacote é outra regra (PacoteRotasContratoTest): aqui a empresa tem o pacote.
    $fake = \Mockery::mock(\App\Utils\ModuleUtil::class)->makePartial();
    $fake->shouldReceive('hasThePermissionInSubscription')
        ->andReturnUsing(fn ($biz, $perm) => $perm === 'comunicacao_visual_module');
    app()->instance(\App\Utils\ModuleUtil::class, $fake);

    $this->operador = $this->usuarioComPermissoes(['comvis.os.update_status'], $this->seededTenant());
});

/**
 * Requisição HTTP de verdade pela rota da tela, e a sessão montada pelo SetSessionData como em
 * produção (`business` = o model Business). O 1º run deste teste (head 5e1fe0fe, lane Verticais)
 * chamava o controller por `app()->call` com `session(['business.id' => …])`: `session('business')`
 * virava o array `['id' => 98]` e o `TransactionUtil::calculateRewardPoints` lê `$business->enable_rp`
 * dele — exceção, que o `Os::updated` engole e loga, e a venda não nascia. Era o arranjo, não o código.
 */
function cvtAvancar($t, \App\User $user, int $os, string $etapa): int
{
    session()->forget(['user', 'business']);

    return $t->actingAs($user)
        ->postJson("/comunicacao-visual/api/os/{$os}/etapa", ['etapa' => $etapa])
        ->status();
}

function cvtVendas(int $biz): int
{
    return DB::table('transactions')->where('business_id', $biz)->where('source', OsViraVenda::SOURCE)->count();
}

it('UC-CVOSL-06 · marcar entregue pela tela, com faturamento ligado, gera UMA venda com o total do orçamento', function () {
    $antes = cvtVendas($this->biz);
    foreach (['producao', 'finalizando', 'entrega'] as $etapa) {
        expect(cvtAvancar($this, $this->operador, $this->osId, $etapa))->toBe(200, "para {$etapa}");
    }
    expect(DB::table('comvis_os')->where('id', $this->osId)->value('transaction_id'))->toBeNull()
        ->and(cvtVendas($this->biz))->toBe($antes);

    expect(cvtAvancar($this, $this->operador, $this->osId, 'concluida'))->toBe(200);

    $os = DB::table('comvis_os')->where('id', $this->osId)->first();
    expect($os->status_etapa)->toBe('concluida')
        ->and((int) $os->transaction_id)->toBeGreaterThan(0)
        ->and(cvtVendas($this->biz))->toBe($antes + 1);

    $venda = DB::table('transactions')->where('id', $os->transaction_id)->first();
    $aMao = round(3 * 1.5 * 60 + 2 * 1 * 3 * 40 - 40 + 30 + 200 + 50, 2);
    expect($aMao)->toBe(750.0)
        ->and(round((float) DB::table('comvis_orcamentos')->where('id', $this->orcId)->value('total'), 2))->toBe($aMao)
        ->and(round((float) $venda->final_total, 2))->toBe($aMao)
        ->and((int) $venda->business_id)->toBe($this->biz);

    // Entregue não muda mais de etapa: a 2ª tentativa é recusada e não cria outra venda.
    expect(cvtAvancar($this, $this->operador, $this->osId, 'concluida'))->toBe(422)
        ->and(cvtVendas($this->biz))->toBe($antes + 1)
        ->and((int) DB::table('comvis_os')->where('id', $this->osId)->value('transaction_id'))->toBe((int) $os->transaction_id);
});

it('UC-CVOSL-07 · com o faturamento desligado, marcar entregue só conclui a OS: nenhuma venda nasce', function () {
    config(['comunicacao-visual.faturamento.ligado' => false]);
    $antes = DB::table('transactions')->where('business_id', $this->biz)->count();

    foreach (['producao', 'finalizando', 'entrega', 'concluida'] as $etapa) {
        expect(cvtAvancar($this, $this->operador, $this->osId, $etapa))->toBe(200, "para {$etapa}");
    }

    $os = DB::table('comvis_os')->where('id', $this->osId)->first();
    expect($os->status_etapa)->toBe('concluida')
        ->and($os->data_conclusao)->not->toBeNull()
        ->and($os->transaction_id)->toBeNull()
        ->and(DB::table('transactions')->where('business_id', $this->biz)->count())->toBe($antes);
});

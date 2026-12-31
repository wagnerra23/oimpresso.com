<?php

declare(strict_types=1);
// Cobre UC-VLOJ-237 e UC-AJIDX-05 (motivo do ajuste de estoque, na lista, no detalhe e somado no relatório).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Tests\Support\CaixaDaLoja;
use Tests\Support\EstoqueFixture;

uses(DatabaseTransactions::class);

it('UC-VLOJ-237 · o ajuste guarda o motivo e o relatório soma por motivo, só da empresa e das lojas dela', function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS MySQL ausente.');
    }
    CaixaDaLoja::semRede();
    $empresa = $this->seededTenant();
    $biz = (int) $empresa->id;
    $loja = EstoqueFixture::locationId($biz, '-MOT-'.uniqid());
    $outraLoja = EstoqueFixture::locationId($biz, '-MOT2-'.uniqid());
    $papel = ['purchase.view', 'purchase.create', 'view_purchase_price', 'stock_report.view'];
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...$papel, 'access_all_locations'], $empresa));
    $peca = CaixaDaLoja::peca($biz, ['P'], 80.0, [$loja => 20.0, $outraLoja => 20.0]);
    $ajustar = fn (int $onde, int $qtd, float $custo, ?string $motivo, string $nota = '') => $this->post('/stock-adjustments', [
        'location_id' => $onde, 'ref_no' => '', 'transaction_date' => now()->format('Y-m-d H:i:s'), 'adjustment_type' => 'abnormal', 'motivo_do_ajuste' => $motivo,
        'additional_notes' => $nota, 'total_amount_recovered' => '0', 'final_total' => $qtd * $custo,
        'products' => [['product_id' => $peca->productId, 'variation_id' => $peca->variations[0]['variation_id'], 'quantity' => (string) $qtd, 'unit_price' => number_format($custo, 2, ',', '')]],
    ]);

    // À mão, custo 40,00: furto 2 + 1 = 3 peças = 120,00; avaria 1 = 40,00; sem motivo 1 = 40,00. Total 200,00 em 5 peças.
    $ajustar($loja, 2, 40.0, 'furto', 'levaram da arara')->assertRedirect('stock-adjustments');
    expect((int) data_get(session('status'), 'success'))->toBe(1);
    $ajustar($loja, 1, 40.0, 'furto');
    $ajustar($loja, 1, 40.0, 'avaria');
    $ajustar($loja, 1, 40.0, null);
    $ajustar($outraLoja, 1, 40.0, 'uso_interno');
    $ajustar($loja, 1, 40.0, 'sumiu')->assertSessionHasErrors('motivo_do_ajuste');
    expect(EstoqueFixture::currentStock($peca, 0, $loja))->toBe(15.0); // 20 − 5: o recusado não baixou

    $relatorio = fn (int $onde) => $this->withHeaders(['X-Requested-With' => 'XMLHttpRequest'])->getJson('/reports/stock-adjustment-report?location_id='.$onde
        .'&start_date='.now()->toDateString().'&end_date='.now()->toDateString())->assertOk();
    $r = $relatorio($loja);
    $porMotivo = collect($r->json('por_motivo'))->keyBy('nome');
    expect($porMotivo['Furto'])->toEqual(['motivo' => 'furto', 'nome' => 'Furto', 'ajustes' => 2, 'pecas' => 3, 'total' => 120])
        ->and($porMotivo['Avaria']['total'])->toEqual(40)->and($porMotivo['Sem motivo']['total'])->toEqual(40)->and($porMotivo)->toHaveCount(3);
    // Segundo caminho: a soma por motivo é o total do relatório, e as peças são o que saiu do estoque.
    expect((float) $porMotivo->sum('total'))->toBe((float) $r->json('total_amount'))->and((float) $porMotivo->sum('total'))->toBe(200.0)
        ->and((float) $porMotivo->sum('pecas'))->toBe(20.0 - EstoqueFixture::currentStock($peca, 0, $loja));

    // A lista e o detalhe dizem o motivo.
    $this->flushHeaders();
    $id = (int) DB::table('transactions')->where('business_id', $biz)->where('location_id', $loja)->where('additional_notes', 'levaram da arara')->value('id');
    $this->getJson("/stock-adjustments/{$id}")->assertOk()->assertJsonPath('motivo', 'Furto');
    $this->flushHeaders();
    $this->get('/stock-adjustments?location_id='.$loja)->assertInertia(fn ($p) => $p->where('rows', fn ($l) => collect($l)->firstWhere('id', $id)['motivo'] === 'Furto')->etc());
    $this->get('/stock-adjustments/create')->assertInertia(fn ($p) => $p->where('motivos.uso_interno', 'Uso interno')->etc());
    $this->get('/reports/stock-adjustment-report?classico=1')->assertOk()->assertSee('Total por motivo');

    // Empresa vizinha: não soma nada disto, nem pedindo a loja alheia.
    CaixaDaLoja::entrar($this, $this->usuarioComPermissoes([...$papel, 'access_all_locations'], $this->seededSupportClientTenant()));
    expect($relatorio($loja)->json('por_motivo'))->toBe([]);
});

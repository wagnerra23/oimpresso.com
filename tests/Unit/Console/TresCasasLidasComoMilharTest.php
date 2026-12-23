<?php

declare(strict_types=1);

use App\Console\Commands\SellsFinalTotalAuditCommand as Auditoria;

/*
 * UC-V423 · a lista das linhas que o num_uf gravou mil vezes maiores (sells:final-total-audit --mode=tres-casas).
 * Regra pura, sem banco: os números são os da gráfica virtual (GraficaVirtualJornadaTest, passo 2b).
 * À mão: placa 1,125 m² × 40,00 = 45,00; banner 7 × 12,345 − 3,333% = 83,53; total 128,53.
 */

function tcLinha(int $id, float $q, float $p, float $d = 0, string $tipo = 'percentage'): array
{
    return ['id' => $id, 'quantity' => $q, 'unit_price_before_discount' => $p, 'line_discount_type' => $tipo, 'line_discount_amount' => $d];
}

$venda = ['final_total' => 128.53, 'shipping_charges' => 0, 'discount_type' => 'fixed', 'discount_amount' => 0];

it('UC-V423 · acha os três campos gravados como milhar e não acusa as 7 peças inteiras', function () use ($venda) {
    $achados = Auditoria::linhasTresCasasLidasComoMilhar($venda, [tcLinha(1, 1125, 40), tcLinha(2, 7, 12345, 3333)]);

    expect($achados)->toBe([
        ['linha' => 1, 'campo' => 'quantity', 'gravado' => 1125.0, 'provavel' => 1.125],
        ['linha' => 2, 'campo' => 'unit_price_before_discount', 'gravado' => 12345.0, 'provavel' => 12.345],
        ['linha' => 2, 'campo' => 'line_discount_amount', 'gravado' => 3333.0, 'provavel' => 3.333],
    ]);
});

it('UC-V423 · a mesma venda gravada certa não aparece', function () use ($venda) {
    expect(Auditoria::linhasTresCasasLidasComoMilhar($venda, [tcLinha(1, 1.125, 40), tcLinha(2, 7, 12.345, 3.333)]))->toBeNull();
});

it('UC-V423 · milhar de verdade ("25.000" peças) que bate com o total não aparece', function () {
    $venda = ['final_total' => 2500, 'shipping_charges' => 0, 'discount_type' => 'fixed', 'discount_amount' => 0];
    expect(Auditoria::linhasTresCasasLidasComoMilhar($venda, [tcLinha(1, 25000, 0.1)]))->toBeNull();
});

it('UC-V423 · venda que não bate por outro motivo fica fora da lista (conta à parte)', function () use ($venda) {
    expect(Auditoria::linhasTresCasasLidasComoMilhar($venda, [tcLinha(1, 2, 40), tcLinha(2, 7, 20)]))->toBe([]);
});

it('UC-V423 · frete e desconto da venda entram na referência', function () {
    // 1,125 × 40 = 45,00; desconto da venda 10% → 40,50; frete 9,50 → total 50,00.
    $venda = ['final_total' => 50.0, 'shipping_charges' => 9.5, 'discount_type' => 'percentage', 'discount_amount' => 10];
    expect(Auditoria::linhasTresCasasLidasComoMilhar($venda, [tcLinha(1, 1125, 40)]))->toBe([
        ['linha' => 1, 'campo' => 'quantity', 'gravado' => 1125.0, 'provavel' => 1.125],
    ]);
    expect(Auditoria::linhasTresCasasLidasComoMilhar($venda, [tcLinha(1, 1.125, 40)]))->toBeNull();
});

// O desconto da VENDA também passava pelo num_uf (84 vendas antes do #12340). Números fictícios.
// À mão: 2 × 50,00 = 100,00; desconto 5,093% → 94,907 → total 94,91.
it('UC-V423 · acha o desconto % da venda gravado como milhar (5,093% → 5093)', function () {
    $venda = ['final_total' => 94.91, 'shipping_charges' => 0, 'discount_type' => 'percentage', 'discount_amount' => 5093];
    expect(Auditoria::linhasTresCasasLidasComoMilhar($venda, [tcLinha(1, 2, 50)]))->toBe([
        ['linha' => 0, 'campo' => 'discount_amount', 'gravado' => 5093.0, 'provavel' => 5.093],
    ]);
});

it('UC-V423 · a mesma venda com o desconto gravado certo (5,093%) não aparece', function () {
    $venda = ['final_total' => 94.91, 'shipping_charges' => 0, 'discount_type' => 'percentage', 'discount_amount' => 5.093];
    expect(Auditoria::linhasTresCasasLidasComoMilhar($venda, [tcLinha(1, 2, 50)]))->toBeNull();
});

it('UC-V423 · desconto da venda e preço da linha lidos como milhar aparecem juntos', function () {
    // 7 × 12,345 = 86,415; desconto 5,093% → 82,014 → total 82,01.
    $venda = ['final_total' => 82.01, 'shipping_charges' => 0, 'discount_type' => 'percentage', 'discount_amount' => 5093];
    expect(Auditoria::linhasTresCasasLidasComoMilhar($venda, [tcLinha(1, 7, 12345)]))->toBe([
        ['linha' => 0, 'campo' => 'discount_amount', 'gravado' => 5093.0, 'provavel' => 5.093],
        ['linha' => 1, 'campo' => 'unit_price_before_discount', 'gravado' => 12345.0, 'provavel' => 12.345],
    ]);
});

it('UC-V423 · desconto de 100% de verdade não é lido como milhar', function () {
    $venda = ['final_total' => 0.0, 'shipping_charges' => 0, 'discount_type' => 'percentage', 'discount_amount' => 100];
    expect(Auditoria::linhasTresCasasLidasComoMilhar($venda, [tcLinha(1, 2, 50)]))->toBeNull();
});

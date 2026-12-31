<?php

declare(strict_types=1);

// @covers-us US-NFE-010 — simular o preço e a margem de um item com a reforma.
// Contrato: resources/js/Pages/NfeBrasil/Tributacao/Index.casos.md — UC-NFTR-98

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Services\Tributacao\PrecoNaReforma;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Item de 1.000,00 com ICMS de 17%, PIS de 1,65% e Cofins de 7,6%. */
function prPrevia(float $cbs = 0.009, string $cst = '000'): array
{
    return ['tributos' => [
        ['tributo' => 'ICMS', 'aliquota' => 0.17, 'valor' => 170.0, 'codigo' => '00'],
        ['tributo' => 'PIS', 'aliquota' => 0.0165, 'valor' => 16.5, 'codigo' => '01'],
        ['tributo' => 'COFINS', 'aliquota' => 0.076, 'valor' => 76.0, 'codigo' => '01'],
        ['tributo' => 'IBS', 'aliquota' => 0.001, 'valor' => 1.0, 'codigo' => $cst],
        ['tributo' => 'CBS', 'aliquota' => $cbs, 'valor' => 9.0, 'codigo' => $cst],
    ]];
}

it('UC-NFTR-98 · diz por quanto vender para sobrar o mesmo e quanto sobra no mesmo preço', function () {
    // À mão: sobra 1.000 - 170 - 92,50 = 737,50. Sem PIS e Cofins, 737,50 / 0,83 = 888,55, mais 10,5% de
    // 737,50 (77,44) = 965,99. No mesmo preço: 1.000 / (1/0,83 + 0,105) = 763,46.
    $r = PrecoNaReforma::calcular(prPrevia(), 1000.0, 500.0, 'lucro_real');
    expect($r)->toMatchArray(['muda' => true, 'desde' => '01/03/2027', 'aliquota_por_fora' => 0.105, 'sobra_hoje' => 737.5, 'preco_para_sobrar_igual' => 965.99,
        'sobra_no_mesmo_preco' => 763.46, 'margem_hoje' => 0.322, 'margem_no_mesmo_preco' => 0.3451, 'aliquota_cheia_presumida' => false]);

    // Segundo caminho: o que o cliente paga, menos os impostos de 2027, volta à sobra.
    foreach (['preco_para_sobrar_igual' => 737.5, 'pago_hoje' => $r['sobra_no_mesmo_preco']] as $preco => $sobra) {
        $icms = $sobra / 0.83 * 0.17;
        expect($r[$preco] - $icms - $sobra * 0.105)->toEqualWithDelta($sobra, 0.01);
    }

    // Redução de 60%: 4,2% por fora. Isento: nada por fora. Produto sem regra: alíquota cheia, e avisa.
    expect(PrecoNaReforma::calcular(prPrevia(0.0036, '200'), 1000.0, 0, 'lucro_presumido'))->toMatchArray(['aliquota_por_fora' => 0.042, 'preco_para_sobrar_igual' => 919.53, 'margem_hoje' => null])
        ->and(PrecoNaReforma::calcular(prPrevia(0, '400'), 1000.0, 0, 'lucro_real')['preco_para_sobrar_igual'])->toBe(888.55)
        ->and(PrecoNaReforma::calcular(prPrevia(0, ''), 1000.0, 0, 'lucro_real'))->toMatchArray(['aliquota_por_fora' => 0.105, 'aliquota_cheia_presumida' => true]);

    // Simples e MEI: não muda, com o motivo.
    expect(PrecoNaReforma::calcular(prPrevia(), 1000.0, 0, 'simples'))->toMatchArray(['muda' => false])
        ->and(PrecoNaReforma::calcular(prPrevia(), 1000.0, 0, 'mei'))->toMatchArray(['muda' => false]);
});

it('UC-NFTR-98 · o simulador da tela mostra 2027 e não muda preço nem custo', function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: o simulador lê o cadastro real.');
    }
    $biz = (int) $this->seededTenant()->id;
    DB::table('nfe_business_configs')->where('business_id', $biz)->delete();
    DB::table('nfe_business_configs')->insert(['business_id' => $biz, 'regime' => 'lucro_real', 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5102', 'cst' => '00', 'aliquota_icms' => 0.17, 'aliquota_pis' => 0.0165, 'aliquota_cofins' => 0.076])]);
    $p = EstoqueFixture::singleProduct($biz, false);
    DB::table('products')->where('id', $p->productId)->update(['ncm' => '49111090']);
    DB::table('variations')->where('id', $p->variationId())->update(['default_purchase_price' => 500, 'default_sell_price' => 1000]);
    $antes = (array) DB::table('variations')->where('id', $p->variationId())->first();

    $this->actingAs($this->usuarioComPermissoes(['nfe.tributacao.manage']))->withSession(['business.id' => $biz, 'user.business_id' => $biz]);
    $r = $this->getJson("/nfe-brasil/tributacao/simular?product_id={$p->productId}&quantidade=1&valor_unitario=1000&uf_destino=SC")->assertOk()->json('reforma');

    expect($r['muda'])->toBeTrue()->and($r['pago_hoje'])->toEqual(1000)->and($r['margem_hoje'])->not->toBeNull()
        ->and($r['sobra_no_mesmo_preco'])->toBeGreaterThan(0)
        ->and((array) DB::table('variations')->where('id', $p->variationId())->first())->toBe($antes);

    // UC-EST-95: a sobra e a margem dizem o custo; a prévia do imposto continua.
    app(App\Services\Suprimentos\RegrasDeSuprimentos::class)->definir((int) $biz, 'custo_so_para_quem_ve', true);
    $semCusto = $this->getJson("/nfe-brasil/tributacao/simular?product_id={$p->productId}&quantidade=1&valor_unitario=1000&uf_destino=SC")->assertOk();
    expect($semCusto->json('reforma'))->toBeNull()->and($semCusto->json('tributos'))->not->toBeEmpty();
});

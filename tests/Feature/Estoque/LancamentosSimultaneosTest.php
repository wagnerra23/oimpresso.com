<?php

declare(strict_types=1);

use App\Utils\ProductUtil;
use App\Utils\Util;
use Illuminate\Support\Facades\DB;
use Tests\Support\EstoqueFixture;
use Tests\Support\SuprimentosFixture as S;

/**
 * Muita gente lançando no mesmo produto ao mesmo tempo (UC-SUPRI-40).
 *
 * Entre a leitura e a gravação de um lançamento, outra conexão lança e confirma: é o que acontece com a equipe inteira no
 * mesmo produto. Por isso grava de fato e limpa no fim, em vez de usar DatabaseTransactions.
 *
 * @covers-us US-ESTOQUE-012
 */
beforeEach(function () {
    if (! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('Schema UltimatePOS/business ausente: rode na lane MySQL (estoque-pest).');
    }
    config(['database.connections.outra' => config('database.connections.'.config('database.default'))]);
    $this->local = S::local();
    $this->produto = EstoqueFixture::singleProduct(S::BIZ);
    EstoqueFixture::setStock($this->produto, 0, $this->local, 100);
    $this->saldo = fn () => DB::connection('outra')->table('variation_location_details')->where('variation_id', $this->produto->variationId())->where('location_id', $this->local);
    $this->tipo = 'teste_'.substr(uniqid(), -6);
});

afterEach(function () {
    if (! isset($this->produto)) {
        return;
    }
    while (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    DB::purge('outra');
    DB::table('reference_counts')->where('business_id', S::BIZ)->where('ref_type', $this->tipo)->delete();
    DB::table('variation_location_details')->where('variation_id', $this->produto->variationId())->delete();
    DB::table('products')->where('id', $this->produto->productId)->delete();
    DB::table('business_locations')->where('id', $this->local)->delete();
});

it('UC-SUPRI-40 · a entrada não apaga a venda que outra pessoa gravou no meio', function () {
    DB::beginTransaction();
    // A leitura da minha transação já aconteceu quando as outras 20 pessoas vendem 1 cada.
    expect(S::saldo($this->produto, $this->local))->toBe(100.0);
    for ($i = 0; $i < 20; $i++) {
        ($this->saldo)()->decrement('qty_available', 1);
    }
    app(ProductUtil::class)->updateProductQuantity($this->local, $this->produto->productId, $this->produto->variationId(), 50, 0, null, false);
    DB::commit();
    expect((float) ($this->saldo)()->value('qty_available'))->toBe(130.0);
});

it('UC-SUPRI-40 · dois lançamentos juntos não saem com o mesmo número', function () {
    $util = app(Util::class);
    expect($util->setAndGetReferenceCount($this->tipo, S::BIZ))->toBe(1);
    DB::beginTransaction();
    expect((int) DB::table('reference_counts')->where('business_id', S::BIZ)->where('ref_type', $this->tipo)->value('ref_count'))->toBe(1);
    DB::connection('outra')->table('reference_counts')->where('business_id', S::BIZ)->where('ref_type', $this->tipo)->increment('ref_count');
    expect((int) $util->setAndGetReferenceCount($this->tipo, S::BIZ))->toBe(3);
    DB::commit();
});

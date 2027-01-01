<?php

declare(strict_types=1);

// Contrato: resources/js/Pages/Nfse/Emitir.casos.md (UC-NFSEM-15).

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\NFSe\Jobs\EmitirNfseJob;
use Tests\Support\CertificadoDeTeste;
use Tests\Support\EstoqueFixture;

/** Sem alíquota do ISS na empresa, nada presume 5%. Tenant fictício 98 (ADR 0358). O envio fica no Bus::fake: nada chega à prefeitura. */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: vendas e configuração da NFS-e vêm do schema real.');
    }
    Bus::fake([EmitirNfseJob::class]);
    CertificadoDeTeste::usar();
    $this->biz = (int) $this->seededTenant()->id;
    DB::table('nfse_provider_configs')->where('business_id', $this->biz)->delete();
});

function nsaConfig(int $biz, ?float $aliquota): void
{
    DB::table('nfse_provider_configs')->insert(['business_id' => $biz, 'ambiente' => 'homologacao', 'municipio_codigo_ibge' => '4218707', 'serie_default' => '1',
        'lc116_codigo_default' => '1.05', 'aliquota_iss' => $aliquota, 'created_at' => now(), 'updated_at' => now()]);
}

/** @param  array<string, mixed>  $extra */
function nsaVenda(int $biz, array $extra = []): Transaction
{
    return Transaction::create($extra + ['business_id' => $biz, 'location_id' => EstoqueFixture::locationId($biz), 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'invoice_no' => 'NSA-'.uniqid(), 'transaction_date' => now()->format('Y-m-d H:i:s'), 'total_before_tax' => 1000, 'final_total' => 1000,
        'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0]);
}

function nsaEmitir($teste, Transaction $venda)
{
    $teste->actingAs($teste->usuarioComPermissoes(['nfse.emit', 'access_all_locations']))
        ->withSession(['business.id' => $teste->biz, 'user.business_id' => $teste->biz]);

    return $teste->postJson("/nfse/transactions/{$venda->id}/emitir");
}

it('UC-NFSEM-15 · [valor] sem alíquota a emissão pela venda é recusada; com 2%, sai com 2%', function () {
    nsaConfig($this->biz, null);
    nsaEmitir($this, nsaVenda($this->biz))->assertStatus(422)->assertJsonPath('error', 'aliquota_iss_ausente');
    Bus::assertNotDispatched(EmitirNfseJob::class);

    DB::table('nfse_provider_configs')->where('business_id', $this->biz)->update(['aliquota_iss' => 0.02]);
    nsaEmitir($this, nsaVenda($this->biz))->assertStatus(202);
    Bus::assertDispatched(EmitirNfseJob::class, 1);

    // À mão: 1.000,00 × 2% = 20,00.
    $enviada = Bus::dispatched(EmitirNfseJob::class)->first()->payload;
    expect($enviada->aliquotaIss)->toBe(0.02)->and($enviada->valorIss())->toBe(20.0);
});

it('UC-NFSEM-15 · [valor] o rascunho da venda recorrente nasce sem ISS quando a empresa não tem alíquota', function () {
    nsaConfig($this->biz, null);
    $origem = nsaVenda($this->biz);
    $filha = nsaVenda($this->biz, ['recur_parent_id' => $origem->id]);

    $nota = DB::table('nfse_emissoes')->where('business_id', $this->biz)->where('idempotency_key', 'recur-'.$filha->id)->first();
    expect($nota)->not->toBeNull()->and($nota->status)->toBe('rascunho')->and($nota->aliquota_iss)->toBeNull()->and((float) $nota->valor_iss)->toBe(0.0);
});

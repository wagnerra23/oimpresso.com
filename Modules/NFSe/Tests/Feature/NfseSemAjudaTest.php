<?php

declare(strict_types=1);

// Contrato: resources/js/Pages/Nfse/Emitir.casos.md (UC-NFSEM-16 a 18) e resources/js/Pages/Fiscal/Config.casos.md (UC-FCFG-38).

use App\Transaction;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Modules\NFSe\Jobs\EmitirNfseJob;
use Modules\NFSe\Models\NfseEmissao;
use Modules\NFSe\Models\NfseProviderConfig;
use Modules\NfeBrasil\Services\SeparacaoNotasDaVenda;
use Tests\Support\EstoqueFixture;

/** Tenant fictício 98 (ADR 0358). O envio fica no Bus::fake: nada chega à prefeitura. */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: vendas e configuração da NFS-e vêm do schema real.');
    }
    Bus::fake([EmitirNfseJob::class]);
    $this->biz = (int) $this->seededTenant()->id;
    foreach (['nfse_provider_configs', 'nfe_naturezas_produto', 'nfe_business_configs'] as $t) {
        DB::table($t)->where('business_id', $this->biz)->delete();
    }
});

/** @param array<string,mixed> $mudar */
function nsjConfig(int $biz, array $mudar = []): void
{
    DB::table('nfse_provider_configs')->insert($mudar + ['business_id' => $biz, 'ambiente' => 'homologacao', 'municipio_codigo_ibge' => '3205309', 'serie_default' => '1',
        'lc116_codigo_default' => '24.01', 'ctrib_nac_default' => '240102', 'aliquota_iss' => 0.05, 'created_at' => now(), 'updated_at' => now()]);
}

/** @param list<array{0:string,1:float,2:?string}> $itens nome, valor e código do serviço (null = mercadoria, '' = serviço sem código) */
function nsjVenda(int $biz, array $itens, float $total): Transaction
{
    $venda = Transaction::create(['business_id' => $biz, 'location_id' => EstoqueFixture::locationId($biz), 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
        'invoice_no' => 'NSJ-' . uniqid(), 'transaction_date' => now()->format('Y-m-d H:i:s'), 'total_before_tax' => $total, 'final_total' => $total,
        'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0]);
    foreach ($itens as [$nome, $valor, $codigo]) {
        [$produto, $variacao] = nsjProduto($biz, $nome, $valor);
        DB::table('transaction_sell_lines')->insert(['transaction_id' => $venda->id, 'product_id' => $produto, 'variation_id' => $variacao, 'quantity' => 1,
            'unit_price' => $valor, 'unit_price_before_discount' => $valor, 'unit_price_inc_tax' => $valor, 'item_tax' => 0, 'created_at' => now(), 'updated_at' => now()]);
        if ($codigo !== null) {
            DB::table('nfe_naturezas_produto')->insert(['business_id' => $biz, 'product_id' => $produto, 'natureza' => 'servico', 'codigo_servico' => $codigo ?: null,
                'fonte' => 'teste', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    return $venda;
}

/** @return array{0:int,1:int} */
function nsjProduto(int $biz, string $nome, float $valor): array
{
    $unidade = (int) DB::table('units')->where('business_id', $biz)->value('id') ?: (int) DB::table('units')->insertGetId(['business_id' => $biz, 'actual_name' => 'Unidade', 'short_name' => 'UN',
        'allow_decimal' => 0, 'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now()]);
    $p = (int) DB::table('products')->insertGetId(['name' => $nome, 'business_id' => $biz, 'type' => 'single', 'unit_id' => $unidade, 'tax_type' => 'exclusive', 'enable_stock' => 0,
        'sku' => uniqid('NSJ'), 'barcode_type' => 'C128', 'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now()]);
    $pv = (int) DB::table('product_variations')->insertGetId(['name' => 'DUMMY', 'product_id' => $p, 'is_dummy' => 1, 'created_at' => now(), 'updated_at' => now()]);
    $v = (int) DB::table('variations')->insertGetId(['name' => 'DUMMY', 'product_id' => $p, 'sub_sku' => uniqid('NSJ'), 'product_variation_id' => $pv, 'default_purchase_price' => 1,
        'dpp_inc_tax' => 1, 'profit_percent' => 0, 'default_sell_price' => $valor, 'sell_price_inc_tax' => $valor, 'created_at' => now(), 'updated_at' => now()]);

    return [$p, $v];
}

function nsjEmitir($teste, Transaction $venda, array $corpo = [])
{
    $teste->actingAs($teste->usuarioComPermissoes(['nfse.emit', 'access_all_locations']))->withSession(['business.id' => $teste->biz, 'user.business_id' => $teste->biz]);

    return $teste->postJson("/nfse/transactions/{$venda->id}/emitir", $corpo);
}

/** @return list<Modules\NFSe\DTO\NfseEmissaoPayload> */
function nsjEnviadas(): array
{
    return Bus::dispatched(EmitirNfseJob::class)->map(fn ($j) => $j->payload)->values()->all();
}

it('UC-NFSEM-16 · sem o código do serviço a nota não sai como outro serviço, e a recusa leva à tela que resolve', function () {
    nsjConfig($this->biz, ['lc116_codigo_default' => null, 'ctrib_nac_default' => null]);
    $venda = nsjVenda($this->biz, [['Placa', 100, '']], 100);

    $r = nsjEmitir($this, $venda)->assertStatus(422)->assertJsonPath('error', 'codigo_servico_ausente');
    expect($r->json('acao.url'))->toBe('/fiscal/config?tab=ambiente#nfse')->and($r->json('message'))->not->toContain('contador');
    Bus::assertNotDispatched(EmitirNfseJob::class);

    // Código que não existe na lista nacional também para aqui, e não na prefeitura.
    DB::table('nfse_provider_configs')->where('business_id', $this->biz)->update(['lc116_codigo_default' => '24.99']);
    nsjEmitir($this, $venda)->assertStatus(422)->assertJsonPath('error', 'codigo_servico_invalido');
});

it('UC-NFSEM-16 · sem configuração nenhuma, a recusa diz o que preencher e traz o botão', function () {
    $r = nsjEmitir($this, nsjVenda($this->biz, [['Placa', 100, '']], 100))->assertStatus(422)->assertJsonPath('error', 'nfse_nao_configurada');
    expect($r->json('acao.label'))->toBe('Abrir a configuração da NFS-e');
});

it('UC-NFSEM-17 · [valor] dois serviços com códigos diferentes saem em duas notas que somam a venda no centavo', function () {
    nsjConfig($this->biz);
    // Bruto 700,00 + 300,01 = 1.000,01; a venda fechou em 900,00 (desconto de 100,01).
    $venda = nsjVenda($this->biz, [['Placa', 700.00, '24.01'], ['Convite impresso', 300.01, '13.05']], 900.00);
    nsjEmitir($this, $venda)->assertStatus(202)->assertJsonPath('notas', 2);

    $enviadas = nsjEnviadas();
    expect(array_map(fn ($p) => $p->lc116Codigo, $enviadas))->toBe(['24.01', '13.05']);
    // À mão: 900,00 × 700,00 ÷ 1.000,01 = 629,9937 → 629,99; a outra recebe o que sobra, 270,01.
    expect(array_map(fn ($p) => $p->valorServicos, $enviadas))->toBe([629.99, 270.01])
        ->and(round(array_sum(array_map(fn ($p) => $p->valorServicos, $enviadas)), 2))->toBe(900.0)
        ->and($enviadas[0]->idempotencyKey())->not->toBe($enviadas[1]->idempotencyKey())
        ->and([$enviadas[0]->cTribNac, $enviadas[1]->cTribNac])->toBe(['240102', '130501']);
});

it('UC-NFSEM-17 · se uma das duas saiu e a outra falhou, só a que falta volta; com as duas, nenhuma', function () {
    nsjConfig($this->biz);
    $venda = nsjVenda($this->biz, [['Placa', 700, '24.01'], ['Convite', 300, '13.05']], 1000);
    $nota = fn (string $codigo, float $valor, string $status) => DB::table('nfse_emissoes')->insert(['business_id' => $this->biz, 'transaction_id' => $venda->id, 'competencia' => now()->toDateString(),
        'tomador_nome' => 'T', 'descricao' => 'd', 'lc116_codigo' => $codigo, 'valor_servicos' => $valor, 'status' => $status, 'idempotency_key' => uniqid('nsj'), 'created_at' => now(), 'updated_at' => now()]);
    $nota('24.01', 700, 'emitida');
    $nota('13.05', 300, 'erro');
    nsjEmitir($this, $venda)->assertStatus(202)->assertJsonPath('notas', 1);
    expect(nsjEnviadas()[0]->lc116Codigo)->toBe('13.05')->and(nsjEnviadas()[0]->valorServicos)->toBe(300.0);

    NfseEmissao::withoutGlobalScopes()->where('transaction_id', $venda->id)->where('status', 'erro')->update(['status' => 'processando']);
    nsjEmitir($this, $venda)->assertStatus(409)->assertJsonPath('error', 'nfse_ja_existe');
});

it('UC-NFSEM-17 · serviço sem código próprio usa o da empresa e junta com o igual, numa nota só', function () {
    nsjConfig($this->biz);
    $venda = nsjVenda($this->biz, [['Placa', 700, '24.01'], ['Adesivo', 300, '']], 1000);
    nsjEmitir($this, $venda)->assertStatus(202)->assertJsonPath('notas', 1);
    expect(nsjEnviadas()[0]->valorServicos)->toBe(1000.0)->and(nsjEnviadas()[0]->lc116Codigo)->toBe('24.01');
});

it('UC-NFSEM-17 · [valor] o rateio por código fecha no centavo em qualquer combinação', function () {
    mt_srand(31);
    for ($i = 0; $i < 300; $i++) {
        $linhas = [];
        for ($k = 0, $n = mt_rand(1, 6); $k < $n; $k++) {
            $linhas[] = ['bruto_cent' => mt_rand(1, 500000), 'codigo_servico' => ['24.01', '13.05', '1.05', '01.05', null][mt_rand(0, 4)]];
        }
        $total = mt_rand(1, 1500000) / 100;
        $notas = SeparacaoNotasDaVenda::porCodigo(['linhas' => $linhas, 'total' => $total], '24.01');
        expect((int) round(array_sum(array_column($notas, 'total')) * 100))->toBe((int) round($total * 100))
            ->and(count(array_unique(array_column($notas, 'lc116'))))->toBe(count($notas))
            ->and(array_filter(array_column($notas, 'total'), fn ($t) => $t < 0))->toBe([]);
    }
});

it('UC-NFSEM-18 · acima do sublimite do Simples a nota diz que o ISS é por fora; dentro dele, pelo Simples', function () {
    nsjConfig($this->biz, ['aliquota_simples_nacional' => 9.5]);
    DB::table('nfe_business_configs')->insert(['business_id' => $this->biz, 'regime' => 'simples', 'tributacao_default' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    $regTrib = function (int $crt): array {
        DB::table('business')->where('id', $this->biz)->update(['regime' => $crt]);
        $p = app(Modules\NFSe\Services\NfseEmissaoService::class)->montarPayload(['competencia' => '2027-02', 'tomador_nome' => 'T', 'descricao' => 'Placa', 'lc116_codigo' => '24.01',
            'valor_servicos' => 1000, 'aliquota_iss' => 0.05, 'iss_retido' => true], $this->biz);
        $dps = (new Modules\NFSe\Adapters\SnNfseAdapter())->buildDps(new Modules\NFSe\DTO\NfseEmissaoPayload(...array_merge(get_object_vars($p), ['prestadorCnpj' => '11222333000181', 'rpsNumero' => '9'])))['infDPS']; // pii-allowlist (CNPJ sintético)

        return [$dps['prest']['regTrib']['opSimpNac'], $dps['prest']['regTrib']['regApTribSN'], $dps['valores']['trib']['tribMun']['pAliq']];
    };
    // Por fora, a alíquota é a do município: a Sefin recusa se a nota a informar (E0635).
    expect($regTrib(2))->toBe(['3', '2', null])->and($regTrib(1))->toBe(['3', '1', '5.00']);
});

it('UC-FCFG-38 · o serviço e o ISS se escolhem na tela, pelo nome, e a nota sai com eles', function () {
    $this->actingAs($this->usuarioComPermissoes(['fiscal.config.edit', 'nfse.emit', 'access_all_locations']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);

    expect(array_column($this->getJson('/nfse/servicos?q=adesivos')->assertOk()->json('servicos'), 'codigo'))->toBe(['240102']);
    $dados = ['ambiente' => 'homologacao', 'municipio_codigo_ibge' => '3205309', 'serie_default' => '1'];
    $this->post('/nfse/configuracao', $dados + ['servico' => '999999', 'aliquota_iss' => '7'])->assertSessionHasErrors(['servico', 'aliquota_iss']);
    $this->post('/nfse/configuracao', $dados + ['servico' => '240102', 'aliquota_iss' => '3.5'])->assertSessionHasNoErrors();

    $c = NfseProviderConfig::withoutGlobalScopes()->where('business_id', $this->biz)->first();
    expect([$c->lc116_codigo_default, $c->ctrib_nac_default, $c->aliquota_iss])->toBe(['24.01', '240102', '0.0350']);

    // Tela antiga, que não manda os dois campos: ficam como estavam.
    $this->post('/nfse/configuracao', $dados)->assertSessionHasNoErrors();
    expect(NfseProviderConfig::withoutGlobalScopes()->where('business_id', $this->biz)->value('lc116_codigo_default'))->toBe('24.01');

    // Trocar o serviço limpa a classificação do anterior.
    NfseProviderConfig::withoutGlobalScopes()->where('business_id', $this->biz)->update(['nbs_default' => '114090000', 'ibscbs_cst' => '000', 'ibscbs_cclasstrib' => '000001', 'ibscbs_cindop' => '100301']);
    $this->post('/nfse/configuracao', $dados + ['servico' => '130501', 'aliquota_iss' => '3.5'])->assertSessionHasNoErrors();
    $c = NfseProviderConfig::withoutGlobalScopes()->where('business_id', $this->biz)->first();
    expect([$c->lc116_codigo_default, $c->nbs_default, $c->ibscbs_cst])->toBe(['13.05', null, null]);
});

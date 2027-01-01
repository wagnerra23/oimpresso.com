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
use Tests\Support\CertificadoDeTeste;
use Tests\Support\EstoqueFixture;

/** Tenant fictício 98 (ADR 0358). O envio fica no Bus::fake: nada chega à prefeitura. */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: vendas e configuração da NFS-e vêm do schema real.');
    }
    Bus::fake([EmitirNfseJob::class]);
    CertificadoDeTeste::usar();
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
    nsjConfig($this->biz, ['aliquotas_por_servico' => '{"13.05":"0.0300"}']);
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

it('UC-NFSEM-17 · serviços iguais no nome e no valor, com códigos diferentes, são duas notas de verdade', function () {
    nsjConfig($this->biz, ['aliquotas_por_servico' => '{"13.05":"0.0300"}']);
    $venda = nsjVenda($this->biz, [['Acabamento', 300, '24.01'], ['Acabamento', 300, '13.05']], 600);
    nsjEmitir($this, $venda)->assertStatus(202)->assertJsonPath('notas', 2);

    $chaves = array_map(fn ($p) => $p->idempotencyKey(), nsjEnviadas());
    expect(array_unique($chaves))->toHaveCount(2);

    // A primeira saiu e a segunda falhou: a retentativa acha a mesma nota, e não cria uma terceira.
    DB::table('nfse_emissoes')->insert(['business_id' => $this->biz, 'transaction_id' => $venda->id, 'competencia' => now()->toDateString(), 'tomador_nome' => 'T', 'descricao' => 'd', 'lc116_codigo' => '24.01',
        'valor_servicos' => 300, 'status' => 'emitida', 'idempotency_key' => $chaves[0], 'created_at' => now(), 'updated_at' => now()]);
    nsjEmitir($this, $venda)->assertStatus(202)->assertJsonPath('notas', 1);
    expect(nsjEnviadas()[2]->idempotencyKey())->toBe($chaves[1]);
});

it('UC-NFSEM-17 · a nota de um código só mantém a chave de antes, e o que estava na fila sai mesmo assim', function () {
    nsjConfig($this->biz);
    nsjEmitir($this, nsjVenda($this->biz, [['Placa', 100, '']], 100))->assertStatus(202);
    $p = nsjEnviadas()[0];
    $antes = hash('sha256', implode('|', [$this->biz, $p->tomadorCnpj ?? $p->tomadorCpf, $p->valorServicos, $p->descricao, $p->competencia->format('Y-m'), "venda-{$p->transactionId}"]));
    expect($p->idempotencyKey())->toBe($antes);

    // O job serializado por uma versão sem os campos novos volta com eles desligados.
    $velho = $p;
    $texto = serialize($velho);
    foreach (['umaPorCodigo', 'issForaDoSimples'] as $campo) {
        $texto = str_replace('s:' . strlen($campo) . ':"' . $campo . '";b:0;', '', $texto);
    }
    $texto = (string) preg_replace_callback('/^(O:\d+:"[^"]+":)(\d+)/', fn (array $m): string => $m[1] . ((int) $m[2] - 2), $texto);
    $volta = unserialize($texto);
    expect($volta->idempotencyKey())->toBe($antes)->and($volta->issForaDoSimples)->toBeFalse()->and($volta->umaPorCodigo)->toBeFalse();
});

it('UC-NFSEM-19 · [valor] cada serviço sai com o ISS dele; sem o ISS do outro serviço, a nota não sai com o do padrão', function () {
    nsjConfig($this->biz);
    $regime = function (string $regime, int $crt): void {
        DB::table('nfe_business_configs')->updateOrInsert(['business_id' => $this->biz], ['regime' => $regime, 'tributacao_default' => '{}', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('business')->where('id', $this->biz)->update(['regime' => $crt]);
    };
    $itens = [['Placa', 600, '24.01'], ['Convite', 400, '13.05']];
    foreach ([['lucro_presumido', 3], ['simples', 2]] as [$nome, $crt]) {
        $regime($nome, $crt);
        $r = nsjEmitir($this, nsjVenda($this->biz, $itens, 1000))->assertStatus(422)->assertJsonPath('error', 'aliquota_iss_do_servico_ausente');
        expect($r->json('message'))->toContain('13.05')->and($r->json('acao.url'))->toBe('/fiscal/config?tab=ambiente#nfse');
    }
    Bus::assertNotDispatched(EmitirNfseJob::class);

    NfseProviderConfig::withoutGlobalScopes()->where('business_id', $this->biz)->first()->update(['aliquotas_por_servico' => ['13.05' => '0.0300']]);
    nsjEmitir($this, nsjVenda($this->biz, $itens, 1000))->assertStatus(202)->assertJsonPath('notas', 2);
    // À mão: 600 × 5% = 30,00; 400 × 3% = 12,00.
    expect(array_map(fn ($p) => $p->valorIss(), nsjEnviadas()))->toBe([30.0, 12.0]);

    // Dentro do Simples o ISS vai no DAS: vale o da empresa, e a nota não para.
    NfseProviderConfig::withoutGlobalScopes()->where('business_id', $this->biz)->first()->update(['aliquotas_por_servico' => null]);
    $regime('simples', 1);
    nsjEmitir($this, nsjVenda($this->biz, $itens, 1000))->assertStatus(202);
    expect(array_map(fn ($p) => $p->aliquotaIss, array_slice(nsjEnviadas(), 2)))->toBe([0.05, 0.05]);
});

it('UC-NFSEM-20 · [valor] em venda com mercadoria e serviço, o botão da ficha manda só o serviço, mesmo com o total no corpo', function () {
    nsjConfig($this->biz);
    $venda = nsjVenda($this->biz, [['Placa instalada', 600, ''], ['Caixa', 400, null]], 1000);
    nsjEmitir($this, $venda, ['valor_servicos' => 1000])->assertStatus(202)->assertJsonPath('notas', 1);
    expect(nsjEnviadas()[0]->valorServicos)->toBe(600.0)->and(nsjEnviadas()[0]->descricao)->toContain('Placa instalada')->not->toContain('Caixa');
});

// Contrato: resources/js/Pages/Sells/Index.casos.md (UC-SH-35).
it('UC-SH-35 · na venda só de serviço a lista "Pronto para faturar" responde pela NFS-e, e nada vai para a fila', function () {
    $ate = now()->addYear();
    $abre = true;
    $certificados = $this->mock(Modules\NfeBrasil\Services\CertificadoService::class);
    $certificados->shouldReceive('certificadoAtivo')->andReturnUsing(function () use (&$ate) {
        return $ate === null ? null : new Modules\NfeBrasil\Models\NfeCertificado(['valido_ate' => $ate]);
    });
    $certificados->shouldReceive('carregarCertificado')->andReturnUsing(function () use (&$abre) {
        return $abre ? ['pfx_binary' => 'x', 'senha' => 'x'] : throw new RuntimeException('Arquivo .pfx ausente no disco.');
    });
    nsjConfig($this->biz, ['lc116_codigo_default' => null, 'ctrib_nac_default' => null]);
    $venda = nsjVenda($this->biz, [['Instalação', 100, '']], 100);
    $lista = fn () => app(App\Services\Sells\ProntidaoDaVendaParaFaturar::class)->daVenda($this->biz, (int) $venda->id);
    $faltas = fn (array $l) => array_values(array_filter($l['itens'], fn ($i) => ! $i['ok'] && ! $i['informativo']));

    $r = nsjEmitir($this, $venda)->assertStatus(422)->json();
    $l = $lista();
    expect($l['faltam'])->toBe(1)->and($l['resumo'])->toStartWith('Falta 1 item para emitir a nota.')
        ->and($faltas($l)[0]['texto'])->toBe($r['message'])->and($faltas($l)[0]['acao'])->toBe($r['acao']);

    DB::table('nfse_provider_configs')->where('business_id', $this->biz)->update(['lc116_codigo_default' => '24.01', 'ctrib_nac_default' => '240102']);
    expect($lista()['pronto'])->toBeTrue()->and($lista()['resumo'])->toStartWith('Tudo certo para emitir a nota.');

    // Sem certificado a NFS-e era aceita no toque e só falhava na fila: a lista avisa antes.
    $ate = null;
    expect(array_column($faltas($lista()), 'chave'))->toBe(['certificado']);
    $ate = now()->subDay(); // vencido
    expect(array_column($faltas($lista()), 'chave'))->toBe(['certificado']);
    // Certificado que não abre também é falta, e a lista não quebra.
    [$ate, $abre] = [now()->addYear(), false];
    expect(array_column($faltas($lista()), 'chave'))->toBe(['certificado']);
    Bus::assertNotDispatched(EmitirNfseJob::class);
});

it('UC-NFSEM-20 · produto ainda a decidir junto do serviço segura a nota; empresa que nunca separou segue com o total', function () {
    nsjConfig($this->biz);
    $venda = nsjVenda($this->biz, [['Placa instalada', 600, ''], ['Kit', 400, null]], 1000);
    $kit = (int) DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->where('l.transaction_id', $venda->id)->where('p.name', 'Kit')->value('p.id');
    DB::table('nfe_naturezas_produto')->insert(['business_id' => $this->biz, 'product_id' => $kit, 'natureza' => 'pendente', 'created_at' => now(), 'updated_at' => now()]);
    nsjEmitir($this, $venda)->assertStatus(422)->assertJsonPath('error', 'natureza_pendente');

    nsjEmitir($this, nsjVenda($this->biz, [['Consultoria', 700, null], ['Visita', 300, null]], 1000))->assertStatus(202)->assertJsonPath('notas', 1);
    expect(nsjEnviadas()[0]->valorServicos)->toBe(1000.0);
});

it('UC-NFSEM-17 · se uma das duas saiu e a outra falhou, só a que falta volta; com as duas, nenhuma', function () {
    nsjConfig($this->biz, ['aliquotas_por_servico' => '{"13.05":"0.0300"}']);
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
        $p = app(Modules\NFSe\Services\NfseEmissaoService::class)->montarPayload(['competencia' => '2027-02', 'tomador_nome' => 'T', 'descricao' => 'Placa', 'lc116_codigo' => '24.01', 'ctrib_nac' => '240102',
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

it('UC-FCFG-40 · a tela pede o ISS dos outros serviços da empresa, grava o de cada um e não pergunta a quem é do Simples', function () {
    nsjConfig($this->biz);
    DB::table('nfe_business_configs')->insert(['business_id' => $this->biz, 'regime' => 'lucro_presumido', 'tributacao_default' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    nsjVenda($this->biz, [['Placa', 1, '24.01'], ['Convite', 1, '13.05'], ['Cartaz', 1, '13.05']], 3);
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.config.edit', 'nfse.emit', 'access_all_locations']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $daTela = fn (): array => (new ReflectionMethod(Modules\Fiscal\Http\Controllers\ConfigController::class, 'nfsePayload'))->invoke(app(Modules\Fiscal\Http\Controllers\ConfigController::class), $this->biz)['outrosServicos'];
    expect(array_map(fn (array $s) => [$s['codigo'], $s['aliquota']], $daTela()))->toBe([['13.05', null]]);

    $dados = ['ambiente' => 'homologacao', 'municipio_codigo_ibge' => '3205309', 'serie_default' => '1'];
    $this->post('/nfse/configuracao', $dados + ['iss_por_servico' => [['codigo' => '13.05', 'aliquota' => '7'], ['codigo' => '99.99', 'aliquota' => '2']]])
        ->assertSessionHasErrors(['iss_por_servico.0.aliquota', 'iss_por_servico.1.codigo']);
    $this->post('/nfse/configuracao', $dados + ['iss_por_servico' => [['codigo' => '13.05', 'aliquota' => '2.5']]])->assertSessionHasNoErrors();
    expect(array_column($daTela(), 'aliquota'))->toBe(['2.5'])
        ->and(NfseProviderConfig::withoutGlobalScopes()->where('business_id', $this->biz)->first()->aliquotas_por_servico)->toBe(['13.05' => '0.0250']);

    // Quem não manda a lista, ou manda vazia, não apaga o que está gravado.
    $this->post('/nfse/configuracao', $dados + ['iss_por_servico' => []])->assertSessionHasNoErrors();
    expect(array_column($daTela(), 'aliquota'))->toBe(['2.5']);

    DB::table('nfe_business_configs')->where('business_id', $this->biz)->update(['regime' => 'simples']);
    DB::table('business')->where('id', $this->biz)->update(['regime' => 1]);
    expect($daTela())->toBe([]);
});

it('UC-NFSEM-21 · sem certificado que assine, a NFS-e para no toque com o botão que resolve, e nada vai para a fila', function (?string $quando, string $frase) {
    nsjConfig($this->biz);
    CertificadoDeTeste::usar($quando);
    $venda = nsjVenda($this->biz, [['Placa', 100, '']], 100);

    $r = nsjEmitir($this, $venda)->assertStatus(422)->assertJsonPath('error', 'certificado_indisponivel');
    expect($r->json('message'))->toContain($frase)->and($r->json('acao'))->toBe(['label' => 'Enviar o certificado', 'url' => '/fiscal/config?tab=cert']);

    // O formulário "Emitir NFS-e" diz o mesmo, com o que foi digitado de volta na tela.
    $this->from('/nfse/emitir')->post('/nfse/emitir', ['competencia' => now()->format('Y-m'), 'tomador_nome' => 'Cliente', 'descricao' => 'Placa', 'lc116_codigo' => '24.01', 'ctrib_nac' => '240102',
        'valor_servicos' => 100, 'aliquota_iss' => 0.05, 'transaction_id' => $venda->id])->assertRedirect('/nfse/emitir')->assertSessionHasInput('descricao', 'Placa');
    expect(session('status'))->toBe(['success' => false, 'msg' => $r->json('message'), 'acao' => $r->json('acao')]);

    Bus::assertNotDispatched(EmitirNfseJob::class);
    expect(NfseEmissao::where('transaction_id', $venda->id)->count())->toBe(0);
})->with(['nenhum certificado' => [null, 'sem certificado digital'], 'certificado vencido' => ['-2 days', 'venceu']]);

it('UC-FNFSE-22 · a NFS-e recusada diz na lista o que fazer, com o botão que resolve e onde emitir de novo', function (string $gravado, string $texto, ?string $botao) {
    $venda = nsjVenda($this->biz, [['Placa', 100, '']], 100);
    $nota = new NfseEmissao();
    $nota->forceFill(['business_id' => $this->biz, 'transaction_id' => $venda->id, 'rps_numero' => '9', 'status' => 'erro', 'erro_mensagem' => $gravado]);
    $saida = app(Modules\NFSe\Services\SaidaDaNfseRecusada::class)->daNota($nota);

    expect($saida['texto'])->toContain($texto)->not->toContain('Configurações')->not->toContain('A1 inválido')
        ->and($saida['acao']['url'] ?? null)->toBe($botao)
        ->and($saida['deNovo'])->toBe(['label' => 'Emitir de novo pela venda', 'url' => "/sells?open={$venda->id}&aba=fiscal"]);
    $nota->transaction_id = null;
    expect(app(Modules\NFSe\Services\SaidaDaNfseRecusada::class)->daNota($nota)['deNovo'])->toBeNull();
    $nota->status = 'emitida';
    expect(app(Modules\NFSe\Services\SaidaDaNfseRecusada::class)->daNota($nota))->toBeNull();
})->with([
    // As três primeiras já estão gravadas assim em notas antigas; a quarta é a frase de hoje.
    'certificado, frase antiga' => ['Certificado A1 inválido ou expirado. Faça upload de um novo certificado em Configurações → NFSe.', 'sem certificado digital', '/fiscal/config?tab=cert'],
    'código do serviço, frase antiga' => ["Código de serviço LC 116 '24.01' não habilitado para este município. Verifique em Configurações → NFSe.", 'não aceita este código', '/fiscal/config?tab=ambiente#nfse'],
    'ISS, frase antiga' => ['Valor do ISS inválido (código E501). Verifique a alíquota configurada em Configurações → NFSe.', 'ISS não confere', '/fiscal/config?tab=ambiente#nfse'],
    'certificado, frase de hoje' => [(new Modules\NFSe\Exceptions\CertificadoInvalidoException())->getMessage(), 'sem certificado digital', '/fiscal/config?tab=cert'],
    'loja de outro CNPJ' => ['Esta venda é de uma loja com outro CNPJ, e a nota de serviço sai só pelo CNPJ da empresa. Emita pelo Emissor Nacional com o certificado da loja.', 'loja com outro CNPJ', '/fiscal/config?tab=ambiente#lojas'],
    'sem configuração' => ['A NFS-e desta empresa ainda não foi configurada. Preencha em Fiscal › Configuração › NFS-e e envie a nota de novo.', 'não foi configurada', '/fiscal/config?tab=ambiente#nfse'],
    'empresa não liberada na prefeitura' => ['CNPJ não autorizado para emissão de NFSe neste município (código L1). Regularize o cadastro na prefeitura.', 'Peça a liberação na prefeitura', null],
]);

it('UC-FNFSE-22 · erro que ninguém previu vira chamado, com o que o sistema disse', function () {
    $nota = new NfseEmissao();
    $nota->forceFill(['business_id' => $this->biz, 'rps_numero' => '9', 'status' => 'erro', 'erro_mensagem' => 'Falha no esquema XML do DF-e.']);
    $saida = app(Modules\NFSe\Services\SaidaDaNfseRecusada::class)->daNota($nota);
    expect($saida['texto'])->toBe('Falha no esquema XML do DF-e.')->and($saida['acao']['label'])->toBe('Avisar a equipe')->and($saida['acao']['avisar'])->toContain('Falha no esquema');
});

it('UC-FNFSE-23 · a lista e as Notas fiscais mostram o ISS em percentual: 0,03 no banco é 3', function () {
    $venda = nsjVenda($this->biz, [['Placa', 100, '']], 100);
    foreach ([[0.03, 3.0], [0.0279, 2.79]] as $i => [$fracao, $percentual]) {
        DB::table('nfse_emissoes')->insert(['business_id' => $this->biz, 'transaction_id' => $venda->id, 'rps_numero' => "R{$i}", 'numero' => "N{$i}", 'idempotency_key' => uniqid(), 'serie' => '1', 'competencia' => now()->startOfMonth()->toDateString(),
            'tomador_nome' => 'Cliente', 'lc116_codigo' => '24.01', 'descricao' => 'Placa', 'valor_servicos' => 100, 'aliquota_iss' => $fracao, 'valor_iss' => 100 * $fracao, 'status' => 'emitida', 'created_at' => now(), 'updated_at' => now()]);
        $nota = NfseEmissao::where('business_id', $this->biz)->where('rps_numero', "R{$i}")->firstOrFail();
        $linha = (new ReflectionMethod(Modules\Fiscal\Http\Controllers\NfseCockpitController::class, 'mapRow'))->invoke(app(Modules\Fiscal\Http\Controllers\NfseCockpitController::class), $nota);
        expect($linha['aliquotaIss'])->toBe($percentual)->and($linha['valueIss'])->toBe(round(100 * $fracao, 2));
    }
    session(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'nfse.view']));
    $unificadas = collect(app(Modules\Fiscal\Services\NotasUnifiedService::class)->listar())->where('kind', 'nfse')->pluck('iss', 'num');
    expect($unificadas['N0'])->toBe(3.0)->and($unificadas['N1'])->toBe(2.79);
});

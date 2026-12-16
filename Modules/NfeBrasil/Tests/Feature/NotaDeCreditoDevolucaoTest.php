<?php

declare(strict_types=1);

// @covers-us US-SELL-066 — Devolução V3.2, onda 4: "Abater" com Nota de Crédito (finNFe 5, tpNFCredito 04).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\DevolucaoService;
use Modules\NfeBrasil\Services\NfeService;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Onda 4 · a Nota de Crédito do abatimento (NT 2025.002-RTC v1.52; decisão do Luiz em 2026-12-08:
 * sai SEM ICMS, PIS e COFINS — valor e IBS/CBS proporcionais —, atrás de `fiscal.nota_credito`).
 *
 * A NF-e de venda de origem e a Nota de Crédito são montadas pelo próprio `NfeService::buildXml` (o
 * XML que iria à SEFAZ). Tenant fictício 98 (ADR 0358); nunca biz=4.
 *
 * REGRA MESTRE — CONTA À MÃO (independente do código):
 *
 *   origem: 1 banner × 500,00 · CFOP 5102 · ICMS 18% = 90,00 · IBS 0,1% = 0,50 · CBS 0,9% = 4,50
 *   abater 10% do banner (saldo 1, nada abatido antes): base 1 × 500,00 = 500,00 · 10% = 50,00
 *   r = 50,00 ÷ 500,00 = 0,1
 *     vProd 50,00 · qCom 1 · vUnCom 50,00 · CFOP 5102 → 1202 (espelho [VAR], contador)
 *     IBS vBC 500,00 × 0,1 = 50,00 · vIBS 0,50 × 0,1 = 0,05 · vCBS 4,50 × 0,1 = 0,45
 *     ICMS, PIS e COFINS: não vão · vNF 50,00
 *   abater 600,00 de um item de 500,00: recusa (passa do valor do item)
 *   a chave desligada: venda com NF-e 55 autorizada fica `bloqueado`; ligada: `nota`
 *
 * Não roda local (proibicoes.md: Pest só no CI).
 */

const NC4_NUMERO = 994101;

function nc4MySql(): void
{
    if (DB::connection()->getDriverName() === 'sqlite') {
        test()->markTestSkipped('MySQL-only: buildXml lê nfe_business_configs e a situação lê nfe_emissoes.');
    }
}

function nc4Make(int $bizId, int $regime, array $dados): string
{
    $svc = new NfeService(\Mockery::mock(CertificadoService::class));
    $business = (object) ['id' => $bizId, 'cidade_id' => 0, 'regime' => $regime, 'ambiente' => 2, 'numero_serie_nfe' => '1'];
    $emit = [
        'uf' => 'SC', 'cod_municipio' => '4218707', 'municipio' => 'TUBARAO',
        'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA TESTE NOTA CREDITO LTDA', // pii-allowlist (CNPJ fictício de documentação)
        'nome_fantasia' => 'TESTE', 'ie' => '255555555', 'crt' => $regime,
        'logradouro' => 'RUA DE TESTE', 'numero_end' => '100', 'bairro' => 'CENTRO', 'cep' => '88701000', 'ambiente' => 2,
    ];
    $emissao = new NfeEmissao();
    $emissao->business_id = $bizId;
    $emissao->modelo = '55';
    $emissao->serie = '1';
    $emissao->numero = 1;

    $m = new ReflectionMethod(NfeService::class, 'buildXml');
    $m->setAccessible(true);

    return (string) $m->invoke($svc, $business, $emissao, $dados, $emit);
}

/** A NF-e de venda: 1 banner × 500,00 com ICMS 18% e IBS/CBS (regime normal, PL_010). */
function nc4Origem(int $bizId): string
{
    return nc4Make($bizId, 3, [
        'nat_op' => 'VENDA DE MERCADORIA',
        'dest' => [
            'nome' => 'CLIENTE TESTE LTDA', 'cnpj' => '11222333000181', 'ind_ie_dest' => '9', // pii-allowlist (CNPJ fictício)
            'logradouro' => 'AV DO CLIENTE', 'numero' => '200', 'bairro' => 'CENTRO',
            'municipio' => 'TUBARAO', 'cod_municipio' => '4218707', 'uf' => 'SC', 'cep' => '88701000',
        ],
        'dets' => [[
            'cprod' => 'BANNER', 'xprod' => 'BANNER 3X1', 'ncm' => '49111090', 'cfop' => '5102',
            'ucm' => 'UN', 'qcom' => 1.0, 'vuncom' => 500.00, 'vprod' => 500.00, 'utrib' => 'UN',
            'qtrib' => 1.0, 'vuntrib' => 500.00, 'ind_tot' => 1,
            'icms' => ['cst_csosn' => '00', 'orig' => 0, 'modbc' => 3, 'vbc' => 500.00, 'picms' => 18.0, 'vicms' => 90.00],
            'pis' => ['cst' => '01', 'vbc' => 500.00, 'ppis' => 1.65, 'vpis' => 8.25],
            'cofins' => ['cst' => '01', 'vbc' => 500.00, 'pcofins' => 7.60, 'vcofins' => 38.00],
            'ibscbs' => ['cst' => '000', 'c_class_trib' => '000001', 'vbc' => 500.00,
                'aliquota_ibs' => 0.001, 'aliquota_cbs' => 0.009, 'valor_ibs' => 0.50, 'valor_cbs' => 4.50],
        ]],
        'total' => ['v_prod' => 500.00, 'v_bc_icms' => 500.00, 'v_icms' => 90.00, 'v_pis' => 8.25, 'v_cofins' => 38.00,
            'v_nf' => 500.00, 'v_desc' => 0, 'v_frete' => 0],
        'pag' => [['tpag' => '01', 'vpag' => 500.00]],
    ]);
}

function nc4Svc(): DevolucaoService
{
    return new DevolucaoService(new NfeService(\Mockery::mock(CertificadoService::class)));
}

function nc4Tag(string $xml, string $tag): string
{
    return preg_match("#<{$tag}>([^<]*)</{$tag}>#", $xml, $mm) ? $mm[1] : '';
}

afterEach(function () {
    \Mockery::close();
});

it('UC-DVREG-16 [V0] a Nota de Crédito leva o valor abatido, o CFOP espelho e o IBS/CBS proporcional, sem ICMS/PIS/COFINS', function () {
    nc4MySql();
    $biz = (int) test()->seededTenant()->id;
    $origem = nc4Origem($biz);
    $chave = preg_match('#Id="NFe(\d{44})"#', $origem, $mm) ? $mm[1] : '';
    expect($chave)->toHaveLength(44);

    $nc = nc4Svc()->montarNotaDeCredito($origem, [1 => ['quantidade' => 1.0, 'valor' => 50.00]]);
    $det = $nc['dets'][0];

    expect($det['vprod'])->toBe(50.0)                       // 10% de 500,00
        ->and($det['qcom'])->toBe(1.0)
        ->and($det['vuncom'])->toBe(50.0)
        ->and($det['cfop'])->toBe('1202')                  // 5102 → 1202
        ->and($det['sem_tributos_classicos'])->toBeTrue()
        ->and(isset($det['icms']) || isset($det['pis']) || isset($det['cofins']))->toBeFalse()
        ->and($det['ibscbs']['vbc'])->toBe(50.0)            // 500,00 × 0,1
        ->and($det['ibscbs']['valor_ibs'])->toBe(0.05)      // 0,50 × 0,1
        ->and($det['ibscbs']['valor_cbs'])->toBe(0.45)      // 4,50 × 0,1
        ->and($nc['total']['v_prod'])->toBe(50.0)
        ->and($nc['total']['v_icms'])->toBe(0.0)
        ->and($nc['total']['v_nf'])->toBe(50.0)
        ->and($nc['chave'])->toBe($chave);

    // O XML de verdade (buildXml), numa empresa do Simples FORA da reforma: a Nota de Crédito sai no
    // PL_010 mesmo assim (tpNFCredito só existe nele) e o IBS/CBS vai.
    $xml = nc4Make($biz, 1, [
        'nat_op' => 'NOTA DE CREDITO - REDUCAO DE VALORES',
        'fin_nfe' => 5,
        'tp_nf_credito' => '04',
        'tp_nf' => 0,
        'id_dest' => $nc['origem']['id_dest'],
        'dest' => $nc['dest'],
        'dets' => $nc['dets'],
        'total' => $nc['total'],
        'pag' => [['tpag' => '90', 'vpag' => 0]],
        'ref_nfe' => $chave,
    ]);

    expect(nc4Tag($xml, 'finNFe'))->toBe('5')
        ->and(nc4Tag($xml, 'tpNFCredito'))->toBe('04')
        ->and(nc4Tag($xml, 'tpNF'))->toBe('0')
        ->and(nc4Tag($xml, 'refNFe'))->toBe($chave)
        ->and(nc4Tag($xml, 'CFOP'))->toBe('1202')
        ->and(nc4Tag($xml, 'vProd'))->toBe('50.00')
        ->and(nc4Tag($xml, 'vNF'))->toBe('50.00')
        ->and(str_contains($xml, '<ICMS>'))->toBeFalse()
        ->and(str_contains($xml, '<PIS>'))->toBeFalse()
        ->and(str_contains($xml, '<COFINS>'))->toBeFalse()
        ->and(str_contains($xml, '<IBSCBS>'))->toBeTrue()
        ->and(str_contains($xml, '<DFeReferenciado>'))->toBeFalse(); // VC02-10: o tipo 04 não aceita (rejeição 1042)
});

it('UC-DVREG-16 [V0] abater mais do que o item vale na nota é recusado', function () {
    nc4MySql();
    $origem = nc4Origem((int) test()->seededTenant()->id);

    expect(fn () => nc4Svc()->montarNotaDeCredito($origem, [1 => ['quantidade' => 1.0, 'valor' => 600.00]]))
        ->toThrow(RuntimeException::class, 'passa do valor do item');
    expect(fn () => nc4Svc()->montarNotaDeCredito($origem, [2 => ['quantidade' => 1.0, 'valor' => 10.00]]))
        ->toThrow(RuntimeException::class, 'não existem na nota de origem');
});

it('UC-DVREG-17 a chave da Nota de Crédito decide: desligada bloqueia a venda com NF-e; sem NF-e abate só no financeiro', function () {
    nc4MySql();
    $biz = (int) test()->seededTenant()->id;
    config(['nfebrasil.devolucao_pela_venda' => true, 'nfebrasil.devolucao_pela_venda_business_ids' => [],
        'fiscal.nota_credito' => false, 'fiscal.nota_credito_business_ids' => []]);
    $vendaSemNota = (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid',
        'transaction_date' => now(), 'final_total' => 10, 'total_before_tax' => 10, 'created_by' => \Tests\Support\EstoqueFixture::userId($biz),
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $vendaComNota = (int) DB::table('transactions')->insertGetId([
        'business_id' => $biz, 'type' => 'sell', 'status' => 'final', 'payment_status' => 'paid',
        'transaction_date' => now(), 'final_total' => 500, 'total_before_tax' => 500, 'created_by' => \Tests\Support\EstoqueFixture::userId($biz),
        'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    NfeEmissao::withoutGlobalScopes()->create([
        'business_id' => $biz, 'transaction_id' => $vendaComNota, 'modelo' => '55', 'serie' => '1',
        'numero' => NC4_NUMERO, 'chave_44' => str_repeat('4', 44), 'status' => 'autorizada',
        'xml_path' => 'nfe-brasil/nc4/x.xml', 'valor_total' => 500,
    ]);
    $svc = nc4Svc();

    expect($svc->situacaoParaCredito($biz, $vendaSemNota)['modo'])->toBe('financeiro');
    $bloqueada = $svc->situacaoParaCredito($biz, $vendaComNota);
    expect($bloqueada['modo'])->toBe('bloqueado')
        ->and($bloqueada['motivo'])->toContain('validação do contador');

    config(['fiscal.nota_credito' => true]);
    expect($svc->situacaoParaCredito($biz, $vendaComNota)['modo'])->toBe('nota');

    // Lista de empresas: só as listadas.
    config(['fiscal.nota_credito_business_ids' => [$biz + 100000]]);
    expect(DevolucaoService::notaCreditoLigadaPara($biz))->toBeFalse();
});

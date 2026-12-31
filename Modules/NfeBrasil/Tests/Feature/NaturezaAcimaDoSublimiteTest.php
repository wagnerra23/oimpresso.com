<?php

declare(strict_types=1);

// @covers-us US-NFE-010 — acima do sublimite (CRT 2) a nota sai com o que a tela mostra, ou é recusada com o motivo.
// @covers R-NFE-049

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Exceptions\TributacaoNaoConfiguradaException;
use Modules\NfeBrasil\Models\NfeLocalEmissor;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Operacoes\NotaDeOperacao;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

const NST_URL = '/nfe-brasil/tributacao/naturezas';

/** Empresa fictícia 98, em SC. A natureza nasce pela rota da tela, com o que a tela traz preenchido. Nada é assinado nem enviado. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: a configuração fiscal vem do schema real.');
    }
    $this->biz = (int) $this->seededTenant()->id;
    foreach (['nfe_icms_uf', 'nfe_fiscal_rules', 'nfe_operacoes_fiscais', 'nfe_locais_emissores', 'nfe_business_configs'] as $tabela) {
        DB::table($tabela)->where('business_id', $this->biz)->delete();
    }
    $cidade = (int) (DB::table('cities')->value('id') ?? DB::table('cities')->insertGetId(['nome' => 'Tubarao', 'uf' => 'SC']));
    DB::table('cidades')->updateOrInsert(['id' => $cidade], ['descricao' => 'Tubarao', 'uf' => 'SC', 'officeimpresso_codigo' => 4218707, 'business_id' => $this->biz]);
    DB::table('business')->where('id', $this->biz)->update(['regime' => 1, 'cidade_id' => $cidade, 'cnpj' => '11222333000181', 'razao_social' => 'EMPRESA DE TESTE LTDA', // pii-allowlist (documento fictício)
        'ie' => '251040852', 'rua' => 'RUA B', 'numero' => '1', 'bairro' => 'CENTRO', 'cep' => '88701000']);
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'SC']);
    nstPadrao($this->biz, ['csosn' => '102', 'aliquota_icms' => 0]);
    config(['feature-flags.forced_on' => 'useV2NfeNaturezas']);
    $this->actingAs($this->usuarioComPermissoes(['nfe.tributacao.manage']));
});

function nstPadrao(int $biz, array $tributacao): void
{
    DB::table('nfe_business_configs')->updateOrInsert(['business_id' => $biz], ['regime' => 'simples', 'created_at' => now(), 'updated_at' => now(),
        'tributacao_default' => json_encode(['ncm_default' => '49111090', 'cfop' => '5102'] + $tributacao)]);
}

/** Remessa como a tela abre: o CST 00 e o PIS/COFINS 01 vêm preenchidos por trás do CSOSN. */
function nstRemessa(array $mudar = []): array
{
    return array_replace_recursive([
        'nome' => 'Remessa de teste', 'tipo' => 'S', 'fin' => '1', 'ativo' => true, 'ref' => false, 'cfop' => ['in' => '5915', 'out' => '6915', 'ext' => ''],
        'icms' => ['cst' => '00', 'csosn' => '400', 'origem' => 'fixa', 'p' => 12, 'modbc' => '3', 'red' => 0, 'pDif' => 0, 'pCredSN' => 0, 'bFrete' => true, 'bIPI' => false, 'bDesc' => true,
            'st' => ['modbcst' => '4', 'mvaOrig' => 'produto', 'mva' => 0, 'redB' => 0], 'difal' => false, 'fcp' => false],
        'ipi' => ['on' => false, 'cst' => '53', 'cEnq' => '999', 'origem' => 'produto', 'p' => 0],
        'pis' => ['cst' => '01', 'cstSN' => '49', 'origem' => 'regime', 'p' => 0, 'exclICMS' => true],
        'cofins' => ['cst' => '01', 'cstSN' => '49', 'origem' => 'regime', 'p' => 0, 'exclICMS' => true],
        'ibs' => ['on' => false, 'cst' => '000', 'cClass' => '000001', 'origem' => 'padrao', 'pUF' => 0.1, 'pMun' => 0, 'pCBS' => 0.9, 'pRed' => 0],
    ], $mudar);
}

/** Um item de 1.000,00 pela natureza. @return array<string,mixed> */
function nstItem(int $biz, int $natureza, int $crt, ?int $crtDaLoja = null): array
{
    return (new NfeService(Mockery::mock(CertificadoService::class)))->montarItensNfe(
        linhas: [['sell_line_id' => null, 'product_id' => null, 'cprod' => 'X', 'xprod' => 'PRODUTO DE TESTE', 'ncm' => '49111090', 'unidade' => 'UN', 'quantidade' => 1.0, 'valor_unitario' => 1000.0]],
        valorNota: 1000.0, frete: 0.0, ncmDefault: '49111090', motor: app(MotorTributarioService::class), businessId: $biz, ufOrigem: 'SC', ufDestino: 'SC',
        crtEmitente: $crtDaLoja, operacaoId: $natureza, crtDaNota: $crt,
    )['dets'][0];
}

/** @return array{0:string,1:float,2:string,3:float,4:string,5:float} ICMS, PIS e COFINS: código e valor */
function nstImposto(array $det): array
{
    return [$det['icms']['cst_csosn'], $det['icms']['vicms'], $det['pis']['cst'], $det['pis']['vpis'], $det['cofins']['cst'], $det['cofins']['vcofins']];
}

it('UC-NFTR-104 · natureza salva com o CSOSN na tela não sai com o CST que ninguém viu', function () {
    $id = (int) $this->postJson(NST_URL, nstRemessa())->assertCreated()->json('id');
    // No Simples comum a remessa sai sem imposto, com o que a tela mostra.
    expect(nstImposto(nstItem($this->biz, $id, 1)))->toBe(['400', 0.0, '49', 0.0, '49', 0.0]);

    // A empresa passa do sublimite: antes saía ICMS 120,00, PIS 6,50 e COFINS 30,00, sem ninguém ter escolhido.
    DB::table('business')->where('id', $this->biz)->update(['regime' => 2]);
    expect(fn () => nstItem($this->biz, $id, 2))->toThrow(TributacaoNaoConfiguradaException::class, 'confira o CST e salve');
    // A lista mostra o regime e a pendência.
    $lista = $this->getJson(NST_URL)->assertOk()->assertJsonPath('regime', 'SE')->assertJsonPath('regimes', ['SE']);
    expect(collect($lista->json('naturezas'))->firstWhere('id', $id)['pendencias'])->toBe(1);

    // Quem confere escolhe a suspensão (50): a nota sai com ela, e o PIS e a COFINS seguem os do Simples.
    $this->putJson(NST_URL . "/{$id}", nstRemessa(['icms' => ['cst' => '50']]))->assertOk();
    expect(nstImposto(nstItem($this->biz, $id, 2)))->toBe(['50', 0.0, '49', 0.0, '49', 0.0])
        ->and(collect($this->getJson(NST_URL)->json('naturezas'))->firstWhere('id', $id)['pendencias'])->toBe(0);
});

it('UC-NFTR-104 · com o CST 00 conferido sai o ICMS dele, e o PIS e a COFINS continuam no Simples', function () {
    DB::table('business')->where('id', $this->biz)->update(['regime' => 2]);
    $id = (int) $this->postJson(NST_URL, nstRemessa())->assertCreated()->json('id');
    // 1.000,00 × 12% = 120,00. PIS e COFINS: 49, sem valor.
    expect(nstImposto(nstItem($this->biz, $id, 2)))->toBe(['00', 120.0, '49', 0.0, '49', 0.0]);

    // PIS com alíquota própria, digitada: 1.000,00 − 120,00 de ICMS = 880,00 × 1% = 8,80, com a caixa "Tirar o ICMS da base" à vista.
    $this->putJson(NST_URL . "/{$id}", nstRemessa(['pis' => ['cstSN' => '01', 'origem' => 'fixa', 'p' => 1]]))->assertOk();
    expect(nstImposto(nstItem($this->biz, $id, 2)))->toBe(['00', 120.0, '01', 8.8, '49', 0.0]);

    // A conferência olha o CST que vale: CFOP de ST já retido pede o 60, e não o CSOSN 500.
    expect(collect($this->postJson(NST_URL . '/conferir', nstRemessa(['cfop' => ['in' => '5405'], 'icms' => ['csosn' => '500']]))->assertOk()->json('alertas'))->pluck('mensagem')->all())
        ->toContain('CFOP de ST já retido pede CST 60.');
});

it('UC-NFTR-104 · venda de imobilizado: a redução da base só vale depois de vista', function () {
    $venda = nstRemessa(['nome' => 'Venda de imobilizado', 'cfop' => ['in' => '5551', 'out' => '6551'], 'icms' => ['cst' => '20', 'csosn' => '900', 'red' => 80]]);
    $id = (int) $this->postJson(NST_URL, $venda)->assertCreated()->json('id');
    DB::table('business')->where('id', $this->biz)->update(['regime' => 2]);
    expect(fn () => nstItem($this->biz, $id, 2))->toThrow(TributacaoNaoConfiguradaException::class, 'Venda de imobilizado');

    $this->putJson(NST_URL . "/{$id}", $venda)->assertOk();
    $det = nstItem($this->biz, $id, 2);
    // Base 1.000,00 × 20% = 200,00 × 12% = 24,00.
    expect($det['icms']['vbc'])->toBe(200.0)->and(nstImposto($det))->toBe(['20', 24.0, '49', 0.0, '49', 0.0]);
});

it('UC-NFTR-105 · com uma loja acima do sublimite a tela mostra os dois códigos e a nota de cada loja sai com o seu', function () {
    $id = (int) $this->postJson(NST_URL, nstRemessa())->assertCreated()->json('id');
    $loja = (int) DB::table('business_locations')->where('business_id', $this->biz)->value('id');
    NfeLocalEmissor::withoutGlobalScopes()->create(['business_id' => $this->biz, 'location_id' => $loja, 'crt' => 2]);

    $this->getJson(NST_URL)->assertOk()->assertJsonPath('regime', 'SN')->assertJsonPath('regimes', ['SN', 'SE']);
    expect(nstImposto(nstItem($this->biz, $id, 1)))->toBe(['400', 0.0, '49', 0.0, '49', 0.0])
        ->and(fn () => nstItem($this->biz, $id, 2, 2))->toThrow(TributacaoNaoConfiguradaException::class, 'confira o CST e salve');

    $this->putJson(NST_URL . "/{$id}", nstRemessa(['icms' => ['cst' => '41']]))->assertOk();
    expect(nstImposto(nstItem($this->biz, $id, 1)))->toBe(['400', 0.0, '49', 0.0, '49', 0.0])
        ->and(nstImposto(nstItem($this->biz, $id, 2, 2)))->toBe(['41', 0.0, '49', 0.0, '49', 0.0]);
});

/** A nota sem venda, até o XML. */
function nstOperacao(object $t, array $pedido, float $valor = 1000): SimpleXMLElement
{
    FuncoesDoFiscal::definir($t->biz, ['operacoes']);
    $produto = $t->produto ??= EstoqueFixture::singleProduct($t->biz, false)->productId;
    DB::table('products')->where('id', $produto)->update(['ncm' => '49111090']);
    $contato = $t->contato ??= (int) DB::table('contacts')->insertGetId(($pedido['contato'] ?? []) + ['business_id' => $t->biz, 'created_by' => EstoqueFixture::userId($t->biz), 'type' => 'both', 'name' => 'Oficina de Teste Ltda',
        'is_default' => 0, 'tax_number' => '99.888.777/0001-99', 'state' => 'SC', 'city' => 'Tubarao', 'city_code' => '4218707', 'address_line_1' => 'Rua D', 'numero' => '5', // pii-allowlist (documento fictício)
        'neighborhood' => 'Centro', 'zip_code' => '88701000', 'created_at' => now(), 'updated_at' => now()]);
    $xml = app(NotaDeOperacao::class)->previa($t->biz, ['pedido' => 'teste', 'operacao' => $pedido['operacao'], 'contact_id' => $contato, 'extra' => $pedido['extra'] ?? [],
        'itens' => [['product_id' => $produto, 'quantidade' => 1, 'valor' => $valor] + ($pedido['item'] ?? [])]]);

    return simplexml_load_string(str_replace(' xmlns="http://www.portalfiscal.inf.br/nfe"', '', $xml))->infNFe;
}

it('UC-FNFE-147 · a remessa sem venda segue a natureza do mesmo CFOP com o CST que a tela mostra', function () {
    $id = (int) $this->postJson(NST_URL, nstRemessa())->assertCreated()->json('id');
    DB::table('business')->where('id', $this->biz)->update(['regime' => 2]);
    expect(fn () => nstOperacao($this, ['operacao' => 'conserto_ida']))->toThrow(TributacaoNaoConfiguradaException::class, 'confira o CST e salve');

    // Antes, esta nota saía com o CSOSN 400, que a SEFAZ recusa no CRT 2 (rejeição 591).
    $this->putJson(NST_URL . "/{$id}", nstRemessa(['icms' => ['cst' => '50']]))->assertOk();
    $imposto = nstOperacao($this, ['operacao' => 'conserto_ida'])->det->imposto;
    expect((string) $imposto->ICMS->ICMS40->CST)->toBe('50')->and((string) $imposto->PIS->PISOutr->CST)->toBe('49')->and((string) $imposto->PIS->PISOutr->vPIS)->toBe('0.00');
});

it('UC-FNFE-147 · a consignação sai com o CST da tributação padrão, o que a tela mostra', function () {
    // Com os dois códigos gravados, a tela da Configuração padrão mostra o CST.
    nstPadrao($this->biz, ['csosn' => '102', 'cst' => '00', 'aliquota_icms' => 0.17]);
    DB::table('business')->where('id', $this->biz)->update(['regime' => 2]);
    $n = nstOperacao($this, ['operacao' => 'consignacao_ida']);
    expect((string) $n->det->imposto->ICMS->ICMS00->vICMS)->toBe('170.00')->and((string) $n->total->ICMSTot->vICMS)->toBe('170.00');
});

it('UC-FNFE-147 · a importação leva o CST 00 com o ICMS digitado', function () {
    DB::table('business')->where('id', $this->biz)->update(['regime' => 2]);
    // Aduaneiro 830,00 ÷ 0,83 = base 1.000,00; ICMS 170,00.
    $n = nstOperacao($this, ['operacao' => 'importacao', 'contato' => ['name' => 'Test Trading Inc', 'tax_number' => null, 'state' => null, 'city' => null, 'city_code' => null, 'zip_code' => null],
        'extra' => ['pais_codigo' => '1600', 'pais_nome' => 'China', 'cidade' => 'Shenzhen', 'di_numero' => '26BR00001234567', 'di_data' => '01/12/2026', 'di_local' => 'Itajai', 'di_uf' => 'SC',
            'di_desembaraco' => '05/12/2026', 'di_via' => '4', 'di_exportador' => 'EXP1'],
        'item' => ['extra' => ['ii' => '0', 'ipi' => '0', 'pis' => '0', 'cofins' => '0', 'despesas' => '0', 'icms' => '17', 'adicao' => '1', 'fabricante' => 'F']]], 830);
    expect((string) $n->det->imposto->ICMS->ICMS00->vBC)->toBe('1000.00')->and((string) $n->det->imposto->ICMS->ICMS00->vICMS)->toBe('170.00');
});

it('UC-NFTR-105 · quem usa CST acima do sublimite não recebe o aviso para voltar ao CSOSN', function () {
    DB::table('business')->where('id', $this->biz)->update(['regime' => 2]);
    $corpo = ['regime' => 'simples', 'ncm_default' => '49111090', 'cfop_default' => '5102', 'aliquota_icms' => 0.17, 'aliquota_pis' => 0, 'aliquota_cofins' => 0];
    $this->post(route('nfe-brasil.tributacao.config.upsert'), $corpo + ['cst' => '000'])->assertSessionHas('success')->assertSessionMissing('info');
    $this->post(route('nfe-brasil.tributacao.config.upsert'), $corpo + ['csosn' => '102'])
        ->assertSessionHas('info', fn (string $aviso) => str_contains($aviso, 'Simples acima do sublimite usa CST'));

    $aviso = fn (string $codigo) => collect(app(NfeService::class)->avisosFiscaisDosItens($this->biz, [['cfop' => '5102', 'icms' => ['cst_csosn' => $codigo]]], [[]], null))->pluck('avisos')->flatten()->implode(' ');
    expect($aviso('00'))->not->toContain('usa CSOSN')->and($aviso('102'))->toContain('usa CST');
});

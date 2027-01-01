<?php

declare(strict_types=1);

// Contrato: resources/js/Pages/Nfse/Show.casos.md (UC-NFSD-12). Leiaute: Nota Técnica SE/CGNFS-e 008/2026.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\NFSe\Models\NfseEmissao;
use Modules\NFSe\Services\Danfse;

/** Tenant fictício 98 (ADR 0358). XML inventado, no formato do XSD v1.01. */
uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: a nota e o cadastro de cidades vêm do schema real.');
    }
    $this->biz = (int) $this->seededTenant()->id;
});

const DANFSE_CHAVE = '32053092212345678000195000000000001226127654321098'; // pii-allowlist (fictício)

/** @param array<string,string> $trocar */
function danfseXml(array $trocar = []): string
{
    $xml = '<?xml version="1.0" encoding="UTF-8"?><NFSe xmlns="http://www.sped.fazenda.gov.br/nfse" versao="1.01"><infNFSe Id="NFS' . DANFSE_CHAVE . '">'
        . '<xLocEmi>Vitória</xLocEmi><xLocPrestacao>Vitória</xLocPrestacao><nNFSe>12</nNFSe><cLocIncid>3205309</cLocIncid><xLocIncid>Vitória</xLocIncid>'
        . '<xTribNac>Serviços de confecção de placas, sinalização visual, banners, adesivos e congêneres.</xTribNac><ambGer>2</ambGer><tpEmis>1</tpEmis><cStat>100</cStat><dhProc>2026-12-30T14:05:09-03:00</dhProc><nDFSe>1</nDFSe>'
        . '<emit><CNPJ>12345678000195</CNPJ><IM>4567</IM><xNome>GRÁFICA FICTÍCIA LTDA</xNome><enderNac><xLgr>Rua das Placas</xLgr><nro>10</nro><xBairro>Centro</xBairro><cMun>3205309</cMun><UF>ES</UF><CEP>29010000</CEP></enderNac><fone>2733334444</fone><email>nota@grafica.exemplo</email></emit>' // pii-allowlist (fictício)
        . '<valores><vBC>200.00</vBC><pAliqAplic>5.00</pAliqAplic><vISSQN>10.00</vISSQN><vLiq>200.00</vLiq></valores>'
        . '<DPS versao="1.01"><infDPS Id="DPS1"><tpAmb>2</tpAmb><dhEmi>2026-12-30T14:05:00-03:00</dhEmi><verAplic>oimpresso</verAplic><serie>1</serie><nDPS>34</nDPS><dCompet>2026-12-30</dCompet><tpEmit>1</tpEmit><cLocEmi>3205309</cLocEmi>'
        . '<prest><CNPJ>12345678000195</CNPJ><regTrib><opSimpNac>3</opSimpNac><regApTribSN>2</regApTribSN><regEspTrib>0</regEspTrib></regTrib></prest>' // pii-allowlist (fictício)
        . '<toma><CPF>11144477735</CPF><xNome>Cliente de Teste</xNome><end><endNac><cMun>4218707</cMun><CEP>88701000</CEP></endNac><xLgr>Rua A</xLgr><nro>5</nro><xBairro>Centro</xBairro></end></toma>' // pii-allowlist (fictício)
        . '<serv><locPrest><cLocPrestacao>3205309</cLocPrestacao></locPrest><cServ><cTribNac>240102</cTribNac><xDescServ>Banner 2 x 1 m com ilhós &amp; bastão</xDescServ><cNBS>114090000</cNBS></cServ><infoCompl><xPed>778</xPed></infoCompl></serv>'
        . '<valores><vServPrest><vServ>200.00</vServ></vServPrest><trib><tribMun><tribISSQN>1</tribISSQN><tpRetISSQN>1</tpRetISSQN></tribMun><totTrib><pTotTribSN>8.50</pTotTribSN></totTrib></trib></valores></infDPS></DPS></infNFSe></NFSe>';

    return strtr($xml, $trocar);
}

/** @param array<string,mixed> $mudar */
function danfseNota(int $biz, array $mudar = []): NfseEmissao
{
    return NfseEmissao::withoutGlobalScopes()->findOrFail(DB::table('nfse_emissoes')->insertGetId($mudar + ['business_id' => $biz, 'numero' => '12', 'serie' => '1', 'status' => 'emitida',
        'competencia' => '2026-12-01', 'tomador_nome' => 'Cliente de Teste', 'tomador_cpf' => '11144477735', 'descricao' => 'Banner', 'valor_servicos' => 200, 'aliquota_iss' => 0.05, 'valor_iss' => 10, // pii-allowlist (fictício)
        'lc116_codigo' => '24.01', 'idempotency_key' => uniqid('danfse', true), 'xml_retorno' => danfseXml(), 'created_at' => now(), 'updated_at' => now()]));
}

it('UC-NFSD-12 · o papel leva o que está no XML, na ordem e com as palavras da nota técnica', function () {
    DB::table('cidades')->insert(['business_id' => $this->biz, 'descricao' => 'Tubarão', 'uf' => 'SC', 'officeimpresso_codigo' => 4218707]);
    $d = app(Danfse::class)->dados(danfseXml());

    expect($d['chave'])->toBe(DANFSE_CHAVE)->and($d['homologacao'])->toBeTrue()->and($d['marca'])->toBeNull()
        ->and($d['nota']['Número da NFS-e'])->toBe('12')->and($d['nota']['Data e Hora da Emissão da NFS-e'])->toBe('30/12/2026 14:05:09')->and($d['nota']['Situação da NFS-e'])->toBe('NFS-e Gerada')
        ->and($d['prestador']['nome'])->toBe('GRÁFICA FICTÍCIA LTDA')->and($d['prestador']['municipio'])->toBe('Vitória / ES')->and($d['prestador']['documento'])->toBe('12.345.678/0001-95') // pii-allowlist (fictício)
        ->and($d['prestador']['apuracao'])->toContain('ISSQN por fora')
        ->and($d['tomador']['documento'])->toBe('111.444.777-35')->and($d['tomador']['municipio'])->toBe('Tubarão / SC')->and($d['tomador']['ibge'])->toBe('4218707 / 88701-000') // pii-allowlist (fictício)
        ->and($d['servico']['codigo'])->toBe('24.01.02 / -')->and($d['servico']['descricao'])->toBe('Banner 2 x 1 m com ilhós & bastão')
        ->and($d['municipal']['Alíquota Aplicada'])->toBe('5,00%')->and($d['municipal']['ISSQN Apurado'])->toBe('R$ 10,00')->and($d['municipal']['Desconto Incondicionado'])->toBe('-')
        ->and($d['ibscbs'])->toBeNull()->and($d['totais']['Valor Líquido da NFS-e'])->toBe('R$ 200,00')->and($d['totais']['Total do IBS/CBS'])->toBe('-')
        ->and($d['complementares'])->toBe('Núm. Ped.: 778')->and($d['tributos'])->toBe('Totais Aproximados dos Tributos cfe. Lei nº 12.741/2012: Simples Nacional: 8,50%')
        ->and($d['federal'])->toHaveKey('PIS - Débito Apuração Própria');

    // De 2027 em diante PIS e COFINS próprios saem do papel; a nota sem tomador diz que ele não foi identificado.
    $novo = app(Danfse::class)->dados(danfseXml(['<dCompet>2026-12-30' => '<dCompet>2027-01-04', '<tpAmb>2' => '<tpAmb>1']));
    expect($novo['federal'])->not->toHaveKey('PIS - Débito Apuração Própria')->and($novo['homologacao'])->toBeFalse();
    $semTomador = app(Danfse::class)->dados((string) preg_replace('#<toma>.*</toma>#', '', danfseXml()));
    expect($semTomador['tomador'])->toBeNull()->and($semTomador['destinatarioTexto'])->toContain('NÃO IDENTIFICADO');
    // Com IBS e CBS: o que a Receita calculou aparece, e o total com os dois é o dela.
    $com = app(Danfse::class)->dados(danfseXml(['<DPS versao' => '<IBSCBS><cLocalidadeIncid>3205309</cLocalidadeIncid><xLocalidadeIncid>Vitória</xLocalidadeIncid><valores><vBC>190.00</vBC><uf><pIBSUF>0.05</pIBSUF><pAliqEfetUF>0.05</pAliqEfetUF></uf><mun><pIBSMun>0.05</pIBSMun><pAliqEfetMun>0.05</pAliqEfetMun></mun><fed><pCBS>0.90</pCBS><pAliqEfetCBS>0.90</pAliqEfetCBS></fed></valores><totCIBS><vTotNF>201.90</vTotNF><gIBS><vIBSTot>0.19</vIBSTot><gIBSUFTot><vIBSUF>0.10</vIBSUF></gIBSUFTot><gIBSMunTot><vIBSMun>0.09</vIBSMun></gIBSMunTot></gIBS><gCBS><vCBS>1.71</vCBS></gCBS></totCIBS></IBSCBS><DPS versao',
        '</infDPS>' => '<IBSCBS><finNFSe>0</finNFSe><cIndOp>100301</cIndOp><indDest>0</indDest><valores><trib><gIBSCBS><CST>000</CST><cClassTrib>000001</cClassTrib></gIBSCBS></trib></valores></IBSCBS></infDPS>']));
    expect($com['ibscbs']['CST / cClassTrib'])->toBe('000 / 000001')->and($com['ibscbs']['Valor Total Apurado - CBS'])->toBe('R$ 1,71')->and($com['totais']['Total do IBS/CBS'])->toBe('R$ 1,90')
        ->and($com['totais']['Valor Líquido da NFS-e + IBS/CBS'])->toBe('R$ 201,90')->and($com['nota']['Finalidade'])->toBe('NFS-e regular');
});

it('UC-NFSD-12 · nota nacional sem PDF da Receita abre em PDF de uma página; a cancelada sai marcada', function () {
    $nota = danfseNota($this->biz);
    $this->actingAs($this->usuarioComPermissoes(['nfse.view']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);

    $resposta = $this->get("/nfse/{$nota->id}/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $pdf = $resposta->getContent();
    expect(substr($pdf, 0, 4))->toBe('%PDF')->and(preg_match_all('#/Type\s*/Page\b#', $pdf))->toBe(1);
    if (getenv('DANFSE_AMOSTRA')) {
        file_put_contents(getenv('DANFSE_AMOSTRA'), $pdf);
    }

    $nota->status = 'cancelada';
    expect(substr(app(Danfse::class)->pdf($nota), 0, 4))->toBe('%PDF')->and(app(Danfse::class)->dados(danfseXml(), true)['marca'])->toBe('CANCELADA')
        ->and(app(Danfse::class)->dados(danfseXml(), true, true)['marca'])->toBe('SUBSTITUÍDA');
});

it('UC-NFSD-12 · sem XML autorizado não há PDF, e a nota de outra empresa não abre', function () {
    $this->actingAs($this->usuarioComPermissoes(['nfse.view']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $semXml = danfseNota($this->biz, ['xml_retorno' => '{"chaveAcesso":"x"}']);
    $rejeitada = danfseNota($this->biz, ['status' => 'erro']);
    $doProvedor = danfseNota($this->biz, ['pdf_url' => 'https://nfse.exemplo/1.pdf']);

    expect(Danfse::disponivel($semXml))->toBeFalse()->and(Danfse::disponivel($rejeitada))->toBeFalse();
    $this->get("/nfse/{$semXml->id}/pdf")->assertNotFound();
    $this->get("/nfse/{$doProvedor->id}/pdf")->assertRedirect('https://nfse.exemplo/1.pdf');
    $this->get('/nfse/' . danfseNota($this->biz + 1)->id . '/pdf')->assertNotFound();
});

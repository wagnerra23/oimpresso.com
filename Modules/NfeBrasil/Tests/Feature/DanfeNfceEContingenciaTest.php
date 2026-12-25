<?php

declare(strict_types=1);

// @covers-us US-NFE-044 — o impresso sai do XML real, com a biblioteca de verdade (sem dublê).
// Contrato: resources/js/Pages/Fiscal/Nfe.casos.md — UC-FNFE-103 e UC-FNFE-104

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\DanfeService;

uses(Tests\TestCase::class);

// O serviço procura antes o arquivo guardado. Na lane sem banco semeado, a tabela vazia diz que não há; o XML vem do disco.
beforeEach(function () {
    if (! Schema::hasTable('arquivos')) {
        Schema::create('arquivos', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('business_id')->nullable();
            $t->nullableMorphs('arquivable');
            $t->string('sub_destination')->nullable();
            $t->string('bucket')->nullable();
            $t->timestamps();
            $t->softDeletes();
        });
    }
});

/** XML mínimo de nota autorizada, com dados fictícios. */
function dncXml(string $modelo, string $tpEmis, bool $protocolo = true): string
{
    $chave = '42261211222333000181' . $modelo . '0010000000071000000070';
    $conting = $tpEmis === '1' ? '' : '<dhCont>2026-12-24T10:00:00-03:00</dhCont><xJust>SEFAZ fora do ar no teste</xJust>';
    $qr = $modelo === '65' ? '<infNFeSupl><qrCode>https://exemplo.test/qrcode?p=' . $chave . '|2|2|1|ABC</qrCode><urlChave>https://exemplo.test/consulta</urlChave></infNFeSupl>' : '';
    $prot = $protocolo ? '<protNFe versao="4.00"><infProt><tpAmb>2</tpAmb><chNFe>' . $chave . '</chNFe><dhRecbto>2026-12-24T10:01:00-03:00</dhRecbto><nProt>142260000000001</nProt><cStat>100</cStat><xMotivo>Autorizado o uso da NF-e</xMotivo></infProt></protNFe>' : '';

    return '<?xml version="1.0" encoding="UTF-8"?><nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><NFe xmlns="http://www.portalfiscal.inf.br/nfe"><infNFe Id="NFe' . $chave . '" versao="4.00">'
        . '<ide><cUF>42</cUF><cNF>00000007</cNF><natOp>VENDA</natOp><mod>' . $modelo . '</mod><serie>1</serie><nNF>7</nNF><dhEmi>2026-12-24T10:00:00-03:00</dhEmi><tpNF>1</tpNF><idDest>1</idDest><cMunFG>4218707</cMunFG><tpImp>1</tpImp><tpEmis>' . $tpEmis . '</tpEmis><cDV>0</cDV><tpAmb>2</tpAmb><finNFe>1</finNFe><indFinal>1</indFinal><indPres>1</indPres><procEmi>0</procEmi><verProc>1</verProc>' . $conting . '</ide>'
        . '<emit><CNPJ>11222333000181</CNPJ><xNome>EMPRESA DE TESTE LTDA</xNome><enderEmit><xLgr>RUA B</xLgr><nro>1</nro><xBairro>CENTRO</xBairro><cMun>4218707</cMun><xMun>TUBARAO</xMun><UF>SC</UF><CEP>88701000</CEP></enderEmit><IE>251040852</IE><CRT>1</CRT></emit>' // pii-allowlist (CNPJ sintético de fixture)
        . ($modelo === '65' ? '' : '<dest><CNPJ>99888777000199</CNPJ><xNome>CLIENTE DE TESTE LTDA</xNome><enderDest><xLgr>RUA A</xLgr><nro>2</nro><xBairro>CENTRO</xBairro><cMun>4218707</cMun><xMun>TUBARAO</xMun><UF>SC</UF><CEP>88701000</CEP></enderDest><indIEDest>9</indIEDest></dest>') // pii-allowlist (CNPJ sintético de fixture)
        . '<det nItem="1"><prod><cProd>T1</cProd><cEAN>SEM GTIN</cEAN><xProd>PRODUTO DE TESTE</xProd><NCM>77071028</NCM><CFOP>5102</CFOP><uCom>UN</uCom><qCom>1.0000</qCom><vUnCom>10.00</vUnCom><vProd>10.00</vProd><cEANTrib>SEM GTIN</cEANTrib><uTrib>UN</uTrib><qTrib>1.0000</qTrib><vUnTrib>10.00</vUnTrib><indTot>1</indTot></prod><imposto><ICMS><ICMSSN102><orig>0</orig><CSOSN>102</CSOSN></ICMSSN102></ICMS></imposto></det>'
        . '<total><ICMSTot><vBC>0.00</vBC><vICMS>0.00</vICMS><vICMSDeson>0.00</vICMSDeson><vFCP>0.00</vFCP><vBCST>0.00</vBCST><vST>0.00</vST><vFCPST>0.00</vFCPST><vFCPSTRet>0.00</vFCPSTRet><vProd>10.00</vProd><vFrete>0.00</vFrete><vSeg>0.00</vSeg><vDesc>0.00</vDesc><vII>0.00</vII><vIPI>0.00</vIPI><vIPIDevol>0.00</vIPIDevol><vPIS>0.00</vPIS><vCOFINS>0.00</vCOFINS><vOutro>0.00</vOutro><vNF>10.00</vNF></ICMSTot></total>'
        . '<transp><modFrete>9</modFrete></transp><pag><detPag><tPag>01</tPag><vPag>10.00</vPag></detPag></pag></infNFe>' . $qr . '</NFe>' . $prot . '</nfeProc>';
}

/** Texto do PDF gerado pelo serviço (os blocos do PDF vêm comprimidos). */
function dncTexto(string $xml): string
{
    Storage::fake('local');
    Storage::fake('nfe_fiscal');
    Storage::disk('local')->put('teste/nota.xml', $xml);
    $emissao = new NfeEmissao();
    $emissao->forceFill(['business_id' => Tests\TestCase::SEEDED_TENANT_ID, 'status' => 'autorizada', 'xml_path' => 'teste/nota.xml']);
    $pdf = (new DanfeService())->renderizar($emissao);
    expect(substr($pdf, 0, 4))->toBe('%PDF');
    preg_match_all('/stream\r?\n(.*?)\r?\nendstream/s', $pdf, $m);

    return mb_convert_encoding(implode('', array_map(fn ($s) => (string) @gzuncompress($s), $m[1])), 'UTF-8', 'Windows-1252');
}

it('UC-FNFE-103 · a NFC-e autorizada gera o cupom em PDF, com o consumidor e a consulta', function () {
    expect(dncTexto(dncXml('65', '1')))->toContain('PRODUTO DE TESTE')->toContain('Consumidor')
        ->not->toContain('CONTING');
});

it('UC-FNFE-104 · o impresso diz que a nota saiu em contingência, na NFC-e e na NF-e', function () {
    expect(dncTexto(dncXml('65', '9', protocolo: false)))->toContain('EMITIDA EM CONTING')
        ->and(dncTexto(dncXml('55', '6')))->toContain('SVC-AN')->toContain('SEFAZ fora do ar no teste')
        ->and(dncTexto(dncXml('55', '1')))->not->toContain('CONTING');
});

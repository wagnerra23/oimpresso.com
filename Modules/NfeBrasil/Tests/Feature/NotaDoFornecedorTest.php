<?php

declare(strict_types=1);

// @covers-us US-NFE-050 — o que chega da SEFAZ depois do resumo: a nota completa e o cancelamento do fornecedor.
// Contrato: resources/js/Pages/Fiscal/Dfe.casos.md — UC-FDFE-20 e 21

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Fiscal\Http\Controllers\DfeController;
use Modules\NfeBrasil\Models\NfeDfeEvento;
use Modules\NfeBrasil\Models\NfeDfeItem;
use Modules\NfeBrasil\Models\NfeDfeNsuState;
use Modules\NfeBrasil\Models\NfeDfeRecebido;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\Manifestacao\DistribuicaoDfeService;
use NFePHP\NFe\Tools;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: tabelas do DF-e vêm do schema real.');
    }
    Storage::fake('local');
    Storage::fake('nfe_fiscal');
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    DB::table('business')->whereIn('id', [$this->biz, $this->outra])->update(['tax_number_1' => '11222333000181']);
    session(['user.business_id' => $this->biz, 'business.id' => $this->biz]);
    $this->chave = str_pad('4226129988877700019955009', 44, '7');
});

/** @param list<array{0:string,1:string}> $docs schema e XML de cada documento do lote */
function ndfReceber(int $biz, array $docs): void
{
    NfeDfeNsuState::withoutGlobalScopes()->where('business_id', $biz)->delete(); // SUPERADMIN: recomeça o cursor do tenant fictício
    $zips = '';
    foreach ($docs as $i => [$schema, $xml]) {
        $zips .= '<docZip NSU="' . ($i + 1) . "\" schema=\"{$schema}\">" . base64_encode((string) gzencode($xml)) . '</docZip>';
    }
    $ret = '<retDistDFeInt versao="1.01" xmlns="http://www.portalfiscal.inf.br/nfe"><tpAmb>2</tpAmb><cStat>138</cStat><xMotivo>ok</xMotivo><ultNSU>9</ultNSU><maxNSU>9</maxNSU>'
        . "<loteDistDFeInt>{$zips}</loteDistDFeInt></retDistDFeInt>";
    $cert = Mockery::mock(CertificadoService::class);
    $cert->shouldReceive('carregarParaSefaz')->andReturn(['pfx_binary' => 'x', 'senha' => 'x', 'valido_ate' => null, 'source' => 'teste']);
    $tools = Mockery::mock(Tools::class);
    $tools->shouldReceive('sefazDistDFe')->andReturn($ret);
    (new DistribuicaoDfeService($cert, fn () => $tools))->puxarLote($biz, 1);
}

function ndfResumo(string $chave): array
{
    return ['resNFe_v1.01.xsd', '<resNFe xmlns="http://www.portalfiscal.inf.br/nfe" versao="1.01"><chNFe>' . $chave . '</chNFe><CNPJ>99888777000199</CNPJ><xNome>Fornecedor de Teste</xNome>'
        . '<IE>1</IE><dhEmi>2026-12-10T10:00:00-03:00</dhEmi><tpNF>1</tpNF><vNF>100.00</vNF><nProt>1</nProt><cSitNFe>1</cSitNFe></resNFe>'];
}

function ndfEvento(string $chave, string $tipo): array
{
    return ['resEvento_v1.01.xsd', '<resEvento xmlns="http://www.portalfiscal.inf.br/nfe" versao="1.01"><cOrgao>42</cOrgao><CNPJ>99888777000199</CNPJ><chNFe>' . $chave . '</chNFe>'
        . "<dhEvento>2026-12-11T10:00:00-03:00</dhEvento><tpEvento>{$tipo}</tpEvento><nSeqEvento>1</nSeqEvento><xEvento>Evento</xEvento></resEvento>"];
}

it('UC-FDFE-20 · o cancelamento do fornecedor aparece na nota recebida, uma vez só e só na empresa dela', function () {
    ndfReceber($this->biz, [ndfResumo($this->chave), ndfEvento($this->chave, '110110')]); // carta de correção não cancela
    $nota = NfeDfeRecebido::where('business_id', $this->biz)->where('chave_44', $this->chave)->sole();
    $linha = fn () => collect((fn () => $this->buildRowsPayload(['status' => 'todas', 'search' => $nota->chave_44, 'ordem' => 'recentes']))->call(new DfeController())['data'])->firstWhere('id', $nota->id);
    expect($linha()['cancelada'])->toBeFalse();

    ndfReceber($this->outra, [ndfEvento($this->chave, '110111')]); // a empresa que não tem a nota ignora
    ndfReceber($this->biz, [ndfEvento($this->chave, '110111'), ndfEvento($this->chave, '110111')]);
    expect(NfeDfeEvento::withoutGlobalScopes()->where('tipo', '110111')->where('dfe_recebido_id', $nota->id)->count())->toBe(1) // SUPERADMIN: prova que a vizinha não gravou
        ->and(NfeDfeEvento::withoutGlobalScopes()->where('tipo', '110111')->where('business_id', $this->outra)->count())->toBe(0) // SUPERADMIN: idem
        ->and($linha())->toMatchArray(['cancelada' => true, 'temEntrada' => false]);
});

it('UC-FDFE-21 · a nota completa que chega depois do resumo grava os itens', function () {
    ndfReceber($this->biz, [ndfResumo($this->chave)]);
    $nota = NfeDfeRecebido::where('business_id', $this->biz)->where('chave_44', $this->chave)->sole();
    expect(NfeDfeItem::where('dfe_recebido_id', $nota->id)->count())->toBe(0);

    $completa = ['procNFe_v4.00.xsd', '<nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><NFe><infNFe Id="NFe' . $this->chave . '" versao="4.00"><ide><mod>55</mod><serie>9</serie><nNF>1</nNF>'
        . '<dhEmi>2026-12-10T10:00:00-03:00</dhEmi></ide><emit><CNPJ>99888777000199</CNPJ><xNome>Fornecedor de Teste</xNome></emit><dest><CNPJ>11222333000181</CNPJ></dest>'
        . '<det nItem="1"><prod><cProd>F1</cProd><cEAN>SEM GTIN</cEAN><xProd>Lona de Teste</xProd><NCM>39219019</NCM><CFOP>5102</CFOP><uCom>M2</uCom><qCom>10.0000</qCom><vUnCom>10.00</vUnCom>'
        . '<vProd>100.00</vProd></prod><imposto><ICMS><ICMS00><orig>0</orig><CST>00</CST><vICMS>17.00</vICMS></ICMS00></ICMS></imposto></det><total><ICMSTot><vNF>100.00</vNF></ICMSTot></total>'
        . '</infNFe></NFe><protNFe><infProt><nProt>1</nProt></infProt></protNFe></nfeProc>'];
    ndfReceber($this->biz, [$completa, $completa]);
    expect(NfeDfeRecebido::where('business_id', $this->biz)->where('chave_44', $this->chave)->count())->toBe(1)
        ->and(NfeDfeItem::where('dfe_recebido_id', $nota->id)->pluck('descricao')->all())->toBe(['Lona de Teste'])
        ->and(Storage::disk(config('nfebrasil.dfes_recebidos_disk', 'nfe_fiscal'))->get($nota->fresh()->xml_path))->toContain('Lona de Teste');
});

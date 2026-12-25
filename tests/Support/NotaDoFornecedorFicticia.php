<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/** XML de NF-e de fornecedor para os testes da entrada (UC-VLOJ-300 em diante). CNPJ, chave e nomes são fictícios. */
final class NotaDoFornecedorFicticia
{
    public const CNPJ_FORNECEDOR = '11222333000181'; # pii-allowlist: CNPJ fictício de fixture

    public const CNPJ_LOJA = '44555666000172'; # pii-allowlist: CNPJ fictício de fixture

    /** Disco de mentira e o CNPJ que a nota traz como destinatário. */
    public static function preparar(int $biz): void
    {
        Storage::fake(config('nfebrasil.dfes_recebidos_disk', 'nfe_fiscal'));
        DB::table('business')->where('id', $biz)->update(['cnpj' => self::CNPJ_LOJA, 'tax_number_1' => null]);
        DB::table('nfe_certificados')->where('business_id', $biz)->update(['ativo' => 0]);
    }

    /**
     * @param  list<array{0: string, 1: string|null, 2: string, 3: float, 4: float, 5?: string}>  $itens  código, EAN, descrição, quantidade, valor da linha, unidade
     * @param  array<string, float>  $extras  campos do ICMSTot (vDesc, vFrete, vIPI...)
     * @param  list<array{0: string, 1: float}>  $duplicatas  vencimento e valor
     */
    public static function xml(int $numero, array $itens, array $extras = [], array $duplicatas = [], ?float $total = null): string
    {
        $chave = '4226'.'12'.self::CNPJ_FORNECEDOR.'55001'.str_pad((string) $numero, 9, '0', STR_PAD_LEFT).'1000012345';
        $f = fn (float $n, int $casas = 2) => number_format($n, $casas, '.', '');
        $det = '';
        $produtos = 0.0;
        foreach ($itens as $i => [$codigo, $ean, $nome, $qtd, $valor]) {
            $produtos += $valor;
            $un = $itens[$i][5] ?? 'UN';
            $det .= '<det nItem="'.($i + 1)."\"><prod><cProd>{$codigo}</cProd><cEAN>".($ean ?? 'SEM GTIN')."</cEAN><xProd>{$nome}</xProd><NCM>62044200</NCM><CFOP>5102</CFOP><uCom>{$un}</uCom>"
                ."<qCom>{$f($qtd, 4)}</qCom><vUnCom>{$f($valor / $qtd, 10)}</vUnCom><vProd>{$f($valor)}</vProd></prod><imposto><ICMS><ICMSSN102><orig>0</orig><CSOSN>102</CSOSN></ICMSSN102></ICMS></imposto></det>";
        }
        $e = $extras + ['vDesc' => 0, 'vFrete' => 0, 'vIPI' => 0, 'vST' => 0];
        $total ??= $produtos - $e['vDesc'] + $e['vFrete'] + $e['vIPI'] + $e['vST'];
        $tot = implode('', array_map(fn ($k, $v) => "<{$k}>{$f((float) $v)}</{$k}>", array_keys($e), $e));
        $cobr = implode('', array_map(fn (array $d, int $i) => '<dup><nDup>00'.($i + 1)."</nDup><dVenc>{$d[0]}</dVenc><vDup>{$f($d[1])}</vDup></dup>", $duplicatas, array_keys($duplicatas)));

        return '<nfeProc xmlns="http://www.portalfiscal.inf.br/nfe" versao="4.00"><NFe><infNFe Id="NFe'.$chave.'" versao="4.00"><ide><nNF>'.$numero.'</nNF><dhEmi>2026-12-10T10:00:00-03:00</dhEmi></ide>'
            .'<emit><CNPJ>'.self::CNPJ_FORNECEDOR.'</CNPJ><xNome>Confecções Modelo Ltda</xNome></emit><dest><CNPJ>'.self::CNPJ_LOJA.'</CNPJ></dest>'.$det
            ."<total><ICMSTot><vProd>{$f($produtos)}</vProd>{$tot}<vNF>{$f($total)}</vNF></ICMSTot></total>".($cobr === '' ? '' : "<cobr>{$cobr}</cobr>")
            .'</infNFe></NFe><protNFe><infProt><nProt>142260000012345</nProt></infProt></protNFe></nfeProc>';
    }
}

<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Entrada;

use InvalidArgumentException;
use SimpleXMLElement;

/**
 * Lê o XML de uma NF-e recebida (fornecedor emitiu contra o CNPJ da empresa).
 *
 * ADR `proposals/2026-10-06-entrada-xml-compra.md` D2 + fase 2: a DF-e que chega por NSU e o
 * arquivo enviado pela pessoa passam pelo MESMO leitor. Aceita `nfeProc` (NF-e + protocolo) e
 * `NFe` sem protocolo. Não toca banco nem decide nada: devolve o que está no XML.
 *
 * Por item, além do que já era lido: `cProd` (código do item no fornecedor, chave do de-para
 * D3), `cEAN`, `uCom`, CST ou CSOSN e o ICMS destacado (`vICMS`).
 */
final class LeitorNfeEntrada
{
    /**
     * @return array{chave_44: string, cnpj_emitente: string, nome_emitente: string,
     *     cnpj_destinatario: string, valor_total: float, num_protocolo: string,
     *     data_emissao: ?\DateTimeImmutable, itens: list<array<string, mixed>>, numero: string, serie: string,
     *     totais: array<string, float>, duplicatas: list<array{vencimento: string, valor: float}>,
     *     emitente: array<string, string>, vencimentos: list<array{numero: string, data: string, valor: float}>}
     *
     * @throws InvalidArgumentException quando o texto não é XML de NF-e
     */
    public static function ler(string $xml): array
    {
        $raiz = self::carregar($xml);

        return self::dadosDaNota($raiz);
    }

    /** Mesmo que {@see ler}, para quem já tem o `SimpleXMLElement` do `procNFe`. */
    public static function dadosDaNota(SimpleXMLElement $raiz): array
    {
        $nfe = $raiz->getName() === 'NFe' ? $raiz : ($raiz->NFe ?? null);
        $infNFe = $nfe?->infNFe;
        if (! $infNFe || ! isset($infNFe['Id'])) {
            throw new InvalidArgumentException('O arquivo não é uma NF-e: falta o grupo infNFe.');
        }

        $itens = [];
        foreach ($infNFe->det as $det) {
            $prod = $det->prod;
            if (! $prod) {
                continue;
            }
            [$cst, $vIcms] = self::icms($det->imposto->ICMS ?? null);
            $ean = trim((string) $prod->cEAN);
            $itens[] = [
                'codigo_fornecedor' => trim((string) $prod->cProd) ?: null,
                'ean'               => ($ean === '' || strtoupper($ean) === 'SEM GTIN') ? null : $ean,
                'unidade'           => trim((string) $prod->uCom) ?: null,
                'ncm'               => (string) $prod->NCM,
                'cfop'              => (string) $prod->CFOP,
                'cst_csosn'         => $cst,
                'descricao'         => (string) $prod->xProd,
                'quantidade'        => (float) $prod->qCom,
                'valor_unitario'    => (float) $prod->vUnCom,
                'valor_total'       => (float) $prod->vProd,
                'icms_valor'        => $vIcms,
                // Desconto do item, com o ICMS desonerado quando a nota manda abater do valor (indDeduzDeson = 1).
                'desconto'          => (float) $prod->vDesc + self::desoneradoAbatido($det->imposto ?? null),
                // Frete, seguro e outras despesas que o fornecedor rateou neste item.
                'despesas'          => (float) $prod->vFrete + (float) $prod->vSeg + (float) $prod->vOutro,
                // Imposto cobrado por fora do preço: IPI e ICMS retido (ST e fundo de pobreza).
                'imposto_por_fora'  => self::impostoPorFora($det->imposto ?? null),
                // O que a empresa pode recuperar, conforme o regime dela (US-ESTOQUE-012, regra `impostos_fora_do_custo`).
                'recuperaveis'      => self::recuperaveis($det->imposto ?? null, (float) $vIcms),
                'compoe_total'      => (string) ($prod->indTot ?? '1') !== '0',
                'lotes'             => self::lotes($prod),
            ];
        }

        $dest = $infNFe->dest;

        return [
            'chave_44'          => substr((string) $infNFe['Id'], 3),
            'cnpj_emitente'     => (string) $infNFe->emit->CNPJ ?: (string) $infNFe->emit->CPF, // produtor rural emite com CPF
            'nome_emitente'     => (string) $infNFe->emit->xNome,
            'cnpj_destinatario' => (string) ($dest->CNPJ ?? ''),
            'valor_total'       => (float) $infNFe->total->ICMSTot->vNF,
            'num_protocolo'     => (string) ($raiz->protNFe->infProt->nProt ?? ''),
            'data_emissao'      => isset($infNFe->ide->dhEmi) ? new \DateTimeImmutable((string) $infNFe->ide->dhEmi) : null,
            'itens'             => $itens,
            'numero'            => (string) ($infNFe->ide->nNF ?? ''),
            'totais'            => self::totais($infNFe->total->ICMSTot),
            'duplicatas'        => self::duplicatas($infNFe),
            'serie'             => (string) $infNFe->ide->serie,
            'emitente'          => self::endereco($infNFe->emit),
            'vencimentos'       => self::vencimentos($infNFe->cobr ?? null),
        ];
    }

    /** @return array{icms: float, pis_cofins: float, ipi: float} */
    private static function recuperaveis(?SimpleXMLElement $imposto, float $icms): array
    {
        $soma = 0.0;
        foreach (['PIS' => 'vPIS', 'COFINS' => 'vCOFINS'] as $grupo => $campo) {
            foreach ($imposto?->{$grupo}?->children() ?? [] as $situacao) {
                $soma += (float) $situacao->{$campo};
            }
        }

        return ['icms' => $icms, 'pis_cofins' => $soma, 'ipi' => (float) ($imposto?->IPI?->IPITrib?->vIPI ?? 0)];
    }

    private static function desoneradoAbatido(?SimpleXMLElement $imposto): float
    {
        $valor = 0.0;
        foreach ($imposto?->ICMS?->children() ?? [] as $situacao) {
            $valor += (string) $situacao->indDeduzDeson === '1' ? (float) $situacao->vICMSDeson : 0.0;
        }

        return $valor;
    }

    private static function impostoPorFora(?SimpleXMLElement $imposto): float
    {
        if (! $imposto) {
            return 0.0;
        }
        $valor = (float) ($imposto->IPI->IPITrib->vIPI ?? 0);
        foreach ($imposto->ICMS?->children() ?? [] as $situacao) {
            $valor += (float) $situacao->vICMSST + (float) $situacao->vFCPST;
        }

        return $valor;
    }

    /** @return list<array{numero: string, quantidade: float, fabricacao: ?string, validade: ?string}> */
    private static function lotes(SimpleXMLElement $prod): array
    {
        $lotes = [];
        foreach ($prod->rastro as $rastro) {
            $lotes[] = [
                'numero' => trim((string) $rastro->nLote), 'quantidade' => (float) $rastro->qLote,
                'fabricacao' => trim((string) $rastro->dFab) ?: null, 'validade' => trim((string) $rastro->dVal) ?: null,
            ];
        }

        return $lotes;
    }

    /** @return list<array{numero: string, data: string, valor: float}> */
    private static function vencimentos(?SimpleXMLElement $cobr): array
    {
        $vencimentos = [];
        foreach ($cobr->dup ?? [] as $dup) {
            $vencimentos[] = ['numero' => (string) $dup->nDup, 'data' => (string) $dup->dVenc, 'valor' => (float) $dup->vDup];
        }

        return $vencimentos;
    }

    /** @return array<string, string> */
    private static function endereco(SimpleXMLElement $emit): array
    {
        $e = $emit->enderEmit;

        return [
            'fantasia' => trim((string) $emit->xFant), 'inscricao_estadual' => trim((string) $emit->IE),
            'rua' => trim((string) $e?->xLgr), 'numero' => trim((string) $e?->nro), 'bairro' => trim((string) $e?->xBairro),
            'cidade' => trim((string) $e?->xMun), 'uf' => trim((string) $e?->UF), 'cep' => trim((string) $e?->CEP), 'telefone' => trim((string) $e?->fone),
        ];
    }

    /**
     * As partes do total da nota (grupo ICMSTot), para quem precisa fechar a conta com os produtos.
     *
     * @return array<string, float>
     */
    private static function totais(SimpleXMLElement $tot): array
    {
        $partes = [];
        foreach (['vProd', 'vDesc', 'vICMSDeson', 'vST', 'vFCPST', 'vFrete', 'vSeg', 'vOutro', 'vII', 'vIPI', 'vIPIDevol'] as $campo) {
            $partes[$campo] = (float) ($tot->{$campo} ?? 0);
        }

        return $partes;
    }

    /** @return list<array{vencimento: string, valor: float}> */
    private static function duplicatas(SimpleXMLElement $infNFe): array
    {
        $lista = [];
        foreach ($infNFe->cobr->dup ?? [] as $dup) {
            $lista[] = ['vencimento' => (string) $dup->dVenc, 'valor' => (float) $dup->vDup];
        }

        return $lista;
    }

    private static function carregar(string $xml): SimpleXMLElement
    {
        $anterior = libxml_use_internal_errors(true);
        try {
            // LIBXML_NONET: o arquivo vem de fora; nada de buscar entidade na rede.
            $raiz = simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($anterior);
        }
        if (! $raiz) {
            throw new InvalidArgumentException('O arquivo não é um XML válido.');
        }

        return $raiz;
    }

    /**
     * O grupo ICMS tem um filho por situação (ICMS00, ICMS60, ICMSSN102...). CST no regime
     * normal, CSOSN no Simples. `vICMS` só existe onde há imposto destacado.
     *
     * @return array{0: ?string, 1: ?float}
     */
    private static function icms(?SimpleXMLElement $grupo): array
    {
        if (! $grupo) {
            return [null, null];
        }
        foreach ($grupo->children() as $situacao) {
            $codigo = (string) ($situacao->CST ?? '') ?: (string) ($situacao->CSOSN ?? '');
            if (strlen($codigo) === 2) {
                $codigo = ((string) $situacao->orig) . $codigo; // CST com origem: 0 + 60 = "060"
            }

            return [$codigo !== '' ? $codigo : null, isset($situacao->vICMS) ? (float) $situacao->vICMS : null];
        }

        return [null, null];
    }
}

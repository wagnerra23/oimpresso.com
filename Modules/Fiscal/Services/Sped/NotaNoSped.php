<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services\Sped;

use SimpleXMLElement;

/**
 * Uma NF-e ou NFC-e como o SPED precisa dela, lida do XML autorizado. Só lê: nada é calculado de novo, o imposto é o
 * que foi para a SEFAZ. Valores em centavos, para a soma do arquivo fechar com a da nota.
 */
final class NotaNoSped
{
    /**
     * @param array<string,string> $participante cod, nome, cnpj, cpf, ie, cod_mun, suframa, end, num, compl, bairro
     * @param array<string,int> $total campos do ICMSTot em centavos
     * @param list<array<string,mixed>> $itens
     */
    private function __construct(
        public readonly string $chave, public readonly string $modelo, public readonly string $serie, public readonly string $numero,
        public readonly string $data, public readonly bool $entrada, public readonly bool $aPrazo, public readonly string $frete,
        public readonly string $ufDestino, public readonly string $codMunEmitente, public readonly array $participante,
        public readonly array $total, public readonly array $itens,
    ) {}

    /** Nulo quando o texto não é uma nota com itens. `$recebida`: o participante é quem emitiu, não o destinatário. */
    public static function ler(?string $xml, bool $recebida = false): ?self
    {
        $raiz = $xml ? @simplexml_load_string((string) preg_replace('/ xmlns="[^"]*"/', '', $xml), SimpleXMLElement::class, LIBXML_NONET) : false;
        $n = $raiz ? ($raiz->xpath('//infNFe')[0] ?? null) : null;
        if ($n === null || ! isset($n->det) || ! isset($n->total->ICMSTot)) {
            return null;
        }
        $outro = $recebida ? $n->emit : $n->dest;
        $end = $recebida ? $n->emit->enderEmit : $n->dest?->enderDest;
        $t = $n->total->ICMSTot;
        $total = [];
        foreach (['vBC', 'vICMS', 'vBCST', 'vST', 'vFCPST', 'vProd', 'vFrete', 'vSeg', 'vDesc', 'vOutro', 'vIPI', 'vPIS', 'vCOFINS', 'vNF', 'vICMSUFDest', 'vICMSUFRemet', 'vFCPUFDest'] as $c) {
            $total[$c] = self::centavos($t->{$c});
        }
        $itens = [];
        foreach ($n->det as $det) {
            $itens[] = self::item($det);
        }

        return new self(
            chave: substr((string) $n['Id'], 3), modelo: (string) $n->ide->mod, serie: (string) $n->ide->serie, numero: (string) $n->ide->nNF,
            data: substr((string) $n->ide->dhEmi, 0, 10), entrada: (string) $n->ide->tpNF === '0',
            aPrazo: isset($n->cobr->dup) || (string) $n->pag?->detPag?->indPag === '1', frete: (string) $n->transp?->modFrete === '' ? '9' : (string) $n->transp->modFrete,
            ufDestino: (string) $n->dest?->enderDest?->UF, codMunEmitente: (string) $n->emit->enderEmit?->cMun,
            participante: [
                'cod' => 'P-' . ((string) $outro?->CNPJ ?: (string) $outro?->CPF), 'nome' => (string) $outro?->xNome, 'cnpj' => (string) $outro?->CNPJ, 'cpf' => (string) $outro?->CPF,
                'ie' => (string) preg_replace('/\D/', '', (string) $outro?->IE), 'cod_mun' => (string) $end?->cMun, 'suframa' => (string) $outro?->ISUF,
                'end' => (string) $end?->xLgr, 'num' => (string) $end?->nro, 'compl' => (string) $end?->xCpl, 'bairro' => (string) $end?->xBairro,
            ],
            total: $total, itens: $itens,
        );
    }

    /** @return array<string,mixed> */
    private static function item(SimpleXMLElement $det): array
    {
        $icms = isset($det->imposto->ICMS) ? ($det->imposto->ICMS->children()[0] ?? null) : null;
        $ipi = $det->imposto->IPI?->IPITrib ?? null;
        $v = fn (string $c): int => $icms === null ? 0 : self::centavos($icms->{$c});
        $p = $det->prod;
        // O CST do SPED tem a origem na frente; o CSOSN do Simples já tem três dígitos.
        $cst = (string) ($icms?->CSOSN ?? '') ?: ((string) ($icms?->orig ?? '0')) . (string) ($icms?->CST ?? '90');
        $st = $v('vICMSST') + $v('vFCPST');
        $vProd = self::centavos($p->vProd);
        $ipiValor = self::centavos($ipi->vIPI ?? null);

        return [
            'cst' => $cst, 'simples' => isset($icms->CSOSN), 'orig' => (string) ($icms?->orig ?? '0'), 'cfop' => (string) $p->CFOP, 'aliq' => (float) ($icms?->pICMS ?? 0),
            'codigo' => (string) $p->cProd, 'descricao' => (string) $p->xProd, 'ncm' => (string) $p->NCM, 'unidade' => mb_strtoupper(substr((string) $p->uCom, 0, 6)) ?: 'UN',
            'quantidade' => (float) $p->qCom, 'valor' => $vProd, 'desconto' => self::centavos($p->vDesc),
            'bc' => $v('vBC'), 'icms' => $v('vICMS'), 'bc_st' => $v('vBCST'), 'st' => $st, 'aliq_st' => (float) ($icms?->pICMSST ?? 0),
            'reducao' => (float) ($icms?->pRedBC ?? 0) > 0 ? max(0, $vProd - self::centavos($p->vDesc) - $v('vBC')) : 0,
            'cst_ipi' => (string) ($ipi->CST ?? $det->imposto->IPI->IPINT->CST ?? ''), 'bc_ipi' => self::centavos($ipi->vBC ?? null),
            'aliq_ipi' => (float) ($ipi->pIPI ?? 0), 'ipi' => $ipiValor,
            'pis' => self::contribuicao($det->imposto->PIS ?? null, 'PIS'), 'cofins' => self::contribuicao($det->imposto->COFINS ?? null, 'COFINS'),
            // Valor da operação (Guia Prático, C190, campo 05): mercadoria e acessórias, mais ST e IPI, menos o desconto.
            'operacao' => $vProd - self::centavos($p->vDesc) + self::centavos($p->vFrete) + self::centavos($p->vSeg) + self::centavos($p->vOutro) + $st + $ipiValor,
        ];
    }

    /** O grupo do PIS ou da Cofins do item, como foi para a SEFAZ. @return array{cst:string,bc:int,aliq:float,valor:int} */
    private static function contribuicao(?SimpleXMLElement $grupo, string $nome): array
    {
        $g = $grupo?->children()[0] ?? null;

        return ['cst' => (string) ($g->CST ?? ''), 'bc' => self::centavos($g->vBC ?? null), 'aliq' => (float) (string) ($g->{'p' . $nome} ?? 0), 'valor' => self::centavos($g->{'v' . $nome} ?? null)];
    }

    private static function centavos(mixed $v): int
    {
        return (int) round((float) (string) $v * 100);
    }
}

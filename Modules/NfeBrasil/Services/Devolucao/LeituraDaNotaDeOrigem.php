<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Devolucao;

use DOMElement;

/**
 * Peças comuns às duas NF-e de devolução (roteiro Devolução V3.2): a de VENDA (onda 2,
 * `DevolucaoService`) e a de COMPRA (onda 6, `DevolucaoCompraService`). As duas leem a nota de
 * origem tag a tag e fatiam cada valor pela quantidade ACUMULADA, em centavos:
 *
 *     parte = round(c × (já + agora) / q) − round(c × já / q)        c = centavos da origem
 *
 * Saíram do `DevolucaoService` sem mudar uma linha de conta (só o lugar).
 */
trait LeituraDaNotaDeOrigem
{
    private function gtin(string $cean): string
    {
        return in_array($cean, ['', 'SEM GTIN'], true) ? '' : $cean;
    }

    /** O infCpl vai em ASCII (o iconv com TRANSLIT depende do locale do servidor; o Str::ascii, não). */
    private static function semAcento(string $texto): string
    {
        return (string) preg_replace('/[^\x20-\x7E]/', '', \Illuminate\Support\Str::ascii($texto));
    }

    private static function q4(float $q): int
    {
        return (int) round($q * 10000);
    }

    private static function c(string $valor): int
    {
        return (int) round((float) $valor * 100);
    }

    /** Fatia pela quantidade acumulada (ver o docblock do trait). */
    private static function parte(int $centavos, int $ja, int $depois, int $q): int
    {
        return (int) round($centavos * $depois / $q) - (int) round($centavos * $ja / $q);
    }

    private function filho(?DOMElement $pai, string $nome): ?DOMElement
    {
        if ($pai === null) {
            return null;
        }
        foreach ($pai->childNodes as $n) {
            if ($n instanceof DOMElement && $n->localName === $nome) {
                return $n;
            }
        }

        return null;
    }

    /** ICMS/PIS/COFINS têm um subgrupo variável (ICMS00, ICMSSN102, PISAliq...): devolve ele. */
    private function grupo(?DOMElement $imposto, string $nome): ?DOMElement
    {
        $g = $this->filho($imposto, $nome);
        if ($g === null) {
            return null;
        }
        foreach ($g->childNodes as $n) {
            if ($n instanceof DOMElement) {
                return $n;
            }
        }

        return null;
    }

    /** O IPITrib do grupo IPI (o IPINT não tem valor). */
    private function grupoIpiTrib(?DOMElement $imposto): ?DOMElement
    {
        return $this->filho($this->filho($imposto, 'IPI'), 'IPITrib');
    }

    /** Texto do primeiro descendente com esse nome ('' se não houver). */
    private function texto(?DOMElement $pai, string $nome): string
    {
        if ($pai === null) {
            return '';
        }
        $el = $pai->getElementsByTagName($nome)->item(0);

        return $el ? trim($el->textContent) : '';
    }
}

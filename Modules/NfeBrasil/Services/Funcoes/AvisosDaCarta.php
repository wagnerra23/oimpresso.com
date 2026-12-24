<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Funcoes;

/**
 * O que a carta de correção não corrige (Convênio S/N de 15/12/1970, art. 7º, § 1º-A): o que muda o
 * imposto, quem emite ou recebe, e as datas da nota. O texto é lido por palavra; a decisão é da pessoa.
 */
final class AvisosDaCarta
{
    private const TEMAS = [
        'valor, preço, quantidade, base ou alíquota' => '/\b(valor(es)?|pre[cç]os?|quantidades?|qtde?|al[ií]quotas?|base de c[aá]lculo|desconto|icms|ipi|pis|cofins|ibs|cbs)\b/iu',
        'troca do emitente ou do destinatário' => '/\b(cnpj|cpf|raz[aã]o social|destinat[aá]rio|remetente|emitente|nome do cliente)\b/iu',
        'data de emissão ou de saída' => '/\bdata\b.{0,20}\b(emiss[aã]o|sa[ií]da)\b/iu',
    ];

    /** @return list<string> temas do texto que a carta não corrige */
    public static function de(string $texto): array
    {
        return array_values(array_keys(array_filter(self::TEMAS, fn (string $re) => preg_match($re, $texto) === 1)));
    }

    public static function mensagem(string $texto): ?string
    {
        $temas = self::de($texto);

        return $temas === [] ? null : 'A carta de correção não corrige ' . implode(' nem ', $temas)
            . '. Nesse caso cancele e emita outra, ou faça uma nota complementar. Se o texto não trata disso, confirme e envie.';
    }
}

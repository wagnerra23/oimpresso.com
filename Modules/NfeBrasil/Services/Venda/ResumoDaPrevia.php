<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Venda;

use SimpleXMLElement;

/**
 * A prévia da nota em palavras, para quem vai apertar o botão: para quem sai, o total e como foi paga (UC-VSHOW-46).
 * Lê o próprio XML da prévia, então diz o mesmo que a nota vai dizer. Nada é calculado aqui.
 */
final class ResumoDaPrevia
{
    /** Tabela tPag da SEFAZ. O 99 leva o nome que está na nota. */
    private const FORMAS = [
        '01' => 'Dinheiro', '02' => 'Cheque', '03' => 'Cartão de crédito', '04' => 'Cartão de débito', '05' => 'Crediário', '15' => 'Boleto',
        '17' => 'Pix', '18' => 'Transferência', '20' => 'Pix', '21' => 'Crédito em loja', '90' => 'Sem pagamento',
    ];

    /**
     * Em homologação a SEFAZ obriga a trocar o nome do cliente por um texto fixo: ali vale o nome do cadastro.
     *
     * @return array{teste: bool, cliente: string, total: float, pagamentos: list<array{nome: string, valor: float}>, troco: float, duplicatas: list<array{vencimento: string, valor: float}>}|null
     */
    public static function de(string $xml, ?string $cliente = null): ?array
    {
        $nota = @simplexml_load_string((string) preg_replace('/ xmlns="[^"]*"/', '', $xml));
        $nota = $nota instanceof SimpleXMLElement ? ($nota->xpath('//infNFe')[0] ?? null) : null;
        if ($nota === null) {
            return null;
        }
        $teste = (string) ($nota->ide->tpAmb ?? '') === '2';
        $nome = $teste && isset($nota->dest) ? trim((string) $cliente) : trim((string) ($nota->dest->xNome ?? ''));
        $saida = ['teste' => $teste, 'cliente' => $nome ?: 'Consumidor', 'total' => (float) $nota->total->ICMSTot->vNF,
            'pagamentos' => [], 'troco' => (float) ($nota->pag->vTroco ?? 0), 'duplicatas' => []];
        foreach ($nota->pag->detPag ?? [] as $p) {
            $saida['pagamentos'][] = ['nome' => trim((string) $p->xPag) ?: (self::FORMAS[(string) $p->tPag] ?? 'Outros'), 'valor' => (float) $p->vPag];
        }
        foreach ($nota->cobr->dup ?? [] as $d) {
            $saida['duplicatas'][] = ['vencimento' => (string) $d->dVenc, 'valor' => (float) $d->vDup];
        }

        return $saida;
    }
}

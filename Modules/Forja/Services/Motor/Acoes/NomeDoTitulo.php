<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

/**
 * O nome do título como o cliente reconhece: "Mensalidade de julho" no lugar do código interno.
 *
 * O mês vem só do que está escrito na observação do título ("MENSALIDADE REFERENTE AO MÊS DE 12-1/JUL/2026",
 * "REFERENTE A MENSALIDADE DO MÊS 1234/JULHO/2026"). O vencimento e a competência não servem: a mensalidade de
 * maio pode vencer em junho, e título importado traz a competência do lote. Renegociação, parcelamento, nota
 * parcial ou qualquer texto fora desses dois formatos segue "Título N": na dúvida, não se inventa nome.
 *
 * Não lê a data de hoje: o texto aprovado pelo dono vale pelo hash e não pode mudar com a virada do ano.
 */
final class NomeDoTitulo
{
    private const MESES = [
        1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
        'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
    ];

    /** Mês de referência escrito na observação (AAAA-MM), ou null quando ela não é uma mensalidade clara. */
    public static function mesDaMensalidade(?string $observacao): ?string
    {
        $texto = mb_strtolower(trim((string) $observacao));
        $abertura = '(?:mensalidade referente ao|referente [aà] mensalidade do) m[eê]s (?:de )?';
        if (preg_match('~^'.$abertura.'(\d{4})-(0[1-9]|1[0-2])\.?$~u', $texto, $m) === 1) {
            return $m[1].'-'.$m[2];
        }
        // O número antes do mês é o do contrato ("1234/" ou "12-1/").
        if (preg_match('~^'.$abertura.'(?:\d+(?:-\d+)?/)?(\p{L}+)/?(\d{4})\.?$~u', $texto, $m) !== 1) {
            return null;
        }
        $escrito = str_replace('ç', 'c', $m[1]);
        foreach (self::MESES as $n => $nome) {
            $nome = str_replace('ç', 'c', $nome);
            if ($escrito === $nome || $escrito === substr($nome, 0, 3)) {
                return sprintf('%s-%02d', $m[2], $n);
            }
        }

        return null;
    }

    /**
     * Põe `nome` e `mensalidade` em cada título. O ano só aparece quando não é o do vencimento; duas
     * mensalidades do mesmo mês levam o número junto, para o cliente saber qual é qual.
     *
     * @param  list<array{id: int, numero: string, observacoes: ?string, vencimento: ?string, valor_aberto: float}>  $titulos
     * @return list<array{id: int, numero: string, nome: string, mensalidade: bool, vencimento: ?string, valor_aberto: float}>
     */
    public static function nomear(array $titulos): array
    {
        $meses = array_map(static fn (array $x): ?string => self::mesDaMensalidade($x['observacoes']), $titulos);
        $vezes = array_count_values(array_filter($meses));

        $saida = [];
        foreach ($titulos as $i => $x) {
            $mes = $meses[$i];
            $nome = 'Título '.$x['numero'];
            if ($mes !== null) {
                [$ano, $n] = explode('-', $mes);
                $nome = 'Mensalidade de '.self::MESES[(int) $n]
                    .($ano !== substr((string) $x['vencimento'], 0, 4) ? ' de '.$ano : '')
                    .($vezes[$mes] > 1 ? ' (título '.$x['numero'].')' : '');
            }
            $saida[] = [
                'id'           => $x['id'],
                'numero'       => $x['numero'],
                'nome'         => $nome,
                'mensalidade'  => $mes !== null,
                'vencimento'   => $x['vencimento'],
                'valor_aberto' => $x['valor_aberto'],
            ];
        }

        return $saida;
    }

    /**
     * Como a abertura da mensagem chama a lista: "o título abaixo", "as mensalidades abaixo" ou, com os dois
     * juntos, "os valores abaixo".
     *
     * @param  list<array{mensalidade: bool, ...}>  $titulos
     */
    public static function daLista(array $titulos): string
    {
        $um = count($titulos) === 1;
        $mensalidades = count(array_filter($titulos, static fn (array $x): bool => $x['mensalidade']));

        return match (true) {
            $mensalidades === 0                 => $um ? 'o título abaixo' : 'os títulos abaixo',
            $mensalidades === count($titulos)   => $um ? 'a mensalidade abaixo' : 'as mensalidades abaixo',
            default                             => 'os valores abaixo',
        };
    }
}

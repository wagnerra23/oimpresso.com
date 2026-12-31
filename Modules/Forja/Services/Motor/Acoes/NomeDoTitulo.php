<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

/**
 * O nome do título como o cliente reconhece: "Mensalidade de julho" no lugar do código interno.
 *
 * O mês vem só do que está escrito na observação do título ("MENSALIDADE REFERENTE AO MÊS DE 12-1/JUL/2026",
 * "REFERENTE A MENSALIDADE DO MÊS 1234/JULHO/2026"). O vencimento e a competência não servem: a mensalidade de
 * maio pode vencer em junho, e título importado traz a competência do lote. Renegociação, parcelamento, nota
 * parcial ou qualquer texto fora desses formatos segue "Título N": na dúvida, não se inventa nome.
 *
 * Mês só em número ("MENSALIDADE REFERENTE AO MÊS DE 2026-07") é da carga `wr2:backfill-recurring-2026`, que
 * escreveu ali o mês do vencimento, e não o da mensalidade. É mensalidade, mas o mês não é confiável: fica
 * "Mensalidade", e a data de vencimento diz qual é.
 *
 * Não lê a data de hoje: o texto aprovado pelo dono vale pelo hash e não pode mudar com a virada do ano.
 */
final class NomeDoTitulo
{
    private const MESES = [
        1 => 'janeiro', 'fevereiro', 'março', 'abril', 'maio', 'junho',
        'julho', 'agosto', 'setembro', 'outubro', 'novembro', 'dezembro',
    ];

    private const ABERTURA = '(?:mensalidade referente ao|referente [aà] mensalidade do) m[eê]s (?:de )?';

    /** Mensalidade cujo mês a observação só traz em número: não dá para afirmar o mês. */
    public static function ehMensalidadeSemMes(?string $observacao): bool
    {
        return preg_match('~^'.self::ABERTURA.'\d{4}-(?:0[1-9]|1[0-2])\.?$~u', mb_strtolower(trim((string) $observacao))) === 1;
    }

    /** Mês de referência escrito por nome na observação (AAAA-MM), ou null quando ela não diz com clareza. */
    public static function mesDaMensalidade(?string $observacao): ?string
    {
        $texto = mb_strtolower(trim((string) $observacao));
        // O número antes do mês é o do contrato ("1234/" ou "12-1/").
        if (preg_match('~^'.self::ABERTURA.'(?:\d+(?:-\d+)?/)?(\p{L}+)/?(\d{4})\.?$~u', $texto, $m) !== 1) {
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
     * Põe `nome`, `nome_no_link` e `mensalidade` em cada título. O ano só aparece quando não é o do vencimento;
     * duas mensalidades iguais levam o número junto, para o cliente saber qual é qual. No link não há a data ao
     * lado: a mensalidade sem mês diz o vencimento no próprio nome.
     *
     * @param  list<array{id: int, numero: string, observacoes: ?string, vencimento: ?string, valor_aberto: float}>  $titulos
     * @return list<array{id: int, numero: string, nome: string, nome_no_link: string, mensalidade: bool, vencimento: ?string, valor_aberto: float}>
     */
    public static function nomear(array $titulos): array
    {
        $nomes = array_map(static function (array $x): ?array {
            $vence = (string) $x['vencimento'];
            $mes = self::mesDaMensalidade($x['observacoes']);
            if ($mes !== null) {
                [$ano, $n] = explode('-', $mes);
                $nome = 'Mensalidade de '.self::MESES[(int) $n].($ano !== substr($vence, 0, 4) ? ' de '.$ano : '');

                return [$nome, $nome];
            }

            return self::ehMensalidadeSemMes($x['observacoes'])
                ? ['Mensalidade', 'Mensalidade com vencimento em '.implode('/', array_reverse(explode('-', $vence)))]
                : null;
        }, $titulos);
        $vezes = array_count_values(array_column(array_filter($nomes), 1));

        $saida = [];
        foreach ($titulos as $i => $x) {
            [$nome, $noLink] = $nomes[$i] ?? ['Título '.$x['numero'], 'Título '.$x['numero']];
            $qual = ($vezes[$noLink] ?? 0) > 1 ? ' (título '.$x['numero'].')' : '';
            $saida[] = [
                'id'           => $x['id'],
                'numero'       => $x['numero'],
                'nome'         => $nome.$qual,
                'nome_no_link' => $noLink.$qual,
                'mensalidade'  => $nomes[$i] !== null,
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

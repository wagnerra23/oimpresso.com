<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente;

use Illuminate\Support\Str;

/**
 * O que a Jana monta pela conversa e vai para Artefatos (UC-JUNICA-63). Puro PHP.
 *
 * Regra do protótipo (`jana-tela-unica.html`, `mandou()` e `NOVO`): a pessoa pede para fazer,
 * montar ou preparar um arquivo, e a resposta vira arquivo em Artefatos, com "Novo". Aqui o
 * pedido tem verbo de montar e nome de arquivo (relatório, tabela, lista, texto…), e a resposta
 * traz tabela ou texto. Orçamento fica de fora: ele abre a calculadora da Comunicação visual, que
 * é registro do módulo, não arquivo (UC-JUNICA-36). Pergunta ("quanto tem no caixa?") não entra.
 *
 * O arquivo usa o mesmo formato do resultado da tarefa longa (frase e tabelas), para Corrigir,
 * versões, Pedir uma mudança e Baixar planilha valerem igual. O texto fica na frase, que aqui
 * pode ir até {@see self::MAX_TEXTO} letras.
 */
final class ArtefatoDaConversa
{
    /** Tamanho máximo do texto de um arquivo montado pela conversa. */
    public const MAX_TEXTO = 4000;

    private const VERBO = '(?:faz|faca|fazer|monta|monte|montar|prepara|prepare|preparar|escreve|escreva|escrever|gera|gere|gerar|cria|crie|criar|redige|redija|redigir)';

    private const ARQUIVO = '(?:relatorio|tabela|planilha|lista|documento|texto|resumo|roteiro|pauta|pontos|comunicado)';

    /** O pedido manda montar um arquivo. */
    public static function ehPedidoDeMontar(string $pedido): bool
    {
        $p = Str::lower(Str::ascii(trim($pedido)));

        return preg_match('/^(?:(?:jana|oi|ola|por favor)[,!]?\s+)*'.self::VERBO.'\b.{0,60}?\b'.self::ARQUIVO.'s?\b/u', $p) === 1
            && preg_match('/\borcamentos?\b/u', $p) !== 1;
    }

    /** O nome do arquivo: o pedido sem o verbo e o artigo, com a primeira letra maiúscula. */
    public static function titulo(string $pedido): string
    {
        $t = trim((string) preg_replace('/^(?:(?:jana|oi|olá|ola|por favor)[,!]?\s+)*\S+\s+(?:(?:um|uma|o|a|os|as|me|pra mim|para mim)\s+)*/iu', '', trim($pedido)));
        $t = rtrim($t, " .!?");

        return Str::limit(Str::ucfirst($t === '' ? 'Arquivo da conversa' : $t), 120, '…');
    }

    /**
     * A resposta como arquivo: as tabelas markdown viram tabelas e o resto vira o texto. Null
     * quando não sobra nada para guardar.
     *
     * @return array<string, mixed>|null
     */
    public static function daResposta(string $resposta): ?array
    {
        $tabelas = [];
        $texto = [];
        $linhas = preg_split('/\R/u', $resposta) ?: [];
        for ($i = 0, $n = count($linhas); $i < $n; $i++) {
            $sep = $linhas[$i + 1] ?? '';
            if (self::ehLinhaDeTabela($linhas[$i]) && preg_match('/^\s*\|?\s*:?-{3,}:?\s*(\|\s*:?-{3,}:?\s*)*\|?\s*$/', $sep) === 1) {
                $colunas = self::celulas($linhas[$i]);
                $corpo = [];
                for ($i += 2; $i < $n && self::ehLinhaDeTabela($linhas[$i]); $i++) {
                    $corpo[] = array_slice(array_pad(self::celulas($linhas[$i]), count($colunas), ''), 0, count($colunas));
                }
                $i--;
                if ($corpo !== []) {
                    $tabelas[] = ['titulo' => '', 'colunas' => $colunas, 'linhas' => $corpo];
                }
                continue;
            }
            $texto[] = self::semMarcas($linhas[$i]);
        }
        $frase = trim((string) preg_replace("/\n{3,}/", "\n\n", implode("\n", $texto)));
        if ($frase === '' && $tabelas === []) {
            return null;
        }
        // Texto sozinho e curto é resposta, não arquivo.
        if ($tabelas === [] && mb_strlen($frase) < 120) {
            return null;
        }

        return [
            'frase'        => $frase === '' ? 'Tabela montada na conversa.' : mb_substr($frase, 0, self::MAX_TEXTO),
            'tabelas'      => $tabelas,
            'origens'      => [],
            'numeros'      => [],
            'redigido_por' => 'ia',
            'barrado'      => false,
            'parcial'      => false,
            'propostas'    => null,
            'de_conversa'  => true,
        ];
    }

    private static function ehLinhaDeTabela(string $l): bool
    {
        return str_contains($l, '|') && preg_match('/^\s*\|.*\|\s*$/', $l) === 1;
    }

    /** @return list<string> */
    private static function celulas(string $l): array
    {
        $l = trim(trim($l), '|');

        return array_map(static fn (string $c): string => mb_substr(self::semMarcas(trim($c)), 0, ArtefatosDoDono::MAX_CELULA), explode('|', $l));
    }

    private static function semMarcas(string $l): string
    {
        $l = (string) preg_replace('/^\s{0,3}#{1,6}\s+/', '', $l);
        $l = (string) preg_replace('/^\s*[-*+]\s+/', '• ', $l);

        return str_replace(['**', '__', '`'], '', $l);
    }
}

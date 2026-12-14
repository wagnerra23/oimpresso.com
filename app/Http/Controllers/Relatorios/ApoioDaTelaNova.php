<?php

declare(strict_types=1);

namespace App\Http\Controllers\Relatorios;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Peças das telas novas de Relatórios (onda F-backend, 2026-12-14) usadas pelo ReportController:
 * ordem por coluna com whitelist, exportação CSV com os mesmos filtros e participação no total.
 *
 * Nenhuma conta de valor mora aqui: o CSV escreve o número que a consulta já devolveu, formatado
 * como a tela formata (`formatDecimalPtBR`: milhar com ponto, decimal com vírgula), e a
 * participação divide a linha pelo total que a própria tela soma.
 */
trait ApoioDaTelaNova
{
    /**
     * Coluna e direção pedidas na query string (`ordem`, `direcao`), aceitas só se a coluna estiver na
     * whitelist. Fora dela vale o padrão, que é a ordem que a tela já tinha.
     *
     * @param  list<string>  $permitidas
     * @return array{0: string, 1: 'asc'|'desc'}
     */
    protected function ordemPedida(Request $request, array $permitidas, string $padrao, string $direcaoPadrao): array
    {
        $ordem = (string) $request->query('ordem', '');
        if (! in_array($ordem, $permitidas, true)) {
            return [$padrao, $direcaoPadrao === 'asc' ? 'asc' : 'desc'];
        }
        $direcao = (string) $request->query('direcao', '');

        return [$ordem, in_array($direcao, ['asc', 'desc'], true) ? $direcao : $direcaoPadrao];
    }

    /** A tela pediu o arquivo CSV (mesma URL e mesmos filtros, `formato=csv`). */
    protected function pediuCsv(Request $request): bool
    {
        return $request->query('formato') === 'csv';
    }

    /**
     * Arquivo CSV para o Excel: separador `;`, UTF-8 com BOM. Célula de texto que começa com `=`, `+`,
     * `-` ou `@` ganha um apóstrofo na frente, para o Excel não ler nome de cliente como fórmula.
     *
     * @param  list<string>  $cabecalho
     * @param  iterable<list<string|int|float|null>>  $linhas
     */
    protected function csvDoRelatorio(string $arquivo, array $cabecalho, iterable $linhas): StreamedResponse
    {
        return response()->streamDownload(function () use ($cabecalho, $linhas) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF");
            fputcsv($saida, $cabecalho, ';');
            foreach ($linhas as $linha) {
                fputcsv($saida, array_map(fn ($c) => $this->celulaCsv($c), $linha), ';');
            }
            fclose($saida);
        }, $arquivo.'-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function celulaCsv(string|int|float|null $valor): string
    {
        $texto = (string) ($valor ?? '');

        return preg_match('/^[=+\-@]/', $texto) ? "'".$texto : $texto;
    }

    /** Dinheiro como a tela mostra: símbolo, espaço e número com ponto no milhar e vírgula no decimal (casas da moeda do negócio). */
    protected function dinheiroComoNaTela(float $valor, Request $request): string
    {
        $simbolo = (string) $request->session()->get('business.currency_symbol', 'R$');
        $casas = (int) $request->session()->get('business.currency_precision', 2);

        return $simbolo.' '.number_format($valor, $casas, ',', '.');
    }

    /** "2026-10-07 14:32:00" → "07/10/2026 14:32", a mesma troca de texto que a tela faz. */
    protected function dataHoraComoNaTela(string $valor): string
    {
        return (string) preg_replace('/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}).*$/', '$3/$2/$1 $4:$5', $valor);
    }

    /**
     * Participação da linha no total, em percentual com uma casa (o que a tela mostra). Total zero ou
     * negativo não tem participação que faça sentido: null, e a tela mostra "—".
     */
    protected function participacao(float $valorDaLinha, float $total): ?float
    {
        return $total > 0 ? round($valorDaLinha / $total * 100, 1) : null;
    }
}

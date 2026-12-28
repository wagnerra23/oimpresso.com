<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

/**
 * Confere a arte antes de imprimir (US-COMVIS-038), sem converter nem mudar o arquivo.
 *
 *  imagem (jpg, png, tif, psd)  tamanho em pixels e canais, lidos do cabeçalho do arquivo
 *  pdf                          tamanho da primeira página (MediaBox)
 *  ai, eps, cdr                 vetorial: não dá para medir daqui, e a conferência diz isso
 *
 * Resolução = pixels ÷ (medida da peça em polegadas), na peça da mesma proporção (até 5% de diferença, girando se
 * precisar). Abaixo do mínimo do tamanho dela avisa; peça vista de longe pode aceitar menos, por isso é aviso e não trava.
 */
final class ConferenciaDoArquivo
{
    public const MINIMO_PPP = 72;

    /** Peça grande é vista de longe: até quantos metros (maior lado) vale cada mínimo. */
    private const MINIMO_POR_TAMANHO = [[2.0, self::MINIMO_PPP], [5.0, 45], [INF, 30]];

    private const TOLERANCIA = 0.05;

    /**
     * @param  list<array{descricao: string, largura_m: float|null, altura_m: float|null}>  $pecas
     * @return array{situacao: string, avisos: list<string>, graves: list<string>} situacao: ok, aviso ou nao_medido; grave = a
     *                                                                             peça sai errada (proporção ou resolução), e não só a cor
     */
    public static function conferir(string $caminho, array $pecas): array
    {
        $pecas = array_values(array_filter($pecas, fn (array $p) => (float) $p['largura_m'] > 0 && (float) $p['altura_m'] > 0));
        $ext = strtolower(pathinfo($caminho, PATHINFO_EXTENSION));
        if ($pecas === [] || ! is_file($caminho)) {
            return ['situacao' => 'nao_medido', 'avisos' => [], 'graves' => []];
        }
        if ($ext === 'pdf') {
            $m = self::paginaDoPdf($caminho);
            if ($m === null) {
                return ['situacao' => 'nao_medido', 'avisos' => ['Não consegui ler o tamanho da página do PDF.'], 'graves' => []];
            }

            return self::fechar(self::daProporcao($m[0], $m[1], $pecas) === null ? [self::proporcao($pecas)] : []);
        }
        $info = @getimagesize($caminho);
        if ($info === false || $info[0] < 1 || $info[1] < 1) {
            return ['situacao' => 'nao_medido', 'avisos' => [], 'graves' => []];
        }
        $avisos = [];
        $peca = self::daProporcao($info[0], $info[1], $pecas);
        if ($peca === null) {
            $avisos[] = self::proporcao($pecas);
            $peca = $pecas[0];
        }
        $ppp = (int) floor(max($info[0], $info[1]) / (max((float) $peca['largura_m'], (float) $peca['altura_m']) / 0.0254));
        $lado = max((float) $peca['largura_m'], (float) $peca['altura_m']);
        $minimo = collect(self::MINIMO_POR_TAMANHO)->first(fn (array $m) => $lado <= $m[0])[1];
        if ($ppp < $minimo) {
            $avisos[] = "Qualidade baixa para \"{$peca['descricao']}\": {$ppp} pontos por polegada, e o mínimo para esse tamanho é {$minimo}.";
        }
        $graves = $avisos;
        if (($info['channels'] ?? 3) !== 4 && in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
            $avisos[] = 'A cor é de tela (RGB) e pode mudar na impressão.';
        }

        return self::fechar($avisos, $graves);
    }

    /** @param list<string> $avisos @param list<string>|null $graves nulo = todos @return array{situacao: string, avisos: list<string>, graves: list<string>} */
    private static function fechar(array $avisos, ?array $graves = null): array
    {
        return ['situacao' => $avisos === [] ? 'ok' : 'aviso', 'avisos' => $avisos, 'graves' => $graves ?? $avisos];
    }

    /** @param list<array<string, mixed>> $pecas @return array<string, mixed>|null */
    private static function daProporcao(float $a, float $b, array $pecas): ?array
    {
        $razao = max($a, $b) / min($a, $b);
        foreach ($pecas as $p) {
            $r = max((float) $p['largura_m'], (float) $p['altura_m']) / min((float) $p['largura_m'], (float) $p['altura_m']);
            if (abs($r / $razao - 1) <= self::TOLERANCIA) {
                return $p;
            }
        }

        return null;
    }

    /** @param list<array<string, mixed>> $pecas */
    private static function proporcao(array $pecas): string
    {
        return count($pecas) === 1
            ? "A arte não tem a proporção de \"{$pecas[0]['descricao']}\": vai cortar, esticar ou sobrar borda."
            : 'A arte não tem a proporção de nenhuma peça: vai cortar, esticar ou sobrar borda.';
    }

    /** @return array{0: float, 1: float}|null largura e altura da primeira página, em pontos */
    private static function paginaDoPdf(string $caminho): ?array
    {
        $texto = (string) file_get_contents($caminho, false, null, 0, 6000000);
        if (! preg_match('#/MediaBox\s*\[\s*(-?[\d.]+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s+(-?[\d.]+)\s*\]#', $texto, $m)) {
            return null;
        }
        $l = abs((float) $m[3] - (float) $m[1]);
        $a = abs((float) $m[4] - (float) $m[2]);

        return $l > 0 && $a > 0 ? [$l, $a] : null;
    }
}

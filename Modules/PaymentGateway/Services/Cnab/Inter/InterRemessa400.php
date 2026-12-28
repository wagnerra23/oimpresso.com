<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Services\Cnab\Inter;

use Illuminate\Support\Str;

/**
 * Arquivo de envio (remessa) do Banco Inter, CNAB 400, carteira 112.
 *
 * Fonte: "Manual CNAB 400 — Cobrança Inter", versão 2.2 (26/08/2024), publicado pelo banco; os números
 * nos comentários são as posições do manual. A classe da lib (`Remessa/Cnab400/Banco/Inter`) segue uma
 * versão anterior: grava a data de emissão, 'MX' no header, o endereço por cima da UF e não conta os
 * boletos no trailer. Por isso o arquivo é montado aqui.
 *
 * Só monta o texto. Não lê banco, não grava e não envia. Dinheiro em centavos inteiros.
 *
 * @phpstan-type Registro array{baixa: bool, controle: string, nosso_numero: string, seu_numero: string, vencimento: string, valor_centavos: int, dias_limite: int, multa: float, juros: float, desconto_centavos: int, desconto_ate: ?string, documento: string, nome: string, endereco: string, uf: string, cep: string, mensagem: string}
 */
final class InterRemessa400
{
    /** Item 18: valor mínimo do boleto. */
    public const VALOR_MINIMO_CENTAVOS = 250;

    /** Item 19: até quantos dias depois do vencimento o banco ainda recebe (01 a 60). */
    public const DIAS_LIMITE_MAXIMO = 60;

    public static function nome(int $numero): string
    {
        return sprintf('CI400_001_%07d.REM', $numero);
    }

    /**
     * @param  array{conta: string, conta_dv: string, empresa: string}  $conta
     * @param  list<Registro>  $registros
     */
    public static function gerar(array $conta, int $numero, \DateTimeInterface $data, array $registros): string
    {
        if ($registros === []) {
            throw new \InvalidArgumentException('Remessa do Inter sem nenhum boleto.');
        }
        $linhas = [self::linha([
            [1, 1, '0'], [2, 2, '1'], [3, 9, 'REMESSA'], [10, 11, '01'], [12, 26, 'COBRANCA'],
            [47, 76, self::alfa($conta['empresa'], 30)], [77, 79, '077'], [80, 94, 'INTER'],
            [95, 100, $data->format('dmy')], [111, 117, self::num((string) $numero, 7)], [395, 400, self::num('1', 6)],
        ])];
        foreach ($registros as $r) {
            $linhas[] = self::linha(self::detalhe($conta, $r, count($linhas) + 1));
        }
        $linhas[] = self::linha([
            [1, 1, '9'], [2, 7, self::num((string) count($registros), 6)], [395, 400, self::num((string) (count($linhas) + 1), 6)],
        ]);

        return implode("\r\n", $linhas)."\r\n";
    }

    /**
     * @param  array{conta: string, conta_dv: string, empresa: string}  $conta
     * @param  Registro  $r
     * @return list<array{0: int, 1: int, 2: string}>
     */
    private static function detalhe(array $conta, array $r, int $sequencia): array
    {
        $venc = new \DateTimeImmutable($r['vencimento']);
        $diaSeguinte = $venc->modify('+1 day')->format('dmy');
        $doc = self::digitos($r['documento']);
        $multa = (int) round($r['multa'] * 100);
        $juros = (int) round($r['juros'] * 100);
        $comDesconto = $r['desconto_centavos'] > 0 && $r['desconto_ate'] !== null;

        return [
            [1, 1, '1'],
            [21, 23, '112'],
            [24, 27, '0001'],
            [28, 36, self::num($conta['conta'], 9)],
            [37, 37, self::num($conta['conta_dv'], 1)],
            [38, 62, self::alfa($r['controle'], 25)],
            [66, 66, $multa > 0 ? '2' : '0'],
            [67, 79, self::num('0', 13)],
            [80, 83, self::num((string) $multa, 4)],
            [84, 89, $multa > 0 ? $diaSeguinte : '000000'],
            [90, 100, $r['baixa'] ? self::num($r['nosso_numero'], 11) : self::num('0', 11)],
            [109, 110, $r['baixa'] ? '07' : '01'],
            [111, 120, self::alfa($r['seu_numero'], 10)],
            [121, 126, $venc->format('dmy')],
            [127, 139, self::num((string) $r['valor_centavos'], 13)],
            [140, 141, self::num((string) max(1, min(self::DIAS_LIMITE_MAXIMO, $r['dias_limite'])), 2)],
            [148, 149, '01'],
            [150, 150, 'N'],
            [160, 160, $juros > 0 ? '2' : '0'],
            [161, 173, self::num('0', 13)],
            [174, 177, self::num((string) $juros, 4)],
            [178, 183, $juros > 0 ? $diaSeguinte : '000000'],
            [184, 184, $comDesconto ? '1' : '0'],
            [185, 197, self::num((string) ($comDesconto ? $r['desconto_centavos'] : 0), 13)],
            [198, 201, '0000'],
            [202, 207, $comDesconto ? (new \DateTimeImmutable((string) $r['desconto_ate']))->format('dmy') : '000000'],
            [221, 222, strlen($doc) === 14 ? '02' : '01'],
            [223, 236, self::num($doc, 14)],
            [237, 276, self::alfa($r['nome'], 40)],
            [277, 314, self::alfa($r['endereco'], 38)],
            [315, 316, self::alfa($r['uf'], 2)],
            [317, 324, self::num($r['cep'], 8)],
            [325, 394, self::alfa($r['mensagem'], 70)],
            [395, 400, self::num((string) $sequencia, 6)],
        ];
    }

    /** @param  list<array{0: int, 1: int, 2: string}>  $campos  [de, até, valor], posições a partir de 1 */
    private static function linha(array $campos): string
    {
        $linha = str_repeat(' ', 400);
        foreach ($campos as [$de, $ate, $valor]) {
            $linha = substr_replace($linha, str_pad(substr($valor, 0, $ate - $de + 1), $ate - $de + 1), $de - 1, $ate - $de + 1);
        }

        return $linha;
    }

    /** Maiúsculas, sem acento nem caractere especial, como o manual pede. */
    private static function alfa(string $v, int $tamanho): string
    {
        $limpo = (string) preg_replace('/[^A-Z0-9 .,\/&-]+/', ' ', strtoupper(Str::ascii($v)));

        return substr(trim((string) preg_replace('/ {2,}/', ' ', $limpo)), 0, $tamanho);
    }

    /** Número que não cabe no campo sairia cortado e valeria outro: melhor não gerar. */
    private static function num(string $v, int $tamanho): string
    {
        $d = self::digitos($v);
        if (strlen($d) > $tamanho) {
            throw new \InvalidArgumentException("Número maior que o campo de {$tamanho} posições na remessa do Inter.");
        }

        return str_pad($d, $tamanho, '0', STR_PAD_LEFT);
    }

    private static function digitos(string $v): string
    {
        return (string) preg_replace('/\D/', '', $v);
    }
}

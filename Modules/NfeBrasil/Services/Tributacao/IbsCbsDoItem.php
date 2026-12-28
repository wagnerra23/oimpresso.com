<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

/**
 * IBS e CBS de um item da nota: alíquota do ano, parte do estado e do município, redução e base.
 *
 * Fontes: LC 214/2025, art. 12, § 2º, V (de 2026 a 2032 o ICMS, o ISS, o PIS e a COFINS não entram na
 * base) e arts. 343 a 348 (alíquotas da transição); Resolução do Senado 61/2026 (CBS de referência de
 * 2027 em 10,5%, menos 0,1 ponto); NT 2025.002-RTC, grupo UB (a alíquota cheia vai em pIBSUF, pIBSMun e
 * pCBS; a redução vai à parte, no grupo gRed, com a alíquota efetiva).
 *
 * Tudo aqui é conta: não lê banco nem relógio. O ano é o da emissão, dito por quem chama.
 */
final class IbsCbsDoItem
{
    /** CST que a SEFAZ aceita só com o código, sem base, alíquota nem valor (isenção, imunidade, declaração própria). */
    public const CST_SEM_VALOR = ['400', '410', '820'];

    /** CST com redução de alíquota: o único em que a alíquota menor que a do ano vira gRed. */
    private const CST_COM_REDUCAO = '200';

    /**
     * Padrão do ano, de `nfebrasil.ibs_cbs_por_ano`. Ano fora da tabela, ou com a CBS sem alíquota,
     * recusa com o motivo: nunca calcula com zero.
     *
     * @param \Closure(string):\Throwable $recusa
     * @return array{uf:float,mun:float,cbs:float}
     */
    public static function doAno(int $ano, \Closure $recusa): array
    {
        $linha = config('nfebrasil.ibs_cbs_por_ano', [])[$ano]
            ?? throw $recusa("IBS/CBS pelo padrão do ano, mas {$ano} não tem padrão cadastrado.");
        $cbs = $linha['cbs'] ?? throw $recusa(
            "a CBS de {$ano} ainda não tem alíquota: ela depende da resolução do Senado. Até ser cadastrada, "
            . 'use IBS/CBS com alíquota fixa.'
        );
        $mun = (float) ($linha['ibs_mun'] ?? 0);

        return ['uf' => round((float) ($linha['ibs'] ?? 0) - $mun, 6), 'mun' => $mun, 'cbs' => (float) $cbs];
    }

    /**
     * Alíquota digitada na regra por NCM, no padrão da empresa ou na natureza de alíquota fixa.
     *
     * Quem digitou o padrão de um ano (0,1% e 0,9% em 2026) segue o padrão do ano da emissão: a SEFAZ
     * rejeita a alíquota de um ano na nota de outro (1026, 1036 e 1037). No CST 200, a mesma proporção
     * nos dois tributos é a redução (0,04% e 0,36% em 2026 = 60%) e sai no gRed. Alíquota que não é o
     * padrão de ano nenhum fica como foi digitada.
     *
     * @param \Closure(string):\Throwable $recusa
     * @return array{uf:float,mun:float,cbs:float,red:float}
     */
    public static function digitada(string $cst, float $ibs, float $cbs, int $ano, \Closure $recusa, ?float $mun = null): array
    {
        if ($ibs > 0 && $cbs > 0) {
            foreach ((array) config('nfebrasil.ibs_cbs_por_ano', []) as $linha) {
                if (empty($linha['ibs']) || empty($linha['cbs'])) {
                    continue;
                }
                $parte = $ibs / (float) $linha['ibs'];
                if (abs($parte - $cbs / (float) $linha['cbs']) > 0.0001) {
                    continue;
                }
                if (abs($parte - 1) < 0.0001 || ($parte < 1 && $cst === self::CST_COM_REDUCAO)) {
                    return self::doAno($ano, $recusa) + ['red' => max(0.0, round(1 - $parte, 6))];
                }
            }
        }

        if ($mun === null) {
            $linha = config('nfebrasil.ibs_cbs_por_ano', [])[$ano] ?? [];
            $mun = empty($linha['ibs']) ? 0.0 : round($ibs * (float) ($linha['ibs_mun'] ?? 0) / (float) $linha['ibs'], 6);
        }

        return ['uf' => round($ibs - $mun, 6), 'mun' => $mun, 'cbs' => $cbs, 'red' => 0.0];
    }

    /**
     * Base do IBS/CBS: o valor do item sem o ICMS próprio, o PIS, a COFINS e o DIFAL com o FCP do
     * destino que a nota destaca. O IPI e o ICMS-ST já não estão no valor do item.
     */
    public static function base(float $valor, float ...$tributosPorDentro): float
    {
        return max(0.0, round($valor - array_sum($tributosPorDentro), 2));
    }

    /**
     * Campos do TributoCalculado. O valor de cada parte é arredondado sozinho e o IBS é a soma das duas,
     * como a SEFAZ confere (vIBS = vIBSUF + vIBSMun).
     *
     * @param array{uf:float,mun:float,cbs:float,red?:float} $a
     * @return array{aliquota_ibs:float,aliquota_cbs:float,valor_ibs:float,valor_cbs:float,ibs_cbs:array<string,float|null>}
     */
    public static function campos(string $cst, float $base, array $a): array
    {
        if (in_array($cst, self::CST_SEM_VALOR, true)) {
            return [
                'aliquota_ibs' => 0.0, 'aliquota_cbs' => 0.0, 'valor_ibs' => 0.0, 'valor_cbs' => 0.0,
                'ibs_cbs' => ['base' => null, 'p_uf' => 0.0, 'p_mun' => 0.0, 'p_cbs' => 0.0, 'red' => 0.0, 'v_uf' => 0.0, 'v_mun' => 0.0],
            ];
        }
        $red = (float) ($a['red'] ?? 0);
        $fator = 1 - $red;
        $vUf = round($base * $a['uf'] * $fator, 2);
        $vMun = round($base * $a['mun'] * $fator, 2);

        return [
            'aliquota_ibs' => round(($a['uf'] + $a['mun']) * $fator, 6),
            'aliquota_cbs' => round($a['cbs'] * $fator, 6),
            'valor_ibs'    => round($vUf + $vMun, 2),
            'valor_cbs'    => round($base * $a['cbs'] * $fator, 2),
            'ibs_cbs'      => [
                'base' => $base, 'p_uf' => $a['uf'], 'p_mun' => $a['mun'], 'p_cbs' => $a['cbs'],
                'red' => $red, 'v_uf' => $vUf, 'v_mun' => $vMun,
            ],
        ];
    }

    /**
     * As mesmas partes, lidas do grupo IBSCBS da nota de origem: a devolução repete a alíquota cheia e a
     * redução, e leva a proporção de cada valor.
     *
     * @param \Closure(string):int $centavos devolve, em centavos, a proporção do valor lido
     * @return array{base:float|null,p_uf:float,p_mun:float,p_cbs:float,red:float,v_uf:float,v_mun:float}
     */
    public static function doXml(?\DOMElement $grupo, \Closure $centavos): array
    {
        $ler = fn (string $tag): string => trim((string) $grupo?->getElementsByTagName($tag)->item(0)?->textContent);

        return [
            'base'  => $ler('vBC') === '' ? null : $centavos($ler('vBC')) / 100.0,
            'p_uf'  => round((float) $ler('pIBSUF') / 100, 6),
            'p_mun' => round((float) $ler('pIBSMun') / 100, 6),
            'p_cbs' => round((float) $ler('pCBS') / 100, 6),
            'red'   => round((float) $ler('pRedAliq') / 100, 6),
            'v_uf'  => $centavos($ler('vIBSUF')) / 100.0,
            'v_mun' => $centavos($ler('vIBSMun')) / 100.0,
        ];
    }
}

<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Devolucao;

use RuntimeException;

/**
 * R-NFE-049 · a venda saiu com CSOSN e a empresa passou do sublimite do Simples (CRT 2): a nota de devolução é dela, de
 * hoje, e o CRT 2 informa o ICMS com CST (rejeição 591, que não abre exceção para a finalidade 4).
 *
 * Só o código muda. Nenhum valor nasce aqui: o que a venda destacou volta pela mesma fração, e a venda sem ICMS
 * destacado volta sem ICMS e sem crédito. O crédito do Simples (CSOSN 101 e 201) não tem campo no grupo com CST: vai no
 * texto da nota.
 */
final class IcmsDaOrigemEmCst
{
    private const CST = [
        '101' => '90',
        '102' => '90',
        '103' => '40', // isenção do Simples por faixa de receita
        '201' => '90',
        '202' => '90',
        '203' => '30', // isenta, com ST
        '300' => '41', // imune
        '400' => '41', // não tributada
        '500' => '60', // ST já retido: os campos do retido têm o mesmo nome
        '900' => '90',
    ];

    private const SO_DO_SIMPLES = ['CSOSN', 'pCredSN', 'vCredICMSSN'];

    /**
     * @param  list<array<string,mixed>> $dets itens montados da nota de origem
     * @return array{dets:list<array<string,mixed>>, trocou:bool, credito:int} crédito do Simples na origem, em centavos
     */
    public static function trocar(array $dets): array
    {
        $trocou = false;
        $credito = 0;
        foreach ($dets as $i => $det) {
            $campos = (array) ($det['icms']['xml'] ?? []);
            $csosn = (string) ($campos['CSOSN'] ?? '');
            if ($csosn === '') {
                continue;
            }
            $cst = self::CST[$csosn] ?? throw new RuntimeException("CSOSN {$csosn} da nota de origem sem CST correspondente: emita esta devolução com o contador.");
            $credito += (int) round((float) ($campos['vCredICMSSN'] ?? 0) * 100);
            $dets[$i]['icms']['cst_csosn'] = $cst;
            $dets[$i]['icms']['xml'] = ['CST' => $cst] + array_diff_key($campos, array_flip(self::SO_DO_SIMPLES));
            $trocou = true;
        }

        return ['dets' => $dets, 'trocou' => $trocou, 'credito' => $credito];
    }
}
